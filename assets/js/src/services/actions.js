// Init action pages + execute actions/pages + state helpers.
//
// Every server call here goes through the tool request service, which picks the
// product's REST route when there is one and falls back to admin-ajax otherwise.
//
// The host component (settings app or setup wizard) supplies a small contract so this
// service can be shared by both:
//   ctx.frameworkGlobal   - the localized PHP object (falls back to the settings one)
//   ctx.getActionField(id)- resolves a field config by id (falls back to ctx.allFields)
//   ctx.actionModel       - the data model action buttons write toggle state into (falls back to ctx.settings)

import { asfToolRunBatched } from '@/services/toolRequest';

function frameworkGlobal(ctx) {
    return ctx.frameworkGlobal || window.ayecodeSettingsFramework || {};
}

function findActionField(ctx, fieldId) {
    if (typeof ctx.getActionField === 'function') return ctx.getActionField(fieldId);
    const item = ctx.allFields?.find(f => f.type === 'field' && f.field.id === fieldId);
    return item ? item.field : null;
}

function actionModel(ctx) {
    return ctx.actionModel || ctx.settings;
}

// Builds the initial state for a single action_button field. Shared so the wizard
// can seed its own steps without duplicating the shape.
export function initActionButtonState(ctx, field) {
    if (!field || field.type !== 'action_button') return;
    if (field.toggle_config) {
        const initialState = field.has_dummy_data || false;
        ctx.actionStates[field.id] = { has_dummy_data: initialState, isLoading: false, message: '', progress: 0, success: null };
        const model = actionModel(ctx);
        if (model) model[field.id] = initialState;
    } else {
        ctx.actionStates[field.id] = { isLoading: false, message: '', progress: 0, success: null };
    }
}

export function initActionPages(ctx) {
    const initPage = (page) => {
        if (page.type === 'action_page' || page.type === 'import_page' || page.type === 'tool_page') initializeActionPageData(ctx, page);
    };
    ctx.sections.forEach(section => {
        initPage(section);
        section.subsections?.forEach(initPage);
    });
    // pre-init action_button field states
    ctx.allFields.forEach(item => {
        if (item.type === 'field') initActionButtonState(ctx, item.field);
    });
}

function initializeActionPageData(ctx, pageConfig) {
    const setDefaults = (fields) => {
        if (!Array.isArray(fields)) return;
        fields.forEach(f => {
            if (!f) return;
            if (f.id && ctx.settings[f.id] === undefined && f.default !== undefined) ctx.settings[f.id] = f.default;
            else if (f.id && ctx.settings[f.id] === undefined) ctx.settings[f.id] = '';
            if (f.type === 'group' && f.fields) setDefaults(f.fields);
        });
    };
    setDefaults(pageConfig.fields);

    let initial = { isLoading: false, message: '', progress: 0, success: null, exportedFiles: [] };
    if (pageConfig.type === 'import_page') {
        initial = { ...initial, uploadedFilename: '', uploadProgress: 0, processingProgress: 0, status: 'idle', summary: {} };
    }
    ctx.actionStates[pageConfig.id] = initial;
}

export function resetImportPageState(ctx, pageConfig) {
    const s = ctx.actionStates[pageConfig.id];
    if (!s) return;
    Object.assign(s, { isLoading: false, message: '', progress: 0, success: null, exportedFiles: [], uploadedFilename: '', uploadProgress: 0, processingProgress: 0, status: 'idle', summary: {} });
    pageConfig.fields?.forEach(f => { if (Object.prototype.hasOwnProperty.call(ctx.settings, f.id)) ctx.settings[f.id] = (f.default !== undefined ? f.default : ''); });
}

export function isAnyActionRunning(ctx) {
    return Object.values(ctx.actionStates).some(st => st.isLoading);
}

export async function executePageAction(ctx) {
    const page = ctx.activePageConfig;
    if (!page || !page.ajax_action) { console.error('Action page configuration not found.'); return; }
    const state = ctx.actionStates[page.id];
    state.isLoading = true; state.message = 'Starting...'; state.progress = 0; state.processingProgress = 0; state.success = null; state.exportedFiles = [];
    if (page.type === 'import_page') state.status = 'processing';

    const input = {};
    page.fields?.forEach(f => { if (f.id) input[f.id] = ctx.settings[f.id]; });
    if (page.type === 'import_page') {
        const ps = ctx.actionStates[page.id];
        if (ps?.uploadedFilename) input.import_filename = ps.uploadedFilename;
    }

    const fw = frameworkGlobal(ctx);

    const onStep = (res) => {
        const data = res.data || {};
        state.success = res.success;
        if (data.message) state.message = data.message;
        const progress = data.progress || 0;
        if (data.summary) state.summary = data.summary;
        if (page.type === 'import_page') state.processingProgress = progress; else state.progress = progress;
        if (res.success && data.file) state.exportedFiles.push(data.file);
    };

    try {
        await asfToolRunBatched(page.ajax_action, input, onStep, { fw });
    } catch (e) {
        state.success = false; state.message = 'An error occurred. Please check the console and try again.';
        console.error('Page action failed:', e);
    } finally {
        state.isLoading = false;
        if (page.type === 'import_page') state.status = 'complete';
    }
}

export async function executeAction(ctx, fieldId) {
    const field = findActionField(ctx, fieldId);
    if (!field) { console.error('Action button configuration not found for:', fieldId); return; }
    const state = ctx.actionStates[fieldId];
    if (!state) { console.error('Action button state not initialized for:', fieldId); return; }

    let ajaxAction;
    if (field.toggle_config) {
        ajaxAction = state.has_dummy_data ? field.toggle_config.remove.ajax_action : field.toggle_config.insert.ajax_action;
    } else {
        ajaxAction = field.ajax_action;
    }
    if (!ajaxAction) { console.error('No ajax_action defined for:', fieldId); return; }

    // Special case: reset_settings uses the built-in handler (settings pages only).
    if (ajaxAction === 'reset_settings' && typeof ctx.resetSettings === 'function') {
        state.isLoading = true; state.message = ''; state.progress = 0; state.success = null;
        const success = await ctx.resetSettings();
        state.isLoading = false;
        state.success = success;
        state.message = success ? 'Settings reset successfully!' : 'Reset failed';
        if (success) {
            setTimeout(() => { state.message = ''; state.success = null; }, 8000);
        }
        return;
    }

    state.isLoading = true; state.message = ctx.strings.starting; state.progress = 0; state.success = null;

    const input = {};
    const buttonEl = document.getElementById(fieldId);
    // [data-asf-step] lets the wizard scope collection to the visible step, since every
    // step stays in the DOM and a bare .card-body lookup would scoop up all of them.
    let container = buttonEl?.closest?.('[data-asf-step]') || buttonEl?.closest?.('.card-body') || ctx.$refs?.['action_container_' + fieldId] || null;
    if (container) {
        const inputs = container.querySelectorAll('input, select, textarea');
        inputs.forEach(el => {
            const id = el.getAttribute('data-id') || el.id;
            if (!id) return;
            input[id] = (el.type === 'checkbox') ? el.checked : el.value;
        });
    }

    // Settings the button names in `input_fields` are sent as they stand on the screen,
    // saved or not, wherever on the page their fields are.
    const model = actionModel(ctx);
    if (Array.isArray(field.input_fields) && model) {
        field.input_fields.forEach(id => {
            if (Object.prototype.hasOwnProperty.call(model, id)) input[id] = model[id];
        });
    }

    const fw = frameworkGlobal(ctx);

    const onStep = (res) => {
        const data = res.data || {};
        state.success = res.success;
        if (data.message) state.message = data.message;
        if (data.progress) state.progress = data.progress;
    };

    try {
        const final = await asfToolRunBatched(ajaxAction, input, onStep, { fw });

        if (final.success && field.toggle_config) {
            state.has_dummy_data = !state.has_dummy_data;
            const model = actionModel(ctx);
            if (model) model[fieldId] = state.has_dummy_data;
        }
        // A handler that must send the user somewhere to finish (an OAuth sign in)
        // answers with redirect_url. Only this site or an https address is followed.
        const target = final.success ? final.data?.redirect_url : '';
        if (target && (/^https:\/\//i.test(target) || target.indexOf(window.location.origin) === 0)) {
            window.location.href = target;
            return;
        }
        if (final.success) {
            setTimeout(() => { state.message = ''; state.success = null; }, 8000);
        }
    } catch (e) {
        state.success = false; state.message = ctx.strings.something_went_wrong;
        console.error('Action failed:', e);
    } finally {
        state.isLoading = false;
    }
}

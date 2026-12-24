// assets/js/src/services/settings.js

import { shouldShowField } from '@/utils/conditions';

/**
 * Recursively removes empty arrays and objects from a value.
 * This is used to ensure only meaningful data changes trigger the "unsaved" status.
 * @param {*} value The value to clean.
 * @returns {*} The cleaned value.
 */
function removeEmpty(value) {
    if (Array.isArray(value)) {
        if (value.length === 0) return undefined;
        const cleanedArray = value.map(removeEmpty).filter(v => v !== undefined);
        return cleanedArray.length > 0 ? cleanedArray : undefined;
    }
    if (typeof value === 'object' && value !== null) {
        const cleaned = Object.entries(value)
            .reduce((acc, [key, val]) => {
                const cleanedVal = removeEmpty(val);
                if (cleanedVal !== undefined) acc[key] = cleanedVal;
                return acc;
            }, {});
        if (Object.keys(cleaned).length === 0) return undefined;
        return cleaned;
    }
    return value;
}


/**
 * Determines if the current page is a standard settings page (and not a tool, form builder, etc.).
 * @param {object} ctx The Alpine.js context.
 * @returns {boolean}
 */
export function isSettingsPage(ctx) {
    const page = ctx.activePageConfig;
    if (!page) return false;

    const nonSettingsTypes = ['form_builder', 'custom_page', 'action_page', 'import_page', 'tool_page', 'extension_list_page'];
    if (nonSettingsTypes.includes(page.type)) return false;

    const fields = page.fields;
    // **THE FIX**: Handle both Array and Object types for the 'fields' property.
    const fieldCollection = Array.isArray(fields) ? fields : (typeof fields === 'object' && fields !== null) ? Object.values(fields) : [];

    if (fieldCollection.length === 0) {
        return false;
    }

    const hasSavable = (arr) => {
        const nonSavableTypes = ['title', 'group', 'alert', 'action_button'];
        return arr.some(field => {
            if (field.type === 'group' && field.fields) {
                const innerFields = Array.isArray(field.fields) ? field.fields : Object.values(field.fields);
                return hasSavable(innerFields);
            }
            return !nonSavableTypes.includes(field.type);
        });
    };

    return hasSavable(fieldCollection);
}

/**
 * Checks if there are any unsaved changes on the current page.
 * @param {object} ctx The Alpine.js context.
 * @returns {boolean}
 */
export function hasUnsavedChanges(ctx) {
    const page = ctx.activePageConfig;
    if (!page) return false;

    // Logic for the Form Builder page.
    if (page.type === 'form_builder') {
        const settingId = page.id;
        const currentData = ctx.settings[settingId] || [];
        const originalData = ctx.originalSettings[settingId] || [];

        const sanitizedCurrent = JSON.parse(JSON.stringify(currentData)).map(f => {
            delete f.fields; // Remove transient 'fields' schema property before comparison.
            return f;
        });
        const sanitizedOriginal = JSON.parse(JSON.stringify(originalData)).map(f => {
            delete f.fields;
            return f;
        });

        // Use the deep clean utility to ignore meaningless differences.
        const cleanCurrent = removeEmpty(sanitizedCurrent);
        const cleanOriginal = removeEmpty(sanitizedOriginal);

        return JSON.stringify(cleanCurrent) !== JSON.stringify(cleanOriginal);
    }

    // Logic for standard settings pages.
    if (isSettingsPage(ctx)) {
        const fields = Array.isArray(page.fields) ? page.fields : Object.values(page.fields || {});
        const checkFieldsForChanges = (fieldArray) => {
            for (const field of fieldArray) {
                if (field.type === 'group' && field.fields) {
                    const innerFields = Array.isArray(field.fields) ? field.fields : Object.values(field.fields);
                    if (checkFieldsForChanges(innerFields)) return true;
                } else if (field.type === 'accordion' && field.fields) {
                    // Panels hold their own fields, which is the shape this function walks.
                    for (const panel of Object.values(field.fields)) {
                        if (panel?.fields && checkFieldsForChanges(Object.values(panel.fields))) return true;
                    }
                } else if (field.id) {
                    const currentValue = ctx.settings[field.id];
                    const originalValue = ctx.originalSettings[field.id];
                    if (JSON.stringify(currentValue) !== JSON.stringify(originalValue)) {
                        return true;
                    }
                }
            }
            return false;
        };
        return checkFieldsForChanges(fields);
    }

    return false;
}


// --- The rest of your service functions ---

export function loadSettings(ctx) {
    ctx.settings = window.ayecodeSettingsFramework?.settings || {};
    ctx.originalSettings = JSON.parse(JSON.stringify(ctx.settings));
    ctx.imagePreviews = window.ayecodeSettingsFramework?.image_previews || {};
    ctx.originalImagePreviews = JSON.parse(JSON.stringify(ctx.imagePreviews));
}

function validateStandardSettings(ctx) {
    if (!ctx.activePageConfig || !ctx.activePageConfig.fields) {
        return true;
    }
    document.querySelectorAll('.asf-field-error').forEach(el => el.classList.remove('asf-field-error'));
    const fields = Array.isArray(ctx.activePageConfig.fields) ? ctx.activePageConfig.fields : Object.values(ctx.activePageConfig.fields);
    for (const field of fields) {
        // Skip validation if field is hidden by show_if
        if (!shouldShowField(ctx.settings, field)) {
            continue;
        }

        if (field.extra_attributes?.required) {
            const value = ctx.settings[field.id];
            if (value === '' || value === null || value === undefined || (Array.isArray(value) && value.length === 0)) {
                ctx.showNotification(`Error: The "${field.label || field.id}" field is required.`, 'error');
                const invalidEl = document.getElementById(field.id);
                if (invalidEl) {
                    const wrapper = invalidEl.closest('.row');
                    if (wrapper) {
                        wrapper.classList.add('asf-field-error');
                        wrapper.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        setTimeout(() => wrapper.classList.remove('asf-field-error'), 3500);
                    }
                }
                return false;
            }
        }
    }
    return true;
}

/**
 * The form builder section with this ID, if there is one.
 * @param {object} ctx The Alpine.js context.
 * @param {string} id A settings key.
 * @returns {object|undefined}
 */
function builderSection(ctx, id) {
    return ctx.sections.find(s => s.type === 'form_builder' && s.id === id);
}

/**
 * Gives saved form builder items back the field schemas of their templates, which the server does not store.
 * @param {object} section The form builder section.
 * @param {Array} items The saved items.
 * @returns {Array}
 */
function hydrateBuilderItems(section, items) {
    const templates = section.templates.flatMap(g => g.options);
    return items.map(item => {
        const template = templates.find(t => t.id === item.template_id);
        if (template) {
            item.fields = template.fields;
            item._template_icon = template.icon;
        }
        return item;
    });
}

export async function saveSettings(ctx) {
    if (!validateStandardSettings(ctx)) {
        return false;
    }
    ctx.isLoading = true;
    try {
        // Form builders are stored by their own save. Each of their items carries its template's whole
        // field schema, enough to take the request over a server's body size limit.
        const toSave = Object.fromEntries(Object.entries(ctx.settings).filter(([key]) => !builderSection(ctx, key)));
        const res = await fetch(window.ayecodeSettingsFramework.ajax_url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: window.ayecodeSettingsFramework.action,
                nonce: window.ayecodeSettingsFramework.nonce,
                settings: JSON.stringify(toSave)
            })
        });
        const data = await res.json();
        if (data.success) {
            // Update ctx.settings in-place to maintain references for event listeners and watchers
            const newSettings = data.data.settings;

            // Remove properties that no longer exist in the new settings
            Object.keys(ctx.settings).forEach(key => {
                if (!(key in newSettings)) {
                    delete ctx.settings[key];
                }
            });

            // Update or add properties from the new settings (already normalized by PHP)
            Object.keys(newSettings).forEach(key => {
                const builder = builderSection(ctx, key);
                ctx.settings[key] = builder && Array.isArray(newSettings[key]) ? hydrateBuilderItems(builder, newSettings[key]) : newSettings[key];
            });

            ctx.originalSettings = JSON.parse(JSON.stringify(ctx.settings));
            ctx.originalImagePreviews = JSON.parse(JSON.stringify(ctx.imagePreviews));
            ctx.showNotification(data.data?.message || ctx.strings.saved, 'success');
            return true;
        } else {
            ctx.showNotification(data.data?.message || ctx.strings.error, 'error');
            return false;
        }
    } catch (e) {
        console.error('Save error:', e);
        ctx.showNotification(ctx.strings.error, 'error');
        return false;
    } finally {
        ctx.isLoading = false;
    }
}

export async function saveFormBuilder(ctx) {
    ctx.isLoading = true;
    const settingId = ctx.activePageConfig.id;
    const sectionConfig = ctx.config.sections.find(s => s.id === settingId);
    const editingUid = ctx.editingField ? ctx.editingField._uid : null;
    const cleanData = JSON.parse(JSON.stringify(ctx.settings[settingId]));
    cleanData.forEach(field => delete field.fields);
    const dataToSave = { [settingId]: cleanData };

    try {
        const res = await fetch(window.ayecodeSettingsFramework.ajax_url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: window.ayecodeSettingsFramework.action,
                nonce: window.ayecodeSettingsFramework.nonce,
                settings: JSON.stringify(dataToSave),
                is_partial_save: true
            })
        });
        const data = await res.json();
        if (data.success) {
            const freshDataFromServer = data.data.settings[settingId];
            const hydratedData = hydrateBuilderItems(sectionConfig, freshDataFromServer);
            ctx.settings[settingId] = hydratedData;
            ctx.originalSettings[settingId] = JSON.parse(JSON.stringify(hydratedData));
            if (editingUid && editingUid.toString().startsWith('new_')) {
                const stillEditing = hydratedData.find(field => field.template_id === ctx.editingField.template_id && !ctx.originalSettings[settingId].some(orig => orig._uid === field._uid));
                if (stillEditing) {
                    ctx.editingField = stillEditing;
                }
            }
            ctx.leftColumnView = 'field_list';
            ctx.editingField = window.__ASF_NULL_FIELD;
            ctx.showNotification(data.data?.message || ctx.strings.form_saved, 'success');
            return true;
        } else {
            ctx.showNotification(data.data?.message || ctx.strings.error, 'error');
            return false;
        }
    } catch (e) {
        console.error('Save error:', e);
        ctx.showNotification(ctx.strings.error, 'error');
        return false;
    } finally {
        ctx.isLoading = false;
    }
}

export async function resetSettings(ctx) {
    ctx.isLoading = true;
    try {
        const res = await fetch(window.ayecodeSettingsFramework.ajax_url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'reset_' + window.ayecodeSettingsFramework.action.replace('save_', ''),
                nonce: window.ayecodeSettingsFramework.nonce
            })
        });
        const data = await res.json();
        if (data.success) {
            // Update settings with fresh defaults from server
            const newSettings = data.data.settings;

            // Remove all old properties
            Object.keys(ctx.settings).forEach(key => {
                if (!(key in newSettings)) {
                    delete ctx.settings[key];
                }
            });

            // Add fresh default values
            Object.keys(newSettings).forEach(key => {
                ctx.settings[key] = newSettings[key];
            });

            // Update originalSettings so there are no "unsaved changes"
            ctx.originalSettings = JSON.parse(JSON.stringify(ctx.settings));
            ctx.originalImagePreviews = JSON.parse(JSON.stringify(ctx.imagePreviews));

            ctx.showNotification(data.data.message, 'success');
            return true;
        } else {
            ctx.showNotification(data.data?.message || ctx.strings.error, 'error');
            return false;
        }
    } catch (error) {
        console.error('Reset failed:', error);
        ctx.showNotification(ctx.strings.error, 'error');
        return false;
    } finally {
        ctx.isLoading = false;
    }
}

export async function discardChanges(ctx, useConfirm = true) {
    const performDiscard = () => {
        ctx.settings = JSON.parse(JSON.stringify(ctx.originalSettings));
        ctx.imagePreviews = JSON.parse(JSON.stringify(ctx.originalImagePreviews));
    };

    if (useConfirm) {
        const confirmed = await aui_confirm(ctx.strings.confirm_discard, 'Discard', 'Cancel', true, true);
        if (confirmed) {
            performDiscard();
        }
    } else {
        performDiscard();
    }
}

export function renderFieldCompat(field, modelPrefix = 'settings') {
    let html = '';
    if (window.asfFieldRenderer) {
        const funcName = 'render' + field.type.charAt(0).toUpperCase() + field.type.slice(1) + 'Field';
        if (typeof window.asfFieldRenderer[funcName] === 'function') {
            html = window.asfFieldRenderer[funcName](field);
        } else if (typeof window.asfFieldRenderer.renderField === 'function') {
            html = window.asfFieldRenderer.renderField(field);
        } else {
            html = `<div class="alert alert-warning">Field renderer for type "${field.type}" not found.</div>`;
        }
    } else {
        html = `<div class="alert alert-warning">Field renderer for type "${field.type}" not found.</div>`;
    }

    // Fix field IDs with hyphens/special characters by converting dot notation to bracket notation
    // Example: settings.kit-url => settings['kit-url']
    html = html.replace(/settings\.([a-zA-Z0-9_-]+)/g, "settings['$1']");

    // Handle model prefix replacement for non-settings contexts (form builder, etc.)
    if (modelPrefix !== 'settings') {
        html = html.replace(/settings\[/g, `${modelPrefix}[`);

        // An enhanced select is bound by its script, so tell it which model this form uses.
        html = html.replace(/(initChoices?)\('([^']+)'\)/g, `$1('$2', '${modelPrefix}')`);
    }

    return html;
}
// assets/js/src/services/plugins.js

// 3rd-party init + transitions + events (unchanged)
export function reinitializePlugins(ctx) {
    // Use setTimeout to allow Alpine x-transition animations to complete
    // Alpine default transition is 150ms, adding 50ms buffer = 200ms
    setTimeout(() => {
        if (typeof window.aui_init === 'function') {
            window.aui_init();
        }
        bindIconPickerModelSync(ctx);
    }, 200);
}
export function changeView(ctx, updateFn) {
    if (ctx.isChangingView) return;
    ctx.isChangingView = true; // Set flag immediately

    const pane = ctx.$refs.settingsPane; // Get the element reference
    const transitionDuration = 150; // Match CSS duration in milliseconds

    if (pane) {
        // 1. Start fade out
        pane.classList.remove('fade-in');
        pane.classList.add('fade-out');
    }

    // 2. Wait for the fade-out transition to complete
    setTimeout(() => {
        // 3. Update the underlying Alpine data (this triggers the content change via :key)
        updateFn();

        // 4. Wait for Alpine to finish updating the DOM based on the data change
        ctx.$nextTick(() => {
            if (pane) {
                // 5. Force browser reflow to ensure the fade-out style is applied
                //    before we attempt to fade back in. VERY IMPORTANT!
                void pane.offsetWidth;

                // 6. Start fade in
                pane.classList.remove('fade-out');
                pane.classList.add('fade-in');
            }

            // 7. Reinitialize plugins *after* the new content is in the DOM
            reinitializePlugins(ctx);

            // 8. Reset the isChangingView flag *after* the fade-in animation should be complete
            setTimeout(() => {
                ctx.isChangingView = false;
            }, transitionDuration);
        });
    }, transitionDuration); // Wait for fade-out before updating content
}
export function setupEventListeners(ctx) {
    window.addEventListener('beforeunload', (e) => {
        if (ctx.hasUnsavedChanges || ctx.isActionRunning) {
            e.preventDefault();
            e.returnValue = 'A task is running or you have unsaved changes. Are you sure you want to leave?';
        }
    });
    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key === 'k') { e.preventDefault(); ctx.searchModal?.show?.(); }
    },true);
    window.addEventListener('hashchange', () => ctx.handleUrlHash());
}

// Global registries to track and clean up Choices.js instances and their watchers.
window.activeChoicesInstances = window.activeChoicesInstances || {};
window.activeChoicesWatchers = window.activeChoicesWatchers || {};

export function initChoice(ctx, fieldId, model = '') {
    setTimeout(() => {
        const el = ctx.$refs[fieldId];
        if (!el) { return; }
        // A 2.x copy of AyeCode UI runs select2 over this class at window load, so the
        // marker comes off once Choices owns the element. One already owned stays eligible,
        // which is what lets a redrawn field re-initialise.
        if (!el.classList.contains('aui-select2') && !window.activeChoicesInstances[fieldId]) return;

        if (window.activeChoicesWatchers[fieldId]) {
            window.activeChoicesWatchers[fieldId]();
        }

        if (window.activeChoicesInstances[fieldId]) {
            window.activeChoicesInstances[fieldId].destroy();
        }

        const modelName = choicesModelName(ctx, model);

        // Read the model each time: a list table swaps the row object whenever its form opens.
        const read = () => String((ctx[modelName] ? ctx[modelName][fieldId] : '') ?? '');

        const config = window.aui_get_choices_config?.(el);
        const choices = new window.Choices(el, config);

        // Choices owns this select now, so drop the marker select2 matches on.
        el.classList.remove('aui-select2');

        window.activeChoicesInstances[fieldId] = choices;

        choices.setChoiceByValue(read());

        el.addEventListener('change', () => {
            if (ctx[modelName]) {
                ctx[modelName][fieldId] = choices.getValue(true);
            }
        });

        const unwatch = ctx.$watch(`${modelName}['${fieldId}']`, () => {
            if (!choices.initialised) return;

            if (read() !== String(choices.getValue(true) ?? '')) {
                choices.setChoiceByValue(read());
            }
        });
        window.activeChoicesWatchers[fieldId] = unwatch;

    }, 0);
}

/**
 * The name of the model a field's value lives in.
 *
 * A form builder field has a `_uid`. Any other form names its own model when it renders the
 * field, such as a list table's edit form, which holds its row in `editingItem`.
 */
function choicesModelName(ctx, model) {
    if (ctx.editingField && ctx.editingField._uid) {
        return 'editingField';
    }

    return (model && 'editingField' !== model) ? model : 'settings';
}

export function initChoices(ctx, fieldId, model = '') {
    setTimeout(() => {
        const el = ctx.$refs[fieldId];
        if (!el) { return; }

        if (window.activeChoicesWatchers[fieldId]) {
            window.activeChoicesWatchers[fieldId]();
        }

        if (window.activeChoicesInstances[fieldId]) {
            window.activeChoicesInstances[fieldId].destroy();
        }

        const modelName = choicesModelName(ctx, model);

        // Read the model each time: a list table swaps the row object whenever its form opens.
        const read = () => {
            const value = ctx[modelName] ? ctx[modelName][fieldId] : null;

            return Array.isArray(value) ? value : [];
        };

        // A settings page saves the model as it stands, so it has to hold a list from the start.
        if (('settings' === modelName || 'editingField' === modelName) && !Array.isArray(ctx[modelName][fieldId])) {
            ctx[modelName][fieldId] = [];
        }

        const config = window.aui_get_choices_config?.(el);
        const choices = new window.Choices(el, config);

        // Choices owns this select now, so drop the marker select2 matches on.
        el.classList.remove('aui-select2');

        window.activeChoicesInstances[fieldId] = choices;

        choices.setChoiceByValue(read());

        el.addEventListener('change', () => {
            const newValue = choices.getValue(true);

            if (ctx[modelName] && JSON.stringify(read()) !== JSON.stringify(newValue)) {
                ctx[modelName][fieldId] = newValue;
            }
        });

        const unwatch = ctx.$watch(`${modelName}['${fieldId}']`, () => {
            if (!choices.initialised) return;

            if (JSON.stringify(read()) !== JSON.stringify(choices.getValue(true))) {
                // Setting a value only adds to what is selected, so clear first.
                choices.removeActiveItems();
                choices.setChoiceByValue(read());
            }
        });
        window.activeChoicesWatchers[fieldId] = unwatch;

    }, 0);
}

function bindIconPickerModelSync(ctx) {
    const inputs = document.querySelectorAll('input[data-aui-init="iconpicker"]');

    inputs.forEach((input) => {
        const syncToAlpine = () => {
            const id = input.id;
            if (!id) return;
            const value = input.value;

            // If we're in form_builder (editingField has _uid), always update editingField
            if (ctx.editingField && ctx.editingField._uid) {
                if (ctx.editingField[id] !== value) {
                    ctx.editingField[id] = value;
                }
            } else {
                // Otherwise update settings (standard settings page)
                if (ctx.settings[id] !== value) {
                    ctx.settings[id] = value;
                }
            }
        };

        const handlePickerChange = () => {
            input.dispatchEvent(new Event('change', { bubbles: true }));
            syncToAlpine();
        };

        input.addEventListener('input', syncToAlpine);
        input.addEventListener('change', syncToAlpine);

        input.addEventListener('iconpickerSelected', handlePickerChange);
        input.addEventListener('iconpickerChange', handlePickerChange);
        input.addEventListener('change.bs.iconpicker', handlePickerChange);
        input.addEventListener('iconpicker-selected', handlePickerChange);

        const addon = input.closest('.input-group')?.querySelector('.input-group-addon, .input-group-text');
        if (addon) {
            addon.addEventListener('click', () => {
                setTimeout(handlePickerChange, 0);
            });
        }
    });
}
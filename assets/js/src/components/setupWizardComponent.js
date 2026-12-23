// assets/js/src/components/setupWizardComponent.js

import * as actionsSvc from '@/services/actions';
import * as connectSvc from '@/services/connect';
import * as themeSvc from '@/services/theme';
import { asfToolRunBatched } from '@/services/toolRequest';

// Field types that draw something but hold no value, so they are left out of what a
// step sends to its ajax_action.
const VALUELESS_FIELD_TYPES = ['action_button', 'link_button', 'alert'];

// Attributes Alpine evaluates: x-model, x-show, :class, @click and so on.
const BINDING_ATTRIBUTE = /^(x-|:|@)/;

// A string literal, or the "settings." model the field renderers write their bindings against.
const SETTINGS_MODEL = /'(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*"|`(?:[^`\\]|\\.)*`|(^|[^\w$.])settings\./g;

/**
 * Points one Alpine expression at the wizard's data model, leaving any text it quotes alone.
 *
 * @param {string} expression
 * @returns {string}
 */
function rewriteExpression(expression) {
	return expression.replace(SETTINGS_MODEL, (match, before) => (before === undefined ? match : before + 'wizardData.'));
}

/**
 * Rewrites the bindings of every element under a node, templates included.
 *
 * @param {DocumentFragment|Element} root
 */
function rewriteBindings(root) {
	root.querySelectorAll('*').forEach(el => {
		Array.from(el.attributes).forEach(attr => {
			if (BINDING_ATTRIBUTE.test(attr.name) && attr.value.indexOf('settings.') !== -1) {
				attr.value = rewriteExpression(attr.value);
			}
		});
		if (el.content) rewriteBindings(el.content);
	});
}

/**
 * The field renderers bind to "settings.<id>". The wizard keeps its values in wizardData,
 * so the bindings are pointed there. Only attributes Alpine evaluates are touched: a
 * label or description that says "settings." is text and stays as written.
 *
 * @param {string} html Rendered field markup.
 * @returns {string}
 */
function bindToWizardData(html) {
	if (typeof html !== 'string' || html.indexOf('settings.') === -1) return html;
	const holder = document.createElement('template');
	holder.innerHTML = html;
	rewriteBindings(holder.content);
	return holder.innerHTML;
}

/**
 * Setup Wizard Alpine.js Component
 *
 * Manages the state and logic for multi-step wizard flows.
 * Reuses framework field renderers and AJAX infrastructure.
 *
 * @param {Object} frameworkConfig - The localized wizard configuration from PHP
 * @returns {Object} Alpine.js component data and methods
 */
export default function setupWizardComponent(frameworkConfig) {
	if (!frameworkConfig) {
		console.error('Setup Wizard: No framework config provided');
		return {};
	}

	return {
		// --- STATE ---
		config: frameworkConfig || {},
		steps: [],
		currentStepIndex: 0,
		wizardData: {},
		isConnected: false,
		isMemberActive: false,
		isPaidUser: false,
		isConnecting: false,
		isRefreshing: false,
		strings: {},
		wizardConfig: {},
		theme: 'light',
		actionStates: {},
		stepStates: {},

		// --- LIFECYCLE ---
		init() {
			// Light unless dark was chosen with the toggle
			themeSvc.initTheme(this);

			// Extract configuration
			this.steps = this.config.steps || [];
			this.strings = this.config.strings || {};
			this.wizardConfig = this.config.wizard_config || {};
			this.isConnected = this.config.is_connected || false;
			this.isMemberActive = this.config.is_member_active || false;
			this.isPaidUser = this.isConnected && this.isMemberActive;

			// Add user membership status to wizardData for conditional field visibility
			this.wizardData.user_membership_status = this.isPaidUser ? 'paid' : 'free';
			this.wizardData.is_connected = this.isConnected;
			this.wizardData.is_member_active = this.isMemberActive;

			// Initialize wizard data with defaults from fields
			this.steps.forEach(step => {
				if (step.fields && Array.isArray(step.fields)) {
					step.fields.forEach(field => {
						if (!field.id) return;

						// Use explicit default if provided
						if (field.default !== undefined) {
							this.wizardData[field.id] = field.default;
						}
						// Otherwise, set sensible defaults based on field type
						else if (field.type === 'checkbox_group' || field.type === 'checkbox_card_group' || field.type === 'multiselect') {
							this.wizardData[field.id] = [];
						}
						else if (field.type === 'toggle' || field.type === 'checkbox') {
							this.wizardData[field.id] = false;
						}
						else if (field.type === 'number') {
							this.wizardData[field.id] = 0;
						}
						else {
							this.wizardData[field.id] = '';
						}
					});
				}
			});

			// Seed action_button state so batched tool actions work inside wizard steps.
			this.steps.forEach(step => {
				step.fields?.forEach(field => actionsSvc.initActionButtonState(this, field));
			});

			// Steps that are applied on Continue keep their busy flag and error here.
			this.steps.forEach(step => {
				if (step.ajax_action) this.stepStates[step.id] = { isSaving: false, message: '' };
			});

			// A wizard can open on a later step, e.g. when the user comes back from a provider's connect screen.
			const startIndex = this.steps.findIndex(step => step.id === this.wizardConfig.start_step);
			if (startIndex > 0) this.currentStepIndex = startIndex;
		},

		// --- ACTION SERVICE CONTRACT ---
		// Lets the shared actions service drive action_button fields in wizard steps.
		get frameworkGlobal() {
			return window.ayecodeWizardFramework || this.config;
		},

		get actionModel() {
			return this.wizardData;
		},

		getActionField(fieldId) {
			for (const step of this.steps) {
				const field = step.fields?.find(f => f.id === fieldId);
				if (field) return field;
			}
			return null;
		},

		// --- COMPUTED ---
		get currentStep() {
			return this.steps[this.currentStepIndex] || null;
		},

		/**
		 * True while any action_button on the wizard is mid-run. Navigation is blocked on
		 * this so a user cannot walk away from a batched job and leave it half finished.
		 */
		get isActionRunning() {
			return actionsSvc.isAnyActionRunning(this) || this.isStepSaving;
		},

		/**
		 * True while a step is being applied by Continue.
		 */
		get isStepSaving() {
			return Object.values(this.stepStates).some(st => st.isSaving);
		},

		// --- NAVIGATION METHODS ---

		/**
		 * Moves on a step. A step that declares an ajax_action is applied first, and
		 * the wizard only moves on once that has succeeded.
		 */
		nextStep() {
			if (this.isActionRunning) return;
			if (this.currentStepIndex >= this.steps.length - 1) return;

			const step = this.currentStep;
			if (!step || !step.ajax_action) {
				this.advanceStep();
				return;
			}

			return this.applyStep(step).then(applied => {
				if (applied && this.currentStep === step) this.advanceStep();
			});
		},

		advanceStep() {
			if (this.currentStepIndex < this.steps.length - 1) {
				this.currentStepIndex++;
				this.scrollToTop();
			}
		},

		/**
		 * The values a step sends to its ajax_action: every field of the step that holds one.
		 *
		 * @param {Object} step - Step configuration
		 * @returns {Object} Field values keyed by field id
		 */
		getStepInput(step) {
			const input = {};
			(step.fields || []).forEach(field => {
				if (!field || !field.id || VALUELESS_FIELD_TYPES.includes(field.type)) return;
				input[field.id] = this.wizardData[field.id];
			});
			return input;
		},

		/**
		 * Runs a step's ajax_action with the step's field values, through the same tool
		 * transport the action buttons use.
		 *
		 * @param {Object} step - Step configuration
		 * @returns {Promise<boolean>} True when the step was applied, or has nothing to apply
		 */
		async applyStep(step) {
			if (!step || !step.ajax_action) return true;

			const state = this.stepStates[step.id];
			if (!state || state.isSaving) return false;

			state.isSaving = true;
			state.message = '';

			try {
				const result = await asfToolRunBatched(step.ajax_action, this.getStepInput(step), null, { fw: this.frameworkGlobal });
				if (!result.success) {
					state.message = result.data?.message || this.strings.something_went_wrong || 'Something went wrong. Please try again.';
				}
				return !!result.success;
			} catch (e) {
				state.message = this.strings.something_went_wrong || 'Something went wrong. Please try again.';
				console.error('Step action failed:', e);
				return false;
			} finally {
				state.isSaving = false;
			}
		},

		prevStep() {
			if (this.isActionRunning) return;
			if (this.currentStepIndex > 0) {
				// An error belongs to the attempt that raised it, not to the step.
				const state = this.currentStep && this.stepStates[this.currentStep.id];
				if (state) state.message = '';
				this.currentStepIndex--;
				this.scrollToTop();
			}
		},

		goToStep(index) {
			if (index >= 0 && index < this.steps.length) {
				this.currentStepIndex = index;
				this.scrollToTop();
			}
		},

		scrollToTop() {
			// Smooth scroll to top of wizard content
			const wizardContent = document.querySelector('.wizard-content');
			if (wizardContent) {
				wizardContent.scrollTop = 0;
			}
		},

		// --- THEME ---

		/**
		 * Toggles the theme between light and dark
		 */
		toggleTheme() {
			this.theme = this.theme === 'light' ? 'dark' : 'light';
		},

		// --- WIZARD ACTIONS ---

		/**
		 * Continue with free version
		 */
		continueFree() {
			this.isPaidUser = false;
			this.nextStep();
		},

		/**
		 * Connect the site with AyeCode Connect. An already connected site counts as
		 * paid and moves on after a moment.
		 */
		async connectSite() {
			await connectSvc.connectSite(this, (data) => {
				this.isPaidUser = true;
				this.wizardData.is_connected = true;
				this.wizardData.is_member_active = true;
				this.wizardData.user_membership_status = 'paid';
				this.showNotification(data.message || this.strings.already_connected || 'Site is already connected!', 'success');
				setTimeout(() => this.nextStep(), 1500);
			});
		},

		/**
		 * Refresh membership status for connected sites without active membership
		 */
		async refreshMembershipStatus() {
			await connectSvc.refreshMembershipStatus(this, (isActive, data) => {
				this.isPaidUser = this.isConnected && isActive;
				this.wizardData.user_membership_status = this.isPaidUser ? 'paid' : 'free';
				this.wizardData.is_member_active = isActive;
				this.showNotification(data.message || this.strings.membership_refreshed || 'Status refreshed!', 'success');

				// If now active, auto-advance
				if (isActive) {
					setTimeout(() => this.nextStep(), 1500);
				}
			});
		},

		/**
		 * Complete the wizard and optionally save data
		 */
		async completeWizard() {
			if (this.isActionRunning) return;

			// The last step is applied like any other before the wizard finishes.
			const step = this.currentStep;
			if (step && step.ajax_action && !(await this.applyStep(step))) return;

			const completeStepIndex = this.steps.findIndex(s => s.template === 'complete' || s.id === 'complete');
			if (completeStepIndex !== -1) {
				this.goToStep(completeStepIndex);
			} else {
				// If no complete step, go to last step
				this.currentStepIndex = this.steps.length - 1;
			}
		},

		/**
		 * Navigate to dashboard (or configured URL)
		 */
		goToDashboard() {
			const dashboardUrl = this.wizardConfig.dashboard_url || window.location.origin + '/wp-admin/';
			window.location.href = dashboardUrl;
		},

		// --- ACTIONS ---

		/**
		 * Runs an action_button field through the shared actions service.
		 */
		async executeAction(fieldId) {
			await actionsSvc.executeAction(this, fieldId);
		},

		/**
		 * Confirmation wrapper used by action_button fields with 'confirm' => true.
		 */
		async handleActionClick(fieldId, needsConfirm, confirmMsg) {
			if (needsConfirm) {
				const confirmed = await aui_confirm(confirmMsg || this.strings.are_you_sure || 'Are you sure?', this.strings.confirm || 'Confirm', this.strings.cancel || 'Cancel', true, true);
				if (!confirmed) return;
			}
			await this.executeAction(fieldId);
		},

		// --- FIELD RENDERING ---

		/**
		 * Renders a field using the framework's renderer and converts its Alpine
		 * bindings from 'settings.' to 'wizardData.'. Visible text is not changed.
		 *
		 * @param {Object} field - Field configuration
		 * @returns {string} HTML string with correct Alpine bindings
		 */
		renderField(field) {
			if (!field || !field.type) {
				return '<div class="alert alert-warning">Invalid field configuration</div>';
			}

			// Use the framework's field renderer
			if (typeof window.asfFieldRenderer !== 'undefined' && typeof window.asfFieldRenderer.renderField === 'function') {
				try {
					// Most renderers ignore the model prefix and bind to 'settings.', so the
					// bindings (and only the bindings) are pointed at wizardData afterwards.
					return bindToWizardData(window.asfFieldRenderer.renderField(field, 'wizardData'));
				} catch (error) {
					console.error('Error rendering field:', field.type, error);
					return `<div class="alert alert-danger">Error rendering field: ${field.type}</div>`;
				}
			}

			// Fallback if renderer not available
			return `<div class="alert alert-info">Renderer not available for field type: ${field.type}</div>`;
		},

		/**
		 * Determines if a field should be shown based on conditions
		 *
		 * @param {Object} field - Field configuration with optional show_if conditions
		 * @returns {boolean} True if field should be shown
		 */
		shouldShowField(field) {
			if (!field.show_if) {
				return true;
			}

			// Reuse the framework's conditional logic if available
			if (typeof window.asfFieldRenderer !== 'undefined' && typeof window.asfFieldRenderer.evaluateConditions === 'function') {
				const result = window.asfFieldRenderer.evaluateConditions(field.show_if, this.wizardData);


				return result;
			}

			// Simple fallback implementation
			const conditions = Array.isArray(field.show_if) ? field.show_if : [field.show_if];

			const result = conditions.every(condition => {
				const targetValue = this.wizardData[condition.field];
				const compareValue = condition.value;

				switch (condition.comparison || '===') {
					case '===':
						return targetValue === compareValue;
					case '!==':
						return targetValue !== compareValue;
					case '>':
						return targetValue > compareValue;
					case '<':
						return targetValue < compareValue;
					case '>=':
						return targetValue >= compareValue;
					case '<=':
						return targetValue <= compareValue;
					case 'includes':
						return Array.isArray(targetValue) && targetValue.includes(compareValue);
					case '!includes':
						return Array.isArray(targetValue) && !targetValue.includes(compareValue);
					default:
						return true;
				}
			});


			return result;
		},

		// --- UTILITIES ---

		/**
		 * Show a notification to the user
		 *
		 * @param {string} message - The message to display
		 * @param {string} type - Notification type: 'success', 'error', 'info', 'warning'
		 */
		showNotification(message, type = 'info') {
			// Try to use framework's notification system
			if (typeof window.aui_toast === 'function') {
				window.aui_toast('wizard-notification', type, message);
			} else if (typeof window.aui_alert === 'function') {
				window.aui_alert(message, type === 'error' ? 'danger' : type, 5);
			} else {
				// Fallback to native alert
				alert(message);
			}
		}
	};
}

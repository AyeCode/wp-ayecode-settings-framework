// assets/js/src/components/setupBuilderComponent.js

import { asfToolRequest, asfToolRunBatched } from '@/services/toolRequest';

/**
 * Setup Builder Alpine.js Component
 *
 * One screen: a question, one input, a few ideas that fill it in, an optional design
 * choice, and one button. Pressing the button asks the product's generate tool for a
 * blueprint, applies it straight away, and leaves for the result. There is no review
 * step: the result itself is the review, and what was built can be taken back out.
 *
 * @param {Object} frameworkConfig The localized wizard object from PHP.
 * @returns {Object} Alpine.js component data and methods.
 */
export default function setupBuilderComponent(frameworkConfig) {
	const fw = frameworkConfig || {};
	const builder = (fw.wizard_config && fw.wizard_config.builder) || {};

	return {
		// --- STATE ---
		cfg: {
			heading: '', placeholder: '', hint: '', button: '', max_length: 500, ideas: [], place: '', privacy_note: '',
			design: {}, tools: {}, done_url: '', exit_url: '', can_undo: false,
			...builder,
		},
		strings: fw.strings || {},
		view: 'ask',
		description: '',
		place: '',
		locating: false,
		useDesign: !!(builder.design && builder.design.checked),
		error: '',
		notice: '',
		busy: false,
		building: '',
		progress: 0,
		doing: [],
		finished: false,
		// The shared header renders a stepper and a theme toggle from these. This
		// screen has no steps, so the stepper stays empty.
		steps: [],
		currentStepIndex: 0,
		theme: 'light',

		// --- LIFECYCLE ---
		init() {
			const saved = localStorage.getItem('asf_theme');
			const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
			this.theme = saved ? saved : (prefersDark ? 'dark' : 'light');
			this.$watch('theme', (value) => localStorage.setItem('asf_theme', value));

			// Nothing leaves the browser for this: the timezone names a city, and when it
			// does not, the product's own fallback is used.
			this.place = this.timezoneCity() || this.cfg.place || '';
		},

		toggleTheme() {
			this.theme = this.theme === 'light' ? 'dark' : 'light';
		},

		// --- COMPUTED ---
		/** "in Dublin", from the product's own pattern so the word order can be translated. */
		get inPlace() {
			return (this.strings.in_place || 'in %s').replace('%s', this.place);
		},

		/** The example in the empty box, with the place when one is known. */
		get placeholder() {
			return this.place ? this.cfg.placeholder + ' ' + this.inPlace : this.cfg.placeholder;
		},

		// --- THE PLACE ---
		/** The city in the browser's timezone, such as "Dublin" from "Europe/Dublin". */
		timezoneCity() {
			let zone = '';

			try {
				zone = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
			} catch (e) {
				return '';
			}

			// "UTC" and the "Etc/" zones name no city.
			if (!zone.includes('/') || zone.startsWith('Etc/')) return '';

			return zone.slice(zone.lastIndexOf('/') + 1).replace(/_/g, ' ');
		},

		/** Whether "Near me" can be offered: the browser can be asked, and the product can name the place. */
		get canLocate() {
			return !!this.cfg.tools.locate && !!navigator.geolocation && window.isSecureContext;
		},

		/**
		 * Asks the browser where the person is, then the product what that place is
		 * called. Only on a click, only roughly: low accuracy, and rounded to about a
		 * kilometre before it is sent anywhere. A refusal changes nothing.
		 */
		locateMe() {
			if (this.locating || !this.canLocate) return;

			this.locating = true;

			navigator.geolocation.getCurrentPosition(async (position) => {
				try {
					const answer = await asfToolRequest({
						tool_action: this.cfg.tools.locate,
						input_data: {
							latitude: Math.round(position.coords.latitude * 100) / 100,
							longitude: Math.round(position.coords.longitude * 100) / 100,
						},
						fw,
					});

					if (answer.success && answer.data && answer.data.place) {
						this.place = String(answer.data.place);
					}
				} catch (e) {
					// The guess already on screen stands.
				}

				this.locating = false;
			}, () => {
				this.locating = false;
			}, { enableHighAccuracy: false, timeout: 10000, maximumAge: 3600000 });
		},

		/** Fills the box from an idea, ready to edit or build. */
		useIdea(idea) {
			this.description = this.place ? idea + ' ' + this.inPlace : idea;
			this.$nextTick(() => {
				const box = this.$refs.description;
				if (box) {
					box.focus();
					box.setSelectionRange(box.value.length, box.value.length);
				}
			});
		},

		// --- BUILD ---
		/** Adds a line to the list of what is being done, once. */
		step(label) {
			if (label && this.doing[this.doing.length - 1] !== label) this.doing.push(label);
		},

		async build() {
			const text = this.description.trim();

			if (this.busy) return;

			if (text.length < 3) {
				this.error = this.strings.describe_first || '';
				return;
			}

			this.busy = true;
			this.error = '';
			this.notice = '';
			this.building = text;
			this.progress = 4;
			this.doing = [];
			this.finished = false;
			this.view = 'building';
			this.step(this.strings.planning || '');

			let plan;

			try {
				plan = await asfToolRequest({
					tool_action: this.cfg.tools.generate,
					input_data: { prompt: text, context: { location: this.place } },
					fw,
				});
			} catch (e) {
				plan = { success: false, data: {} };
			}

			if (!plan.success || !plan.data || !plan.data.blueprint) {
				this.busy = false;
				this.error = (plan.data && plan.data.message) || this.strings.request_failed || '';
				this.view = 'ask';
				return;
			}

			this.notice = plan.data.notice || '';
			this.progress = 12;

			// The design choice is part of the blueprint. Leaving it out is an edit like
			// any other: the paths the product names are excluded.
			const design = this.cfg.design || {};
			const exclude = design.show && !this.useDesign ? (design.paths || []) : [];

			let answer;

			try {
				answer = await asfToolRunBatched(this.cfg.tools.apply, { blueprint: plan.data.blueprint, options: { exclude } }, (result) => {
					const data = result.data || {};

					this.step(data.message || '');
					this.progress = Math.max(this.progress, 12 + Math.round((Number(data.progress) || 0) * 0.88));
				}, { fw });
			} catch (e) {
				answer = { success: false, data: {} };
			}

			this.busy = false;

			if (!answer.success) {
				this.error = (answer.data && answer.data.message) || this.strings.request_failed || '';
				return;
			}

			this.finished = true;
			this.progress = 100;

			// The result is the thing itself, not another admin page.
			window.location.href = (answer.data && answer.data.done_url) || this.cfg.done_url || this.cfg.exit_url;
		},

		// --- START OVER ---
		async startOver() {
			if (this.busy) return;

			this.busy = true;
			this.error = '';

			let answer;

			try {
				answer = await asfToolRunBatched(this.cfg.tools.undo, {}, null, { fw });
			} catch (e) {
				answer = { success: false, data: {} };
			}

			this.busy = false;

			if (!answer.success) {
				this.error = (answer.data && answer.data.message) || this.strings.request_failed || '';
				return;
			}

			this.cfg.can_undo = false;
		},
	};
}

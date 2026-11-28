// assets/js/src/components/setupBuilderComponent.js

import { asfToolRequest, asfToolRunBatched } from '@/services/toolRequest';
import * as connectSvc from '@/services/connect';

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
			design: {}, tools: {}, done_url: '', exit_url: '', can_undo: false, connect: {}, planning: {},
			...builder,
		},
		strings: fw.strings || {},
		// What the connect service posts with: the page's tool endpoint and nonce.
		config: fw,
		isConnected: !!(builder.connect && builder.connect.connected),
		isMemberActive: false,
		isConnecting: false,
		// True once a plan was refused for want of a connected site.
		needsConnect: false,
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
		// The name of the thing in hand, under the current step: "Blue Door Cafe (3 of 8)".
		detail: '',
		// 'planning', then 'building'.
		stage: 'planning',
		// True once the generate tool has said how far the plan has got.
		planReported: false,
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

		// --- CONNECT ---
		/** Whether the product offers AyeCode Connect here and the site is not connected yet. */
		get canConnect() {
			return !!(this.cfg.connect && this.cfg.connect.show) && !this.isConnected;
		},

		/** Activates AyeCode Connect if needed and sends the person to authorise the site. */
		async connectSite() {
			if (this.isConnecting) return;

			await connectSvc.connectSite(this, () => {
				this.needsConnect = false;
				this.error = '';
			});
		},

		/** The connect service reports its failures through this. */
		showNotification(message, type = 'info') {
			if (type === 'error') {
				this.error = message;
			} else {
				connectSvc.notify(message, type);
			}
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
		/** The share of the bar the planning stage takes, in percent. */
		get planShare() {
			return Math.min(90, Math.max(10, Number(this.cfg.planning.share) || 65));
		},

		/** Adds a line to the list of what is being done, once. */
		step(label) {
			if (label && this.doing[this.doing.length - 1] !== label) this.doing.push(label);
		},

		/** Rewords the line in hand, for work that is one step however its wording changes. */
		restep(label) {
			if (!label) return;

			if (this.doing.length) {
				this.doing[this.doing.length - 1] = label;
			} else {
				this.doing.push(label);
			}
		},

		/**
		 * Keeps the bar and the line moving while the plan is written.
		 *
		 * The plan comes back whole, with nothing said in between, so this goes by
		 * the clock: the bar eases towards the end of its stage, quickly at first and
		 * ever slower, and never arrives before the plan does. The lines are what a
		 * plan involves, in order, spread over the time one usually takes.
		 *
		 * @returns {Function} Call it to stop.
		 */
		startPlanningClock() {
			const seconds = Math.max(5, Number(this.cfg.planning.seconds) || 30);
			const lines = (this.cfg.planning.lines || []).filter(Boolean);
			const started = Date.now();

			const timer = setInterval(() => {
				// A plan that reports its own progress is believed over the clock.
				if (this.planReported) return;

				const elapsed = (Date.now() - started) / 1000;

				this.progress = Math.max(this.progress, Math.round(this.planShare * 0.97 * (1 - Math.exp(-elapsed / (seconds / 2)))));

				if (lines.length) {
					this.restep(lines[Math.min(lines.length - 1, Math.floor(elapsed / (seconds / lines.length)))]);
				}
			}, 400);

			return () => clearInterval(timer);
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
			this.needsConnect = false;
			this.notice = '';
			this.building = text;
			this.progress = 2;
			this.doing = [];
			this.detail = '';
			this.stage = 'planning';
			this.planReported = false;
			this.finished = false;
			this.view = 'building';
			this.step(this.strings.planning || '');

			const stopClock = this.startPlanningClock();
			const plan = await this.requestPlan(text);

			stopClock();

			if (!plan.success || !plan.data || !plan.data.blueprint) {
				this.busy = false;
				this.error = (plan.data && plan.data.message) || this.strings.request_failed || '';
				// The product names the failures a connected site would not have had.
				this.needsConnect = this.canConnect && (this.cfg.connect.codes || []).includes(plan.data && plan.data.code);
				this.view = 'ask';
				return;
			}

			this.stage = 'building';

			// The plan in one line, in place of whatever the planning stage last said.
			this.restep(plan.data.summary ? (this.strings.planned || '%s').replace('%s', plan.data.summary) : (this.strings.planning || ''));

			// One setup, one site: what an earlier run built goes first, so the two
			// never mix. Only once there is a plan to put in its place.
			if (this.cfg.can_undo) {
				this.step(this.strings.replacing || '');

				const removed = await this.undoAll();

				if (!removed.success) {
					this.busy = false;
					this.error = (removed.data && removed.data.message) || this.strings.request_failed || '';
					return;
				}

				this.cfg.can_undo = false;
			}

			this.notice = plan.data.notice || '';
			this.progress = this.planShare;

			// The design choice is part of the blueprint. Leaving it out is an edit like
			// any other: the paths the product names are excluded.
			const design = this.cfg.design || {};
			const exclude = design.show && !this.useDesign ? (design.paths || []) : [];

			let answer;

			try {
				answer = await asfToolRunBatched(this.cfg.tools.apply, { blueprint: plan.data.blueprint, options: { exclude } }, (result) => {
					const data = result.data || {};

					this.step(data.message || '');
					this.detail = data.detail || '';
					// Never full before the last step has answered.
					this.progress = Math.max(this.progress, Math.min(99, this.planShare + Math.round((Number(data.progress) || 0) * (100 - this.planShare) / 100)));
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
			this.detail = '';
			this.progress = 100;

			// The result is the thing itself, not another admin page.
			window.location.href = (answer.data && answer.data.done_url) || this.cfg.done_url || this.cfg.exit_url;
		},

		/**
		 * Asks the generate tool for a plan and returns its answer.
		 *
		 * A tool may answer `pending` with a `request_id` when the plan is written
		 * elsewhere and takes a while. It is then asked again with that id, no sooner
		 * than it says, until it has a plan or an error. After five minutes it is told
		 * the wait is over, so it can answer with whatever it falls back to.
		 */
		async requestPlan(text) {
			const input = { prompt: text, context: { location: this.place } };
			const deadline = Date.now() + 300000;
			let args = input;

			// eslint-disable-next-line no-constant-condition
			while (true) {
				let plan;

				try {
					plan = await asfToolRequest({ tool_action: this.cfg.tools.generate, input_data: args, fw });
				} catch (e) {
					return { success: false, data: {} };
				}

				const data = plan.data || {};

				if (!plan.success || !data.pending || !data.request_id || args.timed_out) return plan;

				// A tool that knows how far the plan has got says so, and is believed
				// over the clock from then on.
				if (data.plan_progress !== undefined || data.plan_stage) {
					this.planReported = true;
					this.progress = Math.max(this.progress, Math.round(this.planShare * Math.min(100, Number(data.plan_progress) || 0) / 100));
					this.restep(data.plan_stage || '');
				}

				if (Date.now() > deadline) {
					args = { ...input, timed_out: true };
					continue;
				}

				await new Promise((resolve) => setTimeout(resolve, Math.max(2, Number(data.poll_after) || 2) * 1000));

				args = { ...input, request_id: data.request_id };
			}
		},

		// --- START OVER ---
		/** Removes what every earlier run created, newest first. */
		async undoAll() {
			try {
				return await asfToolRunBatched(this.cfg.tools.undo, { all: true }, null, { fw });
			} catch (e) {
				return { success: false, data: {} };
			}
		},

		async startOver() {
			if (this.busy) return;

			this.busy = true;
			this.error = '';

			const answer = await this.undoAll();

			this.busy = false;

			if (!answer.success) {
				this.error = (answer.data && answer.data.message) || this.strings.request_failed || '';
				return;
			}

			this.cfg.can_undo = false;
		},
	};
}

// assets/js/src/components/setupBuilderComponent.js

import { asfToolRequest, asfToolRunBatched } from '@/services/toolRequest';
import * as connectSvc from '@/services/connect';
import * as themeSvc from '@/services/theme';

/** Designs on screen before "See all". */
const DESIGNS_SHOWN = 4;

/** Words in a description that say nothing about which design fits. */
const DESIGN_STOP_WORDS = ['and', 'the', 'for', 'with', 'our', 'your', 'all', 'best', 'find', 'local', 'list', 'listing', 'site', 'website', 'directory', 'guide', 'place'];

/**
 * A word as designs are matched on it: lowercase, singular. "Cafes" and "cafe",
 * "properties" and "property" are the same word here.
 *
 * @param {string} word A lowercase word.
 * @returns {string}
 */
function designStem(word) {
	if (word.length > 4 && word.endsWith('ies')) return word.slice(0, -3) + 'y';
	if (word.length > 3 && word.endsWith('s') && !word.endsWith('ss')) return word.slice(0, -1);

	return word;
}

/**
 * How much a design's word counts, by where it first appears in the design's
 * keywords, most important first. The first word counts 2, and the weight eases
 * towards 1 down the list, so two matched words always beat one and a tie goes
 * to the design that leads with the word.
 *
 * @param {number} place The word's place, from 0.
 * @returns {number}
 */
function designWeight(place) {
	return 1 + 1 / (1 + place / 5);
}

/**
 * Each word of a design's keywords and title with its weight. A word counts
 * where it first appears.
 *
 * @param {Object} item A design.
 * @returns {Map<string, number>}
 */
function designWeights(item) {
	const weights = new Map();

	designWords(item.keywords + ' ' + item.title).forEach((word) => {
		if (!weights.has(word)) weights.set(word, designWeight(weights.size));
	});

	return weights;
}

/**
 * The words of a text, stemmed, without the short ones.
 *
 * @param {string} text Any text.
 * @returns {string[]}
 */
function designWords(text) {
	return String(text || '').toLowerCase().split(/[^a-z0-9]+/).filter((word) => word.length > 2).map(designStem);
}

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

	// The answer to an offer on screen. Kept out of the component's state: Alpine
	// wraps what it holds, and a wrapped promise cannot be awaited.
	let offerAnswer = null;
	let answerOffer = null;
	let offersShown = [];

	// A description typed before leaving to connect the site, so it is there on return.
	const draftKey = 'asf_builder_draft_' + (fw.page_slug || '');

	// Each design's words and their weights, for matching what is typed. Kept out of
	// the component's state: Alpine wraps what it holds, and a wrapped Map cannot be asked.
	const designs = (builder.designs && Array.isArray(builder.designs.items)) ? builder.designs.items : [];
	const designWeightsById = new Map(designs.map((item) => [item.id, designWeights(item)]));

	return {
		// --- STATE ---
		cfg: {
			heading: '', placeholder: '', hint: '', button: '', max_length: 500, ideas: [], place: '', privacy_note: '',
			design: {}, designs: { items: [] }, tools: {}, done_url: '', exit_url: '', can_undo: false, connect: {}, planning: {},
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
		// What the generate tool offers before building: { items, connect, message }.
		offer: null,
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
		// The ready made design in the confirm panel, or null.
		picked: null,
		showAllDesigns: false,
		// True while a ready made design is built: there is no plan to wait for.
		fromDesign: false,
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
			themeSvc.initTheme(this);

			// Nothing leaves the browser for this: the timezone names a city, and when it
			// does not, the product's own fallback is used.
			this.place = this.timezoneCity() || this.cfg.place || '';

			try {
				this.description = window.sessionStorage.getItem(draftKey) || '';
				window.sessionStorage.removeItem(draftKey);
			} catch (e) {
				// No storage: the box starts empty, as it always did.
			}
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

			this.keepDraft(this.description);

			await connectSvc.connectSite(this, () => {
				this.needsConnect = false;
				this.error = '';
			});
		},

		/** Connecting may leave the page to authorise the site, so the description is kept for the return. */
		keepDraft(text) {
			if (!text) return;

			try {
				window.sessionStorage.setItem(draftKey, text);
			} catch (e) {
				// Without storage the description is typed again on return.
			}
		},

		/** The connect service reports its failures through this. */
		showNotification(message, type = 'info') {
			if (type === 'error') {
				this.error = message;
			} else {
				connectSvc.notify(message, type);
			}
		},

		// --- THE OFFER ---
		get offerItems() {
			return (this.offer && this.offer.items) || [];
		},

		get offerConnect() {
			return !!(this.offer && this.offer.connect);
		},

		get offerMessage() {
			return (this.offer && this.offer.message) || '';
		},

		/**
		 * Shows an offer the generate tool sent with a plan, or with the news that one
		 * is on its way. Each offer is shown once, however many answers repeat it.
		 */
		noteOffer(offer) {
			if (!offer || !Array.isArray(offer.items) || !offer.items.length) return;

			const signature = JSON.stringify(offer);

			if (offersShown.includes(signature)) return;

			offersShown.push(signature);
			this.offer = offer;
			this.error = '';
			this.view = 'offer';
			offerAnswer = new Promise((resolve) => {
				answerOffer = resolve;
			});
		},

		/** What the person chose, once they have: 'connect', 'without', or '' when nothing was offered. */
		offerSettled() {
			const answer = offerAnswer || Promise.resolve('');

			offerAnswer = null;

			return answer;
		},

		/** Forgets an offer nobody will answer, such as when the plan behind it failed. */
		dropOffer() {
			offerAnswer = null;
			answerOffer = null;
			this.offer = null;
		},

		async chooseOffer(choice) {
			if (!answerOffer || this.isConnecting) return;

			if (choice !== 'connect') {
				this.view = 'building';
				answerOffer('without');
				return;
			}

			this.keepDraft(this.building);

			await connectSvc.connectSite(this, () => {
				this.needsConnect = false;
				this.error = '';
				this.view = 'building';
				answerOffer('connect');
			});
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

		// --- READY MADE DESIGNS ---
		get hasDesigns() {
			return designs.length > 0;
		},

		/** What the description asks for, without the place: "Dog-friendly cafes in Galway" gives dog, friendly, cafe. */
		get askedWords() {
			const text = (this.description || '').replace(/\b(?:in|near|around)\s+[^.;:!?]*$/i, '');

			return designWords(text).filter((word) => !DESIGN_STOP_WORDS.includes(word));
		},

		/** Every design, the best fit for the description first, otherwise in the product's order. */
		get rankedDesigns() {
			const asked = this.askedWords;

			return designs
				.map((item, index) => {
					const weights = designWeightsById.get(item.id) || new Map();
					// Each word typed counts once, however often it was typed.
					const score = [...new Set(asked)].reduce((sum, word) => sum + (weights.get(word) || 0), 0);

					return { ...item, index, score, matched: score > 0 };
				})
				.sort((a, b) => (b.score - a.score) || (a.index - b.index));
		},

		get visibleDesigns() {
			const ranked = this.rankedDesigns;

			return this.showAllDesigns ? ranked : ranked.slice(0, DESIGNS_SHOWN);
		},

		get hasMoreDesigns() {
			return designs.length > DESIGNS_SHOWN;
		},

		/** Something was typed and no design fits it: the description path is the one to take. */
		get noDesignMatch() {
			return this.askedWords.length > 0 && !this.rankedDesigns.some((item) => item.matched);
		},

		get seeAllLabel() {
			return (this.strings.see_all_designs || '%d').replace('%d', designs.length);
		},

		pickDesign(item) {
			if (this.busy) return;

			// "Restaurants in Galway" names the place, so the design goes there too.
			const named = (this.description || '').match(/\b(?:in|near|around)\s+([^.;:!?]{2,60})$/i);

			if (named) this.place = named[1].trim();

			this.error = '';
			this.picked = item;
			this.$nextTick(() => {
				if (this.$refs.designBuild) this.$refs.designBuild.focus();
			});
		},

		closeDesign() {
			this.picked = null;
		},

		/** Builds the design in the confirm panel. Its plan is the design's own, so it is ready at once. */
		buildDesign() {
			const item = this.picked;

			if (!item || this.busy) return;

			this.picked = null;

			const arg = (this.cfg.designs && this.cfg.designs.arg) || 'design';

			return this.run({ [arg]: item.id, context: { location: this.place } }, this.place ? item.title + ' ' + this.inPlace : item.title, true);
		},

		// --- BUILD ---
		/** The share of the bar the planning stage takes, in percent. A design has nothing to plan. */
		get planShare() {
			if (this.fromDesign) return 10;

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

		/** Builds from the description. */
		build() {
			const text = this.description.trim();

			if (this.busy) return;

			if (text.length < 3) {
				this.error = this.strings.describe_first || '';
				return;
			}

			return this.run({ prompt: text, context: { location: this.place } }, text, false);
		},

		/**
		 * Plans, applies and leaves for the result.
		 *
		 * @param {Object}  input      What the generate tool is asked with.
		 * @param {string}  label      What is being built, in a few words.
		 * @param {boolean} fromDesign Whether it is a ready made design.
		 */
		async run(input, label, fromDesign) {
			if (this.busy) return;

			this.busy = true;
			this.fromDesign = fromDesign;
			this.error = '';
			this.needsConnect = false;
			this.notice = '';
			this.building = label;
			this.progress = 2;
			this.doing = [];
			this.detail = '';
			this.stage = 'planning';
			this.planReported = false;
			this.finished = false;
			this.view = 'building';
			this.step((fromDesign ? this.strings.getting_design : this.strings.planning) || '');
			this.dropOffer();
			offersShown = [];

			// A design's plan is fetched, not written, so there is no wait to fill.
			const stopClock = fromDesign ? () => {} : this.startPlanningClock();
			const failed = (answer) => !answer.success || !answer.data || !answer.data.blueprint;
			let plan = await this.requestPlan(input);

			// An offer is answered while the plan is written, or after it when the
			// person takes longer. A site connected to take it up is planned for
			// again, now as itself, so the plan holds what its membership includes.
			if (!failed(plan) && (await this.offerSettled()) === 'connect') {
				plan = await this.requestPlan(input);

				if (!failed(plan)) await this.offerSettled();
			}

			stopClock();

			if (failed(plan)) {
				this.dropOffer();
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
			// any other: the paths the product names are excluded. A ready made design is
			// the look itself, so the choice does not apply to it.
			const design = this.cfg.design || {};
			const exclude = !fromDesign && design.show && !this.useDesign ? (design.paths || []) : [];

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
		 *
		 * @param {Object} input The generate tool's arguments.
		 */
		async requestPlan(input) {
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

				if (plan.success) this.noteOffer(data.offer);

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

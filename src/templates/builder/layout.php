<?php
/**
 * Setup Builder Layout
 *
 * One screen: a question, one input, a few ideas, an optional design choice and one
 * button. Pressing it builds, on the same page, and then leaves for the result.
 *
 * In this template $this is the Setup_Builder instance.
 *
 * @package AyeCode\SettingsFramework
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="bsui">
	<div class="d-flex flex-column vh-100 bg-dotted overflow-hidden"
	     x-data="setupBuilderComponent(window.ayecodeWizardFramework)"
	     :data-bs-theme="theme"
	     x-cloak>

		<?php
		// The wizard's header, without its own ground and shadow: here it sits on the dots.
		$header_class = '';
		include __DIR__ . '/../wizard/partials/header.php';
		?>

		<main class="flex-fill overflow-auto d-flex p-3 pb-5">
			<div class="m-auto w-100" style="max-width: 44rem;">

				<!-- Ask -->
				<div x-show="view === 'ask'">
					<h1 class="display-5 text-center fw-bold mb-4" x-text="cfg.heading"></h1>

					<div class="alert alert-warning" role="alert" x-show="error" x-text="error"></div>

					<form class="bg-body border border-5 border-warning-subtle rounded-4 shadow p-3 ps-4" @submit.prevent="build()">
						<div class="d-flex align-items-start gap-2">
							<i class="fa-solid fa-wand-magic-sparkles text-warning fs-4 mt-1" aria-hidden="true"></i>
							<label for="asf-builder-description" class="visually-hidden" x-text="cfg.heading"></label>
							<textarea id="asf-builder-description" class="form-control border-0 shadow-none bg-transparent p-0 fs-4" rows="2" style="resize: none;"
							          x-model="description" x-ref="description" :maxlength="cfg.max_length" :placeholder="placeholder"
							          @keydown.enter.prevent="build()"></textarea>
						</div>
						<div class="d-flex align-items-center justify-content-between gap-3 mt-3">
							<span class="small text-body-secondary" x-text="cfg.hint"></span>
							<button type="submit" class="btn btn-warning text-white fw-semibold text-nowrap px-4 py-2 animate-slide-end" :disabled="busy">
								<span x-text="cfg.button || strings.build"></span>
								<i class="fa-solid fa-arrow-right ms-2 animate-target" aria-hidden="true"></i>
							</button>
						</div>
					</form>

					<div class="d-flex flex-wrap justify-content-center gap-2 mt-4" x-show="cfg.ideas.length">
						<template x-for="idea in cfg.ideas" :key="idea">
							<button type="button" class="btn btn-light-subtle rounded-pill px-3" @click="useIdea(idea)">
								<span class="fw-medium" x-text="idea"></span><span class="ms-1 text-body-secondary" x-show="place" x-text="inPlace"></span>
							</button>
						</template>
						<button type="button" class="btn btn-light-subtle rounded-pill px-3 animate-scale" x-show="canLocate" :disabled="locating"
						        :title="cfg.locate_note" @click="locateMe()">
							<i class="fa-solid fa-location-arrow text-warning me-1 animate-target" aria-hidden="true"></i>
							<span x-text="locating ? strings.locating : strings.near_me"></span>
						</button>
					</div>

					<template x-if="cfg.design && cfg.design.show">
						<label class="d-flex align-items-center gap-3 rounded-3 bg-body border p-3 mt-4 mb-0" for="asf-builder-design">
							<input class="form-check-input fs-5 m-0 flex-shrink-0" type="checkbox" id="asf-builder-design" x-model="useDesign">
							<span class="flex-fill">
								<span class="d-block fw-semibold text-body" x-text="cfg.design.label"></span>
								<span class="d-block small text-body-secondary" x-text="useDesign ? cfg.design.text : (cfg.design.off_text || cfg.design.text)"></span>
							</span>
						</label>
					</template>

					<p class="text-center small text-body-secondary mt-3 mb-0">
						<span x-show="cfg.privacy_note" x-html="cfg.privacy_note"></span>
						<a class="text-body-secondary ms-1" :href="cfg.exit_url" x-text="strings.skip_setup"></a>
					</p>

					<p class="text-center mt-2 mb-0" x-show="cfg.can_undo">
						<button type="button" class="btn btn-link btn-sm text-body-secondary p-0" :disabled="busy" @click="startOver()"
						        x-text="busy ? strings.undoing : strings.undo_setup"></button>
					</p>
				</div>

				<!-- Building -->
				<div x-show="view === 'building'" aria-live="polite" class="bg-body rounded-4 shadow p-4 p-md-5">
					<p class="text-center fs-5 text-body-secondary mb-3">
						<span x-text="strings.building"></span>
						<strong class="text-body" x-text="building"></strong>
					</p>
					<div class="progress mb-4" role="progressbar" :aria-valuenow="progress" aria-valuemin="0" aria-valuemax="100">
						<div class="progress-bar bg-warning" :style="'width:' + progress + '%'"></div>
					</div>
					<ul class="list-unstyled d-flex flex-column gap-2 mx-auto mb-0" style="width: fit-content;">
						<template x-for="(step, index) in doing" :key="index">
							<li class="d-flex align-items-center gap-2" :class="index === doing.length - 1 && !finished ? 'fw-semibold' : ''">
								<i class="fa-solid fa-circle-check text-success" x-show="index < doing.length - 1 || finished"></i>
								<span class="spinner-border spinner-border-sm text-warning" x-show="index === doing.length - 1 && !finished"></span>
								<span x-text="step"></span>
							</li>
						</template>
					</ul>
					<p class="text-center small text-body-secondary mt-4 mb-0" x-show="notice" x-text="notice"></p>
					<!-- The flex row sits inside the alert: d-flex on the alert itself would beat x-show and leave an empty box on screen -->
					<div class="alert alert-danger mt-4" role="alert" x-show="error">
						<div class="d-flex align-items-center justify-content-between gap-3">
							<span x-text="error"></span>
							<button type="button" class="btn btn-sm btn-outline-danger text-nowrap" @click="view = 'ask'; error = ''" x-text="strings.back"></button>
						</div>
					</div>
				</div>

			</div>
		</main>
	</div>
</div>

<?php include __DIR__ . '/../wizard/partials/takeover-style.php'; ?>

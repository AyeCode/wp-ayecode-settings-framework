<?php
/**
 * Wizard Content Area Template - Bootstrap 5.3+ Only
 *
 * Renders the centered white content box using only Bootstrap classes.
 * Supports both template-based steps and field-based steps.
 *
 * @package AyeCode\SettingsFramework
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- White card container with shadow -->
<div class="card bg-light-subtle shadow-lg border-0 rounded-4 m-auto" style="max-width: 700px; width: 100%;" x-show="currentStep" x-cloak>
	<div class="card-body p-4 p-md-5">

		<!-- Loop through steps to render the active one -->
		<template x-for="(step, index) in steps" :key="step.id">
			<div x-show="index === currentStepIndex" :data-asf-step="step.id">

				<!-- Built-in Template Steps (membership, complete) -->
				<template x-if="step.template === 'membership'">
					<?php include __DIR__ . '/../steps/membership.php'; ?>
				</template>

				<template x-if="step.template === 'complete'">
					<?php include __DIR__ . '/../steps/complete.php'; ?>
				</template>

				<!-- Custom Field-Based Steps -->
				<template x-if="!step.template && step.fields">
					<div>
						<!-- Step Icon (if provided) -->
						<template x-if="step.icon">
                            <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center mx-auto mb-4"
                                 style="width: 60px; height: 60px; font-size: 1.8rem;">
                                <span x-html="step.icon"></span>
                            </div>
						</template>

						<!-- Step Title -->
						<h1 class="text-center fs-2 fw-bold mb-3" x-text="step.title"></h1>

						<!-- Step Description -->
						<template x-if="step.description">
							<p class="text-center text-muted mb-4" x-text="step.description"></p>
						</template>

						<!-- Render Fields -->
						<div class="mt-4">
							<template x-for="field in step.fields" :key="field.id">
								<div x-show="shouldShowField(field)" x-html="renderField(field)" class="mb-3"></div>
							</template>
						</div>

						<!-- Why Continue did not move on: the error from the step's ajax_action -->
						<div class="alert alert-danger mt-4 mb-0" role="alert"
						     x-show="stepStates[step.id]?.message" x-cloak
						     x-text="stepStates[step.id]?.message"></div>

						<!-- Navigation Buttons - locked while a batched action is still running -->
						<div class="d-flex gap-2 mt-4 justify-content-between">
							<button class="btn btn-light-subtle border"
							        @click="prevStep()"
							        x-show="currentStepIndex > 0"
							        :disabled="isActionRunning"
							        x-text="strings.back || 'Back'">
							</button>

							<button class="btn btn-primary ms-auto"
							        @click="nextStep()"
							        x-show="currentStepIndex < steps.length - 1"
							        :disabled="isActionRunning"
							        :title="isActionRunning ? (strings.task_running || '') : ''">
								<span x-show="isActionRunning" class="spinner-border spinner-border-sm me-2" x-cloak></span>
								<span x-text="stepStates[step.id]?.isSaving ? (strings.saving || strings.processing || 'Saving...') : (strings.continue || 'Continue')"></span>
							</button>

							<button class="btn btn-success ms-auto"
							        @click="completeWizard()"
							        x-show="currentStepIndex === steps.length - 1 && !step.template"
							        :disabled="isActionRunning"
							        :title="isActionRunning ? (strings.task_running || '') : ''">
								<span x-show="isActionRunning" class="spinner-border spinner-border-sm me-2" x-cloak></span>
								<span x-text="stepStates[step.id]?.isSaving ? (strings.saving || strings.processing || 'Saving...') : (strings.complete_setup || 'Complete Setup')"></span>
							</button>
						</div>

						<!-- Explains why navigation is locked -->
						<p class="text-center text-muted small mt-3 mb-0" x-show="isActionRunning && !isStepSaving" x-cloak
						   x-text="strings.task_running || 'Please wait for the current task to finish.'"></p>
					</div>
				</template>

				<!-- Custom HTML Content Steps (if provided) -->
				<template x-if="!step.template && !step.fields && step.content_html">
					<div x-html="step.content_html"></div>
				</template>

			</div>
		</template>

	</div>
</div>

<?php
/**
 * AyeCode Setup Wizard Example
 *
 * This example demonstrates how to create a multi-step wizard using the
 * AyeCode Settings Framework's Setup_Wizard class.
 *
 * @package AyeCode\SettingsFramework
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AyeCode_Wizard_Example extends \AyeCode\SettingsFramework\Setup_Wizard {

	protected $option_name   = 'ayecode_wizard_demo_settings';
	protected $page_slug     = 'ayecode-setup-wizard';
	protected $menu_icon     = 'dashicons-welcome-learn-more';
	protected $menu_position = 32;

	/**
	 * Header and admin menu labels, declared once. Called on 'admin_menu', so __() is safe.
	 */
	protected function get_labels() {
		return [
			'header_icon' => '<span class="fa-stack fa-1x"><i class="fas fa-circle fa-stack-2x text-primary-subtle"></i><i class="fas fa-wand-magic-sparkles fa-stack-1x text-primary"></i></span>',
			'plugin_name' => __( 'GeoDirectory', 'ayecode-connect' ),
			'page_title'  => __( 'Setup Wizard', 'ayecode-connect' ),
			'menu_title'  => __( 'Setup Wizard', 'ayecode-connect' ),
		];
	}

	public function __construct() {
		parent::__construct();

		add_action( 'asf_execute_tool_' . $this->page_slug, [ $this, 'run_demo_migration' ], 10, 2 );
	}

	/**
	 * Override to specify the domain for membership license checks.
	 * This determines which key to check in the 'exup_keys' option.
	 *
	 * @return string The domain to check for active membership.
	 */
	protected function get_membership_domain() {
		return 'wpgeodirectory.com';
	}

	/**
	 * TESTING ONLY: Force membership status for testing conditional fields.
	 * Uncomment the methods below to test different membership states.
	 */

	// Force connected state for testing
	protected function is_connected() {
		error_log( 'AyeCode_Wizard_Example::is_connected() called - returning TRUE' );
		return true; // Force connected
		// return parent::is_connected(); // Uncomment for real check
	}

	// Force member active state for testing
	protected function is_member_active( $domain = null ) {
		error_log( 'AyeCode_Wizard_Example::is_member_active() called - returning TRUE' );
		return true; // Force active membership
		// return parent::is_member_active( $domain ); // Uncomment for real check
	}

	/**
	 * Define the wizard configuration.
	 * This method specifies all steps, their content, and wizard-level settings.
	 *
	 * @return array Wizard configuration array.
	 */
	protected function get_config() {
		return [
			// Define the steps of the wizard
			'steps' => [
				// Step 1: Membership (uses built-in template)
				[
					'id'          => 'membership',
					'title'       => __( 'Get Pro Membership', 'ayecode-connect' ),
					'description' => __( 'Access all 30+ premium addons', 'ayecode-connect' ),
					'template'    => 'membership', // Use built-in membership template
					'features'    => [
						__( 'Advanced Search & Filters', 'ayecode-connect' ),
						__( 'Location Manager (multi-city)', 'ayecode-connect' ),
						__( 'Pricing Manager (monetization)', 'ayecode-connect' ),
						__( 'Claim Listings', 'ayecode-connect' ),
						__( 'Events Calendar', 'ayecode-connect' ),
						__( 'Custom Fields', 'ayecode-connect' ),
						__( 'Payment Gateway Integration', 'ayecode-connect' ),
						__( 'Reviews & Ratings', 'ayecode-connect' ),
						__( 'Multi-directory types', 'ayecode-connect' ),
						__( 'And 21+ more addons...', 'ayecode-connect' ),
					],
					'pricing_options' => [
						[
							'value'    => '4month',
							'duration' => __( '4 months', 'ayecode-connect' ),
							'savings'  => __( 'Save 10%', 'ayecode-connect' ),
						],
						[
							'value'    => '6month',
							'duration' => __( '6 months', 'ayecode-connect' ),
							'savings'  => __( 'Save 20%', 'ayecode-connect' ),
						],
						[
							'value'       => '12month',
							'duration'    => __( '12 months', 'ayecode-connect' ),
							'savings'     => __( 'Save 35%', 'ayecode-connect' ),
							'recommended' => true,
						],
					],
				],

				// Step 2: Directory Type (field-based step)
				[
					'id'          => 'type',
					'title'       => __( 'Choose Your Directory Type', 'ayecode-connect' ),
					'description' => __( 'What type of directory are you building?', 'ayecode-connect' ),
//					'icon'        => '<i class="fa-solid fa-folder-tree"></i>',
					'fields'      => [
						[
							'id'          => 'directory_type',
							'type'        => 'checkbox_card_group',
							'label'       => __( 'Directory Type', 'ayecode-connect' ),
							'description' => __( 'Select one or more directory types to configure', 'ayecode-connect' ),
							'options'     => [
								'general'     => [
									'label'       => __( 'General', 'ayecode-connect' ),
									'icon'        => 'fa-solid fa-folder-open',
									'icon_color'  => '#6c757d',
									'description' => __( 'Multi-purpose directory', 'ayecode-connect' ),
								],
								'events'      => [
									'label'       => __( 'Events', 'ayecode-connect' ),
									'icon'        => 'fa-solid fa-calendar-days',
									'icon_color'  => '#0d6efd',
									'description' => __( 'Concerts, festivals, activities', 'ayecode-connect' ),
								],
								'realestate'  => [
									'label'       => __( 'Real Estate', 'ayecode-connect' ),
									'icon'        => 'fa-solid fa-house',
									'icon_color'  => '#198754',
									'description' => __( 'Properties & listings', 'ayecode-connect' ),
								],
								'automotive'  => [
									'label'       => __( 'Automotive', 'ayecode-connect' ),
									'icon'        => 'fa-solid fa-car',
									'icon_color'  => '#dc3545',
									'description' => __( 'Cars, dealers, services', 'ayecode-connect' ),
								],
								'healthcare'  => [
									'label'       => __( 'Healthcare', 'ayecode-connect' ),
									'icon'        => 'fa-solid fa-hospital',
									'icon_color'  => '#d63384',
									'description' => __( 'Doctors & medical services', 'ayecode-connect' ),
								],
								'restaurants' => [
									'label'       => __( 'Restaurants', 'ayecode-connect' ),
									'icon'        => 'fa-solid fa-utensils',
									'icon_color'  => '#fd7e14',
									'description' => __( 'Food & dining', 'ayecode-connect' ),
								],
							],
							'default'     => [ 'general' ],
						],
						[
							'id'          => 'add_sample_data',
							'type'        => 'toggle',
							'label'       => __( 'Add sample listings', 'ayecode-connect' ),
							'description' => __( 'Get started quickly with example content', 'ayecode-connect' ),
							'default'     => true,
						],
//						// Example: Field visible only to paid users (connected + active membership)
//						[
//							'id'          => 'premium_templates',
//							'type'        => 'checkbox_card_group',
//							'label'       => __( 'Premium Templates', 'ayecode-connect' ),
//							'description' => __( 'Select premium listing templates (Pro members only)', 'ayecode-connect' ),
//							'options'     => [
//								'modern'  => [
//									'label'       => __( 'Modern', 'ayecode-connect' ),
//									'icon'        => 'fas fa-palette',
//									'description' => __( 'Clean & contemporary design', 'ayecode-connect' ),
//								],
//								'classic' => [
//									'label'       => __( 'Classic', 'ayecode-connect' ),
//									'icon'        => 'fas fa-columns',
//									'description' => __( 'Traditional layout', 'ayecode-connect' ),
//								],
//								'minimal' => [
//									'label'       => __( 'Minimal', 'ayecode-connect' ),
//									'icon'        => 'fas fa-compress',
//									'description' => __( 'Simple & elegant', 'ayecode-connect' ),
//								],
//							],
//							'show_if'     => [
//								'field'      => 'user_membership_status',
//								'value'      => 'paid',
//								'comparison' => '===',
//							],
//						],
//						// Example: Alternative - Check is_member_active directly
//						[
//							'id'          => 'advanced_seo',
//							'type'        => 'toggle',
//							'label'       => __( 'Enable Advanced SEO', 'ayecode-connect' ),
//							'description' => __( 'Premium SEO features', 'ayecode-connect' ),
//							'show_if'     => [
//								'field'      => 'is_member_active',
//								'value'      => true,
//								'comparison' => '===',
//							],
//						],
//						// Example: Show only to connected users (regardless of active status)
//						[
//							'id'          => 'upgrade_prompt',
//							'type'        => 'info',
//							'label'       => __( 'Upgrade Your Membership', 'ayecode-connect' ),
//							'description' => __( 'Your membership has expired. Renew to access premium features.', 'ayecode-connect' ),
//							'show_if'     => [
//								[
//									'field'      => 'is_connected',
//									'value'      => true,
//									'comparison' => '===',
//								],
//								[
//									'field'      => 'is_member_active',
//									'value'      => false,
//									'comparison' => '===',
//								],
//							],
//						],
					],
				],

				// Step 3: Location Setup (field-based step)
				[
					'id'          => 'location',
					'title'       => __( 'Set Your Default Location', 'ayecode-connect' ),
					'description' => __( 'Configure where your directory listings will be located.', 'ayecode-connect' ),
//					'icon'        => '📍',
					'fields'      => [
						[
							'id'          => 'default_location',
							'type'        => 'text',
							'label'       => __( 'Default City/Town', 'ayecode-connect' ),
							'placeholder' => __( 'e.g., Austin, Texas', 'ayecode-connect' ),
							'description' => __( 'This will be the primary location for your directory', 'ayecode-connect' ),
							'default'     => '',
						],
						[
							'id'      => 'location_restriction',
							'type'    => 'radio',
							'label'   => __( 'Location Options', 'ayecode-connect' ),
							'options' => [
								'restricted' => __( 'Restrict to this location only', 'ayecode-connect' ),
								'anywhere'   => __( 'Allow listings from anywhere', 'ayecode-connect' ),
							],
							'default' => 'restricted',
						],
					],
				],

				// Step 4: Theme Selection (field-based step)
				[
					'id'          => 'theme',
					'title'       => __( 'Choose Your Theme', 'ayecode-connect' ),
					'description' => __( 'Select a theme optimized for your directory.', 'ayecode-connect' ),
					'icon'        => '🎨',
					'fields'      => [
						[
							'id'      => 'selected_theme',
							'type'    => 'radio',
							'label'   => __( 'Theme Selection', 'ayecode-connect' ),
							'options' => [
								'recommended' => __( 'Recommended Theme - Fully optimized with built-in features', 'ayecode-connect' ),
								'general'     => __( 'General Directory Theme - Multi-purpose directory layout', 'ayecode-connect' ),
								'current'     => __( 'Use My Current Theme - Keep your existing theme active', 'ayecode-connect' ),
							],
							'default' => 'recommended',
						],
					],
				],

				// Step 5: Batched server work. An action_button field runs the job in
				// batches via the tool AJAX endpoint; navigation locks until it finishes.
				[
					'id'          => 'migrate',
					'title'       => __( 'Migrate Your Data', 'ayecode-connect' ),
					'description' => __( 'Move your existing records into the new storage format.', 'ayecode-connect' ),
					'icon'        => '🚚',
					'fields'      => [
						[
							// Carries a fixed value through to the handler as part of input_data.
							'id'      => 'migration_type',
							'type'    => 'hidden',
							'default' => 'demo_records',
						],
						[
							'id'           => 'run_demo_migration',
							'type'         => 'action_button',
							'label'        => __( 'Records', 'ayecode-connect' ),
							'description'  => __( 'Processes records in batches of 100.', 'ayecode-connect' ),
							'button_text'  => __( 'Start Migration', 'ayecode-connect' ),
							'button_class' => 'btn-primary',
							'ajax_action'  => 'demo_wizard_migration',
						],
					],
				],

				// Example: Step visible only to paid users
				[
					'id'            => 'premium_addons',
					'title'         => __( 'Configure Premium Addons', 'ayecode-connect' ),
					'description'   => __( 'Select and configure your premium addons.', 'ayecode-connect' ),
					'icon'          => '⭐',
					'show_if_paid'  => true, // Only shown to paid users
					'fields'        => [
						[
							'id'          => 'enable_advanced_search',
							'type'        => 'toggle',
							'label'       => __( 'Enable Advanced Search', 'ayecode-connect' ),
							'description' => __( 'Add advanced filtering to your directory', 'ayecode-connect' ),
							'default'     => true,
						],
						[
							'id'          => 'enable_payment_gateway',
							'type'        => 'toggle',
							'label'       => __( 'Enable Payment Gateway', 'ayecode-connect' ),
							'description' => __( 'Accept payments for listings', 'ayecode-connect' ),
							'default'     => false,
						],
					],
				],

				// Example: Step visible only to free users
				[
					'id'            => 'free_upgrade_reminder',
					'title'         => __( 'Upgrade to Unlock More Features', 'ayecode-connect' ),
					'description'   => __( 'See what you\'re missing with the free plan.', 'ayecode-connect' ),
					'icon'          => '💎',
					'show_if_free'  => true, // Only shown to free users
					'fields'        => [
						[
							'id'          => 'understand_limitations',
							'type'        => 'toggle',
							'label'       => __( 'I understand the free plan limitations', 'ayecode-connect' ),
							'description' => __( 'Free plan includes basic features only', 'ayecode-connect' ),
							'default'     => false,
						],
					],
				],

				// Step 5: Complete (uses built-in template)
				[
					'id'          => 'complete',
					'title'       => __( 'Setup Complete!', 'ayecode-connect' ),
					'description' => __( 'Your directory is ready to go!', 'ayecode-connect' ),
					'template'    => 'complete', // Use built-in complete template
					'summary_items' => [
						__( 'Directory configured', 'ayecode-connect' ),
						__( 'Theme installed', 'ayecode-connect' ),
						__( 'Sample listings added', 'ayecode-connect' ),
					],
					'upsell_features' => [
						__( 'Advanced search filters', 'ayecode-connect' ),
						__( 'Multi-location support', 'ayecode-connect' ),
						__( 'Monetization features', 'ayecode-connect' ),
						__( 'And 26+ more addons', 'ayecode-connect' ),
					],
				],
			],

			// Wizard-level configuration
			'wizard_config' => [
				'product_name'   => 'DirectoryPro',
				'checkout_url'   => 'https://wpgeodirectory.com/downloads/membership/',
				'dashboard_url'  => admin_url(),
				'view_all_url'   => 'https://wpgeodirectory.com/downloads/',
			],
		];
	}

	/**
	 * Demonstrates the batched tool action contract used by action_button fields.
	 * The framework has already verified the nonce and capability before this runs.
	 *
	 * @param string $tool_action The requested tool action.
	 * @param array  $post_data   The raw $_POST data.
	 */
	public function run_demo_migration( $tool_action, $post_data ) {
		if ( 'demo_wizard_migration' !== $tool_action ) {
			return;
		}

		$step  = isset( $post_data['step'] ) ? absint( $post_data['step'] ) : 0;
		$input = isset( $post_data['input_data'] ) ? json_decode( wp_unslash( $post_data['input_data'] ), true ) : [];
		$type  = isset( $input['migration_type'] ) ? sanitize_key( $input['migration_type'] ) : '';

		// Stand-in for real work; a live migration would process a slice here.
		$per_batch = 100;
		$total     = 450;
		$processed = min( ( $step + 1 ) * $per_batch, $total );
		$progress  = (int) floor( ( $processed / $total ) * 100 );

		if ( $processed >= $total ) {
			wp_send_json_success( [
				/* translators: 1: number of records migrated, 2: migration type. */
				'message'  => sprintf( __( 'Migrated %1$d %2$s records.', 'ayecode-connect' ), $total, $type ),
				'progress' => 100,
			] );
		}

		wp_send_json_success( [
			/* translators: 1: records processed so far, 2: total records. */
			'message'   => sprintf( __( 'Migrating %1$d of %2$d...', 'ayecode-connect' ), $processed, $total ),
			'progress'  => $progress,
			'next_step' => $step + 1,
		] );
	}

	/**
	 * Optionally override wizard strings for custom translations.
	 *
	 * @return array Custom wizard strings merged with defaults.
	 */
	protected function get_wizard_strings() {
		return array_merge(
			parent::get_wizard_strings(),
			[
				// Add any custom strings here
				'custom_message' => __( 'Welcome to the setup wizard!', 'ayecode-connect' ),
			]
		);
	}
}

// Initialize the example wizard
// Note: This would typically be done in your main plugin file
// Instantiation is handled in wp-ayecode-settings-framework.php
// new AyeCode_Wizard_Example();

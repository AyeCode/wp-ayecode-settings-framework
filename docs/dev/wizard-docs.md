# Setup Wizard Documentation

The AyeCode Settings Framework includes a powerful Setup Wizard system that extends the base Settings Framework to provide full-page, multi-step guided setup experiences.

## Table of Contents

- [Overview](#overview)
- [Getting Started](#getting-started)
- [Membership Status System](#membership-status-system)
- [Step Configuration](#step-configuration)
- [Conditional Visibility](#conditional-visibility)
- [Built-in Templates](#built-in-templates)
- [Field-Based Steps](#field-based-steps)
- [Saving a Step on Continue](#saving-a-step-on-continue)
- [Long-Running Task Steps](#long-running-task-steps)
- [JavaScript API](#javascript-api)
- [Complete Examples](#complete-examples)

---

## Overview

The Setup Wizard provides:
- ✅ Full-page wizard UI optimized for onboarding
- ✅ Multi-step navigation with progress tracking
- ✅ Built-in membership/connection step
- ✅ Conditional step and field visibility
- ✅ Reuses all framework field types
- ✅ Bootstrap 5.3+ styling with dark mode
- ✅ Alpine.js reactive state management

---

## Getting Started

### 1. Create Your Wizard Class

Extend `Setup_Wizard` and define your configuration:

```php
<?php
class My_Product_Setup_Wizard extends \AyeCode\SettingsFramework\Setup_Wizard {

    protected $option_name   = 'my_product_wizard_settings';
    protected $page_slug     = 'my-product-setup';
    protected $menu_icon     = 'dashicons-admin-generic';

    /**
     * Header and admin menu labels. See docs/dev/page-setup.md.
     */
    protected function get_labels() {
        return [
            'header_icon' => '<span class="fa-stack fa-1x">...</span>',
            'plugin_name' => __( 'My Product', 'my-plugin' ),
            'page_title'  => __( 'Setup Wizard', 'my-plugin' ),
            'menu_title'  => __( 'Setup', 'my-plugin' ),
        ];
    }

    /**
     * Define wizard steps and configuration
     */
    protected function get_config() {
        return [
            'steps' => [
                // Your steps here
            ],
            'wizard_config' => [
                'product_name'   => 'My Product',
                'checkout_url'   => 'https://example.com/checkout/',
                'dashboard_url'  => admin_url(),
            ],
        ];
    }
}

// Initialize
new My_Product_Setup_Wizard();
```

### 2. Define Membership Domain (Optional)

If your product uses AyeCode Connect licensing:

```php
protected function get_membership_domain() {
    return 'example.com';
}
```

---

## Membership Status System

The wizard tracks **two distinct states**:

### Connection vs. Membership

| State | Description | Check Method |
|-------|-------------|--------------|
| **Connected** | Site registered with AyeCode Connect | `is_connected()` |
| **Member Active** | Has active paid license | `is_member_active()` |
| **Paid User** | Both connected AND active | `isPaidUser` (JS) |

### Status Checks in PHP

```php
// Check if site is connected
if ( $this->is_connected() ) {
    // Site has AyeCode Connect active and registered
}

// Check if user has active membership
if ( $this->is_member_active() ) {
    // User has active license for your product
}

// Check both (recommended for premium features)
if ( $this->is_connected() && $this->is_member_active() ) {
    // User is fully authenticated with active membership
}
```

### Membership Step Behavior

The built-in membership step automatically shows different UI based on status:

| Status | UI Shown |
|--------|----------|
| **Not connected** | "I have a membership, Log in" button |
| **Connected + Active** | Step is automatically skipped |
| **Connected + No active license** | "Refresh Status" button |
| **Localhost** | Manual license key input field |

---

## Step Configuration

### Step Types

There are three types of steps:

#### 1. Built-in Template Steps

Use pre-built templates for common scenarios:

```php
[
    'id'       => 'membership',
    'title'    => __('Get Pro Membership', 'textdomain'),
    'template' => 'membership', // Use built-in template
    'features' => [
        __('Feature 1', 'textdomain'),
        __('Feature 2', 'textdomain'),
    ],
    'pricing_options' => [
        [
            'value'       => '12month',
            'duration'    => __('12 months', 'textdomain'),
            'savings'     => __('Save 35%', 'textdomain'),
            'recommended' => true,
        ],
    ],
]
```

Available templates: `membership`, `complete`

#### 2. Field-Based Steps

Steps with form fields (uses all framework field types):

```php
[
    'id'          => 'configuration',
    'title'       => __('Configure Settings', 'textdomain'),
    'description' => __('Customize your setup', 'textdomain'),
    'icon'        => '⚙️',
    'fields'      => [
        [
            'id'      => 'site_name',
            'type'    => 'text',
            'label'   => __('Site Name', 'textdomain'),
            'default' => '',
        ],
        [
            'id'      => 'enable_feature',
            'type'    => 'toggle',
            'label'   => __('Enable Advanced Features', 'textdomain'),
            'default' => false,
        ],
    ],
]
```

#### 3. Custom HTML Steps

For completely custom content:

```php
[
    'id'           => 'custom',
    'content_html' => '<div class="custom-content">Your HTML here</div>',
]
```

> **Note:** `content_html` is rendered through Alpine's `x-html`, so any inline `<script>` in it will **not** execute. If your step needs to run server-side work, use a [task step](#long-running-task-steps) rather than raw HTML plus your own JavaScript.

---

## Conditional Visibility

### Step-Level Visibility

Control which steps appear based on membership status:

```php
// Show only to paid users (connected + active membership)
[
    'id'           => 'premium_features',
    'show_if_paid' => true,
    'fields'       => [/* ... */],
]

// Show only to free users
[
    'id'            => 'upgrade_reminder',
    'show_if_free'  => true,
    'fields'        => [/* ... */],
]
```

### Field-Level Visibility

Use `show_if` conditions for granular control:

#### Available Fields in wizardData

```javascript
{
    user_membership_status: 'paid' | 'free',  // paid = connected + active
    is_connected: true | false,                // Site registered
    is_member_active: true | false             // Has active license
}
```

#### Example: Show Only to Paid Users

```php
[
    'id'      => 'premium_feature',
    'type'    => 'toggle',
    'label'   => __('Premium Feature', 'textdomain'),
    'show_if' => [
        'field'      => 'user_membership_status',
        'value'      => 'paid',
        'comparison' => '===',
    ],
]
```

#### Example: Show Only When Active

```php
[
    'id'      => 'advanced_setting',
    'type'    => 'select',
    'show_if' => [
        'field'      => 'is_member_active',
        'value'      => true,
        'comparison' => '===',
    ],
]
```

#### Example: Show to Connected Users Without Active License

```php
[
    'id'      => 'renew_prompt',
    'type'    => 'info',
    'label'   => __('Renew Your Membership', 'textdomain'),
    'show_if' => [
        [
            'field'      => 'is_connected',
            'value'      => true,
            'comparison' => '===',
        ],
        [
            'field'      => 'is_member_active',
            'value'      => false,
            'comparison' => '===',
        ],
    ],
]
```

### Conditional Visibility Matrix

| Condition | `is_connected` | `is_member_active` | `user_membership_status` |
|-----------|----------------|-------------------|-------------------------|
| Not connected | `false` | `false` | `'free'` |
| Connected, no license | `true` | `false` | `'free'` |
| Connected + Active | `true` | `true` | `'paid'` |

---

## Built-in Templates

### Membership Template

Shows pricing options and connection UI:

```php
[
    'id'          => 'membership',
    'title'       => __('Get Pro Membership', 'textdomain'),
    'description' => __('Access premium features', 'textdomain'),
    'template'    => 'membership',
    'features'    => [
        __('Feature 1', 'textdomain'),
        __('Feature 2', 'textdomain'),
    ],
    'pricing_options' => [
        [
            'value'       => '6month',
            'duration'    => __('6 months', 'textdomain'),
            'savings'     => __('Save 20%', 'textdomain'),
        ],
        [
            'value'       => '12month',
            'duration'    => __('12 months', 'textdomain'),
            'savings'     => __('Save 35%', 'textdomain'),
            'recommended' => true,
        ],
    ],
]
```

### Complete Template

Shows success message and optional upsell:

```php
[
    'id'          => 'complete',
    'title'       => __('Setup Complete!', 'textdomain'),
    'description' => __('You\'re all set!', 'textdomain'),
    'template'    => 'complete',
    'summary_items' => [
        __('Feature configured', 'textdomain'),
        __('Settings saved', 'textdomain'),
    ],
    'upsell_features' => [
        __('Premium feature 1', 'textdomain'),
        __('Premium feature 2', 'textdomain'),
    ],
]
```

- **`links`** (array, optional) - Buttons shown under the summary, for the first things to do
  after setup. Each one takes `label`, `url`, and optionally `icon` (Font Awesome classes) and
  `target`.

```php
'links' => [
    [
        'label' => __( 'Create an item', 'textdomain' ),
        'url'   => admin_url( 'post-new.php?post_type=my_item' ),
        'icon'  => 'fa-solid fa-box-open',
    ],
],
```

---

## Field-Based Steps

Field-based steps support **all framework field types**:

- `text`, `textarea`, `number`, `email`, `url`
- `select`, `multiselect`, `radio`, `checkbox`, `checkbox_group`
- `toggle`, `color`, `date`, `time`, `datetime`
- `file`, `image`, `gallery`
- `repeater`, `wysiwyg`, `code`
- And more...

### Automatic Default Values

The wizard automatically initializes fields with sensible defaults based on type, **even if you don't specify a `default` property**:

| Field Type | Auto Default |
|------------|--------------|
| `checkbox_group`, `multiselect` | `[]` (empty array) |
| `toggle`, `checkbox` | `false` |
| `number` | `0` |
| All others | `''` (empty string) |

**You can override** these by explicitly setting a `default` value:

```php
[
    'id'      => 'features',
    'type'    => 'checkbox_group',
    'options' => [/* ... */],
    'default' => ['feature1', 'feature2'], // Pre-selected
]
```

### Example with Multiple Field Types

```php
[
    'id'     => 'settings',
    'title'  => __('Configure Your Site', 'textdomain'),
    'fields' => [
        [
            'id'      => 'site_mode',
            'type'    => 'radio',
            'label'   => __('Site Mode', 'textdomain'),
            'options' => [
                'production' => __('Production', 'textdomain'),
                'staging'    => __('Staging', 'textdomain'),
            ],
            'default' => 'production',
        ],
        [
            'id'          => 'features',
            'type'        => 'checkbox_group',
            'label'       => __('Enable Features', 'textdomain'),
            'options'     => [
                'analytics' => __('Analytics', 'textdomain'),
                'cache'     => __('Caching', 'textdomain'),
                'cdn'       => __('CDN', 'textdomain'),
            ],
        ],
        [
            'id'          => 'api_key',
            'type'        => 'text',
            'label'       => __('API Key', 'textdomain'),
            'description' => __('Enter your API key', 'textdomain'),
            'placeholder' => __('sk_live_...', 'textdomain'),
        ],
    ],
]
```

---

## Saving a Step on Continue

By default **Continue** only moves to the next step: nothing a step's fields hold is sent
anywhere. Give a field-based step an `ajax_action` and Continue applies the step first.

```php
[
    'id'          => 'settings',
    'title'       => __( 'Settings', 'textdomain' ),
    'ajax_action' => 'setup_save_settings', // Run when Continue is pressed.
    'fields'      => [
        [
            'id'      => 'enable_feature',
            'type'    => 'toggle',
            'label'   => __( 'Enable the feature', 'textdomain' ),
            'default' => get_option( 'my_feature' ) ? 1 : 0,
        ],
    ],
]
```

- **`ajax_action`** (string, optional) - The tool action to run with the step's field values
  when Continue is pressed. It is the same key, and the same kind of action, as the
  `ajax_action` of an [`action_page`](sections/action-page.md) section or an `action_button`
  field: routed to `asf_execute_tool_{page_slug}` (or to a registered [tool](tools.md)), with
  the nonce and the capability checked by the framework before the handler runs.

What happens when Continue is pressed on such a step:

1. Continue and Back are disabled and Continue shows a spinner and "Saving...".
2. The action is run with `input_data` holding the value of every field of the step, keyed
   by field id. Fields that hold no value (`action_button`, `link_button`, `alert`) are left
   out; a field hidden by `show_if` is still sent. A toggle arrives as `1`/`0` or a JSON
   boolean, so read it with `filter_var( $value, FILTER_VALIDATE_BOOLEAN )` or `! empty()`.
3. On `wp_send_json_success()` the wizard moves to the next step.
4. On `wp_send_json_error( [ 'message' => ... ] )`, or a request that fails, the wizard stays
   on the step and shows the message in a red alert above the buttons. Pressing Continue
   again runs the action again.

Things to know:

- A step without `ajax_action` behaves exactly as before: Continue is pure navigation.
- **Back** never runs the action. A user who goes back and presses Continue again runs it a
  second time, so the handler must be safe to repeat (save the values, do not append to them).
- Every press of Continue runs the action, whether or not a value changed. Give the fields
  their current values as `default` so that pressing Continue without touching anything
  saves what is already there.
- The handler follows the batched contract of an action button, so it should answer with
  `'progress' => 100`. A handler that returns `next_step` is run to the end before the wizard
  moves on, but only the spinner is shown: a job long enough to need a progress bar belongs
  in an [`action_button`](#long-running-task-steps) instead.
- When the last step of a wizard is a field-based step, **Complete Setup** applies it the
  same way.
- A step can carry both an `ajax_action` and `action_button` fields. The buttons stay
  explicit, optional actions; Continue applies the rest.

### Handler

```php
add_action( 'asf_execute_tool_' . $this->page_slug, [ $this, 'save_step' ], 10, 2 );

public function save_step( $tool_action, $post_data ) {
    if ( 'setup_save_settings' !== $tool_action ) {
        return;
    }

    $input = json_decode( wp_unslash( $post_data['input_data'] ?? '{}' ), true );

    if ( ! is_array( $input ) ) {
        wp_send_json_error( [ 'message' => __( 'Nothing was sent.', 'textdomain' ) ] );
    }

    update_option( 'my_feature', empty( $input['enable_feature'] ) ? 0 : 1 );

    wp_send_json_success( [ 'progress' => 100 ] );
}
```

### Running on an older copy of the package

The package is shared, and the copy that loads may be older than the one a product was
written against. An older wizard ignores a step's `ajax_action`, so Continue would move on
without saving. Ask before relying on it, and fall back to an `action_button` on the step:

```php
$on_continue = method_exists( $this, 'wizard_supports' ) && $this->wizard_supports( 'step_ajax_action' );

$step = [ 'id' => 'settings', 'title' => __( 'Settings', 'textdomain' ), 'fields' => $fields ];

if ( $on_continue ) {
    $step['ajax_action'] = 'setup_save_settings';
} else {
    $step['fields'][] = [
        'id'          => 'setup_save_settings_button',
        'type'        => 'action_button',
        'label'       => __( 'Save these settings', 'textdomain' ),
        'button_text' => __( 'Save settings', 'textdomain' ),
        'ajax_action' => 'setup_save_settings',
    ];
}
```

`wizard_supports()` knows four features:

| Feature | Meaning |
|---------|---------|
| `step_ajax_action` | A step's `ajax_action` is run on Continue, as described above |
| `encoded_button_text` | An action button's `button_text` and `confirm_message` may contain apostrophes and quotes as they are. Before this, the label was written into a single quoted JavaScript string and an apostrophe broke the step |
| `start_step` | `wizard_config.start_step` opens the wizard on that step |
| `complete_links` | The `complete` template shows the step's `links` as buttons |

---

## Long-Running Task Steps

A step that runs batched server work — a migration, a rebuild, an import — is just a
field-based step containing an [`action_button`](field-types.md#action_button) field. There is
no separate step template: the wizard reuses the same tool action pipeline as `action_page`
sections, so you get the spinner, progress bar, success/error message and batching for free,
and you write no JavaScript.

```php
[
    'id'          => 'migrate',
    'title'       => __( 'Migrate Your Data', 'ayecode-connect' ),
    'description' => __( 'Move your existing records into the new storage format.', 'ayecode-connect' ),
    'icon'        => '🚚',
    'fields'      => [
        [
            // Any sibling field is posted to the handler; hidden fields carry fixed values.
            'id'      => 'migration_type',
            'type'    => 'hidden',
            'default' => 'favorites',
        ],
        [
            'id'           => 'run_migration',
            'type'         => 'action_button',
            'label'        => __( 'Favorites', 'ayecode-connect' ),
            'description'  => __( 'Processes records in batches of 100.', 'ayecode-connect' ),
            'button_text'  => __( 'Start Migration', 'ayecode-connect' ),
            'button_class' => 'btn-primary',
            'ajax_action'  => 'run_favorites_migration',
        ],
    ],
]
```

### Handler

`ajax_action` is a *tool action*, routed to `asf_execute_tool_{page_slug}`. Do **not** register
your own `wp_ajax_` handler or create your own nonce — the framework verifies the
`asf_tool_action` nonce and `current_user_can( $capability )` before your callback runs.

```php
public function __construct() {
    parent::__construct();

    add_action( 'asf_execute_tool_' . $this->page_slug, [ $this, 'run_migration' ], 10, 2 );
}

public function run_migration( $tool_action, $post_data ) {
    if ( 'run_favorites_migration' !== $tool_action ) {
        return;
    }

    $step  = isset( $post_data['step'] ) ? absint( $post_data['step'] ) : 0;
    $input = json_decode( wp_unslash( $post_data['input_data'] ?? '{}' ), true );
    $type  = sanitize_key( $input['migration_type'] ?? '' );

    $per_batch = 100;
    $total     = $this->count_pending( $type );
    $processed = min( ( $step + 1 ) * $per_batch, $total );

    $this->migrate_batch( $type, $step * $per_batch, $per_batch );

    if ( $processed >= $total ) {
        wp_send_json_success( [
            /* translators: %d: number of records migrated. */
            'message'  => sprintf( __( 'Migrated %d records.', 'ayecode-connect' ), $total ),
            'progress' => 100,
        ] );
    }

    wp_send_json_success( [
        /* translators: 1: records processed, 2: total records. */
        'message'   => sprintf( __( 'Migrating %1$d of %2$d...', 'ayecode-connect' ), $processed, $total ),
        'progress'  => (int) floor( ( $processed / $total ) * 100 ),
        'next_step' => $step + 1,
    ] );
}
```

Whatever you return as `next_step` arrives as the next request's `step`. The loop stops when
`progress` reaches `100`, when `next_step` is explicitly `null`, or on `wp_send_json_error()` —
so **always return `progress => 100` on the final batch**. See
[Progress (multi-step actions)](sections/action-page.md#progress-multi-step-actions) for the
full contract.

### Migrations worth running headlessly

A migration is usually the one job a site owner wants to run somewhere other than a browser
tab: over SSH on a big site, or as part of a deploy. Register it as a **tool** instead of
hooking `asf_execute_tool_`, and the same class backs the wizard step, a REST route and
`wp {command} tool run <id>`, with the framework carrying the batch state between steps.
The step config above does not change; only the handler moves. See [tools.md](tools.md).

### Navigation locking

While any action button on the wizard is mid-run, **Back**, **Continue** and **Complete Setup**
are all disabled and a note explains why. This prevents a user navigating away from an
unfinished batched job — the poll loop lives in the page, so leaving would strand the work
part-way. `nextStep()`, `prevStep()` and `completeWizard()` also refuse to run while a task is
active, so custom buttons cannot bypass the lock.

Expose the same state in your own markup with `isActionRunning`:

```html
<button @click="nextStep()" :disabled="isActionRunning">Continue</button>
```

A working example lives in `examples/AyeCode_Wizard_Example.php`.

---

## JavaScript API

### Accessing Wizard State

```javascript
// In Alpine.js components
this.isConnected        // Boolean: Site is connected
this.isMemberActive     // Boolean: Has active membership
this.isPaidUser         // Boolean: Connected AND active
this.wizardData         // Object: All form data
this.currentStep        // Object: Current step config
this.currentStepIndex   // Number: Current step index
```

### Wizard Methods

```javascript
// Navigation
this.nextStep()         // Go to next step, applying the step's ajax_action first
this.prevStep()         // Go to previous step
this.goToStep(index)    // Jump to specific step

// Actions
this.connectSite()              // Connect via AyeCode Connect
this.refreshMembershipStatus()  // Refresh license status
this.completeWizard()          // Complete and save
this.continueFree()            // Skip to next step as free user

// Task steps
this.executeAction(fieldId)    // Run an action_button field
this.isActionRunning           // True while any action_button is mid-run or a step is saving
this.isStepSaving              // True while Continue is applying a step's ajax_action
this.applyStep(step)           // Run a step's ajax_action; resolves true when it succeeded

// Utilities
this.shouldShowField(field)    // Check if field should be visible
this.renderField(field)        // Render a field's HTML
this.showNotification(msg, type) // Show notification
```

### Custom JavaScript in Steps

Add custom behavior using Alpine.js:

```php
[
    'id'     => 'custom_step',
    'fields' => [
        [
            'id'   => 'custom_field',
            'type' => 'text',
        ],
    ],
    // Add custom Alpine directives
    'x-init' => 'console.log("Step loaded!")',
]
```

---

## Complete Examples

### Example 1: Simple 3-Step Wizard

```php
protected function get_config() {
    return [
        'steps' => [
            // Step 1: Welcome
            [
                'id'    => 'welcome',
                'title' => __('Welcome!', 'textdomain'),
                'fields' => [
                    [
                        'id'      => 'site_name',
                        'type'    => 'text',
                        'label'   => __('Site Name', 'textdomain'),
                        'default' => get_bloginfo('name'),
                    ],
                ],
            ],

            // Step 2: Settings
            [
                'id'     => 'settings',
                'title'  => __('Configure', 'textdomain'),
                'fields' => [
                    [
                        'id'      => 'enable_features',
                        'type'    => 'checkbox_group',
                        'label'   => __('Features', 'textdomain'),
                        'options' => [
                            'feature1' => __('Feature 1', 'textdomain'),
                            'feature2' => __('Feature 2', 'textdomain'),
                        ],
                    ],
                ],
            ],

            // Step 3: Complete
            [
                'id'       => 'done',
                'template' => 'complete',
            ],
        ],

        'wizard_config' => [
            'product_name'  => 'My Product',
            'dashboard_url' => admin_url(),
        ],
    ];
}
```

### Example 2: Wizard with Membership Step

```php
protected function get_config() {
    return [
        'steps' => [
            // Step 1: Membership
            [
                'id'       => 'membership',
                'template' => 'membership',
                'features' => [
                    __('Premium Feature 1', 'textdomain'),
                    __('Premium Feature 2', 'textdomain'),
                ],
                'pricing_options' => [
                    [
                        'value'       => '12month',
                        'duration'    => __('12 months', 'textdomain'),
                        'savings'     => __('Save 35%', 'textdomain'),
                        'recommended' => true,
                    ],
                ],
            ],

            // Step 2: Basic Setup (everyone)
            [
                'id'     => 'basic',
                'title'  => __('Basic Setup', 'textdomain'),
                'fields' => [
                    [
                        'id'    => 'site_type',
                        'type'  => 'select',
                        'label' => __('Site Type', 'textdomain'),
                        'options' => [
                            'blog'      => __('Blog', 'textdomain'),
                            'business'  => __('Business', 'textdomain'),
                            'ecommerce' => __('E-commerce', 'textdomain'),
                        ],
                    ],
                ],
            ],

            // Step 3: Premium Features (paid only)
            [
                'id'           => 'premium',
                'title'        => __('Premium Features', 'textdomain'),
                'show_if_paid' => true,
                'fields'       => [
                    [
                        'id'      => 'advanced_analytics',
                        'type'    => 'toggle',
                        'label'   => __('Advanced Analytics', 'textdomain'),
                        'default' => true,
                    ],
                ],
            ],

            // Step 4: Complete
            [
                'id'       => 'complete',
                'template' => 'complete',
                'summary_items' => [
                    __('Site configured', 'textdomain'),
                    __('Features enabled', 'textdomain'),
                ],
            ],
        ],

        'wizard_config' => [
            'product_name'  => 'My Product',
            'checkout_url'  => 'https://example.com/checkout/',
            'dashboard_url' => admin_url(),
        ],
    ];
}

protected function get_membership_domain() {
    return 'example.com';
}
```

### Example 3: Testing with Forced Membership Status

```php
// Override methods for testing
protected function is_connected() {
    return true; // Force connected for testing
    // return parent::is_connected(); // Uncomment for production
}

protected function is_member_active( $domain = null ) {
    return true; // Force active for testing
    // return parent::is_member_active( $domain ); // Uncomment for production
}
```

---

## Customization

### Custom Strings

Override wizard strings:

```php
protected function get_wizard_strings() {
    return array_merge(
        parent::get_wizard_strings(),
        [
            'continue'      => __('Next Step', 'textdomain'),
            'complete_setup' => __('Finish', 'textdomain'),
            // Add custom strings
            'custom_message' => __('Custom text', 'textdomain'),
        ]
    );
}
```

### Wizard Configuration

```php
'wizard_config' => [
    'product_name'   => 'My Product',           // Header name; falls back to $plugin_name
    'checkout_url'   => 'https://...',          // Where to buy
    'dashboard_url'  => admin_url(),            // Where to go after
    'view_all_url'   => 'https://...',          // View all features link
    'start_step'     => 'payments',             // Open on this step id instead of the first
],
```

`start_step` is for a wizard the user leaves and comes back to, such as a step that sends them
to a provider's connect screen. Read the step from the return URL and pass its id.

### Admin notices

The wizard is a full-page takeover, so admin notices are suppressed on its screen. Notices hooked
to `admin_notices`, `all_admin_notices`, `network_admin_notices` and `user_admin_notices` are
removed on `in_admin_header`, which WordPress fires immediately before it outputs them — so they
are never rendered rather than hidden afterwards. A CSS rule catches anything a plugin injects
with JavaScript after load.

This applies only to the wizard's own screen; notices elsewhere in the admin are untouched. If a
wizard needs to tell the user something, put it in a step rather than a notice.

### Header naming

Wizards use the same three header slots as every other page — `$header_icon`, `$plugin_name`
(or `wizard_config.product_name`) and `$page_title` as a badge. See
[Page Setup](page-setup.md#header-slots) for the slots, the allowed icon markup, and how to make
the names translatable by overriding the accessors.

```php
protected function get_labels() {
    return [
        'header_icon' => '<span class="fa-stack fa-1x">...</span>',
        'plugin_name' => __( 'My Product', 'my-plugin' ),
        'page_title'  => __( 'Data Migration', 'my-plugin' ), // not 'My Product Data Migration'
        'menu_title'  => __( 'Migration', 'my-plugin' ),
    ];
}
```

Because the header names the page, step titles are free to be short. They are used in two
places — the step H1 and the stepper label — and the stepper does not wrap, so a long title
widens the header and forces it to scroll sideways. Keep them to a word or two
("Favorites", "Reviews") and put the explanation in the step's `description`.

---

## Best Practices

1. **Always check both connection and membership status** for premium features
2. **Use `show_if_paid` for premium-only steps** to automatically hide them from free users
3. **Provide clear upsell messaging** for free users without being intrusive
4. **Test all conditional visibility combinations** (not connected, connected+inactive, connected+active)
5. **Override membership methods temporarily** for testing with forced values
6. **Keep steps focused** - each step should have a single clear purpose
7. **Use built-in templates** when possible for consistency

---

## Troubleshooting

### Fields Not Showing Based on Membership

1. Verify methods are being called:
   ```php
   protected function is_member_active( $domain = null ) {
       error_log('Checking membership for: ' . $this->get_membership_domain());
       return parent::is_member_active( $domain );
   }
   ```

2. Check browser console for:
   - "Membership Status Initialized" log
   - "Field visibility check" logs
   - Verify `isMemberActive` and `isConnected` are booleans, not strings

3. Ensure JavaScript is rebuilt after changes:
   ```bash
   npm run build
   ```

### Membership Step Not Being Skipped

The membership step auto-skips when BOTH conditions are true:
- `is_connected() === true`
- `is_member_active() === true`

Verify both in PHP error logs or by adding debug output.

### License Check Returning False

1. Check the domain is correct: `get_membership_domain()` should return your product domain
2. Verify the license data exists: `get_option('exup_keys')` contains your domain
3. Check status value: `$keys['yourdomain.com']->status === 'active'`

---

## Additional Resources

- See `AyeCode_Wizard_Example.php` for a complete working example
- All framework field types work in wizard steps
- Wizard uses same AJAX handlers as settings pages
- Dark mode is automatically handled via theme toggle

---

**Need help?** Check the main [Settings Framework documentation](field-types.md) for field types and general configuration.

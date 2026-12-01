# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Build Commands

```bash
# Install JS dependencies
npm install

# Development build (watch mode)
npm run dev

# Production build → assets/dist/
npm run build
```

There are no PHP tests or linting commands configured in this repository.

## Architecture Overview

This is a **WordPress settings framework library** (PHP + JS) distributed via Composer. Plugins extend it to create rich admin settings pages with Alpine.js reactive UI.

### PHP Architecture

The entry point is `src/Settings_Framework.php` — an **abstract class** that plugins extend. Consuming plugins must:
1. Extend `Settings_Framework` (or `Setup_Wizard` for wizard-style UIs)
2. Define protected properties: `$option_name`, `$page_slug`, `$plugin_name`, etc.
3. Implement `get_config()` returning a sections/fields configuration array

The framework bootstraps itself in `__construct()` → `init()`, which instantiates the other classes and registers WordPress hooks.

**Core classes and their roles:**
- `Settings_Framework` — abstract base; handles WP hooks, asset enqueueing, AJAX routing, settings save/reset/normalize
- `Admin_Page` — renders the full admin page HTML shell (header, sidebar, content area) using PHP templates. The header's icon/name/title-badge block lives in `src/templates/partials/header-identity.php` and is shared with the wizard header
- `Ajax_Handler` — handles `save_*` and `reset_*` AJAX actions, delegates to `Field_Manager`
- `Tool_Ajax_Handler` — handles `asf_tool_action_*` AJAX requests (dashboard widgets, system status, RSS feeds)
- `Field_Manager` — sanitizes/validates settings on save; builds a flat field map from the nested config
- `Field_Renderer` — PHP utility class; lists supported field types (most actual rendering is done in JS)
- `Extensions_Manager` — handles extension list pages: install/activate/deactivate plugins and themes via AJAX
- `Setup_Wizard` — abstract subclass of `Settings_Framework` for multi-step wizard UIs; uses `src/templates/wizard/`
- `System_Status_Handler` — generates system status HTML for the built-in system status content pane

**The tools layer** (`src/Tool_*.php`, `src/Abstract_Tool.php`) lets a product register a job once and run it from the admin UI, a REST route and WP-CLI:
- `Tool_Interface` / `Abstract_Tool` — the contract: `describe()`, `args_schema()` (WordPress REST args format), `run( Tool_Request ): Tool_Result`
- `Tool_Request` / `Tool_Result` — the typed request and the one response shape; `Tool_Result::to_array()` is the wire format the admin JS has always consumed
- `Tool_Registry` — `register_product()` / `register()`; also wires up the REST controller and CLI command for a product, and maps a `page_slug` back to its product
- `Tool_Runner` — validates args against the schema, generates the `run_id`, and keeps a batched run's `total` and returned extras in the `asf_tool_run_{run_id}` transient so the client never carries state
- `Tool_Rest_Controller` / `Tool_Cli_Command` — one instance per product, on the product's own REST namespace and CLI command

Registration is opt-in per product. `Settings_Framework::handle_tool_action()` bridges to the registry when the page's product owns a tool of that name, and otherwise falls through to `asf_execute_tool_{page_slug}` exactly as before.

**Blueprints** (`src/Blueprint_*.php`, `src/Abstract_Blueprint_Section.php`, `schemas/blueprint.schema.json`) build on the tools layer. A blueprint is a JSON document describing a site; see `docs/dev/blueprints.md`.
- `Blueprint_Registry::enable( $product )` registers the four tools (`blueprint_schema`, `blueprint_validate`, `blueprint_apply`, `blueprint_undo`) and the generic sections; products add theirs with `register_section()` and `register_schema()`. A fifth tool, `blueprint_export`, is registered only where `AYECODE_BLUEPRINT_EXPORT` is true (demo server, CI, dev sites)
- `Blueprint_Design_Section` (key `design`, priority 16) applies the look through the `ayecode_blueprint_apply_design` filter; the framework knows no builder. `theme.kit` is the deprecated old slot, copied to `design` in `Blueprint_Runner::prepare()`
- `Blueprint_Exporter::export()` writes a blueprint from the site: it builds `site`, `pages` (never content) and `menus`, and products add their keys on `ayecode_blueprint_export`. `Blueprint_Export` is the object callbacks get (refs, media tokens, notes)
- `Blueprint_Schema` composes the base schema with product schemas and validates through WordPress's own validator after inlining `$ref`. `not` and `propertyNames` are dropped there, so those rules live in a section's `check()`
- `Blueprint_Runner` plans, applies a batch at a time and undoes; `Blueprint_Run` is the stored state (blueprint, cursor, refs, records, skipped) in a non-autoloaded option
- A blueprint is untrusted input, whoever sends it: sections sanitize what they write, find before they create, and record only what the run created. Undo deletes only objects still stamped with the run id
- `Setup_Builder` (extends `Setup_Wizard`, templates in `src/templates/builder/`, component `setupBuilderComponent.js`) is the one-screen setup page: one input, then generate and apply in one go, then leave for the result. See `docs/dev/setup-builder.md`. Keep it to one question; nothing else belongs on it

**Settings are stored** as a single WordPress option (`get_option($option_name)`). Toggle/checkbox fields normalize to `1`/`0`; number fields normalize to actual PHP numbers (not strings).

### JavaScript Architecture

The JS is built with Vite from `assets/js/src/settings.js` into `assets/dist/js/settings.js` as an **IIFE** (for WordPress compatibility). Alpine.js and `@alpinejs/sort` are external — enqueued separately by WordPress.

The PHP side passes all data to JS via `window.ayecodeSettingsFramework` (or `window.ayecodeWizardFramework` for wizards), injected with `wp_add_inline_script` before the main script tag. This object contains the full `config`, current `settings`, `ajax_url`, nonces, and i18n `strings`. Pages whose product registered a `rest_namespace` also get `tools_rest_url` and `rest_nonce`.

`services/toolRequest.js` is the single transport for tool actions. **A tool step must never run twice**: the transport for a page load is settled up front with one idempotent `GET` of the tool list route, and after that only answers that prove the tool was never dispatched (`rest_no_route`, `asf_tool_not_found`, `rest_cookie_invalid_nonce`) may be repeated on admin-ajax. Anything else that reached the server, including a 5xx, a non-JSON body or a dropped connection, fails the step and returns `run_id` and `failed_step` so the run can be resumed. Do not "helpfully" add a retry here.

### Page Types (config `type` field)

Sections in the config array can declare a `type` which determines which view template is loaded:
- *(none)* → `standard-settings.php` — normal field-based settings
- `custom_page` → `custom-page.php` — arbitrary HTML content
- `action_page` → `action-page.php` — buttons that trigger server-side actions
- `import_page` → `import-page.php` — file upload/import UI
- `list_table` → `list-table.php` — tabular data display
- `dashboard` → `dashboard-page.php` — widget-based dashboard
- `form_builder` → `form-builder.php` — drag-and-drop form builder
- `extension_list_page` → `extension-list-page.php` — install/manage extensions

### AJAX Action Naming Convention

AJAX actions are namespaced by `option_name` or `page_slug`:
- `save_{option_name}` / `reset_{option_name}` — settings persistence
- `asf_tool_action_{page_slug}` — tool/action button handler
- `asf_content_pane_{page_slug}` — content pane loader
- `asf_temp_file_upload_{page_slug}` / `asf_temp_file_delete_{page_slug}` — import file handling

Registered tools are additionally reachable outside admin-ajax, on the product's own namespace and command:
- `GET|POST {rest_namespace}/tools[/<id>[/run]]` and `POST {rest_namespace}/tools/upload`
- `wp {cli_command} tool list|describe|run` (`run --format=json` and `--result-file=<path>` return the tool's result)

### WordPress Hooks

Key hooks fired by the framework:
- `ayecode_settings_framework_saved` — action after save (receives `$settings`, `$option_name`)
- `ayecode_settings_framework_reset` — action after reset
- `ayecode_settings_framework_defaults_installed` — action after `install_defaults()`
- `ayecode_settings_framework_sections_{page_slug}` — filter to inject/modify sections for a specific settings page (receives `$sections`, `$option_name`, `$page_slug`)
- `ayecode_settings_framework_labels` — filter to brand pages across plugins (receives `$labels`, `$page_slug`)
- `ayecode_settings_framework_allowed_header_icon_html` — filter for the header icon kses allowlist (receives `$allowed`, `$page_slug`)
- `asf_execute_tool_{page_slug}` — action for child class to handle custom tool actions
- `asf_render_content_pane_{page_slug}` — action for child class to handle custom content panes

### Key Implementation Notes

- **`is_connected()` and `is_member_active()` both return `true` hardcoded** with a `@todo remove after testing` comment — these need fixing before production use.
- Settings config is **lazy-loaded** via `get_config_raw()` to avoid overhead on non-settings admin pages.
- Alpine.js scripts get `defer` added automatically via `add_defer_to_alpine_scripts()` filter.
- Temporary import files are stored in `{uploads}/ayecode-sf-import-temp/{page_slug}/` and cleaned up daily via WP-Cron.
- The framework integrates with **AyeCode UI** (Bootstrap 5 WP wrapper) via the `aui_screen_ids` filter.

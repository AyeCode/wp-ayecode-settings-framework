# Changelog

All notable changes to the AyeCode Settings Framework will be documented in this file.

## [3.0.11-beta] — 2026-TBD
- An enhanced select or multiselect in a list table's edit form reads and saves the row being edited instead of the page's settings - FIXED
- Discarding changes clears the choices a multiselect no longer has - FIXED
- `action_button`: a handler can answer with `redirect_url` to send the user on, for an OAuth sign in - ADDED
- `action_button`: `input_fields` names settings whose values on screen are sent to the handler - ADDED
- `list_table`: a link can open a table on one of its status tabs with `#section=<id>&status=<status>` - ADDED
- `list_table`: a table with no `modal_config` logged two "Cannot read properties of undefined" errors in the console - FIXED
- `list_table`: `&search=` in the address hash after the section opens the table already searched - ADDED
- Dashboard: `chart` widget (line, bar and doughnut) with a `metrics` switch, a legend and a CSV download; the chart library is its own script (`ayecode-chart`, `AyeCode.Chart`) loaded only by a page with a chart widget - ADDED
- Dashboard: `periods` on the section gives one period switch for the whole page, with an optional custom date range, sent to every widget as `period`, `after` and `before` - ADDED
- Dashboard: `change_tone` on a stat draws its change in green or red - ADDED
- Dashboard: an answer that arrives after a newer request for the same widget is dropped, where a slow first answer could overwrite the period chosen after it - FIXED
- Setup wizard: `wizard_config.start_step` opens the wizard on a given step, and the `complete` template shows a step's `links` as buttons for what to do next - ADDED
- `list_table`: `table_config.server_side` asks the handler for one page at a time, with `page`, `per_page`, `search`, `orderby` and `order` in the request and `total` and `total_pages` in the answer; a column sorts only when marked `sortable`. Without the flag a table works as before - ADDED
- `list_table`: sorting a number column in descending order compared against the wrong value - FIXED
- `list_table`: a table with no edit modal and no row actions showed an Actions column with Edit and Delete buttons that did nothing - FIXED
- Dark mode: text in the main content area follows the color mode, where radio labels stayed dark on a dark background - FIXED
- Saving a settings screen that also has form builders sent every builder with the full field schema of each item, over 1 MB on a GeoDirectory post type, which a server with a 1 MB body limit refuses; builders are left out, as they have their own save, and keep their schemas after a settings save - FIXED
- `active_placeholder` on text and textarea fields: "Unexpected token 'if'" in the console and no placeholder filled in on focus - FIXED

## [3.0.10-beta] — 2026-12-22
- `Setup_Builder`: a `designs` key shows ready made designs below the ideas, re-ranked by their keywords as the description is typed, an earlier keyword weighing more; picking one opens a confirm panel with its preview, what it sets up and the place, and builds it through the generate tool with no planning wait - ADDED
- `Connect_Requirement`: the "needs this site connected" page shows no other plugins' admin notices, the way the setup wizard already does. BlockStrap's "Start from a design kit?" notice sat on top of it on a fresh install - FIXED
- Tools over REST with `all: true`: `blueprint_apply` ran the step after activating BlockStrap Blocks or switching theme in the same request, before that code was loaded, so the design was not applied. A step can now ask for a fresh request (`Tool_Result::require_fresh_request()`), and `Tool_Runner::run_all()` stops there outside WP-CLI - FIXED
- `Tool_Runner::run_all()` takes a step and run id to continue from, so `POST /tools/{id}/run` with `all: true`, `step` and `run_id` resumes a partial run instead of starting a new one - FIXED
- `POST /tools/{id}/run` answers with `complete`; while it is false, send `next_step` as `step` with the same `run_id` - ADDED
- `Blueprint_Rest_Controller`: a product with blueprints and a REST namespace gets `GET /blueprint/schema`, `POST /blueprint/apply` and `POST /blueprint/undo`, one route per operation with a typed schema, for the abilities bridge and any other caller - ADDED

## [3.0.9-beta] — 2026-12-18
- `Update_Channel`: WP Easy Updates reads its update channel as v3 on any site that loads this package, so an AyeCode plugin or theme installed by a setup wizard or an extensions screen comes from api.ayecode.io as its version 3 build from the first request. On a fresh install WP Easy Updates had not yet been told the channel, so BlockStrap came from WordPress.org as version 2 - FIXED
- `Connect_Requirement`: the screen that was blocked is remembered for the user, and the first admin screen after the site is connected sends them on to it once. A fresh install's setup wizard was otherwise never reached, as the connection ends on the AyeCode Connect screen. It gives way to AyeCode Connect's own demo import redirect - FIXED

## [3.0.8-beta] — 2026-12-18
- `Connect_Requirement`: the Install button puts the version 3 build of AyeCode Connect on the site from api.ayecode.io (`/v1/download/ayecode-connect`, no login needed), activates it and opens its screen. It used to open the WordPress installer, which fetched Connect 2 from WordPress.org, and Connect 2 cannot run beside a version 3 product. A failed install is explained on the page, with a link to download the zip by hand - FIXED
- `Connect_Requirement`: a site with AyeCode Connect below version 3 is asked to update it (the same install, over the older copy) before it can go on, and the requirement is only met with Connect 3 - ADDED
- The "Connect site" action of the extensions screen and the setup wizard installs Connect 3 the same way while a beta product is on the site - FIXED

## [3.0.7-beta] — 2026-12-18
- Extensions screen: 3.0.6-beta's install change is undone. Installing an add-on goes back to `ayecode_sf_pre_install_extension`, which WP Easy Updates answers, so the framework holds no store or licence details again; its folder lookup (`licensing.edd_slug`) is undone too, as the screen's items already carry the folder in `info.edd_slug` - FIXED
- Extensions screen: an installed plugin is found by its folder, so one whose main file is not named after its folder (Advanced Search) shows as installed and can be switched on and off - FIXED
- Extensions screen: the add-on list is asked for with `v3=1`; an item with no v3 build yet shows Coming soon in place of its switch, and themes that will not get a v3 are left out of the list by the API. Each item carries its id (`info.id`) for the install hook - ADDED

## [3.0.6-beta] — 2026-12-18
- `Connect_Requirement`: a beta product registers its admin pages, post types and taxonomies, and until the site is connected with AyeCode Connect and WP Easy Updates is active, each of those screens leads to one page that says what to do next (install, activate or connect). The frontend is not touched. It does nothing for a product whose version is not a pre-release, so it can never apply to a WordPress.org build. BETA ONLY, remove after v3 leaves beta - ADDED
- Extensions screen: installed add-ons showed as not installed, because the folder was looked for in `info.edd_slug` while the feed has it in `licensing.edd_slug`; installed plugins are now found by their folder, so a main file not named after its folder (Advanced Search) is found too, for status, activate and deactivate - FIXED
- Extensions screen: an add-on from the product's feed could never be installed (every one showed the premium popup). Every item, free or paid, now installs through `plugins_api`/`themes_api` with its item id and the product site, which WP Easy Updates answers from api.ayecode.io (v3 build on a v3 site, licence checked); the premium popup shows only when a paid item comes back with no download and no valid licence - FIXED

## [3.0.5-beta] — 2026-12-15
- Wizard "complete" step was unreadable in dark mode: the summary rows and upsell text now use colour mode aware classes - FIXED
- A wizard step can declare an `ajax_action`: Continue (and Complete Setup on a last field step) runs it with the step's field values through the tool action transport, shows a busy state, moves on when it succeeds and stays on the step with the error when it fails; a step without it is plain navigation as before - ADDED
- `Setup_Wizard::wizard_supports()` tells a product whether the loaded copy has `step_ajax_action` and `encoded_button_text`, so it can fall back on an older copy - ADDED
- Wizard fields showed "wizardData." wherever a label or description said "settings.": only the Alpine binding attributes of a rendered field are pointed at the wizard's data now, never its text - FIXED
- An apostrophe or a quote in an action button's `button_text` or `confirm_message` broke the button: both are written into the markup as encoded JavaScript strings - FIXED
- Dashboard widget period buttons: the first one has its rounded left corners back, and the ones not selected have a grey outline, matching the extensions filter - FIXED

## [3.0.4-beta] — 2026-12-14
- The admin script is versioned with the package version, not a fixed `1.2.0`, so a browser fetches it again after an update - FIXED
- Import directories under uploads get an `index.php` and an `.htaccess` that refuses requests, and an uploaded file's name carries a 20 character random part in place of 8 - CHANGED
- PHP 8.4 deprecation notice for the implicitly nullable `$framework` parameter of `System_Status_Handler` - FIXED
- Debug `console.log` calls are gone from the admin script, and the system status and connection checks write to the error log only with `WP_DEBUG` on - REMOVED
- Messages sent back by the extension, tool, upload and content pane handlers are translatable - FIXED
- Downloads no longer carry `docs/`, `CLAUDE.md`, the standards and AI rule files, `.github/`, `phpcs.xml.dist`, `.editorconfig` or `package-lock.json` - CHANGED
- A blueprint can set the number of posts on an archive page with `site.options.posts_per_page` (a whole number, 1 or more), undone with the rest of the run; the export writes it when the site is not on the WordPress default of 10 - ADDED
- Dashboard widgets can read their data from a REST route of the product (`source`, with `params`) through the shared `AyeCode.api` client, each on its own after the page has painted; `ajax_action` widgets keep working as before - ADDED
- Dashboard widget types `attention` (counts with a link each, and an all-clear line), `checklist` (steps with progress, hidden once finished), `activity`, `news` and `promo` (buttons, `hide_if_member`, `show_after` a checklist), and `stats` tiles take `description`, `change` and `url` and an optional `periods` switch - ADDED
- Dashboard widgets take `column` (`main` or `side`) for a two column page, `dismissible` and `dismiss_days`; a dismissal is stored per user through the new `POST ayecode/v3/dashboard/dismissals` route - ADDED
- Added the `Dashboard` class: `prepare_widgets()` keeps a dismissed promo, or one a member should not see, off the page, and `get_news_items()` reads a feed for a product's news route and caches it for twelve hours - ADDED
- `quick_links` links take `search` (opens the page's quick search) and `shortcut` (a hint such as Ctrl+K), `news` items show a picture (`image`, falling back to `image_full`), the `promo` card is solid in the primary color, and dashboard cards clip their corners - ADDED
- The quick search broke when two custom search links shared an address; results are now keyed by address and title - FIXED
- A page whose only section is a dashboard is drawn without the sidebar and without the box around the content - CHANGED
- WP-CLI `tool run` takes `--input=<json>`, the tool's arguments as one JSON object, so an argument named like a WP-CLI global flag (`prompt`, `context`, `user`) can be sent; a plain flag for the same argument wins, and `tool describe` names the arguments that need it - ADDED
- Blueprints add their blog posts only to a blog with nothing of the owner's on it: a blog holding only "Hello world!" has it moved to the trash first, and any other post means none are added, with one line in `skipped` - CHANGED
- `blueprint_validate` and a `blueprint_apply` dry run return `skipped` beside `plan`, and a section can leave itself out of a run before it starts with `left_out()` - ADDED
- Tools REST API: `POST /tools/{id}/run` declares its `args` argument (the options of the tool), which the handler read without it being in the route's schema, and `id` has a description; an ability made from the route can now pass a tool its options - FIXED
- Setup wizard and setup builder showed every step at once until the script started: the `[x-cloak]` rule is now printed with both screens, and a spinner shows until the script starts - FIXED
- Setup builder lost the typed description when connecting from the link under the input; it is kept for the return as it is from the offer - FIXED
- Setup builder shows an offer when the generate tool answers with `offer` (`items`, `connect`, `message`), on a pending answer or with the plan: connect and plan again as the site, see plans (`connect.plans_url`), or build without it; nothing is built until the choice is made, and a description typed before leaving to connect is restored on return - ADDED
- `is_connected()` and `is_member_active()` returned true for every site, a testing shortcut; they report the real AyeCode Connect and membership state again - FIXED
- Setup builder `connect` takes a `label` for the words of the connect link under the input; empty keeps "Connect site" - ADDED
- Settings pages no longer paint light and then switch to dark: the saved theme is applied as the page is parsed instead of waiting for Alpine - FIXED
- Settings, wizard and setup builder pages open light unless dark was chosen with the toggle; the operating system preference is no longer followed - CHANGED
- Added `posts` to blueprints: up to 20 blog posts with title, slug, content, excerpt, date, categories, tags and a featured image, created as published posts by Blueprint_Posts_Section (priority 35); a post whose slug exists is left alone, and undo removes the posts, their images and the terms the run created - ADDED
- Added Blueprint_Media, which downloads a blueprint image into the media library from the hosts on the new ayecode_blueprint_image_hosts filter only; an image that cannot be had leaves its post without one and is noted in skipped - ADDED
- blueprint_export writes the newest published blog posts, with the new `posts` argument (default and most 20, 0 for none), and takes a `reviews` argument (default true) that it passes to products so they can leave reviews out - ADDED
- Added Blueprint_Run::site_has_demo_posts(), a cached answer to whether any blog post still carries a blueprint run's stamp - ADDED
- Added the blueprint `design` key, a builder neutral slot for the look of a site, applied by Blueprint_Design_Section through the ayecode_blueprint_apply_design filter and undone through the ayecode_blueprint_undo_design action - ADDED
- `theme.kit` in a blueprint is deprecated: it is read as `design` for the blockstrap builder - CHANGED
- Removed the ayecode_blueprint_apply_kit action, which nothing listened to. Use ayecode_blueprint_apply_design - REMOVED
- Added `design_page` to blueprint pages: the page's content comes with the design, and the page is not created when the design was not applied - ADDED
- Added the blueprint_export tool and Blueprint_Exporter::export(), which write a site's title, pages and menus as a blueprint and collect each product's part through the ayecode_blueprint_export filter. Registered only where AYECODE_BLUEPRINT_EXPORT is true - ADDED
- `wp <product> tool run` takes --format=json and --result-file=<path> to return the tool's result, and accepts JSON for object and array arguments - ADDED
- blueprint_undo takes `keep`, a list of sections whose work stays on the site - ADDED
- blueprint_apply hands back after a step that activated a plugin or switched theme, so the next step runs with that code loaded - CHANGED
- A blueprint menu item `url` that starts with / is joined to the site's home address - ADDED
- A blueprint `site.options.posts_page` is skipped with a note when the site has no static front page and the blueprint sets none, instead of switching the site to a static front page that does not exist, which took the theme's front page template off the home page - FIXED
- `wp <product> tool run --file=<path>` deletes the copy it made of the file once the run is over, instead of leaving it in uploads until the daily clean up - FIXED
- A blueprint page was taken as already there when a media file with no parent had the same slug, so the page was not created and menu items pointed at the file - FIXED
- Setup builder progress shows Planning and Building stages, a bar that keeps moving while the plan is written, the plan summary, the item in hand and a time hint - CHANGED
- Blueprint sections can set a weight per unit and name their units; apply reports weighted progress and the item being worked on as `detail` - ADDED
- Setup builder reads optional `plan_progress` and `plan_stage` from a pending generate answer, and `summary` from the plan - ADDED
- Setup builder can offer AyeCode Connect, as a line under the input and as a button on errors the product says a connected site would not get - ADDED
- blueprint_undo takes `all` to remove every run of a product, newest first - ADDED
- Setup builder removes what earlier runs created before building again, so two builds never mix, and Start over removes every run - FIXED
- An earlier blueprint run is the latest again once the newer one is undone, so it can still be removed - FIXED
- Added placeholder_image to the image field: shows the default image while nothing is selected, without saving it - ADDED
- Image field previews inside a group now show the selected image - FIXED
- Removing a saved image and saving now clears it instead of reporting that nothing changed - FIXED
- Notifications no longer cover the save bar on settings pages - FIXED
- Fields inside an accordion on a settings page now save, use their defaults and count as unsaved changes - FIXED
- Discarding changes no longer loses the preview of an image saved on a page that loaded with none - FIXED
- Image field preview box follows dark mode - FIXED
- Setup wizard and builder pages cover the whole window when a host replaces the WordPress admin menu and toolbar with its own - FIXED
- Added the ayecode_blueprint_done_url filter: blueprint_apply returns done_url so a product can send people to an address the blueprint itself changed - ADDED
- Setup_Builder waits for a generate tool that answers pending: it asks again with the request_id, no faster than every 2 seconds, and sends timed_out after 5 minutes - ADDED
- Changed the blueprint image definition to accept external images (a leading # on the address) with their width, height and smaller sizes, plus title and caption - CHANGED
- Added Setup_Builder, a one-screen setup page type: one question, one input, ideas that fill it in, an optional design choice and one button that builds and leaves for the result - ADDED
- Added blueprint sections for plugins and themes, installing from WordPress.org only what a product allows through ayecode_blueprint_allowed_plugins and ayecode_blueprint_allowed_themes - ADDED
- Added the ayecode_blueprint_applied and ayecode_blueprint_undone actions - ADDED
- Changed the wizard's connect and membership refresh calls to a shared service used by the wizard and the builder - CHANGED
- Added review edits to blueprints: blueprint_apply accepts options.set and options.exclude, applied on the server before validation, with the ayecode_blueprint_edited filter for products to tidy up - ADDED
- Added docs/dev/setup-builder.md - ADDED
- Changed the wizard's full-page takeover styles to a shared partial used by the wizard and the builder - CHANGED
- Changed blueprint users to always be created as subscribers; the role key is removed from the schema - CHANGED
- Changed blueprint menu links to accept http and https addresses only - CHANGED
- Added blueprints: a JSON document describing a site that the framework validates, applies in batches, records and can undo, run from the admin UI, REST and WP-CLI - ADDED
- Added the blueprint_schema, blueprint_validate, blueprint_apply and blueprint_undo tools, registered for a product with Blueprint_Registry::enable() - ADDED
- Added Blueprint_Section_Interface and Abstract_Blueprint_Section so a product adds its own sections, and Blueprint_Registry::register_schema() for its part of the schema - ADDED
- Added generic blueprint sections for users, pages, site options and menus - ADDED
- Added schemas/blueprint.schema.json, the product neutral base schema - ADDED
- Added docs/dev/blueprints.md - ADDED
- Fixed action_page and tool_page always rendering the footer action button; it is hidden when the section declares no ajax_action, so a page built from action_button fields no longer shows a dead button - FIXED
- Fixed a failed tool step being replayed over admin-ajax after the REST route had already run it, which could duplicate the work; only answers that prove the tool was never dispatched now fall back - FIXED
- Changed the admin tool transport to be settled up front with one idempotent request, so a blocked REST API is found before any work starts rather than mid-run - CHANGED
- Added run_id and failed_step to a failed tool step so a stopped run can be resumed instead of restarted - ADDED
- Added a tools layer so a product registers tool classes once and the framework runs them from the admin UI, a REST route and WP-CLI - ADDED
- Added Tool_Interface, Abstract_Tool, Tool_Request, Tool_Result, Tool_Registry and Tool_Runner for writing and running tools - ADDED
- Added per-product REST routes for listing, describing, running and uploading files to tools, on the product's own namespace - ADDED
- Added a per-product WP-CLI command (wp {command} tool list|describe|run) with argument mapping, file staging and a progress bar - ADDED
- Added a bridge so an action button or action page whose ajax_action matches a registered tool runs that tool, leaving unregistered actions on the existing hook - ADDED
- Added server-side run state so batched tools carry their total and returned extras between steps without the client echoing them - ADDED
- Added a REST transport for tool actions in the admin, with a transparent nonce retry and an automatic fallback to admin-ajax - ADDED
- Added Tool_Request::get_file_path() to resolve a staged import file safely from any context - ADDED
- Fixed settings save and reset verifying only the nonce; they now also check the page capability - FIXED
- Changed the temp import upload to one shared implementation used by the admin uploader, the REST route and the CLI --file flag - CHANGED
- Added docs/dev/tools.md covering the tool contract, registration, REST routes, WP-CLI and migration - ADDED
- Added tools references to the README, the page setup docs and the wizard task step docs, and recorded the tools layer and the no-replay transport rule in CLAUDE.md - ADDED
- Fixed the action_page docs documenting generated files as exported_files; the response key the page reads is file - FIXED
- Fixed the demo settings example reading AYECODE_SF_IMPORT_TEMP_DIR as a class constant, which fatalled the AJAX importer - FIXED
- Added list_table table_config.can_create flag to hide the Add New button while keeping the edit modal - ADDED
- Fixed tool_page rendering the standard settings view instead of the action page view - FIXED
- Split docs/section-types.md into per-type docs under docs/dev/sections/ with detailed examples - CHANGED
- Moved all documentation under docs/dev/ so the AI docs scanner picks it up - CHANGED
- Fixed docs documenting the icon field as type 'icon'; the registered type is 'font-awesome' - FIXED
- Fixed docs listing unsupported accordion panel 'open' and 'description' parameters - FIXED
- Added action_button toggle_config to the field types docs - ADDED
- Fixed docs claiming a `desc` alias for the field `description` key; no such alias exists - FIXED
- Fixed action_page and import_page docs reading the handler payload from `data`; action-style sections post it as `input_data` - FIXED
- Added a request payload key table to the section docs covering `input_data`, `data` and `params` - ADDED
- Fixed multi-step action docs implying that omitting `next_step` ends the loop; `progress` must reach 100 - FIXED
- Added the tool action handler contract to the action_button field docs - ADDED
- Added action_button support to Setup_Wizard steps so batched server tasks reuse the existing tool action pipeline - ADDED
- Added wizard navigation locking while a batched action is running so a job cannot be abandoned mid-run - ADDED
- Changed the actions service to resolve its localized object, field lookup and data model from the host component so the wizard can share it - CHANGED
- Added a batched migration step to the wizard example demonstrating the action_button task pattern - ADDED
- Added a Long-Running Task Steps section to the wizard docs - ADDED
- Fixed the wizard header not rendering page_title, leaving step titles to name the wizard; it now shows the title badge like the settings header - FIXED
- Fixed wizard_config.product_name being documented but never rendered; the wizard header now uses it, falling back to plugin_name - FIXED
- Added a header_icon property so the icon has its own slot instead of being packed into plugin_name - ADDED
- Added the ayecode_settings_framework_allowed_header_icon_html filter for extending the header icon allowlist - ADDED
- Removed the hardcoded wand icon from the wizard header; both headers now render header_icon only, with no default - REMOVED
- Fixed the wizard header page title badge rendering at almost the same size as the title; an absolute font size was overriding the badge's own relative sizing - FIXED
- Fixed the admin menu reading page_title and menu_title directly while the header used accessors, so overriding a getter only took effect in one place - FIXED
- Added a get_labels() method as the single place to declare header icon, plugin name, page title and menu title, so translatable labels no longer need a constructor or duplicate property - ADDED
- Added the ayecode_settings_framework_labels filter so one plugin can brand every page it registers, including pages registered by its addons - ADDED
- Added get_parent_slug() and get_capability() accessors; both were read as raw properties so they could not be computed or filtered - ADDED
- Changed all parent_slug and capability read sites to use the accessors - CHANGED
- Fixed the wizard example declaring its labels twice, as get_labels() and as accessor overrides - FIXED
- Fixed the README documenting a constructor-argument API the abstract class does not have - FIXED
- Added a documentation index to the README; docs/dev/ was not linked from anywhere - ADDED
- Fixed admin notices from other plugins stacking above the wizard and pushing the layout down the page - FIXED
- Fixed the wizard and settings headers rendering the name and icon differently; both now share a single header-identity partial - FIXED
- Fixed the wizard header having no h1 element - FIXED
- Changed Setup_Wizard to resolve wizard_config.product_name through get_plugin_name(); get_wizard_product_name() is now an alias - CHANGED
- Fixed the wizard card sitting under the header instead of centering; the content area never claimed the height the header left - FIXED
- Fixed the wizard step indicator being centered in the leftover space rather than the header, so a long product name pushed it off center - FIXED
- Changed the wizard step indicator to hide below the md breakpoint, where it can no longer shrink to fit - CHANGED
- Removed dead bg-secondary-subtlex and bg-warning-subtlex classes from the wizard layout - REMOVED
- Changed the settings header icon spacing from me-2 to me-1 - CHANGED
- Changed the bundled examples to declare all labels through get_labels() instead of properties - CHANGED
- Added docs/dev/page-setup.md covering class properties, header slots and translatable names; the wizard docs now point at it instead of duplicating - ADDED

## [3.0.3-beta] - 2026-05-15
- Added filters for filtering settings - ADDED
- 
## [3.0.2-beta] - 2026-04-23
- Slight refactor and CLAUDE.md file added - CHANGED
- Refactored loading to the new AyeCode package standards - CHANGED

## [3.0.1-beta] - 2026-04-08
- Added default reset_settings button functionlaity - ADDED
- Added confirmation dialogs for action_button field type - ADDED

## [3.0.0-beta] - 2026-04-07
- Initial beta release


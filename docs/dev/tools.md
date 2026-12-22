# Tools

A **tool** is one unit of server-side work written once and run from three places: an action button or action page in the admin UI, a REST route on your product's own namespace, and WP-CLI.

Before tools, the same job had to be written as an `asf_execute_tool_{page_slug}` handler that read `$_POST` and called `wp_send_json_success()`. That handler only ever worked from the browser. A tool is a class with a schema and a typed result, so the framework can drive it from anywhere.

Registering tools is **opt-in**. A page that registers nothing keeps working exactly as it does today, on admin-ajax, through the existing hook. See [Migrating an existing handler](#migrating-an-existing-handler).

## The contract

### `Tool_Interface`

```php
interface Tool_Interface {
    public function describe(): array;
    public function args_schema(): array;
    public function run( Tool_Request $request ): Tool_Result;
}
```

**`describe()`** returns the tool's metadata:

| Key | Type | Meaning |
| --- | --- | --- |
| `name` | string | Human readable title. |
| `action` | string | The tool action id, matching the registry key. |
| `description` | string | One line summary. |
| `group` | string | Grouping key, used to filter listings. |
| `batched` | bool | True when the tool runs over multiple steps. |
| `produces_file` | bool | True when a run can return a downloadable file. |
| `requires_file` | bool | True when the tool needs an uploaded file first. |
| `cli` | bool | False to hide the tool from WP-CLI. |

**`args_schema()`** returns arguments in WordPress REST args format, keyed by argument name. Anything `register_rest_route()` accepts works here: `type`, `default`, `required`, `enum`, `minimum`, `maximum`, `items`, `format`, `description`.

Arguments are validated with `rest_validate_value_from_schema()` and sanitized with `rest_sanitize_value_from_schema()` before `run()` sees them, and anything the schema does not declare is dropped. A tool that returns an **empty** schema opts out of that and receives the caller's input as-is, which is what the legacy handlers always did — such a tool must sanitize its own arguments. Declare a schema wherever you can.

**`run()`** does one step of work and returns a `Tool_Result`.

### `Abstract_Tool`

Extend this rather than implementing the interface directly. It gives you `describe()` built from protected properties, an empty `args_schema()`, and `done()`, `step()` and `failed()` helpers.

```php
use AyeCode\SettingsFramework\Abstract_Tool;
use AyeCode\SettingsFramework\Tool_Request;
use AyeCode\SettingsFramework\Tool_Result;

class Clear_Cache_Tool extends Abstract_Tool {

    protected $name        = 'Clear cache';
    protected $action      = 'clear_cache';
    protected $description = 'Empties the object and transient caches.';
    protected $group       = 'maintenance';

    public function args_schema(): array {
        return array(
            'scope' => array(
                'type'    => 'string',
                'enum'    => array( 'all', 'transients' ),
                'default' => 'all',
            ),
        );
    }

    public function run( Tool_Request $request ): Tool_Result {
        $cleared = my_plugin_clear_cache( $request->get_arg( 'scope' ) );

        return $this->done( sprintf( 'Cleared %d items.', $cleared ) );
    }
}
```

### `Tool_Request`

The validated request handed to `run()`. It never exposes superglobals.

| Getter | Returns |
| --- | --- |
| `get_id()` | The tool id. |
| `get_args()` / `get_arg( $key, $default )` / `has_arg( $key )` | Validated, sanitized arguments. |
| `get_step()` | Step index, `0` on the first call. |
| `get_total()` | Total items for this run, as reported by an earlier step. |
| `get_run_id()` | The id tying every step of one run together. |
| `get_context()` | `ui`, `rest` or `cli`. |
| `is_ui()` | True when the run came from the admin UI. |
| `get_product()` | The product key the tool is registered under. |
| `get_page_slug()` | The settings page the run started from; empty for REST and CLI. |
| `get_file_path( $filename = null )` | Resolves a temp upload filename to a path on disk, `''` when missing or unsafe. Defaults to the `import_filename` argument. |

### `Tool_Result`

```php
Tool_Result::done( string $message, array $data = [] );
Tool_Result::step( string $message, int $next_step, int $processed, int $total, array $data = [] );
Tool_Result::failed( string $message, string $code = 'tool_failed' );
```

- **`done()`** always reports `progress => 100`, which is what stops the client loop.
- **`step()`** computes `progress` from `$processed / $total` and caps it at 99, so a mid-run step can never accidentally end the run.
- **`failed()`** ends the run and surfaces the message to the user.
- A `file` key inside `$data` is lifted out into the result's file slot: `array( 'url' => ..., 'name' => ..., 'size' => ... )`.
- Every other key in `$data` is an **extra**. Extras are returned to the client at the top level of the response, and the framework hands them back to the next step automatically (see below).
- **`require_fresh_request()`** on a `step()` says the next step must run in a new PHP request, because this one activated a plugin or switched theme whose code it never loaded. `Tool_Runner::run_all()` stops there outside WP-CLI. A client that sends every step as its own request needs to do nothing. `blueprint_apply` uses it.

```php
$result = $this->step( 'Installing the theme', $step + 1, $done, $total );

return $theme_switched ? $result->require_fresh_request() : $result;
```

`to_array()` produces the wire format: extras, then `success`, `message`, `progress`, `next_step`, `total`, `file`, `run_id`, and `code` on failure.

## Registration

Register the product once, then its tools. Do this on `plugins_loaded` or later.

```php
use AyeCode\SettingsFramework\Tool_Registry;

add_action( 'plugins_loaded', function () {
    if ( ! class_exists( '\AyeCode\SettingsFramework\Tool_Registry' ) ) {
        return;
    }

    Tool_Registry::register_product( 'geodirectory', array(
        'rest_namespace' => 'geodirectory/v2',   // omit to skip the REST routes
        'capability'     => 'manage_options',    // default
        'cli_command'    => 'geodir',            // gives `wp geodir tool ...`, omit to skip CLI
        'page_slugs'     => array( 'gd-settings' ), // settings pages this product owns
    ) );

    Tool_Registry::register( 'geodirectory', 'clear_cache', Clear_Cache_Tool::class );
    Tool_Registry::register( 'geodirectory', 'import_posts', new Import_Posts_Tool() );
} );
```

A class name is instantiated lazily on first use; an instance is used as given.

| Method | Purpose |
| --- | --- |
| `register_product( $product, $meta )` | Declares the product and its surfaces. |
| `register( $product, $id, $class_or_instance )` | Adds a tool. Implies `register_product()` with defaults if the product is new. |
| `all( $product )` | Every tool instance, keyed by id. |
| `get( $product, $id )` | One instance, or `null`. |
| `has( $product, $id )` | Whether the tool exists. |
| `products()` | All registered product keys. |
| `product_for_page( $page_slug )` | The product owning a settings page, or `''`. |
| `meta( $product )` / `meta_value( $product, $key, $default )` | Product metadata. |
| `capability( $product )` | The capability tool routes check. |
| `default_page_slug( $product )` | The first registered page slug, used as the upload target. |

`page_slugs` is what ties a settings page to its tools. Without it the admin bridge cannot find the product and the page keeps using its legacy handlers.

## Batched runs and run state

A batched tool returns `step()` until the work is done. The framework generates a `run_id` on step `0` and stores the run's `total` plus every returned extra in a transient (`asf_tool_run_{run_id}`, one hour). Later steps get them back automatically, so the client never has to echo state and cannot tamper with it: state written by the tool is merged in **after** schema validation and wins over anything the client sends.

```php
public function run( Tool_Request $request ): Tool_Result {
    $step = $request->get_step();

    if ( 0 === $step ) {
        $ids = $this->collect_ids();
        set_transient( 'my_plugin_queue', $ids, HOUR_IN_SECONDS );

        return $this->step( 'Found ' . count( $ids ) . ' records', 1, 0, count( $ids ), array(
            'batch_key' => 'my_plugin_queue', // comes back on every later step
        ) );
    }

    $key       = $request->get_arg( 'batch_key' );
    $total     = $request->get_total();
    $processed = $this->process_batch( $key, $step );

    if ( $processed >= $total ) {
        return $this->done( sprintf( 'Imported %d records.', $total ) );
    }

    return $this->step( sprintf( 'Imported %d of %d', $processed, $total ), $step + 1, $processed, $total );
}
```

`Tool_Runner::run_all()` drives the loop server-side, which is how the CLI and the REST `all` flag work. It stops early when its time budget is spent, or (outside WP-CLI) after a step that asked for a fresh request, and returns a partial result carrying `next_step` and `run_id` so the caller can resume. Its last two parameters, `$step` and `$run_id`, continue that run instead of starting a new one.

## REST routes

Registered on the product's own namespace when `rest_namespace` is set. Every route checks `current_user_can( <product capability> )`.

| Route | Method | Body | Returns |
| --- | --- | --- | --- |
| `/{ns}/tools` | GET | `?group=` | Array of `describe()` plus an `args` schema and `id`. |
| `/{ns}/tools/<id>` | GET | | One tool's description and schema. |
| `/{ns}/tools/<id>/run` | POST | `step`, `run_id`, `args`, `all` | `to_array()` plus `id` and `complete`. |
| `/{ns}/tools/upload` | POST | multipart `import_file`, optional `page_slug` | `import_filename`, `size`, `mime`. |

Every run answer has `complete`. While it is false, call again with `next_step` as `step` and the same `run_id`; the `args` need not be sent again. That holds with `all` too: `all` runs as many steps as fit in about 20 seconds, and stops sooner after a step that asked for a fresh request, so a caller loops on `complete` either way.

Blueprints also have routes of their own, one per operation with a typed schema: see [blueprints.md](blueprints.md#the-rest-routes).

Errors: `asf_tool_not_found` (404), schema failures (400, standard `rest_*` codes), `asf_tool_failed` (500, with the full result under `data`), `asf_tool_forbidden` (401/403).

```bash
# List
curl -u admin:APP_PASSWORD https://example.com/wp-json/geodirectory/v2/tools

# Run a whole batched job in one request
curl -u admin:APP_PASSWORD -X POST \
  https://example.com/wp-json/geodirectory/v2/tools/import_posts/run \
  -H 'Content-Type: application/json' \
  -d '{"args":{"overwrite":true},"all":true}'

# ...and while it answers "complete": false, continue it
curl -u admin:APP_PASSWORD -X POST \
  https://example.com/wp-json/geodirectory/v2/tools/import_posts/run \
  -H 'Content-Type: application/json' \
  -d '{"all":true,"step":14,"run_id":"e5db1a99d85e4ef58a140671f6d0e8d5"}'

# Or step through it
curl -u admin:APP_PASSWORD -X POST \
  https://example.com/wp-json/geodirectory/v2/tools/import_posts/run \
  -H 'Content-Type: application/json' \
  -d '{"args":{"overwrite":true},"step":2,"run_id":"e5db1a99d85e4ef58a140671f6d0e8d5"}'

# Upload a file, then feed it to a tool
curl -u admin:APP_PASSWORD -X POST \
  https://example.com/wp-json/geodirectory/v2/tools/upload \
  -F 'import_file=@./posts.csv'
```

Uploads are validated exactly as the browser uploader validates them (`.csv` and `.json` only) and land in the same per page temp directory, so a file uploaded over REST can be imported from the admin UI and the other way round.

## WP-CLI

Registered as `wp {cli_command} tool` when `cli_command` is set.

```bash
wp geodir tool list [--group=<group>] [--format=<format>]
wp geodir tool describe <id> [--format=<format>]
wp geodir tool run <id> [--<arg>=<value>...] [--input=<json>] [--file=<path>] [--single-step] [--step=<n>] [--run_id=<id>] [--yes] [--format=json] [--result-file=<path>]
```

- Flags are mapped onto `args_schema()`; both `--my_arg` and `--my-arg` are accepted. Flags the schema does not declare are ignored, so a typo cannot become an argument.
- `--file` copies a local file into the temp directory under the same validation as an upload and passes it as `import_filename`.
- `run` drives the tool to completion with a progress bar for batched tools, and no time budget.
- `--single-step` runs one step and prints the `--step` / `--run_id` needed to resume.
- `--yes` skips the confirmation prompt.
- An argument the schema types as `object` or `array` takes JSON: `--options='{"sample_listings":false}'`. An `array` also takes a comma separated list: `--keep=design,theme`.
- `file`, `single-step`, `step`, `run_id`, `yes`, `format`, `result-file`, `group` and `input` belong to the command. A tool argument with one of those names cannot be set with a flag.
- `--input=<json>` carries the tool's arguments as one JSON object of name to value. Values are already typed, so they go to the schema check as they are. A name the schema does not declare is an error, as is anything that is not a JSON object. An argument given both ways takes the flag's value.

```bash
wp geodir tool run import_posts --file=./posts.csv --overwrite=1 --yes
```

### Arguments named like a WP-CLI flag

WP-CLI takes its global flags for itself before a command sees them: `--prompt`, `--context`, `--user`, `--url`, `--path`, `--debug`, `--quiet` and the rest. A tool argument with one of those names never arrives as a flag (`--prompt="..."` is silently dropped, `--context='{...}'` stops WP-CLI with "Unknown context"). Send it with `--input`:

```bash
wp geodir tool run blueprint_generate --input='{"prompt":"Dog friendly cafes in Glasgow","context":{"location":"Glasgow"}}' --yes
```

`tool describe <id>` names the arguments of a tool that have to be sent this way. The list of global flags is read from WP-CLI itself, so it follows the version installed. Do not rename an argument to get around a clash: REST, the admin screens and the abilities send the same names.

### Reading the result

By default `run` prints a progress bar and a `Success:` line, which says nothing about what the tool returned. Two flags hand back the result itself, `Tool_Result::to_array()`, the same shape the REST route answers with:

| Flag | Does |
|---|---|
| `--format=json` | Prints the final result as one line of JSON on stdout and nothing else: no progress bar, no step messages, no `Success:` line, no `File:` line. |
| `--result-file=<path>` | Writes the same JSON to the path, pretty printed. Works with or without `--format`. |

- The final result is the last step's. Extras the tool returned sit at the top level beside `success`, `message`, `progress`, `next_step`, `total`, `file` and `run_id`.
- The exit code is 0 when `success` is true. On a failure the JSON is still printed and written, with `success: false`, `message` and `code`, and the command exits 1.
- A paused `--single-step` run prints that step's JSON the same way, with `next_step` and `run_id` to resume from.
- Without `--format=json` the output is unchanged, plus a `Result: <path>` line when `--result-file` is given.

**Scripts should read the file, not stdout.** PHP notices and deprecation lines can reach stdout on some setups, and one of them is enough to break a pipe into `jq`.

```bash
wp geodir tool run blueprint_apply --file=site.json --yes --result-file=/tmp/apply.json
jq '.success, .created, .skipped' /tmp/apply.json
```

## The admin UI

Nothing changes in your section or field config. An `action_button` field or an `action_page` still declares `ajax_action`; when that name matches a registered tool for the page's product, the framework runs the tool instead of firing the legacy hook.

The browser prefers the REST route when the product has a `rest_namespace` (the framework localizes `tools_rest_url` and `rest_nonce` for those pages) and uses admin-ajax otherwise.

**A step is never run twice.** A tool step is not idempotent in general, so the framework will not repeat one on the other transport hoping for a better answer. Which transport a page load uses is settled before any work starts, with one `GET` of the tool list route: that route only reads `describe()`, so it is safe to call and safe to have fail. If it does not answer as expected, because the REST API is blocked by a firewall or a security plugin, or the rewrite rules are broken, the page load uses admin-ajax from the start. The result is cached for the page load, so it costs one request.

After that:

- A stale REST nonce is refreshed once from `admin-ajax.php?action=rest-nonce` and the request is retried. WordPress rejects it at authentication, so the tool never ran.
- `asf_tool_not_found` falls back to admin-ajax for that request only, which is how a legacy action on a migrated page still reaches its hook. The framework answered before dispatching anything.
- **Anything else that reached the server fails the step.** A 5xx, a gateway error page, a PHP fatal, a dropped connection: the framework cannot tell whether the work was done, so it reports a failure instead of repeating it. The result carries `code: 'asf_tool_transport_failed'`, the `run_id` and the `failed_step`, so the run can be resumed rather than restarted:

  ```bash
  wp geodir tool run <id> --single-step --step=<failed_step> --run_id=<run_id>
  ```

A user can always press the button again, which the framework cannot prevent. Where a step can be keyed on something natural, it is still worth making it tolerate a repeat.

## Migrating an existing handler

Before:

```php
add_action( 'asf_execute_tool_' . $this->page_slug, array( $this, 'handle_tool_action' ), 10, 2 );

public function handle_tool_action( $tool_action, $post_data ) {
    if ( 'clear_cache' !== $tool_action ) {
        return;
    }

    $input = json_decode( wp_unslash( $post_data['input_data'] ?? '{}' ), true );
    $scope = sanitize_text_field( $input['scope'] ?? 'all' );

    wp_send_json_success( array( 'message' => 'Cleared.', 'progress' => 100 ) );
}
```

After: move the body into a `Tool_Interface::run()`, declare `scope` in `args_schema()` so the sanitizing is done for you, return `$this->done( 'Cleared.' )`, and register the class under the same `clear_cache` id. The button's `ajax_action` does not change.

The legacy hook still fires for every action that is **not** registered, so a page can be migrated one tool at a time.

## Related docs

- [field-types.md](field-types.md) — the `action_button` field
- [sections/action-page.md](sections/action-page.md) — action pages
- [sections/import-page.md](sections/import-page.md) — import pages
- [wizard-docs.md](wizard-docs.md) — action steps in a `Setup_Wizard`

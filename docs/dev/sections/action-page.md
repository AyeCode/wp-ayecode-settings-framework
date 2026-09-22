# `action_page`

A full page built around a single server-side action. It renders any input fields you define, then a primary button that fires one AJAX action. The standard settings save bar is hidden — the button *is* the action. Supports progress reporting and returning generated files for download.

[← Back to index](README.md)

## Parameters

- All [common parameters](README.md#common-section-parameters)
- **`type`** => `'action_page'` (required)
- **`ajax_action`** (string, required for a page-level action) — Tool action fired when the footer button is clicked. Omit it when the page has no page-level action; see [Pages with no page-level action](#pages-with-no-page-level-action).
- **`button_text`** (string, required with `ajax_action`) — Action button label. Defaults to "Run Action".
- **`button_class`** (string, optional) — Bootstrap button class (e.g. `'btn-success'`, `'btn-danger'`). Defaults to `'btn-primary'`.
- **`fields`** (array, optional) — Input fields for the action, same format as standard [field types](../field-types.md). Fields support `show_if`.

> `tool_page` is an alias of `action_page` with identical behaviour and parameters — see [tool-page.md](tool-page.md).

## Behaviour

- Clicking the button calls your `asf_execute_tool_{page_slug}` handler with the field values.
- While running, the button shows a spinner and "Processing…", and is disabled.
- A success/error message and an optional progress bar render next to the button.
- These sections are **excluded from the normal settings save** — persist anything you need from within the AJAX handler.

## Pages with no page-level action

The footer, meaning the button, its status message, its progress bar and its Generated Files list, only renders when the section declares an `ajax_action`. All of it is driven by the page-level action, so a page that has none renders its fields and nothing else.

That is the shape to use when a page is a set of independent jobs rather than one: drop `ajax_action` and `button_text` from the section, and give each job its own [`action_button`](../field-types.md#action_button) field, in its own `group` if you want them carded separately. Each button keeps its own message and progress bar.

```php
array(
    'id'     => 'dummy_data',
    'name'   => 'Dummy Data',
    'icon'   => 'fa-solid fa-flask',
    'type'   => 'action_page',
    // No ajax_action and no button_text: every action on this page is a field.
    'fields' => array(
        array(
            'id'     => 'places_group',
            'type'   => 'group',
            'label'  => 'Places',
            'fields' => array(
                array(
                    'id'          => 'places_count',
                    'type'        => 'select',
                    'label'       => 'How many',
                    'options'     => array( '10' => '10', '50' => '50' ),
                    'default'     => '10',
                ),
                array(
                    'id'           => 'install_places',
                    'type'         => 'action_button',
                    'label'        => 'Sample places',
                    'button_text'  => 'Install',
                    'ajax_action'  => 'install_dummy_places',
                ),
            ),
        ),
    ),
)
```

Keep `type => 'action_page'` even with no page-level action. Dropping the type makes it a standard settings section, and any sibling field with a default then counts as an unsaved change and raises the save bar.

## Example

```php
array(
    'id'           => 'importer_tool',
    'name'         => 'Data Importer',
    'description'  => 'Import data from an external source.',
    'icon'         => 'fa-solid fa-bolt',
    'type'         => 'action_page',
    'button_text'  => 'Run Import',
    'button_class' => 'btn-success',
    'ajax_action'  => 'run_importer_action',

    'fields' => array(
        array(
            'id'          => 'import_source_url',
            'type'        => 'url',
            'label'       => 'Source URL',
            'description' => 'URL of the data to import',
        ),
        array(
            'id'      => 'overwrite_existing',
            'type'    => 'toggle',
            'label'   => 'Overwrite Existing',
            'default' => false,
        ),
    ),
)
```

## Handler

```php
public function handle_tool_action( $tool_action, $post_data ) {
    if ( 'run_importer_action' !== $tool_action ) {
        return;
    }

    // Field values from this page arrive JSON-encoded under 'input_data'.
    $input = json_decode( wp_unslash( $post_data['input_data'] ?? '{}' ), true );
    $url   = esc_url_raw( $input['import_source_url'] ?? '' );

    // ... do the work ...

    wp_send_json_success( array( 'message' => 'Import complete.' ) );
}
```

## Progress (multi-step actions)

Return `progress` and `next_step` to keep the action running; the button stays in its processing state and the progress bar advances. The request posts a `step` integer starting at `0`, and whatever you return as `next_step` comes back as the next request's `step`.

```php
// Intermediate step:
wp_send_json_success( array( 'message' => 'Processing batch 2…', 'progress' => 40, 'next_step' => 2 ) );

// Final step:
wp_send_json_success( array( 'message' => 'Done!', 'progress' => 100 ) );
```

The loop stops when `progress` reaches `100`, when `next_step` is explicitly `null`, or on `wp_send_json_error()`. **Always return `progress => 100` on the final step** — simply omitting `next_step` while `progress` is still below 100 leaves the loop running and re-requests with an undefined step.

## Returning generated files

If your action produces a downloadable file (an export, a report), return it under `file` and the page adds it to a "Generated Files" list with a download link. One file per response: a batched action that returns a `file` on several steps builds the list up as it goes.

```php
wp_send_json_success( array(
    'message'  => 'Export complete.',
    'progress' => 100,
    'file'     => array(
        'name' => 'export-2026-07-01.csv',
        'size' => '12 KB',
        'url'  => $download_url,
    ),
) );
```

All three keys are used: `name` and `size` are displayed, `url` is the download target.

## Backing the page with a registered tool

Instead of an `asf_execute_tool_{page_slug}` handler, the action can be a registered tool class. The section config does not change, and the same action then also runs over REST and from WP-CLI. See [../tools.md](../tools.md).

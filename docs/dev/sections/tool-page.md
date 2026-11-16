# `tool_page`

`tool_page` is an **alias of [`action_page`](action-page.md)** — same view, same parameters, same behaviour. Use whichever name reads better for your use case; `tool_page` simply signals a utility/maintenance tool rather than a data action.

[← Back to index](README.md)

## Parameters

Identical to [`action_page`](action-page.md#parameters):

- All [common parameters](README.md#common-section-parameters)
- **`type`** => `'tool_page'` (required)
- **`ajax_action`** (string, required for a page-level action)
- **`button_text`** (string, required with `ajax_action`)
- **`button_class`** (string, optional) — default `'btn-primary'`
- **`fields`** (array, optional)

A `tool_page` made of several independent jobs can leave `ajax_action` and `button_text` off entirely and put an `action_button` field on each job instead — the footer button is then not rendered. See [Pages with no page-level action](action-page.md#pages-with-no-page-level-action).

## Example

```php
array(
    'id'           => 'cache_manager',
    'name'         => 'Cache Manager',
    'icon'         => 'fa-solid fa-broom',
    'type'         => 'tool_page',
    'description'  => 'Clear various caches.',
    'button_text'  => 'Clear All Caches',
    'button_class' => 'btn-danger',
    'ajax_action'  => 'clear_all_caches',
    'fields'       => array(),
)
```

The AJAX handling, progress reporting, and generated-files support are all the same as `action_page` — see [action-page.md](action-page.md) for the full handler examples.

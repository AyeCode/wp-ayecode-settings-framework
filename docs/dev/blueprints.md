# Blueprints

A blueprint is a JSON document that describes a site: its title and options, users, pages, menus, and whatever a product adds (listing types, fields, sample content). The framework validates it, applies it in batches, records everything it creates, and can take it all back out.

Blueprints are tools, so one registration puts them on the admin UI, a REST route and WP-CLI. See [tools.md](tools.md) for how tools work.

## Table of Contents

- [Turning it on](#turning-it-on)
- [The four tools](#the-four-tools)
- [Sending a blueprint](#sending-a-blueprint)
- [The document](#the-document)
- [Writing a section](#writing-a-section)
- [Adding a product schema](#adding-a-product-schema)
- [Parts that need another product](#parts-that-need-another-product)
- [Undo](#undo)
- [Hooks](#hooks)

---

## Turning it on

A product that is already registered with `Tool_Registry` enables blueprints with one call, after its `register_product()`:

```php
use AyeCode\SettingsFramework\Blueprint_Registry;

Blueprint_Registry::enable( 'my_product' );
```

That registers the four tools under the product and the generic sections (`plugins`, `theme`, `users`, `pages`, `site`, `menus`). It then fires `ayecode_blueprint_register` so the product and its addons can add their own sections and schema.

---

## The four tools

| Tool | What it does |
|---|---|
| `blueprint_schema` | Returns the JSON Schema this site validates against: the base plus every registered product section. |
| `blueprint_validate` | Checks a blueprint and returns the plan. Changes nothing. |
| `blueprint_apply` | Applies a blueprint in batches. `dry_run` makes it behave like validate. |
| `blueprint_undo` | Removes what a run created and restores the options it changed. Defaults to the most recent run. |

They are reachable the same way as any tool:

- REST: `POST {rest_namespace}/tools/blueprint_apply/run`
- WP-CLI: `wp {cli_command} tool run blueprint_apply --file=site.json`
- PHP: `Tool_Runner::run_all( 'my_product', 'blueprint_apply', [ 'blueprint' => $array ] )`

---

## Sending a blueprint

Send it as the `blueprint` argument, or upload a JSON file and pass its name as `import_filename` (the CLI `--file` flag does both steps).

```bash
curl -u admin:APPLICATION_PASSWORD \
  -H 'Content-Type: application/json' \
  -d '{"args":{"blueprint":{"version":1,"meta":{"name":"Demo"},"pages":[{"ref":"about","title":"About"}]}}}' \
  https://example.com/wp-json/my-product/v1/tools/blueprint_apply/run
```

The first step validates, plans and stores the run on the server, then returns `next_step` and a `run_id`. Call the route again with that `step` and `run_id` until `next_step` is `null`. The blueprint does not need sending again. The final response carries `blueprint_run` (the id to undo), `created` (counts by type) and `skipped` (what was left out, and why).

---

## The document

The base schema is `schemas/blueprint.schema.json`. Only `version` and `meta.name` are required.

```json
{
  "version": 1,
  "meta": { "name": "Demo site" },
  "requires": { "wp": "6.8", "products": { "my_product": "1.0" } },
  "site": { "title": "Demo", "options": { "front_page": "home" } },
  "users": [ { "ref": "sam", "login": "sam_reviewer" } ],
  "pages": [ { "ref": "home", "title": "Home" } ],
  "menus": [ { "name": "Main", "items": [ { "title": "Home", "page": "home" } ] } ],
  "my_product": { }
}
```

Three rules hold everywhere:

- **Refs, never ids.** An item that others point at has a `ref`. A section stores what the ref became with `$context->set_ref()`, and later sections read it with `$context->get_ref()`.
- **Find before create.** A login, page slug or menu name that already exists is reused and left untouched, and is not recorded, so undo never removes it.
- **A blueprint is untrusted.** It can arrive from another system. Sections sanitize what they write, the `site.options` keys are a fixed list, every user a blueprint creates is a subscriber, and a menu link must be http or https.

`plugins` and `theme` install from WordPress.org, and only what the product allows through the `ayecode_blueprint_allowed_plugins` and `ayecode_blueprint_allowed_themes` filters. With nothing allowed they are skipped.

---

## Writing a section

Extend `Abstract_Blueprint_Section`, name the key (and the path, when the data sits deeper), and write `apply_item()`:

```php
use AyeCode\SettingsFramework\Abstract_Blueprint_Section;
use AyeCode\SettingsFramework\Blueprint_Context;

class Books_Section extends Abstract_Blueprint_Section {

    protected $key      = 'my_product.books';
    protected $priority = 60;

    public function get_label(): string {
        return __( 'Adding books', 'my-plugin' );
    }

    protected function apply_item( Blueprint_Context $context, array $item, int $index ): void {
        if ( ! $context->allows( $item, $item['title'] ) ) {
            return; // Needs a product this site cannot use; already noted as skipped.
        }

        $post_id = wp_insert_post( [
            'post_type'   => 'book',
            'post_title'  => sanitize_text_field( $item['title'] ),
            'post_status' => 'publish',
            'post_author' => (int) $context->get_ref( 'user', $item['author'] ?? '' ) ?: $context->get_user_id(),
        ] );

        $context->record( 'post', $post_id );
        $context->set_ref( 'my_product.book', $item['ref'], $post_id );
    }
}

add_action( 'ayecode_blueprint_register', function ( $product ) {
    if ( 'my_product' === $product ) {
        Blueprint_Registry::register_section( $product, new Books_Section() );
    }
} );
```

- `$priority` sets the order. The generic sections use 20 to 40 and 90, so a product stays within 50 to 80.
- `$batch_size` is how many items one call handles. Lower it for slow items such as ones that download images.
- Override `get_items()` to flatten nested data (items inside groups) into one list.
- Override `check()` to report problems the schema cannot see, such as a ref that points at nothing. A problem stops the run before anything changes.
- `apply_item()` must be safe to repeat.

---

## Adding a product schema

A product describes its own top-level key in a JSON Schema file and registers it:

```php
Blueprint_Registry::register_schema( 'my_product', 'my_product', __DIR__ . '/schemas/my-product.schema.json' );
```

The file's root describes the value of that key, and its `$defs` are merged in beside the base ones, so it can use `#/$defs/ref`, `#/$defs/image` and `#/$defs/requires_product`. A product definition with the same name as a base one is ignored.

Validation runs on WordPress's own schema validator after references are inlined. `not` and `propertyNames` are not supported by it and are dropped, so enforce those rules in the section's `check()`. A definition that contains itself (menu items with children) is checked three levels deep.

---

## Parts that need another product

Any part can carry `requires` with a product slug. The framework does not know about licensing, so `$context->can_use( $slug )` is false until the product answers:

```php
add_filter( 'ayecode_blueprint_can_use', function ( $usable, $slug, $context ) {
    return my_product_addon_is_active_and_licensed( $slug );
}, 10, 3 );
```

A part that cannot be used is skipped and reported. It is never an error, which is what lets one blueprint describe the full site for everyone.

---

## Undo

`$context->record( $type, $id, $extra )` is the only thing undo works from. The runner undoes the generic types itself:

| Type | Undo |
|---|---|
| `post` | Deleted, if it still carries the run's stamp. |
| `term` (`extra.taxonomy`) | Deleted, if it still carries the run's stamp. |
| `user` | Deleted, with anything left of theirs reassigned to whoever ran the blueprint. |
| `nav_menu` | Deleted, if it still carries the run's stamp. |
| `option` (`extra.name`, `previous`, `existed`) | Restored to the previous value, or deleted if it did not exist. |

Any other type is passed to the recording section's `undo()`. Records are undone newest first.

The stamp is the `_asf_blueprint_run` meta key holding the run id. Removing it from an object keeps that object through an undo.

---

## Hooks

- `ayecode_blueprint_register` (action): blueprints were enabled for `$product`; register sections and schemas.
- `ayecode_blueprint_schema` (filter): the composed schema for a product.
- `ayecode_blueprint_can_use` (filter): whether a part requiring `$slug` may be applied.
- `ayecode_blueprint_product_version` (filter): the installed version of a product named in `requires.products`. Empty means not active.
- `ayecode_blueprint_menu_target` (filter): resolve a menu item `target` to `wp_update_nav_menu_item()` arguments or a URL.

# Page Setup

How a consuming plugin declares an admin page: the class properties, the `get_labels()` method
behind the header and menu, and how to make user-facing names translatable.

Applies to every page built on `Settings_Framework`, including [wizards](wizard-docs.md).

## Class properties

Configuration that is never user-facing lives in properties. Everything the user reads lives in
`get_labels()`. Declare each thing once, in one of the two — never both.

```php
class My_Settings_Page extends \AyeCode\SettingsFramework\Settings_Framework {

    protected $option_name   = 'my_plugin_settings';      // required - the wp_options key
    protected $page_slug     = 'my-plugin-settings';      // required - menu slug, also namespaces the AJAX actions

    protected $menu_icon     = 'dashicons-admin-generic'; // admin menu icon (top-level only)
    protected $menu_position = 30;                        // admin menu position
    protected $parent_slug   = null;                      // set to nest under an existing menu
    protected $capability    = 'manage_options';          // required to view the page

    /**
     * Everything the user sees. Called on 'admin_menu', so __() is safe here.
     */
    protected function get_labels() {
        return [
            'header_icon' => '<span class="fa-stack fa-1x">...</span>',
            'plugin_name' => __( 'My Product', 'my-plugin' ),
            'page_title'  => __( 'Settings', 'my-plugin' ),
            'menu_title'  => __( 'Settings', 'my-plugin' ),
        ];
    }

    protected function get_config() {
        return [ 'sections' => [ /* ... */ ] ];
    }
}
```

`$menu_icon` is the WordPress admin **menu** icon and is unrelated to `header_icon`, which is
rendered inside the page itself.

## Header slots

The header has three slots, rendered left to right. Each holds exactly one thing — don't pack an
icon or markup into the name:

| Label key | Holds | Notes |
| --- | --- | --- |
| `header_icon` | The icon markup | Nothing is rendered when empty. There is no default icon. |
| `plugin_name` | The product name | Wizards may override via `wizard_config.product_name` |
| `page_title` | This page's name | Rendered as a badge beside the name |

`get_labels()` also accepts `menu_title`, `parent_slug` and `capability`. Those three aren't
header slots, but they resolve the same way, so they can be computed or supplied by a filter
rather than fixed as a literal property — see [Accessors](#accessors).

```php
protected function get_labels() {
    return [
        'header_icon' => '<span class="fa-stack fa-1x"><i class="fas fa-circle fa-stack-2x text-light"></i><i class="fas fa-globe-americas fa-stack-2x text-primary"></i></span>',
        'plugin_name' => __( 'My Product', 'my-plugin' ),
        'page_title'  => __( 'Data Migration', 'my-plugin' ), // not 'My Product Data Migration'
    ];
}
```

Keep `page_title` short and free of the product name — the header already shows the product name
immediately to its left.

Let the framework own the header's typography. Sizing classes inside `plugin_name`
(`fs-4`, `fw-normal`) fight the header's own scale and throw the title badge out of proportion.

### Allowed icon markup

`header_icon` accepts layered icon markup and inline SVG, filtered through a dedicated allowlist
rather than `wp_kses_post()` — WordPress' post allowlist contains no SVG tags, so an inline SVG
would otherwise be stripped to nothing.

Allowed: `span`, `i`, `em`, `strong`, `img`, and the SVG shape tags (`svg`, `g`, `path`, `circle`,
`ellipse`, `rect`, `line`, `polygon`, `polyline`, `defs`, `use`, `title`). Links, scripts and
event handler attributes are removed. Extend the list with the
`ayecode_settings_framework_allowed_header_icon_html` filter:

```php
add_filter( 'ayecode_settings_framework_allowed_header_icon_html', function ( $allowed, $page_slug ) {
    if ( 'my-plugin-settings' === $page_slug ) {
        $allowed['mask'] = [ 'id' => true ];
    }

    return $allowed;
}, 10, 2 );
```

> Inline SVG comes back with `viewBox` lowercased to `viewbox`, because `wp_kses()` lowercases
> attribute names. This is harmless — the HTML parser maps it back for inline SVG.

## Translatable names

PHP cannot evaluate `__()` in a property initializer, which is why the labels live in a method
rather than in properties. `get_labels()` is not called until `admin_menu`, after translations are
loaded, so the page works no matter when the class is instantiated:

```php
protected function get_labels() {
    return [
        'plugin_name' => __( 'My Product', 'my-plugin' ),
        'page_title'  => __( 'Settings', 'my-plugin' ),
        'menu_title'  => __( 'Settings', 'my-plugin' ),
    ];
}
```

One declaration reaches both the page header and the admin menu.

Do **not** translate by reassigning properties in a constructor. That restates every string and
translates at construction time, so a plugin booting its admin classes on `plugins_loaded` would
trigger the `_load_textdomain_just_in_time` notice on WordPress 6.7+.

### Accessors

Every label is read through a public accessor, so a page can also compute one instead of
declaring it. The framework never reads these properties directly, which means one override
reaches both the page header and the admin menu:

| Accessor | Label key | Property fallback |
| --- | --- | --- |
| `get_header_icon()` | `header_icon` | `$header_icon` |
| `get_plugin_name()` | `plugin_name` | `$plugin_name` |
| `get_page_title()` | `page_title` | `$page_title` |
| `get_menu_title()` | `menu_title` | `$menu_title` |
| `get_parent_slug()` | `parent_slug` | `$parent_slug` |
| `get_capability()` | `capability` | `$capability` |

Prefer `get_labels()` for plain values and override an accessor only when the value depends on
runtime state:

```php
public function get_capability() {
    return is_multisite() ? 'manage_network' : 'manage_options';
}
```

Accessors are `public` — overriding one as `protected` is a fatal error.

`get_capability()` is used for the page's own permission check and for every AJAX handler the
page registers, so an override applies to both.

### Legacy property fallback

Any label omitted from `get_labels()` falls back to the matching property (`$plugin_name`,
`$page_title`, `$menu_title`, `$header_icon`), so pages written before `get_labels()` existed keep
working and can be migrated one at a time. Set a label in one place or the other, never both — a
label in `get_labels()` always wins, leaving the property as dead weight that looks authoritative
and isn't.

## Branding several pages at once

`get_labels()` covers one page. When a plugin registers many, the shared identity — icon, product
name, parent menu — is the same on all of them. A single filter applies it everywhere, including
to pages registered by separate addon plugins that know nothing about the branding:

```php
add_filter( 'ayecode_settings_framework_labels', function ( $labels, $page_slug ) {
    if ( 0 === strpos( $page_slug, 'my_plugin_' ) ) {
        $labels['header_icon'] = '<span class="fa-stack fa-1x">...</span>';
        $labels['plugin_name'] = __( 'My Product', 'my-plugin' );
        $labels['parent_slug'] = 'my-plugin';
    }

    return $labels;
}, 10, 2 );
```

The filter runs once per page, the first time a label is resolved — on `admin_menu`, so `__()` is
safe inside it. Each page keeps its own `page_title` and `menu_title`; only the keys the filter
sets are replaced.

Note this does mean a filter can override a label a page set explicitly in its own
`get_labels()`. That is what makes white-labelling possible, but it is worth knowing: labels are
not final until after the filter.

## Sharing configuration across pages

Within a single plugin, a shared base class is simpler than the filter and keeps everything
checked at compile time. Put the shared labels on the base and merge the per-page ones over them:

```php
abstract class My_Admin_Page extends \AyeCode\SettingsFramework\Settings_Framework {
    protected $parent_slug = 'my-plugin';

    protected function get_labels() {
        return [
            'header_icon' => '<span class="fa-stack fa-1x">...</span>',
            'plugin_name' => __( 'My Product', 'my-plugin' ),
        ];
    }
}

class My_Tools_Page extends My_Admin_Page {
    protected $option_name = 'my_plugin_tools';
    protected $page_slug   = 'my-plugin-tools';

    protected function get_labels() {
        return array_merge( parent::get_labels(), [
            'page_title' => __( 'Tools', 'my-plugin' ),
            'menu_title' => __( 'Tools', 'my-plugin' ),
        ] );
    }

    protected function get_config() { /* ... */ }
}
```

A plugin with both settings pages and a wizard has two parent classes and so cannot share one
base. Put the shared labels in a trait and `use` it from both:

```php
trait My_Brand {
    protected function get_brand_labels() {
        return [
            'header_icon' => '<span class="fa-stack fa-1x">...</span>',
            'plugin_name' => __( 'My Product', 'my-plugin' ),
        ];
    }
}

abstract class My_Admin_Page  extends \AyeCode\SettingsFramework\Settings_Framework { use My_Brand; }
abstract class My_Wizard_Page extends \AyeCode\SettingsFramework\Setup_Wizard     { use My_Brand; }
```

Reach for the filter when the pages live in *different plugins*; reach for a base class or trait
when they live in the same one.

## Related docs

- [Section types](sections/README.md) — the page types available inside `get_config()`
- [Field types](field-types.md) — fields available inside sections
- [Setup wizards](wizard-docs.md) — full-page multi-step flows
- [Tools](tools.md) — backing an action with a class that also runs over REST and WP-CLI
- [Default settings](default-settings.md) — installing defaults on activation

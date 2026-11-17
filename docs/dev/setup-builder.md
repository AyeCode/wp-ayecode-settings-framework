# Setup Builder

A first-run setup on one screen: a question, one input, a few ideas that fill it in, an optional design choice, and one button. Pressing the button asks a tool your product supplies for a [blueprint](blueprints.md), applies it straight away, and leaves for the result. There is no review step and there are no settings.

Use it for a first-run setup. Use [`Setup_Wizard`](wizard-docs.md) when the job really is a sequence of steps, such as a data migration.

## Table of Contents

- [The screen](#the-screen)
- [Creating the page](#creating-the-page)
- [The tools](#the-tools)
- [The design choice](#the-design-choice)
- [After the build](#after-the-build)

---

## The screen

| Part | What it does |
|---|---|
| Question | `heading`. |
| Input | A prompt box. `placeholder` is an example answer and `hint` a few words under it. |
| Ideas | `ideas`, shown as "x in y" once a place is known. Picking one fills the input; it does not build. |
| Design choice | Optional checkbox. See [The design choice](#the-design-choice). |
| Button | Builds. The same page then shows what is being done, and leaves for `done_url` when it is finished. |

Keep it to that. Anything that asks for another decision belongs after the build, on the thing that was built.

---

## Creating the page

Extend `Setup_Builder` and return the configuration. Blueprints must be enabled for the product, and the page slug must be in the product's `page_slugs` so its tools resolve.

```php
class My_Setup extends \AyeCode\SettingsFramework\Setup_Builder {

    protected $option_name = 'my_product_setup';
    protected $page_slug   = 'my_product_setup';

    protected function get_builder_config() {
        return [
            'heading'      => __( 'What do you want to build?', 'my-plugin' ),
            'placeholder'  => __( 'A library of open source fonts', 'my-plugin' ),
            'hint'         => __( 'Say what it holds.', 'my-plugin' ),
            'button'       => __( 'Build my library', 'my-plugin' ),
            'ideas'        => [ __( 'Fonts', 'my-plugin' ), __( 'Icons', 'my-plugin' ) ],
            'privacy_note' => __( 'Your description is sent to example.com to plan it.', 'my-plugin' ),
            'tools'        => [ 'generate' => 'my_generate_tool', 'locate' => 'my_locate_tool' ],
            'done_url'     => home_url( '/library/' ),
            'exit_url'     => admin_url(),
            'can_undo'     => null !== \AyeCode\SettingsFramework\Blueprint_Run::latest( 'my_product' ),
        ];
    }
}
```

`privacy_note` is the only value printed as HTML, after `wp_kses_post()`. Everything else is printed as text. The screen has no stylesheet of its own: it is a dotted ground (`bg-dotted`), the wizard header without its own ground and shadow, and Bootstrap utilities, with its orange from the warning color. With `can_undo` on, the screen offers to start over, which runs the undo tool for the most recent run.

---

## The tools

| Tool | Required | Receives | Returns |
|---|---|---|---|
| `generate` | Yes | `prompt` (what was typed) and `context.location` (the place shown in the ideas, which may be empty) | `blueprint`, and optionally `notice`, a line shown while building |
| `locate` | No | `latitude` and `longitude`, rounded to two decimal places | `place`, the name of that spot, such as a city |
| `apply` | Defaults to `blueprint_apply` | The blueprint, and `options.exclude` | The usual apply answer |
| `undo` | Defaults to `blueprint_undo` | Nothing | The usual undo answer |

`generate` creates nothing. Return `failed()` with a message the person can act on and the screen goes back to the question with it.

The place in the ideas costs nothing to guess: it is the city in the browser's timezone ("Europe/Dublin" gives Dublin), read in the browser, with `place` from the configuration as the fallback. No request is made and no permission is asked.

With a `locate` tool, the ideas end with a "Near me" pill. Only when it is clicked does the browser ask for the person's location, at low accuracy; the coordinates are rounded to about a kilometre and sent to the tool, and the ideas change to the place it names. A refusal changes nothing. Say where the tool looks the place up in `locate_note`, which is the pill's tooltip. The pill is not shown on a page that is not served securely, where browsers refuse to share a location.

---

## The design choice

```php
'design' => [
    'show'     => true,
    'checked'  => $nothing_to_lose,
    'label'    => __( 'Use the Fonts design', 'my-plugin' ),
    'text'     => __( 'Recommended. Installs the Fonts theme.', 'my-plugin' ),
    'off_text' => __( 'Off, because this site already has a theme and content.', 'my-plugin' ),
    'paths'    => [ 'theme', 'plugins' ],
],
```

The design is part of the blueprint the generate tool returns, normally its `theme` and `plugins` keys. When the box is not ticked, the screen sends `paths` as `options.exclude`, so those parts are left out by the same [edits](blueprints.md) mechanism any caller can use.

Tick it by default only where switching costs the site nothing. Leave `show` off when the site is already on the design.

`Blueprint_Theme_Section` and `Blueprint_Plugins_Section` do the work. Both install from WordPress.org, and only what the product allows through `ayecode_blueprint_allowed_themes` and `ayecode_blueprint_allowed_plugins`; with nothing allowed, a blueprint cannot install anything. A kit named in the blueprint is passed to `ayecode_blueprint_apply_kit`. Undo switches back to the previous theme and deactivates the plugins the run activated.

---

## After the build

The screen leaves for `done_url`. That is where to say what happened and what to do next, on the thing that was built. Two actions tell the product when to start and stop doing so:

- `ayecode_blueprint_applied` fires with the finished `Blueprint_Run`.
- `ayecode_blueprint_undone` fires when a run has been undone and removed.

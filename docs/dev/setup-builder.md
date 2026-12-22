# Setup Builder

A first-run setup on one screen: a question, one input, a few ideas that fill it in, an optional design choice, one button, and optional ready made designs to build instead. Pressing the button, or building a design, asks a tool your product supplies for a [blueprint](blueprints.md), applies it straight away, and leaves for the result. There is no review step and there are no settings.

Use it for a first-run setup. Use [`Setup_Wizard`](wizard-docs.md) when the job really is a sequence of steps, such as a data migration.

## Table of Contents

- [The screen](#the-screen)
- [Creating the page](#creating-the-page)
- [The tools](#the-tools)
- [The design choice](#the-design-choice)
- [Ready made designs](#ready-made-designs)
- [After the build](#after-the-build)
- [Progress](#progress)
- [Offering an add-on before the build](#offering-an-add-on-before-the-build)

---

## The screen

| Part | What it does |
|---|---|
| Question | `heading`. |
| Input | A prompt box. `placeholder` is an example answer and `hint` a few words under it. |
| Ideas | `ideas`, shown as "x in y" once a place is known. Picking one fills the input; it does not build. |
| Design choice | Optional checkbox. See [The design choice](#the-design-choice). |
| Button | Builds. The same page then shows what is being done, and leaves for `done_url` when it is finished. |
| Designs | Optional cards below the ideas. Picking one opens a confirm panel with its own build button. See [Ready made designs](#ready-made-designs). |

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

`privacy_note` is the only value printed as HTML, after `wp_kses_post()`. Everything else is printed as text. The screen has no stylesheet of its own: it is a dotted ground (`bg-dotted`), the wizard header without its own ground and shadow, and Bootstrap utilities, with its orange from the warning color. With `can_undo` on, the screen offers to start over, which runs the undo tool with `all` so every earlier run is removed, newest first. Building again does the same before it applies the new plan, once the plan has arrived, so two builds never mix; a line under the button says so.

`connect` offers AyeCode Connect: `show` turns it on, `text` is the line shown under the input beside a "Connect site" link, `label` replaces that link's words (the button on a rate limit error keeps "Connect site"), `plans_url` is where "See plans" goes on an offer (below), and `codes` lists the generate tool's error codes that a connected site would not have had (a used up free allowance, for one). An error with one of those codes carries the connect button. Nothing is offered on a site that is already connected.

---

## The tools

| Tool | Required | Receives | Returns |
|---|---|---|---|
| `generate` | Yes | `prompt` (what was typed) and `context.location` (the place shown in the ideas, which may be empty). For a ready made design, the design's `id` under `designs.arg` in place of `prompt` | `blueprint`, and optionally `notice`, a line shown while building |
| `locate` | No | `latitude` and `longitude`, rounded to two decimal places | `place`, the name of that spot, such as a city |
| `apply` | Defaults to `blueprint_apply` | The blueprint, and `options.exclude` | The usual apply answer |
| `undo` | Defaults to `blueprint_undo` | Nothing | The usual undo answer |

A plan that takes time to write does not have to be returned in one call. `generate` may return `pending: true` with a `request_id` and, optionally, `poll_after` in seconds. The screen then calls it again with the same input plus `request_id`, never faster than every 2 seconds, until it returns a `blueprint` or fails. After 5 minutes the screen calls once more with `timed_out: true` and no `request_id`, so the tool can answer with whatever it falls back to. No call should wait on a remote service itself.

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

The design is part of the blueprint the generate tool returns, normally its `theme`, `plugins` and `design` keys, so `paths` names all three. When the box is not ticked, the screen sends `paths` as `options.exclude`, so those parts are left out by the same [edits](blueprints.md) mechanism any caller can use.

Tick it by default only where switching costs the site nothing. Leave `show` off when the site is already on the design.

`Blueprint_Theme_Section` and `Blueprint_Plugins_Section` do the work. Both install from WordPress.org, and only what the product allows through `ayecode_blueprint_allowed_themes` and `ayecode_blueprint_allowed_plugins`; with nothing allowed, a blueprint cannot install anything. The look itself is the blueprint's `design` key, applied by `Blueprint_Design_Section` through the `ayecode_blueprint_apply_design` filter (see [blueprints.md](blueprints.md#the-design)). A blueprint that still names a kit under `theme.kit` is read as a `design` for the `blockstrap` builder. Undo switches back to the previous theme, hands the design back to its builder and deactivates the plugins the run activated.

---

## Ready made designs

```php
'designs' => [
    'items'       => [
        [
            'id'          => 'serif-classic',
            'title'       => __( 'Serif Classic', 'my-plugin' ),
            'description' => __( 'A font library with specimens and pairings.', 'my-plugin' ),
            'image'       => 'https://example.com/serif-classic.webp',
            'preview_url' => 'https://example.com/demo/serif-classic/',
            'meta'        => __( '40 sample fonts · 3 pages', 'my-plugin' ),
            'includes'    => [ __( '40 sample fonts', 'my-plugin' ), __( 'The Fonts theme', 'my-plugin' ) ],
            'keywords'    => 'font serif type typography specimen',
        ],
    ],
    'arg'         => 'design',
    'heading'     => __( 'Or start from a ready made design', 'my-plugin' ),
    'text'        => __( 'A complete site, built straight away.', 'my-plugin' ),
    'place_label' => __( 'Place the samples around', 'my-plugin' ),
    'note'        => __( 'This site has no content yet, so nothing is replaced.', 'my-plugin' ),
],
```

Four cards show below the ideas, and "See all" opens the rest. While someone types, the cards are re-ranked: each word of the description (without the place at the end, and without words such as "directory") is matched against the card's `keywords` and `title`, singular and plural alike, and the cards that match move to the front with a badge. Give `keywords` most important first: a word weighs 2 where it first appears at the start of the list, easing towards 1 further down, so more matched words always win and a tie goes to the card that leads with the word. A card whose keywords start with "hotel" beats one that mentions hotels later. When words were typed and no card matches, a line says the button plans one from the words instead. Matching is on English letters and digits only; in any other script the cards keep their order.

Picking a card opens a panel with the `image`, a link to `preview_url`, the `description`, the `includes` lines, a place field when `place_label` is set (it is the same place the ideas use), and `note`. Its button sends `{ <arg>: id, context: { location } }` to the generate tool, which answers with a blueprint at once. The design choice checkbox does not apply: the design is the point. The planning stage takes a tenth of the bar and shows "Getting the design" instead of the planning clock.

A card without `id`, `title` or `image` is left out. `image` is shown at 4:3 from the top, so a full page screenshot works.

---

## After the build

The screen leaves for `done_url`. A blueprint can change addresses while it is applied (a renamed archive, for example), so the configured value can be out of date by the end. Return the right one from the `ayecode_blueprint_done_url` filter (`$url`, `$run`) and the apply tool's last answer carries it, which the screen prefers. That is where to say what happened and what to do next, on the thing that was built. Two actions tell the product when to start and stop doing so:

- `ayecode_blueprint_applied` fires with the finished `Blueprint_Run`.
- `ayecode_blueprint_undone` fires when a run has been undone and removed.

## Progress

The building view has two stages over one bar: Planning takes the first `planning.share` percent (65 by default) and Building the rest.

While the plan is written the generate tool usually has nothing to report, so the screen keeps time itself. `planning.seconds` is how long a plan usually takes: the bar eases towards the end of its stage, fast at first and ever slower, and never gets there before the plan does. `planning.lines` are shown one at a time, spread evenly over that time. They describe what a plan involves; they are not reports from the service.

A generate tool that does know how far the plan has got can say so in its `pending` answer: `plan_progress` (0 to 100) and `plan_stage` (a line to show). From the first answer that carries either, the screen follows those and stops its own clock.

When the plan arrives, its `summary` (one line, such as "8 listings and 6 categories in Dublin") replaces the planning line as "Plan ready: ...".

During the build the bar follows the apply tool's progress, which is counted in weighted units. A section sets `protected $weight` (default 1) to how long one of its units takes next to a quick one, so a section that downloads images moves the bar as evenly as one that writes options. A section whose units have names overrides `item_label( array $item )`; the name and position are returned by each apply step as `detail` ("Blue Door Cafe (3 of 8)") and shown under the current step.

## Offering an add-on before the build

A generate tool may find that the description asks for something the site cannot use yet, such as a paid add-on. It says so with `offer`, on a `pending` answer, with the plan, or both:

```php
return $this->done( '', [
    'pending'    => true,
    'request_id' => $id,
    'offer'      => [
        'items'   => [ 'A page for each city needs Location Manager' ], // one line each
        'connect' => true,  // the site is not connected: connecting is the next step
        'message' => '',    // for a connected site: why it cannot use them
    ],
] );
```

The screen then shows the description, the line (or a general heading and the lines as a list when there is more than one), and two choices. With `connect` true they are "Connect and include it" and "Build without it", with a "See plans" link when `connect.plans_url` is set. With `connect` false they are "See plans" and "Build without it", under the `message`.

- The plan keeps being written, and polled for, while the offer is on screen. Nothing is built until the choice is made.
- "Build without it" builds the plan as it is. What the plan holds that the site cannot use is skipped by the sections, as always.
- "Connect and include it" runs the connect flow. On a site that turns out to be connected the generate tool is asked again, so the plan is written for the site and not for an anonymous caller. Where connecting leaves the page, the description is kept in `sessionStorage` and is back in the input when the person returns.
- An offer is shown once per build: the same `offer` repeated on later answers changes nothing, a different one (after connecting) is shown.
- A plan that fails takes the offer away with it.

# `dashboard`

A page of widgets. Each widget is a card. A widget either shows what its definition holds (links, HTML, a promotion) or reads its data from a REST route of the product after the page has painted, so one slow block never holds up the rest.

[← Back to index](README.md)

## Parameters

- All [common parameters](README.md#common-section-parameters)
- **`type`** => `'dashboard'` (required)
- **`widgets`** (array, required): the widget definitions.

A page whose only section is a dashboard is drawn without the sidebar and without the box around the content: there is nothing to navigate between, and the widgets are cards already.

## Widget parameters

Every widget has:

- **`id`** (string, required): unique on the page. Lowercase letters, digits, dashes and underscores.
- **`type`** (string, required): one of the types below.
- **`title`** (string): the card's heading.
- **`column`** (string): `'main'` or `'side'`. When any widget names a column the page is a wide main column and a narrow side column, and a widget without one goes in the main column. On a small screen the side column follows the main one.
- **`width`** (string): `'full'`, `'half'` or `'third'`. Used only when no widget names a column.
- **`source`** (string): the REST route the widget reads with a `GET`, with its namespace and no leading slash, for example `'geodir/v3/dashboard/attention'`.
- **`params`** (array): query arguments sent with the request.
- **`dismissible`** (bool): adds a Dismiss control. The choice is stored for the user.
- **`dismiss_days`** (int): how long a dismissal lasts. `0` or absent means for good.
- **`hide_header`** (bool): leaves the heading row out.

The routes belong to the product. Register one route per widget, with a `permission_callback` that checks a capability, and answer in the shape given for the widget's type. The same route can then be listed in the product's abilities map.

## Widget types

| `type` | Data | Answer of the route |
|--------|------|---------------------|
| `attention` | `source` | `{ items: [ { id, count, label, description, tone, url, action } ], empty_message }` |
| `checklist` | `source` | `{ items: [ { id, label, description, done, url, action } ] }` |
| `stats` | `source` | `{ stats: [ { id, label, value, description, change, url, icon } ] }` |
| `activity` | `source` | `{ items: [ { id, kind, tone, title, meta, url, time } ], empty_message }` |
| `news` | `source` | `{ items: [ { title, url, date, image, image_full } ] }` |
| `promo` | the definition | none |
| `quick_links` | the definition | none |
| `custom_html` | the definition | none |

`tone` is `'warning'`, `'danger'`, `'success'` or `'info'`. `time` and `date` are ISO 8601 dates. Text is shown as text: do not send HTML in an answer.

### `attention`

What is waiting for the user, one row each: a count, a line of words and a link to where it is dealt with. `count` is a number or a short mark such as `'!'`. With no items the card says `empty_message` (from the answer, or from the widget definition).

### `checklist`

Steps with a progress bar. The card appears once its answer has arrived and only while a step is not `done`; a finished or dismissed checklist is not shown. Work `done` out from the state of the site on every request instead of storing a flag. An empty `items` hides the card.

### `stats`

Tiles: `label`, the number as shown in `value`, and optionally `description`, `change` (for example "+12 in 7 days"), an `icon` (Font Awesome class) and a `url` that makes the tile a link.

Add **`periods`** to the definition for a period switch: an array of `{ value, label }`, with **`default_period`** naming the one to start on. The widget sends the chosen value as the `period` query argument and reads the route again on a change.

### `activity`

The newest things that happened, newest first. `kind` is a short label shown as a badge, `time` is shown as "3 hours ago".

### `news`

Headlines that open in a new tab, each with a small picture when the item has an `image`. If that does not load the card tries `image_full`, then goes without. The card is left out when there are no items, so a feed that cannot be reached is not reported as an error.

The route is the product's, and it must not take the feed address from the request. `Dashboard::get_news_items()` reads a feed and caches the answer for twelve hours:

```php
'callback' => function () {
    return rest_ensure_response( [
        'items' => \AyeCode\SettingsFramework\Dashboard::get_news_items( 'https://example.com/feed/', 3 ),
    ] );
},
```

### `promo`

One promotion, drawn as a solid card in the primary color with its own title, so it stands apart from the data cards.

- **`content`** (string): HTML, written by the product.
- **`buttons`** (array): each `{ label, url, style, external }`. `style` `'link'` draws a plain link; anything else a button. `external` opens a new tab.
- **`hide_if_member`** (bool): the widget is not sent to the page when the site has an active membership. The page class must return its store from `get_membership_domain()`.
- **`show_after`** (string): the `id` of a `checklist` widget. The promo waits until that checklist is finished or dismissed.

A dismissed promo, or one a member should not see, is removed on the server: its copy never reaches the page.

### `quick_links`

- **`links`** (array): each `{ label, icon, url, section, external, search, shortcut }`. `section` is a section `id` on the same page and wins over `url`; `external` opens `url` in a new tab; `search` opens the page's quick search instead of following a link; `shortcut` is a short hint shown at the end of the row, such as `'Ctrl+K'`.

### `custom_html`

- **`content`** (string): HTML, written by the product.

## Dismissals

A Dismiss control posts to `ayecode/v3/dashboard/dismissals` with `page` (the page slug) and `widget` (the widget id). The framework registers the route and keeps the answer in user meta, so nothing is needed from the product. `Dashboard::is_dismissed()` answers the same question in PHP.

## Example

```php
[
    'id'      => 'dashboard',
    'name'    => __( 'Dashboard', 'my-plugin' ),
    'icon'    => 'fa-solid fa-gauge',
    'type'    => 'dashboard',
    'widgets' => [
        [
            'id'          => 'checklist',
            'title'       => __( 'Getting started', 'my-plugin' ),
            'type'        => 'checklist',
            'column'      => 'main',
            'source'      => 'my-plugin/v1/dashboard/checklist',
            'dismissible' => true,
        ],
        [
            'id'            => 'attention',
            'title'         => __( 'Needs attention', 'my-plugin' ),
            'type'          => 'attention',
            'column'        => 'main',
            'source'        => 'my-plugin/v1/dashboard/attention',
            'empty_message' => __( 'Nothing is waiting for you.', 'my-plugin' ),
        ],
        [
            'id'             => 'stats',
            'title'          => __( 'At a glance', 'my-plugin' ),
            'type'           => 'stats',
            'column'         => 'main',
            'source'         => 'my-plugin/v1/dashboard/stats',
            'default_period' => '7d',
            'periods'        => [
                [ 'value' => 'today', 'label' => __( 'Today', 'my-plugin' ) ],
                [ 'value' => '7d', 'label' => __( '7 days', 'my-plugin' ) ],
            ],
        ],
        [
            'id'             => 'membership',
            'title'          => __( 'Get every add-on with one membership', 'my-plugin' ),
            'type'           => 'promo',
            'column'         => 'side',
            'content'        => '<p class="mb-0">' . esc_html__( 'Every add-on, with updates and support.', 'my-plugin' ) . '</p>',
            'buttons'        => [
                [ 'label' => __( 'See plans', 'my-plugin' ), 'url' => 'https://example.com/membership/', 'external' => true ],
            ],
            'dismissible'    => true,
            'dismiss_days'   => 60,
            'hide_if_member' => true,
            'show_after'     => 'checklist',
        ],
    ],
]
```

## Widgets written before `source`

A widget with **`ajax_action`** and no `source` is read through the page's admin-ajax tool action, as before. The three built-in actions still answer: `get_dashboard_stats` (`params.show`: any of `'users'`, `'posts'`, `'pages'`), `get_system_status` (`params.php_version`, `params.wp_version`) and `get_plugin_news` (with `feed_url` on an `rss_feed` widget). The `system_status` and `rss_feed` types exist for these. New dashboards use `source`.

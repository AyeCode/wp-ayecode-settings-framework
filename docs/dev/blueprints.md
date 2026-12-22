# Blueprints

A blueprint is a JSON document that describes a site: its title and options, its design, users, pages, blog posts, menus, and whatever a product adds (listing types, fields, sample content). The framework validates it, applies it in batches, records everything it creates, and can take it all back out. It can also write one from a site that already exists.

Blueprints are tools, so one registration puts them on the admin UI, a REST route and WP-CLI. See [tools.md](tools.md) for how tools work.

## Table of Contents

- [Turning it on](#turning-it-on)
- [The tools](#the-tools)
- [The REST routes](#the-rest-routes)
- [Sending a blueprint](#sending-a-blueprint)
- [The document](#the-document)
- [The design](#the-design)
- [Pages that come with the design](#pages-that-come-with-the-design)
- [Blog posts](#blog-posts)
- [Exporting a blueprint](#exporting-a-blueprint)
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

That registers the tools under the product and the generic sections (`plugins`, `theme`, `design`, `users`, `pages`, `posts`, `site`, `menus`). It then fires `ayecode_blueprint_register` so the product and its addons can add their own sections and schema.

---

## The tools

| Tool | What it does |
|---|---|
| `blueprint_schema` | Returns the JSON Schema this site validates against: the base plus every registered product section. |
| `blueprint_validate` | Checks a blueprint and returns the `plan`, with `skipped`: what an apply would leave out for a reason already known (see [Blog posts](#blog-posts)). Changes nothing. |
| `blueprint_apply` | Applies a blueprint in batches. `dry_run` makes it behave like validate. |
| `blueprint_undo` | Removes what a run created and restores the options it changed. Defaults to the most recent run. `all` undoes every run of the product, `keep` leaves some sections in place (see [Undo](#undo)). |
| `blueprint_export` | Writes this site as a blueprint. A dev tool, only registered where `AYECODE_BLUEPRINT_EXPORT` is true (see [Exporting a blueprint](#exporting-a-blueprint)). |

They are reachable the same way as any tool:

- REST: `POST {rest_namespace}/tools/blueprint_apply/run`
- WP-CLI: `wp {cli_command} tool run blueprint_apply --file=site.json`
- PHP: `Tool_Runner::run_all( 'my_product', 'blueprint_apply', [ 'blueprint' => $array ] )`

On WP-CLI, add `--result-file=<path>` to get what the tool returned (the plan, the created and skipped lists, the exported blueprint) as JSON. See [tools.md](tools.md#reading-the-result).

```bash
wp geodir tool run blueprint_apply --file=site.json --options='{"exclude":["design"]}' --yes --result-file=/tmp/apply.json
```

---

## The REST routes

The tools route takes every tool's arguments as one untyped `args` object, which tells a
caller nothing. So a product with blueprints and a `rest_namespace` also gets one route
per operation, each with a typed argument schema (`Blueprint_Rest_Controller`, hooked by
`Blueprint_Registry::enable()`). This is what a product's abilities map points at.

| Route | Method | Arguments | Runs |
|---|---|---|---|
| `{ns}/blueprint/schema` | GET | | `blueprint_schema`; answers the schema itself |
| `{ns}/blueprint/apply` | POST | `blueprint`, `dry_run`, `options` (`exclude`, `set`, plus any the product reads), `step`, `run_id` | `blueprint_apply` |
| `{ns}/blueprint/undo` | POST | `blueprint_run`, `all`, `keep`, `step`, `run_id` | `blueprint_undo` |

- The permission is the product's tool capability, as for the tools route.
- Apply and undo run as many steps as fit in about 20 seconds and answer with
  `complete`. While it is false, call again with `next_step` as `step` and the same
  `run_id`, without the blueprint. A build that activates a plugin or switches theme
  always needs at least two requests (see [Sending a blueprint](#sending-a-blueprint)).
- A tool failure is a `400` with the tool's own code when it starts with `asf_`
  (`asf_blueprint_invalid`, `asf_blueprint_missing`, `asf_blueprint_run_missing`), else
  `asf_blueprint_failed`, and the tool's result under `data`. Not allowed:
  `asf_blueprint_forbidden`.
- Planning a blueprint is the product's business, so there is no framework route for it.
  GeoDirectory's is `geodir/v3/blueprint/plans`.

```bash
# Check a blueprint without changing anything. Drop dry_run to build it.
curl -u admin:APP_PASSWORD -H 'Content-Type: application/json' \
  -d '{"blueprint":{"version":1,"meta":{"name":"Demo"},"pages":[{"ref":"about","title":"About"}]},"dry_run":true}' \
  https://example.com/wp-json/my-product/v1/blueprint/apply
```

---

## Sending a blueprint

Send it as the `blueprint` argument, or upload a JSON file and pass its name as `import_filename` (the CLI `--file` flag does both steps).

```bash
curl -u admin:APPLICATION_PASSWORD \
  -H 'Content-Type: application/json' \
  -d '{"args":{"blueprint":{"version":1,"meta":{"name":"Demo"},"pages":[{"ref":"about","title":"About"}]}}}' \
  https://example.com/wp-json/my-product/v1/tools/blueprint_apply/run
```

The first step validates, plans and stores the run on the server, then returns `next_step` and a `run_id`. Call the route again with that `step` and `run_id` until `next_step` is `null`. The blueprint does not need sending again. The final response carries `blueprint_run` (the id to undo), `created` (counts by record type, for example `{ "option": 2, "post": 41, "design": 1 }`) and `skipped` (a list of `{ what, reason }`: what was left out, and why).

A step that activated a plugin or switched theme ends its request early, whatever is left of its time. Code that became active during a PHP request is not loaded in it, so the next step, which may need that code (the design does), starts in a fresh request. The step says so with `Tool_Result::require_fresh_request()`, and the REST `all` flag and the `blueprint/apply` route stop there with `complete: false` instead of carrying on without the code. WP-CLI runs every step in one process: there, activate the plugins a blueprint relies on before applying it.

---

## The document

The base schema is `schemas/blueprint.schema.json`. Only `version` and `meta.name` are required.

```json
{
  "version": 1,
  "meta": { "name": "Demo site" },
  "requires": { "wp": "6.8", "products": { "my_product": "1.0" } },
  "site": { "title": "Demo", "options": { "front_page": "home" } },
  "theme": { "slug": "blockstrap", "source": "wporg", "activate": "yes" },
  "design": { "builder": "blockstrap", "name": "job-board" },
  "users": [ { "ref": "sam", "login": "sam_reviewer" } ],
  "pages": [ { "ref": "home", "title": "Home" } ],
  "posts": [ { "title": "Opening day", "content": "<!-- wp:paragraph --><p>We are open.</p><!-- /wp:paragraph -->" } ],
  "menus": [ { "name": "Main", "items": [ { "title": "Home", "page": "home" } ] } ],
  "my_product": { }
}
```

Three rules hold everywhere:

- **Refs, never ids.** An item that others point at has a `ref`. A section stores what the ref became with `$context->set_ref()`, and later sections read it with `$context->get_ref()`.
- **Find before create.** A login, page slug or menu name that already exists is reused and left untouched, and is not recorded, so undo never removes it.
- **A blueprint is untrusted.** It can arrive from another system. Sections sanitize what they write, the `site.options` keys are a fixed list, every user a blueprint creates is a subscriber, and a menu link must be http or https.

`plugins` and `theme` install from WordPress.org, and only what the product allows through the `ayecode_blueprint_allowed_plugins` and `ayecode_blueprint_allowed_themes` filters. With nothing allowed they are skipped.

A menu item's `url` is a full http or https address, or a path from the site root such as `/jobs/`, which is joined to the home address of the site the blueprint is applied to.

---

## The design

`theme` is the WordPress theme. `design` is the look that goes on top of it: a named design that a page builder integration applies, such as a BlockStrap design kit. The framework knows no builder. It asks, and the integration for the named builder answers.

```json
"design": { "builder": "blockstrap", "name": "job-board", "version": "1.0.1", "pro": false }
```

| Key | Required | Meaning |
|---|---|---|
| `builder` | yes | Who applies it. `^[a-z0-9][a-z0-9_-]{0,39}$`. |
| `name` | yes | The design's slug in that builder's library. `^[a-z0-9][a-z0-9-]{0,59}$`. |
| `version` | no | The version the blueprint was made with. |
| `pro` | no | True when the design needs a paid plan. |

There is no `activate` key. Present means apply. A caller that declines the design sends `options.exclude: [ "design" ]`, and one that declines the whole look excludes `theme`, `plugins` and `design`.

`Blueprint_Design_Section` (priority 16, after `plugins` at 12 and `theme` at 14, before `users` at 20) applies it through one filter:

```php
add_filter( 'ayecode_blueprint_apply_design', function ( $result, array $design, $context ) {
    if ( 'my_builder' !== $design['builder'] ) {
        return $result; // Not ours. Leave it for whoever handles that builder.
    }

    $applied = my_builder_apply( $design['name'], [
        'mode' => $context->get_option( 'design_mode', 'fresh' ),
    ] );

    // An array is "applied": it is stored with the run and handed back on undo.
    // A WP_Error is "could not apply": its message goes in the skipped list.
    return $applied;
}, 10, 3 );
```

| The filter returns | The section does |
|---|---|
| `null` (nobody answered) | Skips with "Nothing on this site applies designs for "<builder>"." Never an error. |
| `WP_Error` | Skips with the error's message. |
| `array` | Records it: type `design`, id `<builder>:<name>`, `extra` the array. |

Undo hands the record back:

```php
add_action( 'ayecode_blueprint_undo_design', function ( array $record, $context ) {
    if ( 0 === strpos( (string) $record['id'], 'my_builder:' ) ) {
        my_builder_undo( $record['extra'] );
    }
}, 10, 2 );
```

Because the design is a record of the run, a plain `blueprint_undo` removes the data and switches the design back in one go. A builder does **not** record the pages its design creates as `post` records: they belong to its `design` record and are removed by its own undo, so each object has one owner.

### The old slot

Blueprints used to name a BlockStrap kit as `theme.kit { slug, version, pro }`. That key is deprecated and still accepted. Before anything else is checked, a blueprint with `theme.kit.slug`, no `design` and a `theme.activate` other than `no` gets `design = { builder: "blockstrap", name: <kit slug>, version, pro }`. `theme.kit` itself is left in place and nothing reads it. Review edits run after that, so `exclude: [ "design" ]` works on an old blueprint too. A kit slug the `name` pattern would refuse is not copied.

The `ayecode_blueprint_apply_kit` action is gone. Nothing listened to it.

---

## Pages that come with the design

A page such as About or Contact has its content in the design, not in the blueprint. The blueprint lists the page and its place in a menu:

```json
"pages": [
    { "ref": "about", "title": "About", "slug": "about", "design_page": "about" }
],
"menus": [ { "name": "Main", "items": [ { "title": "About", "page": "about" } ] } ]
```

`design_page` names the design's page. The `slug`, when given, must equal it, because the page is found by its slug.

| Case | What happens |
|---|---|
| The design was applied | The design created the page. The `pages` section finds it by slug, sets the ref and records nothing. |
| The design was declined, or nothing applies it | The page is not created. It is skipped with "Its content comes with the design, which was not applied." and menu items pointing at its ref are left out. |
| The site already has a page with that slug | It is reused, never recorded, never removed. |
| The item also carries `content` | It is created like any other page when the design did not make it. |

---

## Blog posts

`posts` gives a demo's blog page, post template and latest posts blocks something to show. At most 20 posts.

```json
"posts": [
    {
        "title": "Ten hidden cafes worth the detour",
        "slug": "ten-hidden-cafes",
        "content": "<!-- wp:paragraph --><p>Small rooms, good coffee.</p><!-- /wp:paragraph -->",
        "excerpt": "Small rooms, good coffee and no queue.",
        "date": "2026-11-10 09:30",
        "categories": [ "Guides" ],
        "tags": [ "coffee", "local" ],
        "image": { "url": "https://sites.ayecode.io/media/cafe.jpg", "alt": "A cafe counter" }
    }
]
```

| Key | Required | Meaning |
|---|---|---|
| `title` | yes | Up to 200 characters. |
| `content` | yes | Block markup or HTML, up to 100,000 characters. Filtered with `wp_kses_post()` whoever applies it. |
| `slug` | no | Defaults to the title. |
| `excerpt` | no | Up to 1,000 characters. |
| `date` | no | `Y-m-d`, with an optional time after a space or a `T`, in the site's time zone. A date without a time is 9 in the morning; a date in the future becomes now, so the post is published rather than scheduled. |
| `categories`, `tags` | no | Names, at most 5 and 10. A name the site has (by name or slug) is used; any other is created. |
| `image` | no | The featured image, `#/$defs/image`. |

`Blueprint_Posts_Section` (priority 35, after `pages` at 30 so the blog page exists, before `site` at 40 and `menus` at 90, which run late so they can point at anything made before them) creates each post as a published `post` by the person applying.

- **Only on a blog with nothing of the owner's on it.** Sample posts are never mixed in among real ones. The answer is found once, as the run is planned:
  - The blog is empty, or holds only "Hello world!": that post goes to the trash (not deleted, not recorded, and undo does not bring it back) and the posts are added.
  - The blog holds any other post: none are added. The section is kept out of the plan and `skipped` gets one line, "Blog posts: This site already has blog posts of its own." `blueprint_validate` and a `dry_run` report the same line, so a screen can say so before the build.
  - A post of the owner's is a `post` in any status but `trash` and `auto-draft` that carries no run's stamp. A stamped post is sample content from an earlier run and blocks nothing.
  - "Hello world!" is recognised as post 1, never saved since it was installed, that either keeps the slug `hello-world` or still has the comment WordPress installs with it (author address `wapuu@wordpress.example`, the same in every language). The translated slug is not tested: it is in the admin translations, which a REST or CLI request does not load. A post that fails the test counts as the owner's. Where the trash is switched off (`EMPTY_TRASH_DAYS` is 0) it is left in place.
- **Found before created.** A post whose slug the site already has is left as it is, with nothing created for it, so applying the same blueprint again adds nothing.
- **Dates.** Posts with no `date` are spread over the last six weeks by their place in the list, the first the newest, at a time of day taken from the title. The same blueprint gives the same spacing.
- **The featured image** is downloaded by `Blueprint_Media::sideload()` from an allowed host only (see below). An external image (a leading `#`), an image given as `tags`, a host that is not allowed and a failed download each leave the post without an image and add a note to `skipped`. The post is still created.
- **Undo.** The post, its image (with its files) and each category or tag the run created are recorded. Undo removes them, image first, then the post, then the terms. A term the site already had is never recorded.

### Which hosts an image may come from

A blueprint can come from another system, so `Blueprint_Media` downloads only from hosts on the `ayecode_blueprint_image_hosts` list (default `ayecode.io` and `ayecode.b-cdn.net`, each with its subdomains). The address must be https; plain http is accepted for the site's own host only, and only when that host is on the list. A product with its own list adds it here: GeoDirectory adds its `geodir_blueprint_image_hosts` list, so blog post images and listing images follow one rule.

A `file:./media/<name>` token is not an address and does not validate: it has to be replaced by a download address before the blueprint is applied (see [Exporting a blueprint](#exporting-a-blueprint)).

On WP-CLI, `--exec` and `--require` run before WordPress loads, so add a host with `WP_CLI::add_wp_hook()`:

```bash
wp --user=1 --exec='WP_CLI::add_wp_hook( "ayecode_blueprint_image_hosts", function ( $h ) { $h[] = "localhost"; return $h; } );' \
   geodir tool run blueprint_apply --file=posts.json --yes
```

### Asking whether demo posts remain

`Blueprint_Run::site_has_demo_posts()` says whether any blog post outside the trash still carries a run's stamp, so a product can remind people to remove demo posts before the site goes live. It is one query, cached in the `asf_blueprint_has_posts` transient until a post gains or loses the stamp or goes into or out of the trash. GeoDirectory's demo content notice uses it.

---

## Exporting a blueprint

`blueprint_export` writes a blueprint from the site it runs on. It is how a demo site becomes a `blueprint.json`. It changes nothing and copies no files.

It is a dev tool. `Blueprint_Registry::enable()` registers it only when the constant is true, so define it on the sites blueprints are made on and nowhere else:

```php
define( 'AYECODE_BLUEPRINT_EXPORT', true );
```

```bash
wp geodir tool run blueprint_export --media=tokens --yes --result-file=/tmp/site.export.json
```

| Arg | Type | Default | Meaning |
|---|---|---|---|
| `include` | string, comma separated top-level keys | empty = everything | For example `site,pages,menus,design,my_product`. |
| `listings` | integer | 200 | The most sample items per type a product exports. 0 exports none. |
| `posts` | integer, 0 to 20 | 20 | The most published blog posts exported, newest first. 0 exports none. |
| `reviews` | boolean | true | False asks each product to leave reviews out, for a site whose reviews real customers wrote. |
| `media` | `urls` or `tokens` | `urls` | `tokens`: an image in this site's uploads is written as `file:./media/<name>` and listed in `media`. Any other address is left as it is. |

The result:

```json
{
    "success": true,
    "message": "Blueprint exported.",
    "blueprint": { "version": 1, "meta": { "name": "Job Board", "source": "export", "generator": "blueprint_export/3.0.4-beta" } },
    "media": { "logo-3.png": "/var/www/wp-content/uploads/2026/11/logo-3.png" },
    "notes": [ "Page \"Team\" is not a page of the design, so only its title was exported." ]
}
```

- `media` maps the name in each token to the absolute path of the source file. The caller copies the files into a `media/` folder beside the blueprint.
- `notes` lists what was left out or is worth a look. An export with notes is still a success.
- A blueprint with tokens is a repository file. Before it is applied, each `file:./media/<name>` has to be replaced by an address the file can be downloaded from.

From PHP, with no capability check (the caller does that):

```php
use AyeCode\SettingsFramework\Blueprint_Exporter;

$exported = Blueprint_Exporter::export( 'my_product', [ 'media' => 'tokens' ] );
// array [ 'blueprint' => array, 'media' => array<string,string>, 'notes' => string[] ] or WP_Error.
```

### What the framework exports

| Key | From |
|---|---|
| `version`, `meta` | `meta.name` is the site title, `meta.source` is `export`. `meta.created` is left out so the file does not change between exports. |
| `site.title`, `site.tagline` | The core options. |
| `site.options.front_page`, `posts_page` | As page refs, when the site shows a static front page and the page is among the exported ones. Otherwise a note. |
| `site.options.posts_per_page` | The number of posts on an archive page, only when it is not the WordPress default of 10. |
| `pages` | Published pages, oldest first, at most 30, as `{ ref, title, slug }`. **Never content**: it lives in the design. |
| `posts` | Published blog posts without a password, newest first, at most `posts`, as `{ title, slug, content, excerpt, date, categories, tags, image }`. The default category is left out (a post with none is filed there anyway). The featured image is written by its address, or as a media token with `media=tokens`. Files inside the content keep this site's address, with a note. |
| `menus` | Classic navigation menus, at most 5, with the theme location each sits in. A site whose navigation is in template parts exports none. |

Menu items: a page becomes `page` (its ref). A custom link becomes `url`, and a link inside this site is written from the site root (`/jobs/`). Anything else, and a page that was not exported, is offered to the product; with no answer the item is left out, with anything under it, and noted.

Deliberately left out: database ids, page content, users, `requires`, drafts, private and trashed content, files inside post content, and every `site.options` key other than the three above (permalinks, time zone, date formats and search engine visibility are the site owner's own).

`posts_per_page` is exported because it belongs to the layout, not to the owner's taste: an archive laid out in 3 columns ends every full page on a row of one card at the default of 10. It is the one WordPress setting for every archive, so it changes the blog's page size as well. A site still on 10 exports no key, and a blueprint without the key leaves the setting alone. On apply, a value that is not a whole number of 1 or more fails the schema check, and the section ignores it should it get that far.

On apply, `posts_page` needs a static front page: the blueprint's own `front_page`, or one the site already has. Without one it is skipped with a note, because WordPress would otherwise stop using the theme's front page template on the home page. A demo site that wants a blog page therefore needs a real front page, not the `sample-page` an export leaves out.

### The run order and the hooks

1. `version`, `meta`, `site`, `pages` and `posts` are built.
2. `ayecode_blueprint_export` runs. Each product and builder adds its own top-level key.
3. `menus` are built, last, so items can point at refs the products made.
4. The top-level keys are put in a fixed order, and keys `include` did not ask for are dropped.
5. The result is checked with `Blueprint_Schema::validate()`, with tokens swapped for a placeholder address. A blueprint that does not validate is a failed result (`asf_blueprint_export_invalid`), never a file.

```php
add_filter( 'ayecode_blueprint_export', function ( array $blueprint, $export, string $product ) {
    if ( ! $export->wants( 'my_product' ) ) {
        return $blueprint;
    }

    $books = [];

    foreach ( get_posts( [ 'post_type' => 'book', 'orderby' => 'ID', 'order' => 'ASC', 'numberposts' => $export->get_arg( 'listings', 200 ) ] ) as $post ) {
        $books[] = [
            'ref'   => $export->ref( 'my_product.book', $post->post_name, $post->ID ),
            'title' => $post->post_title,
            'cover' => [ 'url' => $export->media( (string) get_the_post_thumbnail_url( $post, 'full' ) ) ],
        ];
    }

    $blueprint['my_product'] = [ 'books' => $books ];

    return $blueprint;
}, 10, 3 );
```

`Blueprint_Export` is the object every callback gets:

| Method | Does |
|---|---|
| `wants( string $key ): bool` | Whether `include` asks for this top-level key. |
| `get_arg( string $key, $default = null )` | An export argument, for example `listings`. |
| `ref( string $namespace, string $text, $id = null ): string` | Makes a ref and remembers which id it stands for. Asking again for the same id returns the same ref. |
| `get_ref( string $namespace, $id ): ?string` | The ref made for an id, or null. |
| `media( string $url ): string` | What to write for a file. In `tokens` mode an image under this site's uploads that exists on disk comes back as `file:./media/<name>`. Anything else comes back unchanged. |
| `note( string $message ): void` | Something left out or worth a look. Ends up in `notes`. |
| `get_pages(): WP_Post[]` | The pages this export covers. A design export uses the same list to decide which pages are its own. |
| `get_product()`, `get_media()`, `get_notes()` | The product key, and what has been collected so far. |

- **Refs.** Pass the object's slug as the text, so a ref is the same from one export to the next. It is `sanitize_title()` cut to 64 characters. A slug that cannot be a ref (one in a non Latin script) becomes `<last namespace segment>-<id>`. A clash inside a namespace gets `-2`, `-3`. Use the namespaces your sections use on apply (`page`, `my_product.book`).
- **Media names.** The file's lowercase basename, limited to `a-z 0-9 . _ -`, with `-2`, `-3` on a clash. No sub folders. Only `jpg`, `jpeg`, `png`, `gif`, `webp` and `avif` become tokens; any other file keeps its address and gets a note.
- **Stable output.** Order every list by database id and write keys in a fixed order, so a second export of an unchanged site gives the same file.

Three more filters shape the generic parts:

```php
// Leave a page out. Default true for the privacy policy page and the slug sample-page.
// A product returns true for every page it creates itself.
add_filter( 'ayecode_blueprint_export_skip_page', fn( bool $skip, WP_Post $page ) => $skip, 10, 2 );

// Change one exported page. A builder adds design_page when the page is one of its design's.
add_filter( 'ayecode_blueprint_export_page', fn( array $item, WP_Post $page, $export ) => $item, 10, 3 );

// Name a menu item that points at something a product owns. '' leaves the item out.
add_filter( 'ayecode_blueprint_export_menu_target', fn( string $target, WP_Post $menu_item, $export ) => $target, 10, 3 );
```

A target is whatever the product's `ayecode_blueprint_menu_target` callback resolves on apply, for example `my_product:archive:book`.

---

## Writing a section

A section that can tell before anything is applied that it will add nothing on this site overrides `left_out( Blueprint_Context $context ): array` and returns `[ 'what' => ..., 'reason' => ... ]`. The runner then keeps it out of the plan and adds the line to `skipped`, for a validate as for an apply. It must change nothing. The posts section uses it.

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

- `$priority` sets the order. The generic sections use 12 to 40 and 90, so a product stays within 50 to 80.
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

`blueprint_undo` takes `keep`, a list of section keys. Records of those sections are left in place and forgotten: what they created stays on the site, and no later undo touches it. A top-level key such as `my_product` covers every section under it. This is how a screen offers "remove the sample content" while keeping the look:

```bash
wp geodir tool run blueprint_undo --keep=design,theme,plugins --yes
```

The stamp is the `_asf_blueprint_run` meta key holding the run id. Removing it from an object keeps that object through an undo.

---

## Hooks

- `ayecode_blueprint_register` (action): blueprints were enabled for `$product`; register sections and schemas.
- `ayecode_blueprint_schema` (filter): the composed schema for a product.
- `ayecode_blueprint_can_use` (filter): whether a part requiring `$slug` may be applied.
- `ayecode_blueprint_product_version` (filter): the installed version of a product named in `requires.products`. Empty means not active.
- `ayecode_blueprint_menu_target` (filter): resolve a menu item `target` to `wp_update_nav_menu_item()` arguments or a URL.
- `ayecode_blueprint_apply_design` (filter): apply a `design` for your builder. Return an array (applied), a `WP_Error` (could not), or the value untouched (not yours).
- `ayecode_blueprint_undo_design` (action): undo a design your builder applied.
- `ayecode_blueprint_edited` (filter): a blueprint after review edits (`options.set`, `options.exclude`) were applied.
- `ayecode_blueprint_applied`, `ayecode_blueprint_undone` (actions): a run finished applying, or was undone and removed.
- `ayecode_blueprint_done_url` (filter): where to send someone once a blueprint is applied.
- `ayecode_blueprint_image_hosts` (filter): the hosts a blueprint may download images from.
- `ayecode_blueprint_export` (filter): add your top-level key to an exported blueprint.
- `ayecode_blueprint_export_skip_page`, `ayecode_blueprint_export_page`, `ayecode_blueprint_export_menu_target` (filters): shape the exported pages and menu items.

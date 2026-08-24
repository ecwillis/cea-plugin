# US States Map Block: Implementation Plan

A second theme block: an interactive-but-static map of the United States.
States an editor has configured render in a highlight color and link to
that state's page; every other state renders in a neutral color with no
link. Zero JavaScript is required for the core experience — every active
state is a real, crawlable `<a href>` — matching the "static, minimal JS,
SEO-friendly" requirement directly.

This plan assumes [BLOCKS-PLAN.md](BLOCKS-PLAN.md) and its six completed
steps: `CEA_Block_Base`, `CEA_Block_Registry`, the shared `cea` block/
widget category, the `edit_posts`-vs-`manage_options` capability split, and
the `@wordpress/scripts` build pipeline all already exist and need no
changes to support this block. That reuse is the payoff of building that
framework generically in step 3 rather than coupling it to forms.

Decisions locked in with the user (2026-08-22):

- **Data model**: a **global directory** — one site-wide state→link list,
  managed on a new **CEA > State Links** admin screen (`manage_options`,
  matching the SMTP/Mailchimp settings screens). The block itself carries
  no per-instance state list; every placement of the block/widget shows
  the same directory automatically.
- **SVG source**: sourced from a public-domain map rather than hand-drawn
  or guessed from memory — see §3 for the specific file, verified live.
- **Editor UX for assigning links**: a list/repeater UI, but on the new
  **CEA > State Links** admin screen (a normal wp-admin page), not inside
  the block editor itself — because the data is global, the block's own
  editor UI doesn't need a picker at all (see §4).
- **Highlight coloring**: one shared highlight color and one shared base
  (neutral) color, both editable per block/widget placement — not a
  per-state custom color.

## 1. What this reuses vs. what's new

Reused as-is, no changes needed:

- `CEA_Block_Base` / `CEA_Block_Registry` — this block is a second
  `CEA_Block_Base` implementation, registered the same way `CEA_Form_Block`
  is.
- The shared `cea` category (Gutenberg `block_categories_all` filter,
  Elementor `elementor/elements/categories_registered`) — already
  registers once in `CEA_Blocks`, applies to any block/widget that
  declares it.
- `CEA_Elementor_Integration` — already generic; `init_elementor()` will
  pick up this block's widget the same way it already picks up the form
  widget, via `elementor_widget_class()`.
- The build pipeline (`@wordpress/scripts`, `src/blocks/<slug>/` →
  `build/blocks/<slug>/`, `npm run build`).
- The capability split: `edit_posts` to place the block/widget on a page
  (same as the form block); `manage_options` to manage the underlying data
  (here, the state→link directory, mirroring how `manage_options` already
  gates the form *builder* while `edit_posts` only gates *placing* a
  published form).

New for this block:

- No REST route. The form block needed one because its editor picker had
  to fetch a live list of forms. This block's editor UI has no picker at
  all — the data is global, so the canvas is just a `ServerSideRender`
  preview plus two color controls. (If a later revision needs the editor
  to show "which states currently have no link yet," that would be the
  first thing that would justify adding one — see Open Items.)
- A new small settings subsystem (`CEA_State_Links_Settings` +
  `CEA_State_Links_Settings_Page`), structurally identical to
  `CEA_Mailchimp_Settings` / `CEA_Mailchimp_Settings_Page`.
- A static SVG asset shipped with the plugin.

## 2. Data model & admin settings screen

**Storage**: one `wp_option` (e.g. `cea_state_links`), not a new post type
— this is closer to the SMTP/Mailchimp settings (single small config blob)
than to Forms (many independent, revisable records). Shape:

```php
array(
    'CA' => array( 'url' => 'https://example.com/jobs/california/', 'label' => '' ),
    'TX' => array( 'url' => 'https://example.com/jobs/texas/', 'label' => 'Texas openings' ),
    // ...
)
```

`CEA_State_Links_Settings` (mirrors `CEA_Mailchimp_Settings`):

- `const OPTION_NAME = 'cea_state_links';`
- `get_links(): array` — returns the sanitized, current directory.
- `sanitize( array $raw ): array` — for each row: validate the state code
  against a canonical allowlist (see below), `esc_url_raw()` the URL and
  drop the row entirely if the URL doesn't survive validation (empty
  after sanitizing, or fails `wp_http_validate_url()` for absolute URLs —
  relative site-root paths like `/jobs/texas/` should also be accepted,
  matching how a normal internal link is usually authored), and
  `sanitize_text_field()` the optional label. Unknown/invalid state codes
  are dropped, not stored — the settings screen never persists garbage
  that the render path would then have to re-validate defensively.
- `activate()` — no-op or sets a default empty array on activation,
  matching the other `*_Settings::activate()` methods' pattern.

**Canonical state list**: a small new `CEA_Us_States` helper (or a const
on `CEA_State_Links_Settings`) holding the 50 states as
`[ 'CA' => 'California', ... ]` — the single source of truth the settings
sanitizer, the admin screen's dropdown, and the SVG-render step (§6) all
read from, so "which codes are valid" is never duplicated. **Washington
DC is intentionally excluded** — see §3.

**Admin screen** (`CEA_State_Links_Settings_Page`, `manage_options`,
registered under the existing **CEA** admin menu alongside Forms/SMTP/
Mailchimp): a repeater UI —

```
Add a state:  [ California ▾ ]  [ https://example.com/jobs/california/ ]  [ Optional label ]  [Add]

✓ California  → https://example.com/jobs/california/         [Edit] [Remove]
✓ Texas       → https://example.com/jobs/texas/  "Texas openings"  [Edit] [Remove]
```

The state dropdown excludes states already in the directory, so an editor
can't accidentally create two rows for the same state. New
`assets/admin/state-links.js` / `.css`, structurally similar to the
existing `assets/admin/forms.js` add/remove-row behavior (no drag-reorder
needed here — the list has no meaningful order, so it can just render
alphabetically by state name).

## 3. SVG asset

Verified directly, not assumed:
[Blank US map borders.svg on Wikimedia Commons](https://commons.wikimedia.org/wiki/File:Blank_US_map_borders.svg),
public domain (**PD-self**, no attribution required — confirmed by
reading the file's license statement directly). Fetched the actual file
(`upload.wikimedia.org/wikipedia/commons/c/ca/Blank_US_map_borders.svg`,
63KB) and inspected its real structure rather than trusting the page
description:

- 71 `<path>` elements, 64 `id` attributes, `viewBox="0 0 600 400"`.
- One `<g id="XX">` (lowercase USPS code) per state; multi-part states
  (Michigan's two peninsulas, Virginia's Eastern Shore, Hawaii's islands,
  New York's Long Island, etc.) correctly group multiple `<path>`s under
  one state `<g>`, so "highlight this state" only ever needs to target one
  `id`.
- IDs need cleanup: Adobe Illustrator export left numeric suffixes on some
  (`wy_1_`, `ca_2_`, `tn_2_`, ...) that need normalizing to plain
  lowercase USPS codes (`wy`, `ca`, `tn`), and there are a few non-state
  decorative groups (`background`, `divider`, `dividers`, `lines`,
  `fl_key_5_`) to keep as a non-interactive base layer, not treat as
  clickable regions.
- **All 50 states are present. Washington DC is not.** This is a real gap
  in this specific source, not a scope decision to punt on arbitrarily.
  Recommend shipping v1 without DC (DC isn't a state, and adding it means
  fabricating a small marker's coordinates by eye near the VA/MD border
  rather than using a traced shape — exactly the kind of "don't hand-draw
  this" risk the SVG-sourcing decision was meant to avoid). Flagged again
  in Open Items if it's wanted later.

Implementation step 1 (see §9) is fetching this file into the plugin
(`assets/public/us-states-map.svg`), stripping Illustrator cruft, and
normalizing every state `<g>`'s `id` to a clean lowercase USPS code —
verified afterward by asserting all 50 expected ids are present and
exactly 50 (no duplicates, nothing extra) via a script, not by eye.

## 4. Gutenberg: the `cea/states-map` block

`src/blocks/states-map/block.json`:

```json
{
  "apiVersion": 3,
  "name": "cea/states-map",
  "title": "US States Map",
  "category": "cea",
  "icon": "location-alt",
  "attributes": {
    "highlightColor": { "type": "string", "default": "#2563eb" },
    "baseColor": { "type": "string", "default": "#d1d5db" }
  },
  "supports": { "html": false },
  "editorScript": "file:./index.js"
}
```

- **Dynamic block**, same as the form block: `save()` returns `null`,
  `render_callback` does the work.
- **Editor UI**: no picker needed (see §1) — just two `ColorPicker`
  controls in `InspectorControls` for `highlightColor`/`baseColor`, a
  short note with a link to **CEA > State Links** for managing which
  states have pages (an `<ExternalLink>`, since it leaves the block editor
  entirely), and `<ServerSideRender block="cea/states-map"
  attributes={...} />` in the canvas — the preview is the real rendered
  map, reading the real live directory, not a mockup.
- If the directory is empty (no states configured yet), `render()` still
  outputs the full neutral-colored map (so the block never looks broken)
  plus, for `edit_posts` users only, the same kind of small diagnostic
  note the form block uses for its empty states ("No states have pages
  yet — add some under CEA > State Links.").

`CEA_States_Map_Block extends CEA_Block_Base`:

- `slug()` → `'cea/states-map'`
- `build_path()` → `CEA_PLUGIN_DIR . 'build/blocks/states-map'`
- `normalize_attributes()` — validates `highlightColor`/`baseColor` as
  `#rrggbb` hex (`sanitize_hex_color()`), falling back to the block.json
  defaults for anything else.
- `render()` — see §6.
- `elementor_widget_class()` — lazy-requires
  `class-cea-states-map-elementor-widget.php`, same pattern as
  `CEA_Form_Block`.

## 5. Elementor: the US States Map widget

`CEA_States_Map_Elementor_Widget extends \Elementor\Widget_Base`
(`includes/blocks/states-map/class-cea-states-map-elementor-widget.php`,
lazily required — same soft-dependency mechanics already built in
`CEA_Block_Registry`/`CEA_Elementor_Integration`, no changes needed
there):

- `get_name()` → `'cea_states_map'`, `get_categories()` → `['cea']`.
- Two `Controls_Manager::COLOR` controls (`highlight_color`,
  `base_color`), same defaults as the block.json attributes.
- `render()` constructs a `CEA_States_Map_Block` and calls its `render()`
  directly with the widget's settings — identical "one render core" as
  the form widget.

## 6. Rendering pipeline

`CEA_States_Map_Block::render( $attributes )`:

1. Load `assets/public/us-states-map.svg` (the cleaned template from §3)
   into a `DOMDocument` — parsed fresh per render rather than cached in
   v1; a 60ish-KB DOM parse is cheap, and premature caching here would
   need its own invalidation story (settings change → cache bust) for a
   cost that hasn't been shown to matter yet. Revisit only if profiling
   actually shows this render path is hot.
2. For each of the 50 canonical state codes (`CEA_Us_States`), find its
   `<g id="xx">`:
   - **In the directory** (`CEA_State_Links_Settings::get_links()`): wrap
     the `<g>` in an `<a href="{esc_url}">`, add class
     `cea-states-map__state cea-states-map__state--active`, set
     `aria-label` to the state's full name plus the optional label
     (`"California – Texas openings"`-style, only when a label was set),
     and add a `<title>` child (native, JS-free browser tooltip).
   - **Not in the directory**: leave as a plain (non-anchor) `<g>`, class
     `cea-states-map__state--inactive`, `aria-hidden="true"` (it's
     decorative, not interactive, for a screen reader).
3. Add `aria-hidden="true"` to the known decorative groups (`background`,
   `divider`, `dividers`, `lines`) so they're never announced or
   focusable.
4. Set the two color attributes as inline CSS custom properties on the
   wrapping `<div class="cea-states-map">` (`--cea-map-highlight`,
   `--cea-map-base`), and add `role="group"` +
   `aria-label="Map of U.S. states with available pages"` to that wrapper.
5. Serialize and return the markup. `assets/public/states-map.css`
   (enqueued from inside `render()`, same
   `CEA_Forms::enqueue_public_assets()`-style pattern as the form block)
   defines:
   - `.cea-states-map__state--active path { fill: var(--cea-map-highlight); }`
   - `.cea-states-map__state--inactive path { fill: var(--cea-map-base); }`
   - `:hover`/`:focus-visible` states (a slightly darker/lighter shade,
     via `filter: brightness(...)` so no second color variable is
     needed) and a visible focus outline on the `<a>` for keyboard users.
   - `svg { max-width: 100%; height: auto; }` for basic responsiveness.

No JavaScript ships for this block at all on the front end — every
interactive behavior above (click-through, hover, keyboard focus, native
tooltip) is native browser/CSS behavior on real anchor elements. This is
what "static, limited JS, SEO-friendly" means concretely: a crawler or a
JS-disabled browser sees exactly the same 50 (or however many are
configured) real `<a href>` links a JS-enabled visitor does.

## 7. Accessibility & SEO

- Every active state is a real `<a href>` with a meaningful
  `aria-label` — not a `<div onclick>` or a JS-attached handler, so it's
  in the tab order, works with Enter/Space, and is indexable by search
  engines without executing anything.
- Decorative map chrome (background, dividers, inactive states) is
  `aria-hidden`, so a screen reader user hears exactly the state names
  that actually go somewhere.
- Color alone doesn't carry all the meaning: the native `<title>` tooltip
  and the `aria-label` both state the destination in text, not just a
  color difference — relevant for colorblind users and for anyone
  skimming via screen reader.
- The SVG is inlined (not `<img src>`), so the state boundaries and text
  content are real DOM/text — a search engine indexing the page sees the
  same links a visitor would.

## 8. Security

- `CEA_State_Links_Settings::sanitize()` never persists a URL that fails
  `esc_url_raw()`, or a state code outside the 50-entry allowlist — so
  `render()` never has to defensively re-validate untrusted data; it only
  ever reads already-sanitized settings.
- The admin screen is `manage_options`-gated, same trust boundary as the
  existing SMTP/Mailchimp settings screens — placing the block on a page
  only requires `edit_posts` (matching the form block's precedent), but
  *deciding which pages states link to* is an admin-level decision, same
  as *building* a form is.
- No REST route, so no new public-facing attack surface at all for this
  block — the entire feature is either a `manage_options`-gated admin
  screen or PHP-only rendering.

## 9. Testing

Same two-tier convention as the form block:

- `tests/states-map-smoke.php` (non-mutating): block/widget registration
  (`WP_Block_Type_Registry`, and — if Elementor is active —
  `Widgets_Manager::get_widget_types()`), `CEA_Us_States` has exactly 50
  entries with no duplicates, `CEA_State_Links_Settings::sanitize()`
  rejects an invalid state code and a `javascript:` URL, in isolated
  calls with no option writes.
- `tests/states-map-integration.php` (mutating, self-cleaning): saves a
  small fixture directory (2–3 states) via `CEA_State_Links_Settings`,
  renders the block for an active and an inactive state, asserts the
  active state's markup contains a real `<a href>` to the exact
  configured URL and the inactive state's doesn't contain an anchor at
  all, restores the original option value (or deletes it if it didn't
  exist) in a `finally` block — mirroring exactly the fixture-then-
  restore discipline already proven reliable in `tests/blocks-
  integration.php`.
- Manual/visual check (can't be automated): confirm the map is legible
  and state click targets are reasonably tappable on a real small-state
  cluster (New England) on an actual mobile viewport — small states are
  a known usability weak point for any US click-map, noted here rather
  than silently ignored.

## 10. Suggested implementation order

All six steps below are done, implemented in order, each verified live
before moving to the next — not written speculatively and tested at the
end.

1. ✅ **Done** — Fetched the actual file from Wikimedia Commons
   (`upload.wikimedia.org/wikipedia/commons/c/ca/Blank_US_map_borders.svg`,
   63KB, confirmed PD-self), then cleaned it with a real XML parser
   (Python `xml.etree.ElementTree`), not regex-and-hope: stripped the
   Illustrator `DOCTYPE`/entity indirection, normalized 20 Illustrator
   dedup-suffixed ids (`wy_1_` → `wy`, etc.) to plain lowercase USPS
   codes, stripped every state shape's hardcoded `fill="#FFFFFF"` (74
   occurrences — confirmed by grep count, not assumed) so CSS classes can
   color them without a specificity fight, and baked `aria-hidden="true"`
   onto the two decorative elements (`background`, `lines`). Verified
   programmatically after each change (exactly 50 unique ids, matching
   the USPS-50 set exactly, zero remaining `fill="#FFFFFF"`) — then
   **rendered it to a real PNG (via `cairosvg`, installed for this
   purpose) and looked at it**, twice: once as a plain silhouette
   confirming the fill-stripping worked and the overall shape is a real,
   correctly-proportioned US map with AK/HI insets, and once with test
   CSS highlighting CA/TX (single-part) and MI/VA/HI (multi-part, to
   prove the `<g id="xx">` grouping strategy for split states actually
   works) — both images are in the earlier conversation turns. Shipped
   to `assets/public/us-states-map.svg` (61KB) only after that visual
   confirmation, not before.
2. ✅ **Done** — `CEA_Us_States` (50-state constant, cross-checked by
   script against the actual shipped SVG's ids — not just written from
   memory and trusted) and `CEA_State_Links_Settings`. Every sanitizer
   boundary case from §9 (invalid code, `javascript:` URL, relative
   path, missing URL, duplicate code, malformed input) exercised live
   before any UI existed, each producing the exact expected result and
   admin notice.

   One real bug found and fixed here, not just confirmations: testing
   `sanitize()` through the *actual* WordPress Settings API pipeline
   (`apply_filters( 'sanitize_option_...', ... )` then `update_option()`,
   not just calling the method directly) revealed that `update_option()`
   re-runs the registered sanitize callback on **every** call for an
   option with a `register_setting()`-registered filter — not only
   admin-form submissions. A direct `update_option()` call with the
   method's own final output shape (`{CODE => {url, label}}`, e.g. from
   a future migration script or `wp option update`) was silently wiped
   to empty, because `sanitize()` only recognized the raw admin-form
   shape (`{rows: [...]}`). Fixed by having `sanitize()` also recognize
   and correctly re-validate its own output shape, restoring it
   idempotently. This wasn't a hypothetical edge case — it's exactly
   what this test's own cleanup block needs to do to restore a
   pre-existing option value, so the fix was load-bearing for the test
   suite's own reliability, not just defensive polish.
3. ✅ **Done** — `CEA_State_Links_Settings_Page` (mirrors
   `CEA_Mailchimp_Settings_Page` exactly: WP Settings API, `manage_options`)
   plus `assets/admin/state-links.js`/`.css` (mirrors `forms.js`'s
   `<script type="text/html">` + `__INDEX__` template-cloning pattern).
   Verified by driving the real save pipeline end to end — `update_option()`
   with the raw submission shape, confirming `get_links()` returns the
   correctly sanitized/keyed result — and by rendering the actual admin
   page HTML and confirming saved rows appear pre-filled/pre-selected
   while the JS row template stays blank. Two apparent failures during
   this step turned out to be test-setup mistakes, not product bugs,
   confirmed by inspecting exact raw HTML rather than trusting a
   plausible-looking assertion: `CEA_State_Links_Settings_Page::
   register_hooks()` is `is_admin()`-gated in `CEA_Plugin::init()`
   (false in a WP-CLI context), so the test calls `register_settings()`
   directly instead of relying on `admin_init` — the same technique
   `tests/submissions-integration.php` already uses; and WordPress's
   `selected()` helper outputs `selected='selected'`, not a bare
   `selected` attribute, which an early assertion's string search didn't
   account for.
4. ✅ **Done** — `CEA_States_Map_Block` (the DOMDocument-based transform
   pipeline from §6) + `block.json` + `edit.js` (`PanelColorSettings` +
   `ServerSideRender`, no picker — see §1), registered through the
   existing `CEA_Block_Registry` with exactly the one new line predicted:
   `CEA_Block_Registry::register( new CEA_States_Map_Block() )` in
   `CEA_Blocks::register_blocks()`. Zero changes needed to
   `CEA_Block_Registry`, the category filter, or anything else in
   `BLOCKS-PLAN.md`'s framework — confirming that bet paid off a second
   time. Verified far beyond "it returns well-formed XML": exercised
   every render state (active single-part state, active multi-part
   state with and without a custom label, inactive state, empty
   directory for an editor vs. an anonymous visitor) directly, then
   through the real `/wp/v2/block-renderer/cea/states-map` REST route
   (the exact one Gutenberg's `ServerSideRender` calls), then **rendered
   the actual PHP-generated markup to a PNG and looked at it** — five
   real states (CA, TX, MI, FL, NY) correctly highlighted, Michigan's
   two peninsulas correctly colored as one unit, everything else
   correctly neutral — and finally published a real page with
   `<!-- wp:cea/states-map {"highlightColor":"#16a34a"} /-->` and
   fetched it over actual HTTP, confirming the enqueued CSS, the custom
   color, and exactly one real anchor with the correct `href` and
   `aria-label`.
5. ✅ **Done** — `CEA_States_Map_Elementor_Widget`, same lazy-require
   pattern as the form widget (`CEA_States_Map_Block::
   elementor_widget_class()`), confirmed via the installed Elementor's
   own source (not memory) that `eicon-google-maps` exists and that
   `Controls_Manager::RAW_HTML`'s `raw` key is the right shape for the
   "Manage state links" admin-screen link control. Zero changes needed
   to `CEA_Elementor_Integration`, confirming the second half of the
   framework bet. Verified through Elementor's real
   `create_element_instance()` + `render_content()` path across the
   same render-state matrix as the block, then — applying the
   `set_is_built_with_elementor()` lesson learned in `BLOCKS-PLAN.md`'s
   step 5 up front this time, rather than rediscovering it — published a
   real Elementor page and fetched it over HTTP, confirming Elementor's
   own `elementor-widget-cea_states_map` wrapper markup, the custom
   color, and the correct real link.
6. ✅ **Done** — Tests were written incrementally alongside steps 2–5
   (`tests/states-map-smoke.php`, `tests/states-map-integration.php`),
   not deferred to the end, mirroring `BLOCKS-PLAN.md`'s own practice.
   This step was the wrap-up: README updated (`## Theme blocks` gained a
   "US States Map block" subsection, plus the two new test commands),
   and the plugin bumped to `0.7.0` (header, `CEA_PLUGIN_VERSION`,
   `package.json`, resynced `package-lock.json`) with a changelog entry.
   Confirmed no code hardcoded the literal string `0.6.0` before
   bumping, same check performed before the `0.6.0` bump in
   `BLOCKS-PLAN.md`.

## Post-ship bug: State Links admin JS never loaded

Reported by the user after this plan shipped: **CEA > State Links**
rendered fine, but clicking "Add a state" did nothing, and
`state-links.js` never appeared to load on that screen.

**Root cause**: `CEA_State_Links_Settings_Page::enqueue_assets()` checked
`$hook === 'cea-plugin_page_' . self::SUBMENU_SLUG` — a *guessed* hook
string, assuming a submenu's hook prefix is derived from its parent
menu's *slug* (`cea-plugin`). It isn't. Reading WP core's
`add_menu_page()` directly (`wp-admin/includes/plugin.php`) shows the
prefix actually comes from `sanitize_title()` of the parent's *menu
title* — here `"CEA"` → `"cea"` — so the real hook is
`cea_page_cea-state-links`. The guessed string never matched, so the
`return;` guard silently fired on every request and the assets never
enqueued. The page still rendered correctly (it doesn't depend on the
JS to display), which is exactly why this shipped unnoticed — nothing
about the original implementation's own verification (§10, step 3)
exercised `admin_enqueue_scripts` at all, only `register_settings()` and
`render_page()` directly.

**Fix**: stopped guessing the hook string entirely. `add_submenu_page()`
already returns the real hook suffix as its own return value — WordPress
core's own designed mechanism for exactly this problem — so
`register_page()` now captures it (`self::$hook_suffix = (string)
add_submenu_page( ... )`) and `enqueue_assets()` compares against that
captured value instead of re-deriving it. This is immune to a future
menu-title change breaking it the same way again.

**Verified, not just reasoned about**:
- Confirmed the exact real hook (`cea_page_cea-state-links`) by calling
  WP core's own `get_plugin_page_hookname()` directly, both in isolation
  and by driving the actual `admin_menu` sequence (`CEA_Forms_Admin::
  register_root_page()` then `CEA_State_Links_Settings_Page::
  register_page()`, in that order — order matters, since the parent's
  hook prefix must already be registered).
- Confirmed the fix by checking `wp_script_is()`/`wp_style_is()`
  (`'enqueued'`) against WordPress's own script/style queue — the exact
  mechanism WP's admin-footer printing loop uses — and by calling
  `wp_print_scripts()` directly to see the literal `<script src=
  ".../state-links.js?ver=0.7.0">` tag that would reach the browser.
  Also confirmed the negative case: an unrelated admin hook correctly
  does *not* enqueue these assets.
- A full authenticated-HTTP reproduction (fetching the real admin URL
  with a browser-equivalent cookie) was attempted but not completed —
  `wp-admin`'s `auth_redirect()` needs the separate `AUTH_COOKIE` scheme,
  not just `LOGGED_IN_COOKIE`, and constructing that correctly was more
  cookie-plumbing effort than the additional confidence was worth once
  `wp_print_scripts()` had already produced the literal tag WordPress
  would emit. Noted here rather than silently skipped.
- While fixing this, found and fixed a second bug in the test I wrote to
  cover it: the new smoke-test assertions initially failed because
  `states-map-smoke.php` never calls `wp_set_current_user()`, and both
  `add_menu_page()`/`add_submenu_page()` require
  `current_user_can( $capability )` to register at all
  (`add_submenu_page()` returns `false` otherwise). This was the test
  missing setup, not a regression in the fix — confirmed by reproducing
  the exact mechanism in an isolated script before touching the test.

Landed as a permanent regression test in `tests/states-map-smoke.php`
("CEA_State_Links_Settings_Page admin asset enqueuing" section) that
drives the real `admin_menu` → `admin_enqueue_scripts` sequence and
computes the expected hook via WP core's own function rather than
hardcoding it a second time.

## Post-ship enhancement: configurable border (stroke) color

Requested by the user: a third color control, alongside highlight and
base, for the state boundary lines.

This needed more than adding an attribute — §3's original SVG cleanup
deliberately left `stroke="#000000"` on every state shape as "not
something described as configurable," so making it configurable meant
going back into the template. Handled with the same care as the original
`fill` stripping, but with one important difference caught before making
the change rather than after: **SVG's own default value for `stroke` is
`none`**, unlike `fill`, which defaults to black. Simply stripping the
attribute without a solid CSS fallback would have made every border
vanish, not fall back to black — confirmed this distinction against the
SVG spec before touching the file, not discovered by a broken render
afterward.

Implementation:

- Stripped `stroke="#000000"` from all 76 occurrences (74 state shapes +
  the 2 AK/HI inset divider lines — the same count relationship as the
  original 74 `fill="#FFFFFF"` + those same 2 dividers, confirmed by
  count before and after) — a single mechanical pass, same technique as
  the original fill cleanup. Re-ran the full integrity check afterward
  (exactly 50 unique ids matching USPS-50, zero leftover `fill=`/`stroke=`
  overrides) rather than assuming the second pass didn't disturb anything
  the first one had already verified.
- Added `stroke: var(--cea-map-stroke, #000000)` to `.cea-states-map svg`
  in `states-map.css` — deliberately on the `svg` element itself, not a
  `.cea-states-map__state*` class, so it applies uniformly to state
  shapes *and* the divider lines via the same inheritance mechanism `fill`
  already relies on, with an explicit fallback given the `none`-default
  risk above.
- `CEA_States_Map_Block`: `DEFAULT_STROKE_COLOR`, a `strokeColor` entry in
  `normalize_attributes()` (same `sanitize_hex_color()` validation as the
  other two), and a third `--cea-map-stroke` custom property in `render()`.
- Gutenberg: third entry in `edit.js`'s `PanelColorSettings`, labeled
  "Border color" for the end-user-facing name (`strokeColor` stays the
  attribute/internal name, matching SVG terminology and the PHP side).
- Elementor: third `Controls_Manager::COLOR` control (`stroke_color`),
  same "Border color" label, passed through to
  `CEA_States_Map_Block::render()` exactly like the other two.

**Verified with the same rigor as the original build, not assumed
because the pattern already existed**: rendered the cleaned SVG to a PNG
with a distinct test stroke color before touching any PHP/JS, confirming
every state boundary *and* the AK/HI divider lines picked it up via
inheritance. After the PHP/JS changes, exercised `render()` directly
(default falls back to `#000000`; a custom color is applied; an invalid
value falls back to the default; no leftover inline `stroke` attribute
remains to fight the CSS) and then rendered the actual PHP-generated
output to a PNG again — confirmed visually a second time, from the real
code path this time, not just the template in isolation. Folded all of
this into the existing `tests/states-map-integration.php` (both the
block's own `render()` and, gated on Elementor being active, the widget's
`stroke_color` control) rather than leaving it as one-off verification.

## Open items for later (not blocking this plan)

- Washington DC is excluded from v1 (see §3) — revisit if requested,
  likely as a small hand-placed marker near the VA/MD border rather than
  a traced shape, called out explicitly as an approximation if built.
- No REST route/picker exists because the editor UI doesn't need one yet.
  If a future revision wants the block editor to show "N states still
  need a link" or similar, that's the point where a small read-only REST
  route (mirroring `cea/v1/forms`) would become worth adding.
- DOM parsing happens on every render with no caching — fine at current
  scale; revisit only if profiling shows it matters.

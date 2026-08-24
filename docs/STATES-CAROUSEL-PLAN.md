# US States Carousel — design and verification record

A follow-on to [docs/STATES-MAP-PLAN.md](STATES-MAP-PLAN.md): a second block/widget reading the same **CEA > State Links** directory, this time as a carousel — each configured state's flag image above its name, linking to its page.

## 1. Request and clarifying decisions

The user's request: "create a carousel as an additional block / elementor widget of the states that have been added to the state administrative tool that shows the name of the state below an icon image of the state flag that goes with that state."

Two things needed deciding before writing code, both resolved by asking rather than assuming:

1. **Carousel mechanics.** Offered a pure-CSS scroll-snap-only approach vs. a JS-driven carousel with arrow controls. The user chose **JS-driven with arrow controls**.
2. **Flag image source.** Offered (a) a bundled set of flag SVGs shipped with the plugin, or (b) linking out to a third-party flag CDN. The user rejected both and gave a different instruction: **"Make the images of the flags uploadable by an end user to source themselves."** This is the binding design — flag images are admin-uploaded via the WordPress Media Library, not sourced or bundled by this plugin.

That second decision is why this feature has two parts: a **flag_id** field added to the existing State Links directory (with a Media Library picker on the admin screen), and the carousel block/widget itself that consumes it. Building the picker first, then the carousel, kept each piece independently testable.

## 2. Data model: `flag_id` on the existing directory

Rather than a new option or a separate admin screen, `flag_id` was added as a third field alongside the existing `url`/`label` on each state's row in `cea_state_links` (see `CEA_State_Links_Settings`). Reasoning: it's still "per state, admin-configured, global," exactly the shape the existing directory already has — a new option would just be the same data split across two places for no benefit.

`get_links()` normalizes every entry to always have all three keys via `wp_parse_args()`, so **entries saved before this field existed** (the site's real live HI/NC/TX/VA rows, all pre-dating this feature) come back with `flag_id: 0` rather than a missing key — callers never need their own `isset()` check, and old data isn't broken by the new field. Verified directly: fed a raw option shaped `{'NC': {'url': ..., 'label': ...}}` (no `flag_id` key at all) into `get_links()` and confirmed the normalized read added `flag_id => 0` without touching `url`. See `tests/states-carousel-integration.php`.

## 3. Sanitization: fail closed on a bad attachment ID

`flag_id` is validated with `wp_attachment_is_image()` in `CEA_State_Links_Settings::sanitize()`. An ID that isn't actually an image attachment — deleted, wrong post type, a hand-edited form field — is dropped to `0` rather than trusted, because it's used directly in `wp_get_attachment_image()` downstream. A dropped flag produces an admin notice (`cea_state_links_invalid_flag`) rather than silently vanishing.

Verified against real data, not synthetic-only: a real image attachment ID is kept; a real *non-image* post's ID (borrowed read-only from the live site, not created for the test — see the note in section 6 below) is rejected to `0`; a nonexistent ID (`999999999`) is rejected to `0`; a non-numeric string is safely defaulted to `0` via `absint()`.

`CEA_States_Carousel_Block::build_item()` **re-validates** `wp_attachment_is_image()` at render time too, not just at save time — defensive against an attachment being deleted from the Media Library after a state link was saved with it. A stale `flag_id` falls back to the placeholder (section 4) rather than rendering a broken `<img>` or fataling. Verified directly by rendering a saved entry pointing at a nonexistent attachment ID.

## 4. Admin UI: Media Library picker, not a URL field

The State Links screen (`CEA_State_Links_Settings_Page`) gained a "Flag image (optional)" column per row: a thumbnail preview, a **Select image**/**Remove** button pair, and a hidden `flag_id` input — driven by `wp.media()`, WordPress's own Media Library frame, via `wp_enqueue_media()`. Chosen over a raw attachment-ID or URL text field because the user's instruction was specifically about *uploading*, and `wp.media()` is the standard, familiar way every other WordPress screen does that (including drag-and-drop, existing-library search, and cropping) — building a custom uploader would have been strictly worse for less reason.

Verified with a full real, authenticated browser session (Playwright against the live wp-admin, not a mock) during this feature's build: opened the real media modal, selected a real attachment, confirmed the hidden input/preview/remove-button state updated correctly, and confirmed removing cleared it back to `flag_id=0` — all without ever submitting the form, so the site's real State Links data was never at risk during that session. Regression coverage for the picker's markup and its `wp_enqueue_media()` dependency now lives in `tests/states-carousel-smoke.php`.

## 5. The carousel block/widget itself

`CEA_States_Carousel_Block` (`cea/states-carousel`) follows the same `CEA_Block_Base` pattern as `CEA_States_Map_Block`: no attributes, no per-placement picker — which states appear (and their flags) is entirely global, managed on the State Links screen, exactly like the map. Both the Gutenberg block and the Elementor widget (`CEA_States_Carousel_Elementor_Widget`) delegate to the same `render()`, so markup never drifts between the two editors.

Per state: the uploaded flag (`wp_get_attachment_image()`, `thumbnail` size, `alt=""` since the state name is already visible text directly below it inside the same link — a screen reader announcing both would just repeat itself) if one is set and still valid, or a plain placeholder box showing the state's two-letter code if not. The whole thing is one real `<a href>` to that state's configured page — no JavaScript required for the link itself, matching the map block's "real anchors, not JS click handlers" approach. An empty directory shows an inline placeholder to editors (`current_user_can( 'edit_posts' )`) and nothing to visitors, same convention as the map.

## 6. Carousel mechanics: CSS scroll-snap track + JS arrow controls

Per the user's explicit choice (section 1), prev/next `<button>` controls scroll the track (`track.scrollBy({ left: track.clientWidth * 0.8 * direction, behavior: 'smooth' })` — a "page" is 80% of the visible width, not a fixed pixel count, so the step scales with however many items fit at the current viewport width) and disable themselves at either end. The track itself uses CSS `scroll-snap-type: x proximity` and is natively scrollable/swipeable on its own — deliberately, so if the JS fails to load for any reason, the carousel degrades to a plain scrollable list rather than breaking outright.

**A real bug caught by browser testing, not just code review:** the initial arrow-disabled check compared `track.scrollLeft <= 1`. In real Chromium, the track's own edge padding (`padding: 4px 2px 12px`) interacting with scroll-snap left `scrollLeft` at `2px` at rest, not `0` — so the exact `<= 1` comparison left *both* arrows enabled at the true start of the track (the "prev" arrow should have been disabled). Fixed with a small `EDGE_TOLERANCE` (4px) instead of an exact comparison. Confirmed directly via Playwright driving real Chromium: initial state (prev disabled, next enabled), scroll direction on each click, boundary disabling at the genuine end after repeated clicks (looped on the button's own `disabled` state rather than a fixed click count, so the test doesn't assume how many items fit at a given width), re-enabling on scrolling back, and that the arrows are real, keyboard-focusable `<button>` elements — see the Playwright script referenced in this feature's build session (not committed; ad hoc verification, superseded by the permanent smoke/integration coverage in `tests/states-carousel-*.php` for anything that doesn't need a real browser).

## 7. Test coverage

- `tests/states-carousel-smoke.php` (non-mutating): block/widget registration, public asset presence and key selectors, `sanitize()`'s flag_id validation as a pure function (missing/zero/nonexistent/non-numeric), the admin screen's flag-picker markup, and that `wp_enqueue_media()` is actually called on that screen (confirmed live which script handle it registers — `media-editor` — rather than assumed).
- `tests/states-carousel-integration.php` (mutating; restores the real option in a `finally` block): `get_links()`'s legacy-data normalization, `sanitize()` against a **real** image attachment and a **real** non-image post (see the note below on why these are borrowed rather than created), full block rendering (real flag image, no-flag placeholder, stale/deleted-flag placeholder), the Elementor widget (soft dependency — only asserted if Elementor is active), the block-renderer REST route Gutenberg's editor preview actually calls, and the empty-directory placeholder's editor/visitor visibility split.

**Environment note, recorded for anyone re-running these tests elsewhere:** the integration test borrows a real, pre-existing image attachment and a real, pre-existing non-image post from the live site read-only (queried by a simple "first match" SQL lookup), rather than creating a temporary attachment via `wp_upload_bits()`. That was the original design — an EACCES-style failure was hit directly, not assumed, running as the CLI user this session had (not `www-data`), which lacks filesystem write access to `wp-content/uploads`. Borrowing avoids that entirely and is a strictly safer choice anyway: nothing is created or deleted, and if no matching real attachment/post exists on a given install, that portion of the test emits a `WP_CLI::warning()` and skips gracefully rather than failing.

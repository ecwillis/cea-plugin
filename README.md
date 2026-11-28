# CEA Plugin

CEA Plugin provides provider-neutral SMTP delivery, a schema-driven WordPress form builder, private response storage, and Gutenberg/Elementor blocks for embedding forms and an interactive US states map in a theme.

## Requirements

- WordPress 6.3 or later
- PHP 7.4 or later
- Node.js and npm (to build theme blocks — see [Theme blocks](#theme-blocks))

## Forms

Administrators can manage forms under **CEA > Forms**. A form must contain at least one labeled field and one enabled, valid action before it can be published.

To reorder fields or actions, press and hold the four-arrow drag control, move the item vertically, and release it in the new position. The adjacent Move up and Move down buttons provide click and keyboard alternatives. The displayed order is saved with the form.

Supported fields:

- Text
- Email
- Telephone
- Textarea
- Select
- Radio buttons
- Checkbox

Embed a published form with:

```text
[cea_form id="123"]
```

The form builder displays the exact shortcode for each form. Forms are intentionally private WordPress records and do not have public archive or single URLs.

### Field keys and templates

Every saved field has a stable key. Labels can change without changing that key.

Email templates support:

- `{{all_fields}}`
- `{{field.FIELD_KEY}}`
- `{{form.id}}`
- `{{form.title}}`
- `{{site.name}}`
- `{{site.url}}`
- `{{submitted_at}}`

Unknown tokens are replaced with an empty string.

### Actions

Multiple actions can be added to a form. Enabled actions execute independently after the complete submission has passed server-side validation.

#### Email notification

Email notifications use WordPress's `wp_mail()` function. When CEA SMTP is enabled, form notifications use the same configured SMTP transport and fail-closed behavior as other WordPress email.

To reply directly to a submitter, choose their Email field in the notification's optional **Reply-To field** selector. Email fields added in the builder are available immediately. The submitted address is validated and added as a `Reply-To` header. A blank optional Email field sends the notification without that header. Leave the selector set to **None** to keep the default behavior.

#### Webhook

Webhooks send a JSON payload with the form ID/title, submission time, and normalized field values. URLs must use HTTPS unless the `cea_form_allow_insecure_webhook` filter explicitly opts into HTTP.

An optional signing secret adds this header:

```text
X-CEA-Signature: sha256=<HMAC-SHA256 of the raw JSON body>
```

The saved secret is never redisplayed in the form builder.

#### Mailchimp

Mailchimp actions add or update a consenting visitor in a Mailchimp Marketing audience. Configure the site-level connection under **CEA > Mailchimp**, test it to cache the account's audiences, and then add a Mailchimp action to a form.

Each action requires:

- An audience ID
- A mapped Email field
- A mapped Checkbox field for consent
- A new-contact opt-in mode

New contacts use double opt-in (`pending`) by default. Immediate subscription (`subscribed`) is available for consent processes that permit it. The action sends `status_if_new` and intentionally does not change an existing contact's subscription status, so an unsubscribed or cleaned contact is not silently resubscribed.

First name, last name, and static Mailchimp tags are optional. The default name merge tags are `FNAME` and `LNAME`, and can be changed per action to match the selected audience. If the visitor does not check the mapped consent field, Mailchimp is skipped while the form's other actions continue.

The Marketing API key is stored separately from SMTP or Mailchimp Transactional credentials and is never redisplayed. It can instead be supplied in `wp-config.php`:

```php
define( 'CEA_MAILCHIMP_MARKETING_API_KEY', 'your-api-key-us21' );
define( 'CEA_MAILCHIMP_SERVER_PREFIX', 'us21' ); // Optional when the key suffix is present.
```

The audience cache refreshes when the administrator tests the connection. A manual audience ID can be entered when cached choices are unavailable.

If every enabled action fails, the visitor receives a generic retry message and the response remains stored with a failed status. A deliberate retry after the post/redirect/get cycle receives a new token and creates a separate delivery attempt. Recent failure summaries also appear when the form is next edited; submission values and secrets are excluded from those summaries.

## Stored responses

Every valid response is saved to the WordPress database before Email, Webhook, Mailchimp, or custom actions run. Invalid, expired, rate-limited, and honeypot submissions are not stored. The saved snapshot contains the form ID and title, submission time, normalized field keys, labels, types and values, plus safe delivery outcomes. It does not contain action settings or credentials.

Administrators with the configured submissions capability can review responses under **CEA > Submissions** or follow **View responses** from the Forms list. Responses can be filtered by form, delivery status, review state, or date; marked reviewed; and permanently deleted. Delivery states mean:

- `processing`: the response was saved but final action outcomes have not been recorded.
- `completed`: every enabled action completed.
- `partial_failure`: at least one action completed and at least one failed.
- `failed`: every enabled action failed.

Responses are retained for 90 days by default. The Submissions screen can change retention to 30, 90, 180, or 365 days, retain responses until manual deletion, and run a protected bounded purge. Daily cleanup removes at most 500 expired responses per run. Deactivation unschedules cleanup without deleting responses.

## Confirmation behavior

A form can show an inline success message or redirect to a URL on the same WordPress site. External success redirects are rejected during configuration normalization.

Validation errors use a post/redirect/get flow and are stored in short-lived, one-time transients. Sanitized values are redisplayed so visitors can correct the highlighted fields.

## Security and privacy

Public submissions include:

- A form-specific WordPress nonce
- A honeypot field
- A minimum-fill-time check
- A per-form/client rate limit
- A server-rendered idempotency token with a browser fallback
- Schema-based input allowlisting
- Type-specific sanitization and validation

Only published forms accept submissions. Unexpected fields are discarded. Email recipients and headers are validated, webhook requests use `wp_safe_remote_post()`, Mailchimp requests use `wp_safe_remote_request()` against a validated Mailchimp data-center host, and only same-site confirmation redirects are accepted.

Mailchimp requests include only the mapped email, optional mapped name values, and configured tags. API errors stored for administrators exclude request bodies, credentials, and subscriber email addresses.

Validated submission entries are stored in the plugin's private submissions table. The plugin does not store visitor IP addresses, browser user agents, referrers, nonces, or honeypot values with responses. Short-lived transients may temporarily contain sanitized values after a validation error and are deleted when consumed or expire after five minutes. WordPress personal-data export and erasure tools include or delete responses matched through normalized Email fields. Deactivation and uninstall do not automatically delete stored responses.

Public-page caches must not retain form markup beyond the WordPress nonce lifetime. Test nonce behavior whenever full-page caching is enabled.

## Extension hooks

Action integrations:

- `cea_form_register_actions`
- `cea_form_action_types`
- `cea_form_before_actions`
- `cea_form_action_executed`
- `cea_form_action_failed`
- `cea_form_after_actions`

Rendering and validation:

- `cea_form_before`
- `cea_form_after`
- `cea_form_field_html`
- `cea_form_field_types`
- `cea_form_sanitized_field_value`
- `cea_form_validated_submission`

Submission storage:

- `cea_form_submission_stored`
- `cea_form_submission_storage_failed`
- `cea_form_submission_updated`
- `cea_form_submission_deleted`
- `cea_form_submission_capability`

Limits and transport:

- `cea_form_max_fields`
- `cea_form_max_actions`
- `cea_form_rate_limit`
- `cea_form_allow_insecure_webhook`

Custom actions register a definition with `CEA_Form_Action_Registry::register()`. Each definition supplies a label plus sanitize, validate, render, and execute callbacks. Execute callbacks must return `true` or `WP_Error`.

## Theme blocks

CEA Plugin ships a block framework so admin-editable content can be added to a live theme from the Gutenberg editor or Elementor, through one shared PHP render path per block type. See [docs/BLOCKS-PLAN.md](docs/BLOCKS-PLAN.md) for the design and rollout plan.

### CEA Form block

Insert **CEA Form** from the Gutenberg block inserter (under the **CEA Plugin** category), or drag the **CEA Form** widget from Elementor's **CEA Plugin** category onto an Elementor-built page. Choose a published form from the dropdown; the preview is the real rendered form in both editors, not a mockup. Anyone who can edit posts/pages can insert and configure it — placing an already-published form is a lighter permission than building one, which still requires the Forms admin capability. If the selected form is later unpublished or deleted, editors see an inline explanation; front-end visitors simply see nothing, matching how the `[cea_form]` shortcode already behaves for a missing form. Elementor is entirely optional: the widget only registers when Elementor is active, and the Gutenberg block works fully without it.

Block source lives in `src/blocks/` and is built with `@wordpress/scripts` into `build/`, which is not committed to version control. Run `npm ci && npm run build` before packaging or deploying the plugin — `register_block_type()` itself no-ops safely (no fatal, no warning) when a block's built `block.json` is missing, so an unbuilt checkout won't break the site, but blocks won't appear in the editor either.

```bash
npm ci
npm run build
```

During development, `npm run start` rebuilds on file changes, and `npm run lint:js` / `npm run lint:css` lint the block source (scoped to `src/`; the plugin's pre-existing hand-written JS/CSS in `assets/` and `tests/` predates this tooling and is intentionally not linted by it).

The automated tests below cover registration, capability boundaries, and rendered output for both editors. Before shipping a change to the block or widget, also check it visually: insert **CEA Form** as an Administrator and as an Editor-role user in both Gutenberg and Elementor (if installed), confirm the sidebar/panel picker only lists published forms, and confirm the front-end page matches what the editor previewed.

### US States Map block

Add links for any state under **CEA > State Links** (`manage_options`) — pick a state, enter its page's URL, and an optional label. Then insert **US States Map** from the Gutenberg inserter or Elementor's **CEA Plugin** category. Every configured state renders as a real, crawlable `<a href>` in the block's highlight color and shows a styled hover/focus tooltip with its plain state name (never the custom label); every other state renders in the base color with no link and no tooltip. Highlight, base, and border colors are all adjustable per block/widget placement; which states have links is global, set once on the State Links screen and shared by every map on the site.

No JavaScript ships with this block — click-through, hover, keyboard access, and the hover tooltip are all native browser/CSS behavior on real anchor elements, which is what "static, minimal JS" concretely means here: a search engine or a JS-disabled visitor sees the same links a JS-enabled visitor does. See [docs/STATES-MAP-PLAN.md](docs/STATES-MAP-PLAN.md) for the design, including the exact public-domain SVG source used, why Washington DC is excluded from the map, and how each state's tooltip position was computed and verified.

### US States Carousel block

Reads the same **CEA > State Links** directory as the map above — no separate configuration. For each configured state, add an optional flag image on that screen (**Select image**, next to its URL/label fields): any image in the Media Library, cropped to a small preview there and shown at a fixed size in the carousel. A state with no flag uploaded falls back to a plain box showing its two-letter code, rather than leaving a blank gap.

Insert **US States Carousel** the same way as the map (Gutenberg inserter or Elementor's **CEA Plugin** category). Each item is a real `<a href>` to that state's configured page, its flag (or code placeholder) above its full name. Prev/next arrow buttons scroll the track by roughly one screenful and disable at either end; the track itself is also natively scrollable/swipeable (CSS scroll-snap) if JavaScript fails to load, so the carousel degrades to a plain scrollable list rather than breaking. No states configured yet: editors see an inline placeholder; visitors see nothing. See [docs/STATES-CAROUSEL-PLAN.md](docs/STATES-CAROUSEL-PLAN.md) for the design and verification record, including why flag images are end-user-uploadable rather than bundled.

## Verification

Run PHP syntax checks:

```bash
find . -type f -name '*.php' -not -path './.git/*' -not -path './node_modules/*' -not -path './build/*' -print0 | xargs -0 -n1 php -l
```

Run JavaScript syntax checks:

```bash
node --check assets/admin/forms.js
node --check assets/public/forms.js
node tests/forms-admin-js-smoke.js
node tests/forms-js-smoke.js
```

Run the non-mutating WordPress smoke tests with the plugin active:

```bash
wp eval-file wp-content/plugins/cea-plugin/tests/smoke.php --path=/path/to/wordpress
```

Run the database integration tests. Test responses are permanently deleted in a cleanup block:

```bash
wp eval-file wp-content/plugins/cea-plugin/tests/submissions-integration.php --path=/path/to/wordpress
```

Run the non-mutating theme blocks smoke tests (requires `npm run build` first, since it asserts `cea/form` is registered):

```bash
wp eval-file wp-content/plugins/cea-plugin/tests/blocks-smoke.php --path=/path/to/wordpress
```

Run the theme blocks integration tests. Test forms and test users are permanently deleted in a cleanup block:

```bash
wp eval-file wp-content/plugins/cea-plugin/tests/blocks-integration.php --path=/path/to/wordpress
```

Run the non-mutating US states map smoke tests:

```bash
wp eval-file wp-content/plugins/cea-plugin/tests/states-map-smoke.php --path=/path/to/wordpress
```

Run the US states map integration tests. The state-links option is restored to its original value (or deleted, if it didn't exist) in a cleanup block:

```bash
wp eval-file wp-content/plugins/cea-plugin/tests/states-map-integration.php --path=/path/to/wordpress
```

Run the non-mutating US states carousel smoke tests (also covers the flag-image upload feature on the State Links admin screen):

```bash
wp eval-file wp-content/plugins/cea-plugin/tests/states-carousel-smoke.php --path=/path/to/wordpress
```

Run the US states carousel integration tests. The state-links option is restored to its original value (or deleted, if it didn't exist) in a cleanup block:

```bash
wp eval-file wp-content/plugins/cea-plugin/tests/states-carousel-integration.php --path=/path/to/wordpress
```

## Changelog

### 0.9.0

- Added the **US States Carousel** Gutenberg block and Elementor widget: a JS-driven, arrow-controlled carousel of every state configured on **CEA > State Links**, showing that state's uploaded flag image above its name, linking to its page.
- Added flag-image upload support to the **CEA > State Links** admin screen: an optional per-state image picker backed by the WordPress Media Library, feeding the new carousel. Existing state links saved before this field existed are unaffected — they simply have no flag until one is added.

### 0.8.2

- Added a visible hover tooltip to the **US States Map** block/widget: every linked state shows a styled label with its plain state name on hover/focus, distinct from the map's existing (but easy-to-miss) native browser tooltip. Unlinked states never show one. Pure CSS (`:has()`), no JavaScript.

### 0.8.0

- Added a border (stroke) color control to the **US States Map** block/widget, alongside the existing highlight and base colors — every state boundary (and the AK/HI inset divider lines) now respects it.
- Fixed **CEA > State Links**' admin JS/CSS not loading: the enqueue check compared against a guessed hook string that never matched WordPress's actual computed hook. Now captures the real hook from `add_submenu_page()`'s own return value instead.

### 0.7.0

- Added the **US States Map** Gutenberg block and Elementor widget: every configured state renders as a real, crawlable link in a highlight color; every other state renders in a neutral color with no link — no JavaScript required for click-through, hover, or keyboard access.
- Added **CEA > State Links**, a new `manage_options` admin screen for managing the site-wide state → page directory the map reads from.
- Added a public-domain (Wikimedia Commons, PD-self) US states SVG map asset at `assets/public/us-states-map.svg`.

### 0.6.0

- Added a block framework (`CEA_Block_Base` / `CEA_Block_Registry`) so admin-editable content renders through one shared PHP path regardless of which page builder placed it.
- Added the **CEA Form** Gutenberg block: published-forms picker, real server-rendered canvas preview, and a new `GET /cea/v1/forms` REST route scoped to `edit_posts`.
- Added the **CEA Form** Elementor widget under a shared "CEA Plugin" category in both editors. Elementor is an optional soft dependency — the widget registers only when Elementor is active, and the Gutenberg block works fully without it.
- Introduced the plugin's first Node/npm build step (`@wordpress/scripts`) for block source under `src/blocks/`; see [Theme blocks](#theme-blocks).
- Bumped the minimum WordPress version to 6.3 (from 5.7), required for directory-path block registration.

### 0.5.0

- Added durable storage for validated form responses before delivery actions run.
- Added delivery outcome tracking and database-backed duplicate protection.
- Added private response review, filtering, retention, and permanent-deletion controls under CEA > Submissions.
- Added WordPress personal-data export, erasure, and suggested privacy-policy integration.

### 0.4.0

- Added a site-level Mailchimp Marketing API connection and audience refresh.
- Added a consent-aware Mailchimp form action with double opt-in, name mappings, and tags.
- Extended action rendering and validation with current form-field context.

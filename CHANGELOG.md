# Changelog

## 2.25.0 - 2026-12-31

- Submission alerts show the whole release in Publish's approval-email layout: intro, customer, outlets and status, the button, title, featured photo, article with dateline, contacts and disclaimer, and the button again.
- Administrator recipients each get their own copy with a login link that works for 48 hours; customers' copies carry no login link. The login account is chosen on the Notifications tab, and all links can be cancelled there.
- Alerts are sent after the request has finished saving, one per recipient, without the email signature.
- The two default alert messages are now one sentence.
- Bundles Hexa WP Core 3.72.0.

## 2.24.10 - 2026-11-25

- Shows BCC addresses in Customer Notifications and shows To and BCC counts and addresses after both notification actions.

## 2.24.2 - 2026-11-16

- Removes rejected person rows from public search items and reindexes the result.
- Keeps the verified SMP profile-type metadata contract in one private constant pair, matching its ProfileSchema resolver without changing SMP.
- Keeps Hexa WP Core 3.63.0.

## 2.24.1 - 2026-11-16

- Pages public person search in the database, constrained to explicit SMP person metadata, with query-derived totals and stable ordering.
- Reuses one empty-page result and returns before building a release query when its category is missing.
- Keeps Hexa WP Core 3.63.0.

## 2.24.0 - 2026-11-16

- Serves separate public author and person-profile identities, exact author URL lookup, person search and published release lists by author or associated person.
- Excludes unpublished and password-protected releases and person profiles; exposes no account credentials or private profile fields.
- Bundles Hexa WP Core 3.63.0 and its shared consuming client.

## 2.23.0 - 2026-11-16

- Adds the release editor Verified Profiles query for published person profiles.
- Ranks SMP AI subject proposals by headline and opening-text evidence, rejects unsupported or low-confidence names, and retains subjects without a local profile for review.
- Attaches the selected existing profile on the next release save while preserving other associations.
- Bundles Hexa WP Core 3.62.1.

## 2.22.6 - 2026-11-05

- Restores the configured team BCC on customer live-links and draft-update notifications.
- Adds optional BCC support to the shared mailer with normalized recipients and no overlap with To.
- Bundles Hexa WP Core 3.56.1.

## 2.22.5 - 2026-11-05

- Corrects the category-link lookup syntax so the release edit screen loads.
- Bundles Hexa WP Core 3.56.1.

## 2.22.4 - 2026-11-05

- Distribution category names open the outlet-provided category link in a new tab, including existing saved choices. No outlet content or category assignments change.
- Bundles Hexa WP Core 3.56.1.

## 2.22.3 - 2026-11-05

- Customer term limits apply only to signed-in customers saving their own release; Press Release is excluded from the choice count. System and staff saves never trim categories.
- Bundles Hexa WP Core 3.56.1.


## 2.21.0 - 2026-10-22

- Site search moves to Hexa Core's one search (`[hexa_search id="hprw_site"]`): a box with a Category filter above the homepage's latest press releases, the Search page and the `?s=` results page. The list refreshes in place with one loader. The Elementor Search widget adapter is gone.
- Bundles Hexa WP Core 3.30.4.

## 2.20.4 - 2026-10-21

- Customers no longer see Press Release in the Categories box (All and Most Used). Every customer save keeps Press Release on the release next to the one category they pick. Staff are unchanged.
- VERSION file brought in line (it had stayed at 2.20.1).

## 2.20.3 - 2026-10-21

- Distribution panel: the "Distribution" title no longer picks up WordPress's editor heading padding, so it lines up with its summary line and the header buttons.

## 2.20.2 - 2026-10-21

- Customers no longer see the Echo RSS plugin's Auto Generated Post Information box or Rank Math's "Thank you for using Rank Math" footer line. Two new Editor Screens toggles, on by default; staff keep both.

## 2.20.1 - 2026-10-20

- Customers see the Categories box again and choose their own categories (they show on Hexa PR Wire). Undoes the 2.20.0 change that hid it and kept customer releases in Press Release. The Pay for this release button stays.

## 2.20.0 - 2026-10-20

- Release Status: when no payment is linked, the release's customer gets "Pay for this release". It opens checkout for that exact release (with its publication), so Hexa PR Wire Billing 1.3.0 links the payment to it instead of creating a new blank draft.
- Release editor: non-administrators no longer see the Categories box. The Publications box shows the release's category read-only, and a customer's save keeps the release in Press Release (`hprwc_release_category` filter).

## 2.19.1 - 2026-10-20

- A customer's release list (the default All view) now shows their releases published under Hexa PR Wire. WordPress adds "author = me" to that view for users who cannot edit others' posts; the customer list now relies on release ownership only.

## 2.19.0 - 2026-10-20

- Public author (`Customer\PublicAuthor`): each customer's new releases are published under themselves (default) or Hexa PR Wire. The customer switches this on their own profile; an administrator can also pick any user in the profile's Account card. Each release has a "Publish under Hexa PR Wire" switch in its editor. "Submitted by" always stays the customer.
- Release ownership (`Customer\ReleaseOwner`): access, the customer's release list, notifications, outlet category choice and the users-list release counts follow "Submitted by" when it is a customer, and the author otherwise, so a release published under Hexa PR Wire stays with its customer. Releases whose "Submitted by" is an administrator keep belonging to their customer author.
- Release actions ("Create draft for this customer") are administrator-only. Customers could see the button on their own profile and use it to create a draft without paying.

## 2.18.0 - 2026-10-20

- Customer admin scope (`Customer\AdminScope`): a Hexa PR Wire customer works only with Posts and Media. Every other admin content type (Press Releases, Articles, Resources, Testimonials, Team Members, Affiliate Organizations, Elementor templates, Publications, Pages and any type a plugin adds later) is closed by permission for customer requests, so its menu, list, editor and REST route all refuse together. Public reading is unchanged.
- Elementor's admin screens are removed from customers' menus and redirect to their Posts list if opened directly.
- The customer menu rules (Comments, Tools, Add New when the customer cannot create) moved from `AccessController` into `AdminScope`, the one place for customer visibility rules.

## 2.17.2 - 2026-10-19

- Checkout: a standard release can no longer be paid for without a publication. Checkout refuses the order until one is chosen and allowed for the customer, and the dropdown is marked required.
- Customer profile: group rows (for example Adam Torkildson) no longer have a price box that checkout ignored. Their "Set all" box fills the price of every outlet in the group, and only outlet prices are saved.
- Customer profile: the list summary counts outlets only ("47 outlets, all open"), not groups.

## 2.17.1 - 2026-10-18

- Outlet categories: the category search box now opens on editors that load jQuery UI Autocomplete (it read the box's `autocomplete` attribute as its widget and stopped).

## 2.17.0 - 2026-10-18

- Distribution panel: an Outlet categories switch for administrators and the release's author. Each saved outlet row gets a live search of that outlet's existing categories (through its Distributor's `categories` route, or WordPress's public category list on older Distributors); choosing one saves it and re-sends the release to that outlet.
- The outlet feed carries the choice as `<hpr:outletCategory>`, only in that outlet's own feed. Stored on the release in `_hprwc_outlet_categories`.

## 2.16.1 - 2026-10-18

- Release editor: the Release status and Payment panel keeps long values, such as the card transaction ID, inside the box instead of running off the right edge.

## 2.16.0 — 2026-10-11

- New Elementor Query ID `category_all_types`: a Loop Grid filtered by a category lists that category's items from every public post type that uses categories (posts and resources), so the homepage Knowledge Base cards come from the Knowledge Base category instead of hand-made copies.

## 2.15.1 — 2026-10-11

- Bundles Core 3.21.1: fixes live search hanging with a spinner. The 2.15.0 rule that hides noindex pages made the search database query grow out of control; it is now one fast lookup, with the same results.

## 2.15.0 — 2026-10-11

- Bundles Core 3.21.0: site search is public-only for everyone. It returns only published, non-password items, never anything marked noindex (such as review copies) and never the homepage; signed-in editors no longer see private posts in the regular search.

## 2.14.0 — 2026-10-10

- Bundles Core 3.20.0 (Elementor search page-results mode). /search/ and the ?s= results page show live results in the page, keep the current results faded under the spinner while the next ones load, and hide the recent list while results show. The layout mechanics now come from Core; the pages keep only their design.

## 2.13.2 — 2026-10-09

- The ordinary search results page (`?s=`, used by the header pop-up) uses the same full-site search, index and 12 results per page as /search/.

## 2.13.1 — 2026-10-09

- Core 3.19.1: searches with short words such as "5G" or "GLP-1" stay fast.

## 2.13.0 — 2026-10-09

- Site search uses Core 3.19.0's full-text search index, so live results on /search/ arrive in well under a second instead of ~10 seconds.

## 2.12.6 — 2026-10-09

- **Publications dashboard: updates finish in place.** After Update now, Sync now or another action, the card stays on screen while the site is rechecked instead of collapsing to "Checking site…", and the row that changed is highlighted with its result (for example "✓ Updated to 2.3.1"). The working state is a plain spinner with text instead of a greyed-out button.

## 2.12.5 — 2026-10-09

- **Press release outlet links: logos no longer cropped.** Outlet icons now load at the uncropped `medium` size instead of the hard-cropped 150×150 `thumbnail`, so wide logos show in full inside their box.

## 2.12.4 — 2026-10-08

- **Press release outlet links: a styled list instead of bare URLs.** `[publication_press_links]` now outputs one list item per outlet with its icon, name and domain, with classes for styling, instead of raw URLs separated by line breaks.

## 2.12.3 — 2026-10-08

- **Publications dashboard: clearer plugin and sync rows.** Plugins are a small table with Installed, Latest and Status columns; an outdated plugin shows an "Update now" button in its own row, an up-to-date one shows "✓ Up to date". Row actions such as "Sync now" sit right beside the value they act on instead of at the far right of the card.

## 2.12.2 — 2026-10-07

- **Publication picker on checkout.** Billing's checkout order card (`hpr_billing_checkout_order_details`) now lists the outlets the customer may use, each with their price; choosing one reloads checkout with that publication in the cart.
- `PublicationPicker::outlets()` is the one shared outlet list for the release editor and checkout.

## 2.12.1 — 2026-10-06

- Submitting a release starts SMP's Going Live generation in the same save, right after the editor's fields are stored, instead of on the next background cron run (up to 15 minutes later on this host). SMP now only starts Publish jobs, which answer at once, so the editor that loads after Publish already shows the excerpt, summary and FAQs being written. Requires SMP Publication Integration 2.3.0.

## 2.12.0 — 2026-10-06

- **Full-site live search.** An Elementor Pro Search widget with Query ID `hprw_site_search` now searches every public content type (releases, the external press-release archive, outlet articles, pages, publications and more) as the visitor types, with Core's matching (all words, word starts) across titles, content, summaries, datelines, categories, publications and authors, plus the visible text of Elementor pages.
- Each result can show its kind through Core's **Result Type** Elementor tag: Press Release, External PR, or Site Content.
- Bundles Hexa WP Core 3.17.0 (requires 3.17.0).

## 2.11.1 — 2026-10-06

- Editor Screens: new "Post visibility box (customers)" option, on by default, removes SMP's Post visibility box from the release editor for customers; staff keep it. The box saves only when present, so stored visibility is untouched.

## 2.11.0 — 2026-10-06

- **New Publications layout.** One card per row. Each card has four sections:
  - Site: response, last sync, remote updates
  - Plugins: one row each, with version, latest version and an Update button
  - Compatibility: Echo RSS and FIFU
  - Most recent press releases
- **One-click site actions** through one endpoint (`hprwc_publication_site_action`), each calling that site's Distributor:
  - **Sync now** (`pull`)
  - **Remove FIFU from press releases** (`fifu/release`, Distributor 3.6.4+; FIFU stays active)
  - **Switch off Hexa PR Wire job** (`echo/disable`)

## 2.10.5 — 2026-10-06

- Press Release Date rebuilt as one joined control: ‹ [date] ›, a calendar button that opens the date picker, and Today. Arrow up/down also step a day.

## 2.10.4 — 2026-10-06

- Press Release Date: defaults to today when empty; ‹ › buttons (or Alt+←/→) step one day; a calendar picker and a Today link set it. The stored format stays "October 5, 2026".
- No duplicate dateline: when the article already opens with the same place and date (ignoring capitals, spacing and punctuation), the automatic "Place (Hexa PR Wire — Date) —" line is not added and the editor's version is shown. Tested in `tests/dateline.php`.

## 2.9.8 — 2026-10-06

- **Fix add-to-cart fatal.** `BillingPricingBridge::validate()` required 5 arguments, but WooCommerce passes 3 for simple products, so adding the standard release to the cart crashed the site. Optional arguments now default.

## 2.10.3 — 2026-10-06

- Release Requirements and Release Status re-check once the Visual editor has loaded the article, and fall back to the saved text before then. In 2.10.2 a release opened in the Visual editor could be measured as empty (0 words, H2 missing).

## 2.10.2 — 2026-10-06

- Release Requirements: the editor script read the block-editor store, which exists but is empty on the classic editor, so it judged an empty article (every release showed the same result). It now reads the Visual or Code editor in use. Verified in a logged-in browser.
- New "Release Status" box at the top of the sidebar, for staff and customers: word count, images in the text, internal and external links, H2 and H3 counts, featured image, and the linked payment (order, status, total, method, transaction, date paid). Counts update live; PHP and the editor script share tested rules (`tests/editor-checklist.php`).
- Removed the manual "Press Release — Editorial Checklist" field group (stored values are kept in the database).
- When SMP Publication Integration 2.2.0+ is active, submitting a release (pending, scheduled or published) runs SMP's Going Live processing in the background; SMP skips releases marked "Do not process this page".

## 2.10.1 — 2026-10-06

- **Version fix.** The plugin header and `HPRWC_VERSION` now read 2.10.1. The 2.10.0 release carried the Echo RSS and FIFU controls but kept the 2.9.7 header, because its version bump targeted the wrong previous version.

## 2.10.0 — 2026-10-06

- **Echo RSS and FIFU on the cards.** Each card shows Echo RSS: importing Hexa PR Wire (with **Switch off**), on with the Hexa PR Wire job off, or off. It also shows FIFU: active and supported, with the count of press releases still to clean, or off.
- **Top warning banner.** While any site still runs a Hexa PR Wire Echo job, a banner at the top offers **Switch off on all**. Each switch-off calls that site's Distributor 3.6.3+ `POST /hpr-distributor/v1/echo/disable`, so it works for partner (REST) sites as well as our own.
- New AJAX action: `hprwc_publication_echo`.

## 2.9.7 — 2026-10-06

- Publication price placeholders and the standard-price note now update as the standard price is typed, instead of showing the last saved value until the profile is saved.

## 2.9.6 — 2026-10-06

- **One card for publications, pricing and payment.** The customer profile's Publications card now hosts Billing's standard price, credit-card switch and custom services through the `hprwc_customer_billing_settings` and `hprwc_customer_billing_services` actions. Empty publication prices show the customer's effective standard price via `hprwc_customer_default_price`.
- Generic add/remove row repeater (`[data-hprwc-repeater]`) and a public `CustomerProfile::toggle_html()` switch for add-ons.

## 2.9.5 — 2026-10-06

- **Fewer misleading tiles.** "Not installed" tiles now appear only on Internal sites. Partner (REST and Plugin) sites run just Distributor by design.
- **Premium site check uses GET.** The outside check for premium sites now sends a GET with redirects followed, instead of HEAD. Newsmax answers HEAD with a 301 that was reported as "No answer".

## 2.9.4 — 2026-10-06

- **Faster release detection.** `PluginReleases` caches the latest GitHub version for 2 minutes instead of 10, so a new plugin release shows up on the cards almost immediately.

## 2.9.3 — 2026-10-06

- **Card class renamed.** Publications cards use `.hprwc-pcard*`. `.hprwc-pub` belongs to the customer profile's entitlement rows, and its `core.css` rule (`align-items: center`) was squeezing the card header. The 2.9.2 change alone did not fix it.

## 2.9.2 — 2026-10-06

- **Card header layout fix.** Publications cards now set `align-items: stretch`. An inherited admin style centered the card's children, which squeezed the header.

## 2.9.1 — 2026-10-06

- **Latest versions now come from Hexa PR Wire, not from each site.** The new `Syndication\PluginReleases` reads the `Version:` header of the plugin's main file on GitHub `main` and caches it for 10 minutes. The cards compare that against the version each site reports.
- **Why:** sites running older HWS Base Tools only load their updater in wp-admin, so they reported no latest version, and their tile showed as up to date.

## 2.9.0 — 2026-10-06

- **Publications page redesigned as live cards.** Code: `Admin\PublicationConnections`, `assets/admin/publications.js`, `assets/admin/publications.css`.
  - Each card loads its site over AJAX, four at a time. It shows:
    - site response and time
    - last sync, feed state, and whether remote updates are on
    - a tile per Hexa plugin (HWS Base Tools, Distributor, SMP Publication Integration, plus SMP Verified Profiles when installed) with installed → latest version and an Update button
    - the five most recent imported press releases
  - The page has search, type filters, a "Needs attention" filter and "Check all".
- **Updates** go through the outlet's Distributor 3.6+ routes (`/plugins`, `/plugins/update`; `OutletClient::plugins()` and `update_plugin()`). They need that site's Remote Plugin Updates switch on.
- **Connection types** are now Internal, REST, Plugin and Premium (`ConnectionType::LABELS` and `DESCRIPTIONS`).
- **Removed:** the old table, the per-outlet last-push record, and the namespace probe.

## 2.8.2 — 2026-10-06

- Distribution panel: each outlet row links its full expected release permalink instead of only the domain.
- Every checked row states the outlet server's actual answer, for example "Server response: HTTP 200 · Checked 1 minute ago". Sync failures also show the Distributor endpoint's HTTP code. No answer at all shows the connection error.

## 2.8.1 — 2026-10-05

- Publications dashboard: when an outlet has no `/health` route, `OutletClient::has_distributor()` checks Distributor's REST namespace, so the row reads **Distributor outdated** (installed, too old to report) or **Distributor not installed**.
- Live-status lines decode HTML entities, so trimmed titles end with … instead of `&hellip;`.

## 2.8.0 — 2026-10-05

- **Publications dashboard** (Hexa PR Wire → Publications, `Admin\PublicationConnections`): one table of every publication record. Each row shows:
  - its connection type
  - its approved push host
  - a live status
  - the last push from Hexa PR Wire, with result and time
  - its release count and latest release

  The table can be filtered by type or by inactive records.
- **Live check:** Distributor-managed outlets are checked over AJAX through Distributor's token-protected `/health` route, four at a time. It shows Distributor and WordPress versions, feed state, last pull and the latest imported copy, or "Unreachable" / "Token rejected" / "Distributor missing or outdated". It runs on load and from **Check managed outlets**.
- New **Connection Type** field (`connection_type`) on publication records: Managed (Distributor), RSS pull (Echo), External or Premium. Premium-tier records default to Premium.
- `ForceSyncService` keeps the latest push result per publication (`hprwc_outlet_last_push`), so the dashboard shows the latest push without scanning releases.
- `OutletClient` gains `health()`; commands and health share one token-bearing request path that keeps TLS verification on and never follows redirects.

## 2.7.0 — 2026-10-05

- Release editor: the Force Sync meta box is replaced by a **Distribution** panel rendered directly above the content (`edit_form_after_title`).
  - It loads entirely over AJAX with a loader.
  - Right after a save it shows each outlet as "Sending…" until the real-time outlet push finishes, polling while `hprwc_push_release` is still scheduled. Otherwise it re-checks every outlet link on load, four at a time.
  - Picking or unpicking outlets, in the admin taxonomy box or the customer picker, updates the list with a spinner. Newly picked, unsaved outlets show "Not created".
  - Each outlet shows one state, computed server-side by `ForceSyncAdmin::present_status()`: Live, Not created (404/410, or the page loads without the release title), Waiting (release not published), Sync failed or Error. The panel header shows a summary such as "3 of 4 live · 1 not created".
- Customers who can edit the release now see the panel and can **Refresh** (check mode). **Force sync**, outlet selection and mapping warnings stay administrator-only and are enforced again server-side per request.
- Fixed false "post title was not found" results. The live check compared the page text against the texturized, entity-encoded title (`Men&#8217;s`); both sides are now compared as decoded plain text.

## 2.6.0 — 2026-10-05

- New Elementor dynamic tag "Publication Release URL" (`hpr-publication-release-url`, URL category). In the release page's `publication_links` grid it returns `PublicationUrl::for_slug()` for the card's outlet and the queried release, so "View This Press Release On" cards open the outlet's copy instead of its homepage. Outlets without a press-release prefix fall back to their homepage. It replaces legacy snippet 51's footer JavaScript rewrite, retired on 2026-09-20 without a server-side replacement for the cards.
- `ElementorPublicationQuery` reuses one outlet lookup per release for both the grid query and the card links.

## 2.5.0 — 2026-10-05

- Release Requirements: "Headings use H2" passes only when the release has at least one H2 and no H1/H3–H6. It used to pass for releases with no headings at all. The box now also updates live while typing in the Visual editor. One rule, tested in PHP and in the editor script (`tests/editor-checklist.php`).
- Editor Screens: new "Lock Modified Date (customers)" option (on by default) removes Rank Math's switch for customers through Rank Math's own filter; staff keep it.
- Editor Screens: customer limits. "Customers can pick only one category" (on by default) shows categories as radio buttons; "Most tags a customer can add" defaults to 3. Both are enforced again on save through Core's `TermChoiceLimits`.
- Bundles Hexa WordPress Plugin Core 3.16.0.

## 2.4.0 — 2026-10-05

- New Hexa PR Wire → Editor Screens tab. Its FIFU Box toggle (on by default) removes the FIFU (Featured Image from URL) box from the release editor through WordPress's `remove_meta_box`.
- Bundles Hexa WordPress Plugin Core 3.15.0 (was 3.4.1), which owns the shared clean-up toggles and presets.

## 2.3.3 — 2026-10-03

- Removed the release-specific View As toolbar and picker. The generic, configurable feature is now owned by HWS Base Tools 13.3.10+.

## 2.3.2 — 2026-10-03

- Added an administrator-only View as user toolbar on release editors and single release pages. Shows author and Submitted By once each, plus a searchable account picker. Each action opens the same page in a new tab through HWS Base Tools' isolated sessions, preserving the administrator login and the selected user's real permissions. Requires Base Tools 13.3.9+ and its View As feature enabled.

## 2.3.1 — 2026-10-02

- The customer-published alert goes to the administrator recipients and the submitting customer's own account email.

## 2.3.0 — 2026-10-01

- Publication access gains a third mode, “All except excluded”: a customer can use every current and future publication except the ones excluded on their profile; excluding a group also excludes its current and future outlets.
- Administrator recipients are emailed when a customer publishes or schedules a release directly (new “Customer-published alert” template), not only when a release enters pending review.

## 2.2.1 — 2026-09-27

- Releases push to their outlets right after the editor's save response is sent (LiteSpeed/FastCGI finish-request), instead of waiting for the 15-minute server cron; deletions likewise. The cron event remains as a safety net and is cleared once the push has run.

## 2.2.0 — 2026-09-27

- Real-time syndication: publishing or updating a release makes each selected outlet pull it immediately (background, via each outlet's Force Sync link); trashing or deleting a release makes each outlet apply the deletion list immediately. Outlets still pull every 4 hours.
- Deletions are recorded by Hexa PR Wire post ID (`post:<ID>`) and published in `/wp-json/hprwc/v1/deletions` (`sources`), so outlets delete the exact copy regardless of slug.
- Hexa PR Wire author profile source of truth: `GET /wp-json/hprwc/v1/author` from the `hexaprwire` user; saving that user or "Push author profile to all outlets" (Hexa PR Wire → Publications) refreshes every outlet.
- Outlet feed: each release carries only its own image (third-party rss2_item output such as FIFU's outlet logo removed); unknown outlet slug returns 404; latest 50 releases by default (`limit` up to 200, `slug` for exact releases); cached until the next release change; `reprocess-*` require the shared token.
- Outlet picker: non-admins see a flat list of outlets (no group names) with Select all; single-outlet orders are locked to the purchased outlet; admins keep the full tree and ticking a group ticks its outlets.
- Custom fields migrated to Hexa WP Core 3.4.1 `Fields` (works with or without ACF); bundles Hexa WP Core 3.4.1.

## 2.1.3 — 2026-09-26

- Removed the exact Hexa WP Core 3.0.6 ceiling: Core now requires 3.0.6 or newer and bundles 3.3.0, so hexaprwire.com can run current Hexa plugins together. The parity report accepts any selected Core from 3.0.6 up.

## 2.1.2 — 2026-09-20

- Made Core namespace rendering compatible with RSS hooks that manage their own output buffers.

## 2.1.1 — 2026-09-20

- Prevented duplicate Media RSS and Hexa PR Wire namespace declarations from making publication feeds invalid XML.

## 2.1.0 — 2026-09-20

- Added an administrator-only source onboarding contract with immutable hierarchy and plan binding.
- Added idempotent publication record, taxonomy mapping, source media, destination approval and rollback handling.
- Added Media RSS featured images and versioned press-release metadata to source feeds for the native Distributor.

## 2.0.3 — 2026-09-20

- Added an explicit unrestricted/restricted publication-access control.
- Prevented unrelated profile and pricing saves from activating publication restrictions.
- Preserved validated allowlist selections independently when access is unrestricted.

## 2.0.2 — 2026-09-20

- Preserved unrestricted publication access for legacy customers until an administrator saves explicit entitlements.
- Preserved existing release publication assignments while blocking new unauthorized assignments.
- Kept Billing's payment-created draft assignment outside customer taxonomy normalization.

## 2.0.1 — 2026-09-20

- Corrected ACF UI deactivation verification for ACF's `acf-disabled` status.
- Preserved prepared migration manifests across interrupted execution and hardened rollback reporting.
- Restored Code Snippets directly from the rollback snapshot without same-request PHP redeclaration failures.

## 2.0.0 — 2026-09-20

- Refactored the plugin into namespaced, single-responsibility modules.
- Added customer access modes, publication entitlements, and per-publication prices.
- Moved the publication CPT, publication taxonomy, and five approved ACF field groups into source.
- Added release ownership, checklist, delivery links, canonical logic, feeds, shortcodes, secure notifications, and customer draft tools.
- Added a Shared Core-powered dashboard, activity reporting, parity checks, migration manifest, and rollback command.
- Preserved Force Sync behavior and its v1 compatibility facade.

## 1.0.1

- Pinned Force requests to approved destination hosts and blocked redirects.
- Restricted Force Sync to administrators and blocked retired AJAX routes.

## 1.0.0

- Introduced source-side publication resolution and secure Force Sync.

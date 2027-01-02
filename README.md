# Hexa PR Wire Core

Versioned source-site ownership for Hexa PR Wire customers, publications, releases, editorial workflow, syndication, notifications, and Force Sync.

> Feature base for HWS Skills. Read before building on this plugin; use or
> extend these features instead of rebuilding them.

**Purpose:** source-site ownership of Hexa PR Wire customers, publications, releases, editorial workflow and syndication. **Admin:** WP Admin → Hexa PR Wire Core. **CLI:** WP-CLI commands `wp hprwc ...`.

## Features

### Search for the phone app (2.35.0)

- **Does:** gives the app's server the words of every release, so the app can search titles, text, people, outlets and places, forgive typing mistakes and filter. What a search shows is still decided here for each person.
- **Switch:** the Approvals tab switch and key.
- **Contract:** [Approval calls](docs/approval-calls.md) (`search`, `ids`, `actor_id`).
- **Code:** `src/Workflow/ReleaseSearchApi.php`. Test: `wp eval-file tests/release-search-wp.php` (read-only).

### Podcasts that register themselves (2.34.0)
- **Does:** a podcast site asks to send a press release for every new episode. The site proves itself with its own private press feed, the administrators are notified, and one of them approves it in the app or on the Podcasts tab. Approval makes the owner's customer account when they have none (no email is sent) and keeps the outlets its releases go to. The release writer then takes the podcast over. Each release goes to the podcast's owner first; after their yes it waits for Hexa PR Wire, which publishes it. A release handed in with `contacts` now shows them in its contact information.
- **Switch:** the Approvals tab switch. Without an approval nothing a podcast sends has any effect.
- **Use:** `POST /wp-json/hprwc/v1/podcasts/connect` (open, limited per address), the calls under `/approvals/podcasts` and `/approvals/podcast-writer` ([docs/approval-calls.md](docs/approval-calls.md)).
- **Code:** `src/Podcasts/`, `src/Admin/PodcastsTab.php`, `assets/admin/podcasts.js`, Core's `PressReleaseSyndication\PodcastProtocol`. Test: `wp eval-file tests/podcasts-wp.php`.

### The outlets that were paid for (2.33.0)

- **Does:** wherever outlets are chosen, in the release editor and in the phone app, the ones the release's payment names are marked Paid, a sentence says what was paid for, and a count shows how many selected outlets were not. An older order that names no outlet says so and marks none.
- **Switch:** none.
- **Contract:** [Approval calls](docs/approval-calls.md) (`paid`, `paid_note`).
- **Code:** `src/Customer/PaidOutlets.php`, `src/Admin/PublicationPicker.php`. Test: `wp eval-file tests/paid-outlets-wp.php`.

### Delete a release from the app (2.32.0)

- **Does:** a draft or waiting release can be moved to the WordPress trash from the phone app, by anyone the site itself lets delete it. It can be restored there for 30 days. A release that is published, here or on an outlet, is refused.
- **Switch:** the Approvals tab switch and key.
- **Contract:** [Approval calls](docs/approval-calls.md) (`trash`, `can_trash`).
- **Code:** `src/Workflow/ReleaseRemoval.php`, `src/Workflow/ReleaseManageApi.php`. Test: `wp eval-file tests/release-trash-wp.php`.

### Email log and the links of an article (2.31.0)

- **Does:** every customer email about a release (live links or draft update) is kept on that release with its date and time, recipients, sender and whether it went out, in the Customer Notifications box and, for administrators, in the app. "Links in this article" lists every web address in the saved text, one per row, the full address opening in a new tab.
- **Switch:** none; both are only seen by people who may open the release.
- **Contract:** [Approval calls](docs/approval-calls.md) (`emails`, `links`).
- **Code:** `src/Workflow/ReleaseEmailLog.php`, `src/Workflow/ArticleLinks.php`, `src/Admin/ArticleLinksBox.php`. Test: `wp eval-file tests/email-log-and-links-wp.php`.

### Manage a release from the app, and talk about it (2.30.0)

- **Does:** each release has a private conversation between the administrators and its submitter, plus editorial comments only administrators see, in the release editor and in the phone app. The app can also change the public author (with Hexa PR Wire as the quick choice), choose the outlets, email the client the live links, and force syndicate to one outlet or all. One release comes with every detail: who submitted it, dates, what was paid and for what, outlets with logo and live link, and contacts. A pending release an outlet already published is shown as published.
- **Switch:** the Approvals tab switch and key. The Conversation box in the editor is always there for administrators and the release's submitter.
- **Contract:** [Approval calls](docs/approval-calls.md).
- **Code:** `src/Workflow/ApprovalRoutes.php`, `ReleaseManageApi.php`, `ReleaseRecord.php`, `ReleaseConversation.php`, `src/Admin/ReleaseConversationBox.php`, `src/Syndication/OutletLive.php`, `SyncState.php`. Test: `wp eval-file tests/release-approvals-wp.php`.

### Published releases for everyone, and more about each release (2.30.0)

- **Does:** `GET /wp-json/hprwc/v1/approvals/published?q=&page=&per_page=` and `.../published/<id>` give every published release to an app that shows them to anyone, without payment, owner or review notes. Every release of the private feed now also says its `author`, `categories` and `paid` (the shop order's total, the order portal's amount, "Free", or "No payment recorded"). The payment box in the release editor finds the order the same way.
- **Switch:** the same Approvals tab switch and key as the feed.
- **Code:** `src/Workflow/ReleaseApprovalApi.php` (`published`), `src/Customer/ReleasePayment.php`. Test: `wp eval-file tests/release-approvals-wp.php`.

### A person's own profile for the app (2.30.0)

- **Does:** `GET /wp-json/hprwc/v1/approvals/profile?actor_email=` answers with that account's name, first and last name, title, biography, picture and public links, so the Hexa PR Wire app shows the profile kept on this site. It never gives an email address or phone number, nor the WhatsApp and Telegram links.
- **Switch:** the same Approvals tab switch and key as the feed.
- **Code:** `src/Customer/AccountProfile.php`, `src/Workflow/ReleaseApprovalApi.php` (`profile`). Test: `wp eval-file tests/release-approvals-wp.php`.

### Waiting notice names the reviewers (2.29.0)
- **Does:** the signed notice sent when a release starts waiting also carries `reviewer_emails`, the site's administrators, beside `owner_email`, so the receiving app server knows whom to tell.
- **Switch:** the Approvals tab: the calls must be on and a notice address saved.
- **Code:** `src/Workflow/ReleaseApprovalNotice.php`. Test: `wp eval-file tests/release-approvals-wp.php`.

### Hand in a release for review (2.27.0)
- **Does:** `POST /wp-json/hprwc/v1/approvals/releases` (`owner_email`, `title`, `content_html`, `excerpt`, `image_url`, `release_date`, `location`, `source_ref`) saves a finished release as waiting for review, owned by that account, with its date, city and featured image. A release the site will not mark waiting (no picture) is answered as an error and stays a draft; sending it again finishes it. The same `source_ref` never makes a second release. Text holding an email address is refused.
- **Switch:** the same Approvals tab switch and key as the feed.
- **Code:** `src/Workflow/ReleaseApprovalApi.php` (`create`). Test: `wp eval-file tests/release-approvals-wp.php`.

### Press release feed and approval calls (2.26.0)
- **Does:** A private list of every press release with its status (waiting, published, scheduled, draft), one release with its text, and two calls: approve a waiting release (it is published as the editor's Publish button does) and send it back as a draft with a note that is saved on the release and emailed to its owner. The caller says who is acting by email: an administrator reaches every release, anyone else only their own; someone else's release answers as not found. Approving needs publishing rights (Customers tab); the list says so in `can_approve`, and "approved" is answered only once the site has published the release. A signed notice (`X-Hexa-Timestamp`, `X-Hexa-Signature`: HMAC-SHA256 of `<time>.<body>` with the key) goes to the saved notice address the moment a release starts waiting.
- **Switch:** Hexa PR Wire, Approvals tab. Off by default. The key is made when first enabled, kept in Core's credential store and shown in full once.
- **Use:** `GET /wp-json/hprwc/v1/approvals/releases?actor_email=&status=&q=&page=&per_page=`, `GET .../releases/<id>`, `POST .../releases/<id>/approve`, `POST .../releases/<id>/send-back` (`note`), each with the `X-Hexa-Key` header.
- **Code:** `src/Workflow/ReleaseApprovalApi.php`, `ReleaseApprovalNotice.php`, `ReleaseApprovalSettings.php`, `src/Admin/ReleaseApprovalTab.php`. Test: `wp eval-file tests/release-approvals-wp.php` (read-only).

### Full-release submission alerts

- **Use:** submit a release for review, or publish one as a customer. Administrator recipients and, for published releases, the customer each get an email with the whole release.
- **Code:** `src/Workflow/SubmissionNotifications.php`, `src/Workflow/SubmissionEmail.php`.

### 48-hour login link

- **Use:** on **Hexa PR Wire → Notifications**, choose the **Login link account** (administrators only). Alerts to administrators then carry a button that signs in and opens the release. **Cancel all login links** stops every active one.
- **Code:** `src/LoginLinks/`, `src/Workflow/ReleaseLoginLink.php`.
- **Contract:** [Login links](docs/login-links.md). Bundles Hexa WP Core 3.72.0.

### Customer Notifications
- **Does:** The release editor lists customer and BCC addresses. Both notification buttons show the counts and addresses used for the send.
- **Use:** Open a release and select **Email live links** or **Notify draft update**. BCC uses the notification settings' admin emails and skips addresses already listed as customer recipients.
- **Code:** `src/Workflow/DeliveryNotifications.php`.

- Source feeds, deletion manifests and author profiles use the existing wire formats maintained in Hexa WP Core 3.67.0.

- Force Sync uses WordPress checks for release-specific access and session validation. The plugin bundles Hexa WP Core 3.66.2.

- Author photo fallback and sitemap recommendations use the source site’s WordPress URL and configured site type.

- The migration overview describes the legacy field definitions it imports.

- Hexa WP Core 3.64.0 owns the release and publication field editors and keeps the existing field keys and values.

### Submission email outlets
- **Does:** pending-review and customer-published alerts list the release's assigned publication outlets under “Syndicated to:”, one outlet per line. Parent groups are excluded using the release editor's existing outlet rule.
- **Use:** Notification templates support `{publications}`; both submission defaults include it, and the Notifications screen lists the placeholder.
- **Code:** `src/Workflow/NotificationSettings.php`, `src/Admin/PublicationPicker.php`, `src/Admin/Dashboard.php`.

### Public author and person release API
- **Does:** validates a public author ID or exact canonical author profile URL separately from a published person-profile ID. Searches published profiles explicitly marked as people, excludes rejected profile rows, and lists published, unprotected release-category posts authored by that user or associated with that person.
- **Use:** public GET routes under `hprwc/v1`: `authors`, `authors/{id}`, `authors/{id}/releases`, `verified-profiles`, `verified-profiles/{id}`, `verified-profiles/{id}/releases`. Consumers use Core's `PressReleaseProfilesClient`; no private account fields or credentials are returned.
- **Code:** `src/Integrations/ReleaseProfileApi.php`, `src/Integrations/ReleaseProfileRepository.php`; [contract](docs/verified-profiles.md). Bundles Hexa WP Core 3.63.0.

### Verified Profiles query and release subjects
- **Does:** administrators search published SMP person profiles in the release editor, or review AI subject proposals supported by the release headline or opening text. Headline matches rank first. Organization proposals, unsupported names and low-confidence proposals are excluded. A subject without an existing profile stays visible for review.
- **Use:** open a release, use **Verified Profiles**, select **Use on next save**, then save the release. Existing associations stay in place; the query never creates profiles. Enable a profile type and configure SMP Verified Profiles' Profile Generation connection first.
- **Code:** `src/Admin/ReleaseProfiles.php`, `src/Integrations/VerifiedProfiles.php`, `src/Integrations/ReleaseSubjectRecognition.php`.
- **Contract:** [Verified Profiles integration](docs/verified-profiles.md). Bundles Hexa WP Core 3.62.1.

- Customer live-links and draft-update emails keep customers in To and blind-copy the configured administrator recipients. The shared mailer normalizes recipients and omits BCC addresses already in To.

- Shared Core 3.48.2 prevents helper recommendations and colliding taxonomy activation while preserving the six source-site recommendations.

- Hexa PR Wire source-site sitemap recommendations through shared Core, with explicit administrator endpoints. [Contract](docs/sitemaps.md).

- Shared Core 3.48.0 bundle synchronized for the upcoming sitemap engine integration.

[Asset loading](docs/asset-loading.md).

### Outlet categories
- **Does:** places a release in one existing category on each outlet it goes to, in addition to Press Release. Categories are searched live on the outlet and are never created. Each selected category name links to the outlet-provided canonical category URL in a new tab; existing saved choices resolve without being rewritten. If the outlet cannot supply a URL, the name stays plain text rather than guessing a path.
- **Use:** release editor, Distribution panel, Outlet categories switch (administrators and the release's author); Choose on an outlet row, type to search, pick one. Remove goes back to Press Release only.
- **Code:** `src/Syndication/OutletCategories.php`, `src/Admin/ForceSyncAdmin.php`, `assets/admin.js`; feed element `<hpr:outletCategory>` in `src/Syndication/FeedRenderer.php`.

### Release status panel
- **Does:** on the release editor, shows content counts (words, images, links, headings, featured image) and the linked WooCommerce payment (order, status, total, method, transaction ID, paid date). Long values wrap inside the box.
- **Code:** `src/Admin/ReleaseStatus.php`

### Publication lists
- **Does:** the network's publications for marketing pages.
- **Use:** `[display_standard_releases_table]` (all active standard-tier outlets), `[display_featured_standard_releases_links]` (featured outlets), `[display_new_sources]` (featured new outlets with icons), `[publication_press_links]` (inside a release: list of outlets where it was published, each with icon, name and domain).
- **Style:** `.hprwc-press-links` (ul), `.hprwc-press-link` (li > a), `.hprwc-press-link__icon`, `.hprwc-press-link__name`, `.hprwc-press-link__host`.
- **Code:** `src/Frontend/PublicationShortcodes.php`

### Release URL tag
- **Does:** a publication's link to the current release, for Elementor loops.
- **Use:** Elementor dynamic tag `hpr-publication-release-url`.
- **Code:** `src/Integrations/PublicationReleaseUrlTag.php`

### Category loops across post types
- **Does:** lets one Elementor Loop Grid list a category's posts and resources together (Elementor allows only one post type).
- **Use:** Loop Grid source Posts, filtered by the category, with Query ID `category_all_types`.
- **Code:** `src/Integrations/ElementorCategoryQuery.php`

### Customer modes and publication access
- **Does:** what each customer can create, publish or edit, and which publications they can use (see Customer modes below).
- **Switch:** the customer's profile in WP Admin. Prices are set per outlet; a group row's "Set all" box only fills its outlets.
- **Public author:** new releases go out under the customer, Hexa PR Wire (login `hexaprwire`, filter `hprwc_house_author_id`) or a user an administrator picks (`hprwc_public_author` user meta); each release can switch to Hexa PR Wire in its editor. Ownership follows "Submitted by" (`Customer\ReleaseOwner`), never the public author.
- **Release editor:** customers choose one category of their own; Press Release never counts toward their one-category limit, is hidden from them, and stays on their releases. Limits apply only to a signed-in customer saving their own release; anonymous, CLI, cron, and staff API saves preserve categories (`Admin\CustomerTermLimits`, filter `hprwc_release_category`). An unpaid release shows "Pay for this release" in Release Status (Billing links the payment to that release). Hexa PR Wire → Editor Screens hides other plugins' boxes and lines from customers (Post visibility, Lock Modified Date, Echo post information, Rank Math footer credit); staff keep them.
- **Admin scope:** customers see only Posts and Media (their own). Every other content type is closed by permission and Elementor screens are closed (`Customer\AdminScope`). New "hide from customers" rules go there.
- **Checkout:** a standard release needs a chosen, allowed publication before payment (`BillingPricingBridge`).
- **Extend:** `hprwc_customer_default_price`, `hprwc_push_on_publish`.

### Site search
- **Does:** full-site search box with a Category filter above the homepage's latest press releases, the /search/ page and the ?s= results page; it narrows the list under it in place with one loader. Each result is labelled Press Release (post), External PR (press-release type) or Site Content (everything else), from a full-text index.
- **Use:** a Shortcode widget with `[hexa_search id="hprw_site"]` above an Elementor Loop Grid carrying the CSS class `hexa-listing-results` (the results page's Current Query loop needs no class); the result card shows the label with the Core dynamic tag `hexa-result-type`.
- **Code:** `src/Frontend/SiteSearch.php` (settings and wiring only); engine, index and labels come from Core's `SearchQuery`; the box, refresh and loader from Core's `Search`.

### REST routes
- `hprwc/v1/author`, `hprwc/v1/deletions`, and the outlet onboarding routes below.

## Ownership

Core owns:

- the `publication` CPT and the `publication` taxonomy on WordPress posts;
- customer submission modes and publication entitlements;
- per-customer, per-publication price overrides exposed to Billing;
- release ownership, editorial checklist, delivery links, canonical URLs, feeds, shortcodes, and notifications;
- the source-side Force Sync interface;
- parity reporting and the reversible legacy handoff.
- the administrator-only source API used by Publish to plan, apply, inspect,
  reconcile and roll back one reviewed outlet onboarding operation.

Core does not own WooCommerce checkout/order fulfillment, destination imports, generic HWS site identity fields, podcast fields, or plaintext credentials.

## Shared Core

The plugin bundles the released `hexa/plugin-core` 3.4.1 package and requires 3.0.6 or newer under `Hexa\PluginCore\`, so a newer compatible copy bundled by another Hexa plugin can be selected. Reusable bootstrap, ACF/CPT/taxonomy registries, admin tabs/components, guarded AJAX, activity logging, and GitHub updater mechanics come from that package. Hexa PR Wire business policy stays under `HexaPrWire\Core\`.

## Customer modes

| Mode | Create | Publish | Edit others |
|---|---:|---:|---:|
| Edit existing | No | No | No |
| Create pending | Yes | No | No |
| Create and publish | Yes | Yes | No |
| Full access | Yes | Yes | Yes |

Administrator recipients are emailed when a release enters pending review and when a customer publishes a release directly.

View As User is owned and configured entirely by HWS Base Tools 13.3.10+. Enable its feature and select locations and optional owner metadata fields there. Hexa PR Wire Core does not provide a separate picker.

Administrators explicitly choose `Unrestricted`, `Restricted` or `All except excluded` publication access for each non-full customer. `All except excluded` allows every current and future publication except the excluded ones; excluding a group also excludes its outlets. Existing accounts default to unrestricted, and routine profile saves or price changes never activate restrictions. The validated checkbox selection is retained independently so switching modes does not erase the prepared allowlist. When restricted, the checked set is authoritative and an empty set means no access. Existing post assignments remain stable during edits. The policy is enforced in classic admin, REST, post queries, media queries, capabilities, and taxonomy assignment.

## Commands

```bash
wp hprwc status
wp hprwc parity
wp hprwc migrate
wp hprwc migrate --execute
wp hprwc parity --post-migration
wp hprwc rollback --execute
```

`migrate` is a dry run unless `--execute` is present. Execution requires passing Core parity first, saves a rollback manifest, disables only the audited snippet IDs and UI definitions, and verifies the resulting stored state.

## Outlet onboarding API

Core 2.1 exposes authenticated administrator routes under `hprwc/v1`:

- `GET /onboarding` returns exact outlet matches, the live hierarchy with full
  paths, and its immutable revision.
- `POST /onboarding/outlet` idempotently reconciles the publication record,
  hierarchy mapping, source-hosted logo/icon assignments and approved Force
  Sync host for one reviewed plan.
- `POST /onboarding/rollback` restores the recorded Core state while retaining
  newly uploaded source media for review.

The contract rejects credentials and requires both logo and icon to be existing
HTTPS attachments hosted on `hexaprwire.com`.

See `docs/architecture.md`, `docs/snippet-ownership-audit.md`, and `docs/migration-runbook.md`.

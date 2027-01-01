# Approval calls

The private calls the Hexa PR Wire phone app's server uses. All sit under `/wp-json/hprwc/v1/approvals`, need the
`X-Hexa-Key` header, and are on only while the Approvals tab's switch is on. `actor_email` says who is acting: an
administrator reaches every release, anyone else only their own. Someone else's release answers `404`, exactly like one
that does not exist. A good answer is `{success: true, data}`, a refusal `{success: false, code, message}`.

## Calls

- `GET published` (`q`, `page`, `per_page`), no actor: every published release, the newest first, without private facts.
- `GET published/ID`, no actor: one published release with its text.
- `GET profile`: the acting person's own profile.
- `GET releases` (`status`, `q`, `page`, `per_page`): the releases they may see, with `counts`.
- `POST releases`: hands in a finished release for review.
- `GET releases/ID`: one release with every detail.
- `POST releases/ID/approve`, publishing rights: publishes it, as the editor's Publish button.
- `POST releases/ID/send-back` (`note`): back to draft; the note is emailed and opens the conversation.
- `GET` and `POST releases/ID/messages` (`text`, `editorial`): the conversation; `editorial` is for administrators.
- `GET` and `POST releases/ID/author` (`q`; `author_id`): the public author. Hexa PR Wire or the submitter; an
  administrator can choose any account. "Submitted by" stays.
- `GET` and `POST releases/ID/outlets` (`outlet_ids`): the outlets it goes to, within those the person may use. A
  published release is then sent to them. `paid` marks each outlet the release's payment names; `paid_note` is one
  sentence on what was paid for, or that the order does not say.
- `GET` and `POST releases/ID/links`, administrators: who gets the live links email; sends it (the editor's "Email live
  links").
- `POST releases/ID/syndicate` (`outlet_id`), administrators: force syndicate to one outlet, or to all without
  `outlet_id`. It runs after the answer.
- `POST releases/ID/trash`: moves a draft or waiting release to the WordPress trash, for whoever may delete it on the
  site. One that is published here or on an outlet is refused.

## A release

- `id`: the WordPress post ID.
- `title`, `excerpt`, `content_html`, `words`: the text; the last two only when one release is read.
- `status`: `pending`, `publish`, `future` or `draft`. `publish` also when an outlet already published it.
- `site_status`: the post's own status on this site.
- `live_on`: outlets that already published a release still pending here (`outlet`, `url`, `date`).
- `submitted_by`, `owner`: who handed it in, and whose it is.
- `submitted_at`: when it was first handed in (its first saved version).
- `published_at`: when it was published here, or first on an outlet; empty before.
- `created_at`, `updated_at`: the post's date and its last change, in UTC.
- `author`: the public author.
- `categories`, `tags`: by name.
- `release_date`, `location`: the release's own fields.
- `image`, `url`: the featured image and the live address.
- `paid`: the amount in words.
- `payment`: `amount`, `state`, `order`, `method`, `paid_at`, `items` (`name`, `amount`, `details`: what was bought).
- `outlets`: each selected outlet (`id`, `name`, `logo`, `url`, `state`, `label`, `detail`, `sending`).
- `links`: every web address in the article (`url`, `text`: the words it is linked from, `count`).
- `emails`, administrators only: every customer email, newest first (`at`, `kind`, `label`, `sent`, `to`, `bcc`, `by`).
- `can_trash`: whether the acting person may move it to the trash; only when one release is read.
- `contacts`: the contact rows of the public page (`name`, `url`).
- `review_note`, `messages`: the last send-back note, and how many messages this person can read.

`published` leaves out `owner`, `submitted_by`, `submitted_at`, `paid`, `payment`, `review_note`, `messages` and
`site_status`.

## Conversation

A message is a WordPress comment with its own type (`hprwc_message`) and status (`hprwc_private`), so no public list,
count or feed ever holds it. Administrators and the submitter read and write it here and in the release editor's
Conversation box. An editorial comment (`hprwc_editorial`) is read and written only by administrators.

## Already published on an outlet

`OutletLive` asks the outlets of each pending release whether they published it, four releases an hour, the longest
unchecked first. It keeps the answer with the release and never changes the post's status.

## Notices

Signed (`X-Hexa-Timestamp`, `X-Hexa-Signature`: HMAC-SHA256 of the time, a dot and the body, with the key) and sent to
the saved notice address: `release.pending` when a release starts waiting, `release.message` (`from`, `editorial`,
`recipient_emails`, never the text) when somebody writes.

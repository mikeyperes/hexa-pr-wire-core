# Login links

`src/LoginLinks/` holds no release code, so it can move to Hexa WP Core. `src/Workflow/ReleaseLoginLink.php` is its only host.

- A token is a random selector and secret. Only the secret's SHA-256 hash is stored, with the user ID, record ID and expiry, in a non-autoloaded option `hprwc_login_link_<selector>`.
- A link works for 48 hours and can be used more than once. Expired entries are removed when a link is issued or checked, and daily by `hprwc_login_link_prune`.
- The address is `/hprwc-login-link/`, a front-end path, so the masked login address and hidden wp-admin do not block it. A fetch only returns a page; that page signs in with one POST (with a button when scripts are off). The session is not "remember me".
- At the moment of use the account must still be an administrator and still be the one selected on the Notifications tab.
- An expired, altered or cancelled link goes to the normal login screen with a message, then to the release.
- Responses are never cached or indexed and send no referrer.
- A login link skips any second sign-in step the account has.

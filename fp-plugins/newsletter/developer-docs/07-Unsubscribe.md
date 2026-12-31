# 07 — Unsubscribing from the newsletter

## How unsubscribe links work in version 1.7.6 and later

Manual and scheduled sends generate the same personal link for a given subscription.
The URL contains only `newsletter_action=unsubscribe` and `token`. Anyone with
the link can cancel the subscription.

1. When the reader opens the link, the plugin checks the token and displays a
   confirmation button in the blog's language. An automated link preview leaves
   the subscription active.
2. When the reader confirms, the form submits the token in the POST body.
   The plugin obtains an exclusive lock on `subscribers.txt` and checks the
   token again.
3. On success, the plugin removes the subscription and any older duplicates
   for the same mailbox, then issues an HTTP 303 redirect to `unsubscribe-success`.
   An invalid link returns HTTP 400 and directs the reader to the link in the
   latest newsletter.

## Upgrades and migrations

Upgrading leaves `subscribers.txt` and `pending.txt` unchanged. The plugin
rejects older links that contain an email address. Until the next newsletter
provides a new link, a signed-in administrator can remove a subscription
using a valid CSRF token.

When moving the blog, preserve the existing FlatPress hash salt so that
previously signed links continue to work.

## Implementation and lifecycle

Both dispatch paths call `plugin_newsletter_unsubscribe_url()`. The token is the lowercase HMAC-SHA-256 of the entire stored subscription row, excluding its line ending. The key is derived from the installation hash salt using the fixed purpose string `flatpress/newsletter/unsubscribe/v1`. The plugin runs before the core loads `wp_salt()`, so it reads `HASHSALT_FILE` in local scope. There is no blog-ID fallback. A missing or empty salt prevents signing and authorization.

The token is a bearer credential. Use HTTPS, redact query strings in access logs and keep the link private. The form sends `Cache-Control: no-store` and `Referrer-Policy: no-referrer` and loads no third-party content. It works without a login, cookies, JavaScript or Smarty.

```mermaid
sequenceDiagram
    participant M as Manual or scheduled dispatch
    participant B as Browser
    participant P as Newsletter plugin
    participant S as subscribers.txt
    M->>B: Personal link without the address
    B->>P: GET action and token
    P->>S: Read current subscription rows
    P-->>B: Confirmation form for a valid link
    B->>P: POST token in form body
    P->>S: Lock and recheck current rows
    alt Current token matches
        P->>S: Remove matching mailbox and duplicates
        P-->>B: 303 to unsubscribe-success
    else Invalid or already consumed
        P-->>B: 400 without rewriting the list
    end
```

`plugin_newsletter_unsubscribe_email()` uses `hash_equals()` to match the submitted token against the current rows. Only the matching row determines the address. The cleanup uses the same mailbox comparison as double opt-in, preserving local-part case and normalizing domains. If the token no longer matches a row, `plugin_newsletter_unsubscribe_email()` returns `null`. The storage callback returns the original rows, so `plugin_newsletter_rmw_file()` skips the write.

The token has no separate time limit. Removing the row invalidates its links. A fresh subscription uses new randomized ciphertext, even if the timestamp is the same. Restoring an old subscriber file with the same salt can reactivate links for restored rows. Rotating the salt invalidates all outstanding links.

## Maintenance checks

- Verify that both dispatch paths produce an address-free URL. Opening it must leave the file unchanged.
- Verify that submitting the form once removes the intended mailbox and that repeating the request fails.
- Check authenticated deletion independently. It requires a logged-in session and a non-empty matching admin CSRF token.
- Run [the regression matrix](05-Regression-Test-Matrix.md) and review [the harness limits](06-Simulation-Harness-And-Coverage.md).

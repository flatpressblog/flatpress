# 07 — Newsletter abbestellen / Unsubscribe

## Ablauf ab Version 1.7.6

Der manuelle und der geplante Versand erzeugen denselben persönlichen Abmeldelink für ein bestehendes Abo. Die URL enthält nur `newsletter_action=unsubscribe` und `token`. Wer den Link besitzt, kann das Abo beenden. Bitte den Link vertraulich behandeln und den Parameter in Zugriffsprotokollen ausblenden.

1. Beim Öffnen prüft das Plugin das Token und zeigt eine Schaltfläche in der Sprache des Blogs. Ein automatischer Linkabruf lässt das Abo bestehen.
2. Beim Bestätigen sendet das Formular das Token im POST-Body. Das Plugin prüft es unter exklusiver Dateisperre erneut.
3. Der erfolgreiche Vorgang entfernt auch ältere Duplikate desselben Postfachs und leitet mit HTTP 303 auf `unsubscribe-success` weiter. Ein ungültiger Link liefert HTTP 400 mit einem Hinweis auf den neuesten Newsletter.

**Beim Update** bleiben `subscribers.txt` und `pending.txt` unverändert. Alte Links mit E-Mail-Adresse werden abgelehnt. Bis zum nächsten Versand kann der Administrator ein Abo nach Anmeldung mit gültigem CSRF-Token entfernen. Bei einem Umzug muss der bisherige FlatPress-Hash-Salt erhalten bleiben, damit bereits signierte Links weiter funktionieren.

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

`plugin_newsletter_unsubscribe_email()` uses `hash_equals()` to match the submitted token against the current rows. Only the matching row determines the address. The cleanup uses the same mailbox comparison as double opt-in, preserving local-part case and normalizing domains. A rejected POST returns `null` from the storage callback to skip rewriting the file.

The token has no separate time limit. Removing the row invalidates its links. A fresh subscription uses new randomized ciphertext, even if the timestamp is the same. Restoring an old subscriber file with the same salt can reactivate links for restored rows. Rotating the salt invalidates all outstanding links.

## Maintenance checks

- Verify that both dispatch paths produce an address-free URL. Opening it must leave the file unchanged.
- Verify that submitting the form once removes the intended mailbox and that repeating the request fails.
- Check authenticated deletion independently. It requires a logged-in session and a non-empty matching admin CSRF token.
- Run [the regression matrix](05-Regression-Test-Matrix.md) and review [the harness limits](06-Simulation-Harness-And-Coverage.md).

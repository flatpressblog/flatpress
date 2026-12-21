# 04 — API Compatibility, Limits and Media Safety

## Supported Mastodon range

The current plugin implementation is best described as:

| Range       | Status                                                                                                                                                                   |
| ----------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `< 4.0.0`   | Not supported by the current documented plugin target because `/api/v2/instance` is the capability source and there is no `/api/v1/instance` API fallback.               |
| `>= 4.0.0`  | Technical target. Core endpoints used by the plugin are available; newer capability fields may be missing and internal defaults apply.                                   |
| `>= 4.4.0`  | Recommended for full documented delete/media-cleanup behavior because `delete_media` on status delete and `DELETE /api/v1/media/:id` are documented from 4.4.0.          |
| `>= 4.6.0`  | Enables the privacy hardening `exclude_direct=true` for account-status imports when cached instance information or API version 10 confirms support.                      |
| 5.0.0–5.0.4 | API version 12. Offline pagination tests cover each stable patch in this range. See the [regression matrix](05-Regression-Test-Matrix.md#import-pagination-regressions). |

## Import pagination

Both [account statuses](https://docs.joinmastodon.org/methods/accounts/) and
[notifications](https://docs.joinmastodon.org/methods/notifications/) support
exclusive forward paging. With a saved cursor, request the next rows using
`min_id`. A request with `since_id` selects the newest rows above that
boundary and can skip the middle of a backlog. See the server implementations
in [4.0.0](https://github.com/mastodon/mastodon/blob/v4.0.0/app/models/concerns/paginable.rb)
and [5.0.4](https://github.com/mastodon/mastodon/blob/v5.0.4/app/models/concerns/paginable.rb).

Without a cursor the first request reads recent history. Full pages continue
backward using `max_id` and the smallest ID on the preceding page. Each feed
stops on a short page or after five pages by default (200 statuses or 150
mentions). A larger incremental backlog continues on the next run. Keep
the same boundary when retrying without `exclude_direct`. All requests
pass through the existing rate guard.

Both fetchers return `ok`, `items` and `error`. Each page requires HTTP 200
and a JSON list with usable string IDs. Empty lists succeed. Transport failures,
invalid JSON, objects, repeated IDs and nonadvancing numeric boundaries
discard the entire batch. Errors use the feed prefix `account_statuses_` or
`notifications_` plus `http_<code>` (0 for transport failures) or
`invalid_page`. A specific rate-limit error takes precedence.
See [cursor recovery](02-State-Model.md#import-cursors).

## More tag in entry exports

The local `[more]` boundary requires no new server capability or additional
HTTP request. `configuration.statuses.max_characters` and
`configuration.statuses.characters_reserved_per_url` still constrain the result.
See [P5](01-Process-Map.md#p5p6p7--local-export-and-media-lifecycle),
[the conversion pipeline](06-Process-Flow.md#21-local-to-remote-status-text-pipeline)
and [More regressions](05-Regression-Test-Matrix.md#more-tag-in-entry-exports).

The October 25, 2026 API review referenced:
[instance information](https://docs.joinmastodon.org/methods/instance/) with
`GET /api/v2/instance` available since 4.0.0,
[status endpoints](https://docs.joinmastodon.org/methods/statuses/) with `status`
on POST and PUT, and
[instance configuration](https://docs.joinmastodon.org/entities/Instance/) with
`configuration.statuses.max_characters` and `characters_reserved_per_url`.
The existing [rate limits](https://docs.joinmastodon.org/api/rate-limits/) still
apply; local More processing does not generate additional HTTP requests.

## Comment/reply synchronization gate compatibility

`disable_comment_reply_sync` does not require any new Mastodon API capability. It is a local plugin gate in front of already-supported comment/reply paths:

| Path blocked by the gate        | API endpoint avoided while disabled             | Compatibility effect                                                                 |
| ------------------------------- | ----------------------------------------------- | ------------------------------------------------------------------------------------ |
| Local comment export            | `POST /api/v1/statuses` with `in_reply_to_id`   | Entry `POST`/`PUT` synchronization continues; only reply-status creation is skipped. |
| Remote reply context import     | `GET /api/v1/statuses/:id/context` for replies  | Top-level status import can continue on Mastodon `>= 4.0.0`.                         |
| Notification reply hints        | `GET /api/v1/notifications` for mention replies | OAuth scope and notification API behavior are unchanged when the gate is off.        |
| Comment/reply deletion followup | reply-status lookup/delete and pending rechecks | Entry deletion reconciliation continues; reply side effects are skipped.             |

Because the gate only suppresses local plugin calls, Mastodon `>= 4.0.0` compatibility is preserved without version-specific branching. When the gate is off, the documented endpoint behavior below remains unchanged.

## Exported-comment deletion invariant compatibility

The immediate `source=local` tombstone, the targeted import-boundary fallback and the one-to-one `comments_remote` ownership check are entirely local state rules. They add no Mastodon endpoint, request parameter or response-field dependency. The later owned-reply deletion continues to use the existing status-delete capability path and its pre-4.4 `delete_media` fallback, so Mastodon `>= 4.0.0` compatibility is preserved.

## Visitor comment opt-in compatibility

The optional `{comment_mastodon}` checkbox, authenticated-author exception and `comment_reply_optins` export guard are entirely local FlatPress behavior. They do not add a Mastodon endpoint, request parameter or response dependency. When the visitor does not opt in, the plugin simply skips the local comment-to-reply `POST /api/v1/statuses` call and continues normal entry synchronization, so Mastodon `>= 4.0.0` compatibility is unchanged.

## Endpoint matrix

| Purpose                 | Method | Endpoint                                | API history                                       | Auth/scope              | Fallback behavior in plugin                                                                                                                                                                                                                                | Main function(s)                                                     |
| ----------------------- | ------ | --------------------------------------- | ------------------------------------------------- | ----------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------- |
| OAuth discovery         | GET    | /.well-known/oauth-authorization-server | 4.3.0                                             | Public                  | If unavailable for a new app, use `read:accounts` plus `read:notifications` instead of `profile`; existing legacy clients keep their stored scopes.                                                                                                        | plugin_mastodon_oauth_server_metadata / plugin_mastodon_oauth_scopes |
| App registration        | POST   | /api/v1/apps                            | 0.0.0                                             | Public                  | No alternate endpoint. Existing registrations keep stored scopes.                                                                                                                                                                                          | plugin_mastodon_register_app                                         |
| Authorize URL           | GET    | /oauth/authorize                        | 0.1.0 era OAuth                                   | Browser                 | No endpoint fallback; generated URL uses stored app credentials.                                                                                                                                                                                           | plugin_mastodon_build_authorize_url()                                |
| Token exchange          | POST   | /oauth/token                            | 0.1.0 era OAuth                                   | Public/client           | No endpoint fallback.                                                                                                                                                                                                                                      | plugin_mastodon_exchange_code_for_token()                            |
| Verify credentials      | GET    | /api/v1/accounts/verify_credentials     | 0.0.0                                             | User token              | Scope fallback: `profile` on current servers, `read:accounts` on older servers; successful account payloads refresh the local public profile-widget cache when avatar data is available.                                                                   | plugin_mastodon_verify_credentials                                   |
| Instance info           | GET    | /api/v2/instance                        | 4.0.0; `api_versions` 4.3.0                       | Public                  | No `/api/v1/instance` API fallback; compact snapshots include status/media/translation/timeline/account limits, failures are negatively cached per PHP request, and safe defaults apply.                                                                   | plugin_mastodon_instance_document                                    |
| Account statuses        | GET    | /api/v1/accounts/:id/statuses           | 0.0.0; `exclude_direct` 4.6.0 / API v10           | Public or read:statuses | Budgeted paging; known 4.6/API v10 servers receive `exclude_direct=true`; compatible-server 400/405/422 failures retry once without it; older or unknown support keeps the legacy query and local visibility filters still reject direct/private statuses. | plugin_mastodon_fetch_account_statuses                               |
| Notifications           | GET    | /api/v1/notifications                   | 0.0.0; limit 80 from 4.1; `fallback` 4.6.0        | read:notifications      | Optional hint layer; skipped when the current app/token lacks the scope; 4.6 fallback payloads are ignored when a normal mention status is present.                                                                                                        | plugin_mastodon_fetch_reply_notifications                            |
| Status context          | GET    | /api/v1/statuses/:id/context            | 0.0.0                                             | Public or read:statuses | A failed notification context is retried unless missing (404/410). Other context lookups remain best effort.                                                                                                                                               | plugin_mastodon_fetch_status_context                                 |
| Single status           | GET    | /api/v1/statuses/:id                    | 0.0.0                                             | Public or read:statuses | 404/410 are treated as missing/deleted.                                                                                                                                                                                                                    | plugin_mastodon_fetch_status                                         |
| Create status           | POST   | /api/v1/statuses                        | 0.0.0                                             | write:statuses          | No create fallback.                                                                                                                                                                                                                                        | plugin_mastodon_create_status                                        |
| Edit status             | PUT    | /api/v1/statuses/:id                    | 3.5.0; `media_attributes` documented              | write:statuses          | No delete-and-redraft fallback. `api_versions[mastodon]` is preferred; otherwise human version >= 4.1.0 enables media-description updates.                                                                                                                 | plugin_mastodon_update_status                                        |
| Delete status           | DELETE | /api/v1/statuses/:id?delete_media=1     | status delete 0.0.0; `delete_media` 4.4.0, API v4 | write:statuses          | `api_versions[mastodon] >= 4` enables `delete_media`; lower API versions omit it; unknown support retries without it on legacy-style errors.                                                                                                               | plugin_mastodon_delete_status                                        |
| Upload media            | POST   | /api/v2/media                           | 3.1.3; `thumbnail` parameter 3.2.0                | write:media             | No deprecated `/api/v1/media` upload fallback. Video posters are sent as upload thumbnails.                                                                                                                                                                | plugin_mastodon_upload_media_items                                   |
| Poll media              | GET    | /api/v1/media/:id                       | 3.1.3                                             | write:media             | Media-type-aware polling and timeout windows.                                                                                                                                                                                                              | plugin_mastodon_wait_for_media_attachment                            |
| Delete unattached media | DELETE | /api/v1/media/:id                       | 4.4.0, API v4                                     | write:media             | A present valid `api_versions[mastodon]` decides cleanup support (>= 4); only without it does version >= 4.4.0 apply; known older servers skip it; unknown support stays best-effort.                                                                      | plugin_mastodon_delete_media_attachment                              |

## Imported status source links

Imported Mastodon statuses that become FlatPress entries use Mastodon `Status.url` for the automatic source footer. This URL is the single status/toot permalink, while the author profile remains available separately as `account.url`. The plugin therefore builds the footer with `plugin_mastodon_imported_status_footer_bbcode()` as `[url=... target=_blank rel="nofollow noopener noreferrer"]Mastodon[/url]`, so opening the source status leaves the FlatPress blog in place.

The footer is intentionally limited to the imported entry source link. Imported reply author links continue to use the comment-author URL path and `modifier.is_external_url.php`; ordinary links that were already present in the Mastodon HTML body keep their source `href` during HTML-to-BBCode conversion.

## Profile-widget account cache

The widget cache reuses `GET /api/v1/accounts/verify_credentials`; it adds no
frontend API endpoint dependency. The table identifies account response fields.
[The state model](02-State-Model.md#public-profile-cache-lifecycle) owns persisted
cache data; [P13](01-Process-Map.md#p13--compact-mastodon-profile-widget) owns
refresh/rendering and versioned `res/mastodon.css` output.

| Cached field    | Source account field                     | Runtime rule                                                                                                               |
| --------------- | ---------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| Display name    | `display_name`, fallback `acct`          | Public text is normalized and escaped again during widget rendering.                                                       |
| Account handle  | `acct`, fallback `username`              | Stored without a leading `@`; rendered with one leading `@`.                                                               |
| Profile link    | `url`, fallback configured instance/user | Only absolute HTTP(S) URLs are accepted.                                                                                   |
| Avatar file     | `avatar_static`, fallback `avatar`       | Remote image is downloaded during refresh, MIME-checked and then served locally by FlatPress.                              |
| Avatar alt text | `avatar_description`, localized fallback | Uses avatar_description when present; otherwise a localized fallback, without an API-version gate.                         |
| Refresh trigger | `verify_credentials` during `run_sync`   | The sync result is not decided solely by widget-cache refresh success; remote import may reuse the cached account payload. |

## Mastodon 4.6 account-status privacy hardening

`plugin_mastodon_fetch_account_statuses()` now treats `exclude_direct=true` as an additive Mastodon 4.6/API-v10 capability. The parameter is sent only when the cached capability check confirms support. A present machine-readable API version takes precedence; only when it is absent does the helper fall back to Mastodon `>= 4.6.0`. If a compatible server or fork still rejects the parameter with a legacy-style client error, the same page request is retried once without `exclude_direct`. This keeps Mastodon `>= 4.0.0` instances compatible while reducing the chance that direct statuses enter the import path on current servers. The existing local `visibility` checks remain the final safety net.

The compact instance snapshot also preserves `configuration.accounts.*` limits from Mastodon 4.6. They are currently informational because the plugin does not edit Mastodon profiles, but retaining them keeps admin diagnostics and future profile-related extensions deterministic.

## Mastodon status media-family rule

The status endpoint accepts `media_ids[]`, but Mastodon status validation rejects mixed media families when audio or video is present. User-facing Mastodon limits are the safest developer rule: up to several images may be attached to one post, but only one video or one audio file may be attached to one post. The plugin therefore never sends image+video, image+audio, or audio+video media IDs in one status.

The local export policy is deterministic:

1. If one or more images are present, export images only, up to `configuration.statuses.max_media_attachments`.
2. Otherwise, if audio is present, export exactly one audio attachment.
3. Otherwise, if video is present, export exactly one video attachment.
4. A FlatPress video `poster` image is passed as the `/api/v2/media` `thumbnail` field for the selected video upload; it is never appended as a second `media_id`.

The low-level upload helper can upload the media items it receives, but `plugin_mastodon_prepare_entry_media_sync_plan()` calls `plugin_mastodon_select_status_media_items()` before signatures, reuse checks, uploads, and final `POST`/`PUT /api/v1/statuses`.

## Instance-derived limits and internal defaults

The plugin reads `/api/v2/instance` with a short instance-information timeout and uses `configuration` values when present. Missing values fall back to safe internal defaults. A failed live lookup is negatively cached in request-local memory so later helper calls in the same PHP request do not repeat the same slow or failing network request.

| Limit                       | Instance field                                         | Default/fallback                                                                          |
| --------------------------- | ------------------------------------------------------ | ----------------------------------------------------------------------------------------- |
| Status max characters       | `configuration.statuses.max_characters`                | `500`                                                                                     |
| Reserved characters per URL | `configuration.statuses.characters_reserved_per_url`   | `23`                                                                                      |
| Max media attachments       | `configuration.statuses.max_media_attachments`         | `4`                                                                                       |
| Media description length    | `configuration.media_attachments.description_limit`    | `1500`                                                                                    |
| Supported MIME types        | `configuration.media_attachments.supported_mime_types` | Plugin validates broadly when unknown.                                                    |
| Image size limit            | `configuration.media_attachments.image_size_limit`     | No local size rejection when unknown.                                                     |
| Video size limit            | `configuration.media_attachments.video_size_limit`     | No local size rejection when unknown.                                                     |
| Audio size limit            | `configuration.media_attachments.audio_size_limit`     | Falls back to video size if explicit audio limit is absent; otherwise no local rejection. |

For status text length, `configuration.statuses.characters_reserved_per_url` is applied only to the URL entity that Mastodon will parse. `plugin_mastodon_status_text_url_spans()` intentionally leaves trailing sentence punctuation such as `,` or `.` outside the URL span, so those characters remain part of the normal text budget and the local export limit matches Mastodon server validation more closely.

## Instance information and limits

At the beginning of each content synchronization run, a missing instance snapshot
or one at least an hour old is refreshed through `/api/v2/instance`. A fresh
snapshot causes no additional request. The success timestamp is persisted even
when the JSON is unchanged. Failures retain the last known limits; the next
automatic attempt waits at least five minutes. A successful refresh clears the
request-local failure cache. Manual refresh remains available. Ordinary page
requests do not gain an additional forced instance lookup.

## Internal budgets and operational limits

| Name                                              | Value         | Purpose                                                                                                                         |
| ------------------------------------------------- | ------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| PLUGIN_MASTODON_DEFAULT_SYNC_TIME                 | 03:00         | Default scheduled sync time.                                                                                                    |
| PLUGIN_MASTODON_MAX_STATUS_PAGES                  | 5             | Maximum pages per feed per remote pass (statuses and mentions separately).                                                      |
| Mastodon account-status page limit                | 40            | The plugin requests the API maximum for /api/v1/accounts/:id/statuses.                                                          |
| PLUGIN_MASTODON_IMPORTED_MEDIA_WIDTH              | 320           | Width used in imported FlatPress image markup.                                                                                  |
| PLUGIN_MASTODON_PROFILE_AVATAR_MAX_BYTES          | 5 MiB         | Maximum accepted downloaded profile avatar size for the local widget cache.                                                     |
| PLUGIN_MASTODON_PROFILE_REQUEST_TIMEOUT           | 15s           | Short timeout for account/profile-cache refresh HTTP work.                                                                      |
| PLUGIN_MASTODON_INSTANCE_REQUEST_TIMEOUT          | 15s           | Dedicated timeout for instance-information requests.                                                                            |
| PLUGIN_MASTODON_PENDING_COMMENT_RECHECK_LIMIT     | 3             | Remote reply recheck attempts per pending comment scope.                                                                        |
| PLUGIN_MASTODON_OLD_THREAD_CONTEXT_ROTATION_LIMIT | 3             | Default old-thread context targets rotated per run; admin value clamps to 1-10.                                                 |
| PLUGIN_MASTODON_NOTIFICATION_PAGE_LIMIT           | 30            | Safe Mastodon >= 4.0 notification page size used for mention hints.                                                             |
| PLUGIN_MASTODON_STATE_FALLBACK_TTL                | 300s          | Fallback cache TTL for state-related helpers.                                                                                   |
| PLUGIN_MASTODON_COOLDOWN_TTL                      | 300s          | File/APCu cooldown guard for scheduled sync paths; APCu access uses FlatPress `apcu_get`/`apcu_set`/`apcu_delete_key` wrappers. |
| PLUGIN_MASTODON_RUN_REQUEST_BUDGET                | 240           | Per-run general Mastodon API request budget.                                                                                    |
| PLUGIN_MASTODON_RUN_MEDIA_UPLOAD_BUDGET           | 24            | Per-run media upload budget.                                                                                                    |
| PLUGIN_MASTODON_RUN_DELETE_BUDGET                 | 24            | Per-run remote status delete budget.                                                                                            |
| PLUGIN_MASTODON_WINDOW_MEDIA_UPLOAD_BUDGET        | 24 by default | Independent cross-run upload count; defaults to `PLUGIN_MASTODON_RUN_MEDIA_UPLOAD_BUDGET`, can be overridden before loading.    |
| PLUGIN_MASTODON_WINDOW_MEDIA_UPLOAD_TTL           | 1800s         | Persistent upload budget window.                                                                                                |
| PLUGIN_MASTODON_WINDOW_DELETE_BUDGET              | 24 by default | Independent cross-run delete count; defaults to `PLUGIN_MASTODON_RUN_DELETE_BUDGET`, can be overridden before loading.          |
| PLUGIN_MASTODON_WINDOW_DELETE_TTL                 | 1800s         | Persistent delete budget window.                                                                                                |
| PLUGIN_MASTODON_WINDOW_STATUS_PAGE_BUDGET         | 300           | Cross-run status page budget.                                                                                                   |
| PLUGIN_MASTODON_WINDOW_STATUS_PAGE_TTL            | 900s          | Persistent account-status paging budget window.                                                                                 |
| PLUGIN_MASTODON_RATE_LIMIT_REMAINING_FLOOR        | 10            | Stop before the remote server's remaining quota is exhausted.                                                                   |
| PLUGIN_MASTODON_LOG_MAX_BYTES                     | 1048576       | Rotate sync.log when it grows beyond 1 MiB.                                                                                     |
| PLUGIN_MASTODON_LOG_ROTATE_FILES                  | 3             | Keep up to three rotated sync logs.                                                                                             |

## API fallback diagrams

### OAuth scope negotiation

```mermaid
flowchart TD
    Start[Need OAuth scopes]
    Discovery[GET well-known OAuth server metadata]
    Profile{profile advertised?}
    Stored{Registered scopes stored?}
    Existing{Existing client credentials without stored scopes?}
    UseProfile[profile read:statuses read:notifications write:statuses write:media]
    UseCompatible[read:accounts read:statuses read:notifications write:statuses write:media]
    UseStored[Return stored registered scopes unchanged]
    UseLegacy[Legacy read:accounts read:statuses write:statuses write:media]

    Start --> Stored
    Stored -- yes --> UseStored
    Stored -- no --> Existing
    Existing -- yes --> UseLegacy
    Existing -- no --> Discovery
    Discovery --> Profile
    Profile -- yes --> UseProfile
    Profile -- no or unavailable --> UseCompatible
```

### Status deletion compatibility

```mermaid
flowchart TD
    Delete[Delete mapped Mastodon status]
    Cap{Cached API-v4 capability; version fallback}
    Old[DELETE /api/v1/statuses/:id]
    New[DELETE /api/v1/statuses/:id?delete_media=1]
    Fail{400 405 422 or delete_media error?}
    Retry[Retry DELETE /api/v1/statuses/:id]
    Done[Done or report failure]

    Delete --> Cap
    Cap -- unsupported --> Old --> Done
    Cap -- supported --> New --> Fail
    Cap -- unknown --> New --> Fail
    Fail -- yes --> Retry --> Done
    Fail -- no --> Done
```

### Media upload and cleanup

```mermaid
sequenceDiagram
    participant Plugin
    participant Mastodon
    Plugin->>Plugin: collect all local media
    Plugin->>Plugin: select one status media family
    Plugin->>Mastodon: POST /api/v2/media with file, description, optional thumbnail
    Mastodon-->>Plugin: 200 ready or 202 processing
    loop until ready or budget exhausted
        Plugin->>Mastodon: GET /api/v1/media/:id
        Mastodon-->>Plugin: MediaAttachment
    end
    Plugin->>Mastodon: POST or PUT /api/v1/statuses with compatible media_ids[]
    alt status create/update fails after upload
        Plugin->>Plugin: check api_versions[mastodon] or cached version
        alt known unsupported before API v4 / 4.4.0
            Plugin->>Plugin: skip unsupported cleanup DELETE
        else supported or unknown
            Plugin->>Mastodon: DELETE /api/v1/media/:id
        end
    end
```

## Deleted-entry replay compatibility

The import protection is a local existence check and adds no endpoint, scope, capability field
or request parameter. Regression fixtures exercise export, local deletion, blocked content
replay and subsequent remote deletion for Mastodon 4.0.0, 4.3.0, 4.4.0, 4.5.0, 4.6.0 and
5.0.0-nightly.2026-10-22. This is simulated API-contract coverage, not live certification
against each release.

The existing DELETE capability logic remains authoritative: a present valid `api_versions[mastodon]` decides
`delete_media` support (>= 4); only without it does the cached/stored version
fallback use the 4.4.0 threshold. Unknown capability still permits the
existing retry without the parameter after a legacy rejection. The tests additionally cover
a temporary server error followed by retry and an already missing remote status.
A filtered replay still counts as examined for the status cursor.

Verified against the official [status deletion contract](https://docs.joinmastodon.org/methods/statuses/#delete):
DELETE exists throughout the target range; the optional media parameter was added in 4.4.0.

## Fixed deadlines are local scheduling policy

Five minutes from local entry deletion marking is a FlatPress policy, not an API prerequisite.
No endpoint, request parameter or capability gate changes. The existing mocked Mastodon 4.0.0
through 5.0.0-nightly.2026-10-22 deletion matrix and legacy delete-media fallback remain active.

Eligibility never authorizes exceeding API budgets. HTTP 429 and other failures retain mapping
ownership and fixed deadlines. The separate retry barrier uses the existing 300-second delay
and a later observed server reset, so new local deletes/content completion cannot shorten it.
The documented default delete limit is 30 operations per 30 minutes, independently of a local
five-minute timer. See [Mastodon rate limits](https://docs.joinmastodon.org/api/rate-limits/).

## External documentation references

- Mastodon instance API: https://docs.joinmastodon.org/methods/instance/
- Mastodon statuses API: https://docs.joinmastodon.org/methods/statuses/
- Mastodon media API: https://docs.joinmastodon.org/methods/media/
- Mastodon apps API: https://docs.joinmastodon.org/methods/apps/
- Mastodon accounts API: https://docs.joinmastodon.org/methods/accounts/
- Mastodon notifications API: https://docs.joinmastodon.org/methods/notifications/
- Mastodon OAuth methods and discovery: https://docs.joinmastodon.org/methods/oauth/
- Mastodon OAuth scopes: https://docs.joinmastodon.org/api/oauth-scopes/

## Capability sources

| Capability                             | Source                                                                           | Unknown behavior                                                                    |
| -------------------------------------- | -------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| Status character limit                 | `/api/v2/instance` configuration                                                 | Use `500`.                                                                          |
| URL reserved length                    | `/api/v2/instance` configuration                                                 | Use `23`.                                                                           |
| Max media attachments                  | `/api/v2/instance` configuration                                                 | Use `4`.                                                                            |
| Media MIME/size support                | `/api/v2/instance` configuration                                                 | Validate conservatively; do not invent server limits.                               |
| Account statuses `exclude_direct`      | Cached `api_versions[mastodon] >= 10`, otherwise Mastodon `>= 4.6.0`             | Omit when older/unknown; retry once without it on compatible 400/405/422 rejection. |
| Status `media_attributes` update       | Prefer `api_versions[mastodon]`; otherwise parsed version `>= 4.1.0`             | Treat as unsupported and re-upload when descriptions changed.                       |
| Status delete `delete_media` parameter | Prefer `api_versions[mastodon] >= 4`; otherwise cached/stored version `>= 4.4.0` | Try with parameter, retry without on known legacy-style failures.                   |
| Unattached media cleanup delete        | Prefer `api_versions[mastodon] >= 4`; otherwise cached/stored version `>= 4.4.0` | Skip when known unsupported; unknown remains best-effort.                           |
| OAuth `profile` scope                  | OAuth discovery `scopes_supported`                                               | Fall back to compatible `read:accounts` scope set for new apps.                     |
| OAuth `read:notifications` scope       | Stored/current OAuth scope set                                                   | Skip notification hints and keep context rotation fallback.                         |
| Profile avatar description             | Account payload field `avatar_description`                                       | Use localized fallback alt text when absent.                                        |

## API change playbooks

### Adding a new Mastodon request

1. Add one API wrapper function rather than scattering raw endpoint strings.
2. Decide whether it consumes the general request budget or a specialized budget.
3. Define response-code handling, especially `401`, `403`, `404`, `410`, `422`, `429` and transport-code `0`.
4. Add state behavior for partial success/failure.
5. Add a simulation test with a mocked success response and at least one failure/fallback response.
6. Update the endpoint matrix in this file.

### Changing a fallback

1. Identify whether the decision is version-based, field-based, response-code-based or transport-error-based.
2. Prefer cached instance information for scheduled/deletion paths to avoid extra requests.
3. Prefer machine-readable `api_versions[mastodon]` over complex human-readable version strings for capability decisions.
4. Cache failed live instance-information lookups per PHP request and use defaults rather than repeating slow network calls.
4. Avoid fallback retry loops that can exceed budgets.
5. Preserve the first response metadata if the fallback response is returned to callers.
6. Add tests for known old version, known current version and unknown version if all three branches exist.

### Changing media behavior

1. Check both export and import paths.
2. Check instance limits and local validation.
3. Check upload cleanup on status create/update failure, including the shared `plugin_mastodon_instance_supports_mastodon_api_v4()` helper and the `plugin_mastodon_instance_supports_media_delete()` capability gate.
4. Check description-only changes and `media_attributes` capability.
5. Check that remote media import still has URL fallback order and safe local filenames.

### Changing profile-widget behavior

1. Keep the widget callback local-cache-only: no Mastodon API calls and no remote avatar downloads while rendering a page.
2. Refresh the cache from an already authenticated account/profile path.
3. Never store access tokens, client secrets or authorization headers in `profile.json`.
4. Keep the local avatar MIME allow-list conservative and reject SVG or unknown bodies.
5. Add simulation coverage for missing cache, successful cache refresh, no-HTTP rendering, fallback alt text and all language files.

## Media safety responsibilities

`plugin.mastodon.php` loads `inc/media-safety.php`. Bounded downloads with a shared
budget were implemented first, followed by poster validation, automatic instance
refresh and video metadata validation. Existing media-family rules, asynchronous
uploads and the media API remain in place. The `[more]` boundary limits exported entry text. Media selection and tags still
use the complete entry, including content after the marker.

Instance upload limits, local download budgets, Mastodon API budgets and PHP
memory limits are independent constraints. The download budget resets per
content run; it does not replace the API guard or its persistent windows.

## Import: streamed downloads

cURL writes through a write callback; the PHP stream fallback reads chunks of
at most 65536 bytes. Both use the same bounded file writer. Production responses
contain a file path and an empty `body`, never the complete media file in PHP
memory. For status attachments it checks the file in private staging, generates the local
name from its verified type and publishes the revision before generating the BBCode reference.

| Limit                                               | Default                                      | Configuration before loading the plugin                                               |
| --------------------------------------------------- | -------------------------------------------- | ------------------------------------------------------------------------------------- |
| Image or poster per download                        | 16777216 bytes (16 MiB)                      | `PLUGIN_MASTODON_DOWNLOAD_IMAGE_BYTES`                                                |
| Audio or video per download                         | 103809024 bytes (99 MiB)                     | `PLUGIN_MASTODON_DOWNLOAD_AV_BYTES`                                                   |
| Media response bytes per content run                | 536870912 bytes (512 MiB)                    | `PLUGIN_MASTODON_DOWNLOAD_TOTAL_BYTES`                                                |
| Media requests per content run                      | 64                                           | `PLUGIN_MASTODON_DOWNLOAD_REQUESTS`                                                   |
| Redirects per download                              | At most 5 (6 HTTP requests)                  | Fixed                                                                                 |
| Attachment download time window including redirects | 180 seconds                                  | Fixed                                                                                 |
| Avatar download time window including redirects     | 15 seconds                                   | `PLUGIN_MASTODON_PROFILE_REQUEST_TIMEOUT`                                             |
| Avatar file size                                    | 5 MiB or the image limit, whichever is lower | `PLUGIN_MASTODON_PROFILE_AVATAR_MAX_BYTES` and `PLUGIN_MASTODON_DOWNLOAD_IMAGE_BYTES` |

The four shared byte and request budget defaults are defined in the opening constants block of
`plugin.mastodon.php`, each guarded by `if (!defined(...))`. Values defined
before the plugin loads are preserved. `inc/media-safety.php` reads these
constants without maintaining a second set of defaults. The isolated transport
fixture defines its own small constants to exercise their use directly.
The four configurable constants are listed in PHPStan's `dynamicConstantNames`,
so the combined analysis does not confuse fixture values with production defaults.

The four constants accept positive byte or request counts. These import limits
are local safety limits, not a claim about every Mastodon instance's upload
limits. Larger remote files can therefore be deliberately rejected. A file
exactly at the size limit is accepted; one additional byte aborts the download.
Failed candidates, retries and posters share the budget with every other media
download in the content run. A received but rejected transport chunk still
counts, so the counter can exceed the limit by that chunk. The rejected chunk
is not written. A new content run resets the budget. No new global time budget
is imposed across all 64 possible requests.

Attachments, fallback candidates, video posters and profile avatars use the same HTTP(S)
destination checks. Each redirect repeats the checks, including redirects to the same host.
A hostname must resolve successfully and every returned IPv4 and IPv6 address must pass the
public-unicast policy. Local names, ambiguous numeric hosts, user information, special
address ranges and mixed public/private DNS results are rejected. Literal IP addresses go
through the same address policy. Explicit ports are supported. A configured private Mastodon
instance receives the same media checks as any other host. The address policy references the
[IANA IPv4 registry](https://www.iana.org/assignments/iana-ipv4-special-registry/) and the
[IANA IPv6 registry](https://www.iana.org/assignments/iana-ipv6-special-registry/).

cURL pins the selected address with `CURLOPT_RESOLVE` and uses a direct connection. The stream
transport connects to the numeric address and sets `Host` and the TLS `peer_name` to the original
authority and hostname respectively. Both transports verify the TLS certificate and handle each
redirect explicitly. Bearer tokens belong to the configured instance origin. Once a redirect
crosses origins, authorization and cookie headers are removed for the rest of the chain.
An unavailable DNS resolver fails closed for hostnames. These rules apply to media downloads;
the separately configured OAuth and Mastodon API operations retain their existing transport.

Missing, empty, truncated or oversized responses leave no partial download file.
When Content-Length is present and contains only decimal digits, it must match
the number of bytes written. The helper does not compare non-numeric values;
the underlying transport may reject malformed headers before this check.

For publication failures, cursor handling and unchanged-import retries, see
[the media state rules](02-State-Model.md#media-retries-and-instance-freshness).

## Export: poster validation

Before upload, a video poster is checked using its actual MIME type, file size
and `getimagesize()`. The instance's `supported_mime_types`, `image_size_limit`
and `image_matrix_limit` apply. If poster limits are not advertised, the
fallbacks are 16 MiB and 33177600 pixels. An invalid or oversized poster is
removed from the upload; a valid video remains exportable and Mastodon can
generate its preview. The poster is still sent as `thumbnail` and does not
count as a second status attachment.

## Export: video metadata

`ffprobe` is located through an absolute path in `PLUGIN_MASTODON_FFPROBE` or
through PATH. The probe reads the first video stream, width, height,
`avg_frame_rate` and `r_frame_rate`. Width multiplied by height is compared with
`video_matrix_limit`; the larger valid frame rate is rounded down and checked
against `video_frame_rate_limit`. Missing or invalid dimensions/frame rates,
probe errors and exceeded limits cause the video to be skipped. Results are
cached within the request by file path, modification time and size.

The process allows only local `file,pipe` protocols, is terminated after ten
seconds and has a monitored output threshold of 65536 bytes each for stdout
and stderr. File sizes are checked every ten milliseconds; this threshold is
not an operating-system-enforced hard write limit. Temporary probe files are
removed afterwards.

Without an executable ffprobe or process support, the existing server-validated
video export remains available by default. Setting
`PLUGIN_MASTODON_REQUIRE_VIDEO_METADATA=true` instead rejects the video with
`video_metadata_unavailable`. An unknown instance limit is not replaced with
an invented fixed video resolution or frame-rate limit. Audio retains MIME
and byte-size validation without video-stream inspection. The new checks do
not prove complete decodability or validate every codec; final media processing
remains Mastodon's responsibility.

## Export without cURL: memory-aware multipart fallback

The cURL upload path continues to use file-backed uploads. Without cURL, the
PHP HTTP stream still needs a complete multipart body in memory. The fallback
now calls `plugin_mastodon_build_multipart_body()` before creating its HTTP
context. The builder accounts for every file, optional poster, text field,
header, delimiter and closing boundary before reading payload contents.

| Setting                                    | Default                 | Purpose                                                                          |
| ------------------------------------------ | ----------------------- | -------------------------------------------------------------------------------- |
| `PLUGIN_MASTODON_MULTIPART_MAX_BYTES`      | 67108864 bytes (64 MiB) | Maximum complete fallback request body, including framing.                       |
| `PLUGIN_MASTODON_MULTIPART_MEMORY_RESERVE` | 8388608 bytes (8 MiB)   | Headroom for other plugin work and the response; values below 8 MiB are clamped. |

Both constants are defined conditionally in the opening block of
`plugin.mastodon.php`. A finite PHP `memory_limit` must leave at least four
times the complete estimated body size plus the reserve after subtracting
`memory_get_usage(true)`. The check is repeated while building and before
returning the body, so available headroom can shrink as the body grows.
This is deliberately conservative and may reject a request that would fit
under ideal allocation conditions. It does not increase PHP's memory limit.

`plugin_mastodon_memory_limit_bytes()` accepts byte counts and K/M/G suffixes.
`-1` disables the PHP-derived restriction, but the local body cap still applies.
Unknown or malformed memory limits fail closed. `upload_max_filesize` and
`post_max_size` are not used as outbound limits: they govern incoming uploads.
Instance upload limits still apply earlier in the export plan. A file accepted
by Mastodon may therefore be rejected locally when the fallback lacks memory.

Files are read in chunks of at most 65536 bytes; no additional full-file string
is retained. Regular-file type and size are checked again after opening, and
short reads or growth beyond the planned size fail without returning a partial
body. This is size-change detection, not a lock against same-size content edits.
The final multipart body remains buffered; this change does not introduce a
fully streaming HTTP upload transport. The reserve is not a hard limit on
remote response size or a guarantee against unrelated allocations.

Failures return an empty body and a specific error before sending the request:
`multipart_body_limit_exceeded`, `multipart_memory_budget_exceeded`,
`multipart_memory_limit_unknown`, `multipart_file_unreadable` or
`multipart_file_changed`. Existing upload error handling receives these errors.
PHPStan treats the two configurable constants as dynamic values.

See [media verification and evidence limits](05-Regression-Test-Matrix.md#media-verification-and-evidence-limitations)
for transport checks, metadata fixtures and commands, and
[the media helper catalog](07-Function-Organigram.md#media-safety-helper-catalog)
for implementation responsibilities.

# 01 — Process Map

## High-level process map

```mermaid
flowchart TD
	Request[Frontend request or admin action]
	MaybeSync[plugin_mastodon_maybe_sync]
	Admin[plugin_mastodon_admin_assign]
	Head[plugin_mastodon_head]
	Widget[Compact Mastodon profile widget]
	ProfileCache[profile/profile.json and local avatar]
	Css[res/mastodon.css versioned asset]
	CommentTemplate[Leggero comment author links]
	CommentAuthorLinks[External URL target decision]
	RunSync[plugin_mastodon_run_sync]
	RunDelete[plugin_mastodon_run_deletion_sync]
	RemoteLocal[Remote to local import]
	Notifications[Notification reply hints]
	LocalRemote[Local to remote export]
	Media[Media upload import cleanup]
	State[state.json mappings dirty tombstones cursors]
	Scheduler[scheduler-state.json compact summary]
	API[Mastodon API]
	Tests[Simulation regression harness]

	Request --> MaybeSync
	Request --> Admin
	Request --> Head
	Request --> Widget
	Request --> CommentTemplate
	Head --> ProfileCache
	Head --> Css
	Widget --> ProfileCache
	CommentTemplate --> CommentAuthorLinks
	MaybeSync --> Scheduler
	MaybeSync --> RunSync
	MaybeSync --> RunDelete
	Admin --> RunSync
	Admin --> RunDelete
	RunSync --> ProfileCache
	RunSync --> RemoteLocal
	RemoteLocal --> Notifications
	RunSync --> LocalRemote
	RemoteLocal --> Media
	LocalRemote --> Media
	RemoteLocal <--> State
	LocalRemote <--> State
	RunDelete <--> State
	Media <--> API
	RemoteLocal <--> API
	Notifications <--> API
	LocalRemote <--> API
	RunDelete <--> API
	Tests --> RunSync
	Tests --> RunDelete
	Tests --> Head
	Tests --> Widget
	Tests --> CommentAuthorLinks
	Tests --> State
```

## Process catalog

| ID  | Process                                                                               | Trigger                                                                                                                                                                                          | Core behavior                                                                                                                                                                                                                                                                                                                                                                       | Primary state                                                                           | Regression focus                                                                                       |
| --- | ------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| P1  | Scheduled content sync                                                                | Frontend `init` hook via `plugin_mastodon_maybe_sync()`                                                                                                                                          | Reads compact scheduler-state first; UTC-normalized due checks decide whether to call `plugin_mastodon_run_sync(false)`.                                                                                                                                                                                                                                                            | scheduler-state.json, sync.guard.json, sync.lock, state.json                            | Scheduler, timezone, cooldown, compact-state and large-state tests.                                    |
| P2  | Manual content sync                                                                   | Admin actions in `plugin_mastodon_admin_assign()`                                                                                                                                                | Calls `plugin_mastodon_run_sync(true, ...)` and bypasses due window; still respects lock and budgets.                                                                                                                                                                                                                                                                               | state.json, sync.lock, rate-limit-windows.json                                          | Manual normal/full synchronization tests.                                                              |
| P2a | Mode-aware admin settings UI                                                          | Admin save/template render with `disable_remote_import` on                                                                                                                                       | Hides import-only controls, `read:notifications` hints and local-write counters; preserves hidden import options during save.                                                                                                                                                                                                                                                       | plugin options, content_stats, deletion_stats                                           | One-way admin UI and hidden-option preservation tests.                                                 |
| P2b | Comment/reply synchronization gate                                                    | Admin save/template render with `disable_comment_reply_sync` on                                                                                                                                  | Disables FlatPress-comment export, Mastodon-reply import, reply notifications/contexts and reply deletion follow-ups while keeping entry synchronization active.                                                                                                                                                                                                                    | plugin options, dirty_comments, comments_remote, pending_comment_remote_rechecks        | Comment/reply disable, one-way export and deletion-follow-up tests.                                    |
| P2c | Visitor/authenticated comment Mastodon export grant (Visitor comment Mastodon opt-in) | Public comment form renders `{comment_mastodon}` while Mastodon comment export is possible                                                                                                       | Shows a short Fediverse publication notice, preserves the checked state after unrelated validation errors, and stores visitor approval in plugin state. Direct saves work without CommentCenter; moderated saves add a portable pending-file marker that is finalized on approval and removed on rejection/orphan pruning. Stored `LOGGEDIN` comments receive authenticated grants. | comment_reply_optins, pending-file basename, dirty_comments                             | Checkbox retention, CommentCenter active/disabled, approval, rejection and orphan-prune tests.         |
| P3  | Remote top-level status import                                                        | Content sync when `disable_remote_import` is off                                                                                                                                                 | Verifies account, pages statuses with Mastodon 4.6/API-v10 `exclude_direct` privacy hardening when confirmed, filters, converts HTML/media/tags, appends a `Status.url` source footer with `target="_blank"`, saves FlatPress entries. Existing-entry updates still obey `update_local_from_remote`.                                                                                | entries, entries_remote, last_remote_status_id, content_stats                           | Remote import, status-footer target, one-way-mode, content-window and `exclude_direct` fallback tests. |
| P4  | Remote reply import                                                                   | Remote context pass when `disable_remote_import` is off and `disable_comment_reply_sync` is off                                                                                                  | Fetches context descendants, resolves parent comments, queues rechecks or tombstones.                                                                                                                                                                                                                                                                                               | comments, comments_remote, comment_tombstones, pending_comment_remote_rechecks          | Reply tree, self-reply, quote, comment-as-entry and one-way-mode tests.                                |
| P4a | Notification reply hints                                                              | Content sync with `old_thread_reply_check`, `read:notifications`, `disable_remote_import` off and `disable_comment_reply_sync` off                                                               | Polls mention notifications, directly imports mapped-parent replies, and spends the same old-thread budget on unresolved notification contexts.                                                                                                                                                                                                                                     | last_remote_notification_id, comments_remote, old_thread_context_cursor                 | Notification hint, nested reply, shared-budget and one-way-mode tests.                                 |
| P5  | Local entry export/update                                                             | Dirty entry or local candidate in manual/full sync                                                                                                                                               | Cuts entry body at first [more], applies server/URL budgets, validates full-entry media, creates or edits status, writes mappings.                                                                                                                                                                                                                                                  | dirty_entries, entries, entries_remote, media signatures, content_stats                 | Local export, URL-budget, media reuse and update tests.                                                |
| P6  | Local comment export/update                                                           | Dirty comment or local candidate under a mapped entry/comment while `disable_comment_reply_sync` is off and either a visitor opt-in marker or an authenticated FlatPress/admin author is present | Resolves reply target, builds reply text, creates/edits Mastodon reply, handles pending parents and fresh old-entry comments; unapproved visitor comments are skipped and stay local.                                                                                                                                                                                               | dirty_comments, comment_reply_optins, comments, comments_remote, pending flags          | Comment export, opt-in export guard, nested reply, dirty fresh-comment and pending parent tests.       |
| P7  | Media export                                                                          | Local entry export/update                                                                                                                                                                        | Collects image/gallery/audio/video BBCode media, validates files, selects one Mastodon-compatible media family, uploads/polls/reuses/cleans up.                                                                                                                                                                                                                                     | entry media metadata, rate-limit-windows.json                                           | Media upload, AudioVideo, media-family selection, thumbnail, processing and cleanup tests.             |
| P8  | Media import                                                                          | Remote status/reply import                                                                                                                                                                       | Downloads media via URL fallback order and builds FlatPress BBCode or AudioVideo tags.                                                                                                                                                                                                                                                                                              | imported entry/comment content, media files, captions                                   | Remote media import tests.                                                                             |
| P9  | Deletion sync                                                                         | Scheduled follow-up or admin action                                                                                                                                                              | Processes missing local mapped items as remote deletes. Missing remote statuses delete local content only when remote import is enabled; one-way mode unlinks stale mappings and queues re-export.                                                                                                                                                                                  | deletions_pending, deletion cursors, tombstones, rechecks, dirty queues, deletion_stats | Deletion sync, one-way-mode, legacy delete_media fallback and tombstone tests.                         |
| P10 | Dirty tracking hooks                                                                  | FlatPress post-success hooks                                                                                                                                                                     | Marks local changes unless a plugin-owned remote import/write guard is active.                                                                                                                                                                                                                                                                                                      | dirty_entries, dirty_comments, deletions_pending                                        | Dirty tracking, remote-write guard and deletion tests.                                                 |
| P11 | OAuth and instance capability setup                                                   | Admin registration/authorize/verify or first capability query                                                                                                                                    | Registers app, discovers scopes including optional `read:notifications`, exchanges token, caches compact instance document, prefers `api_versions[mastodon]` for capabilities and negatively caches failed live instance lookups per request.                                                                                                                                       | options, instance_info_json, oauth_registered_scopes                                    | OAuth, scope discovery, instance cache tests.                                                          |
| P12 | Admin diagnostics                                                                     | Opening plugin admin panel                                                                                                                                                                       | Reads options, state summaries, companion-plugin status, stats and manual-action results.                                                                                                                                                                                                                                                                                           | options, scheduler-state.json, state.json, sync.log                                     | Admin assignment and diagnostics tests.                                                                |
| P13 | Compact profile widget                                                                | Sync-time profile refresh, widget rendering and `plugin_mastodon_head()` on frontend pages                                                                                                       | `plugin_mastodon_run_sync()` refreshes the local profile/avatar cache via `verify_credentials` even in one-way export mode; rendering still reads only local files and the head loads versioned CSS only for a complete cache.                                                                                                                                                      | profile/profile.json, profile/avatar.*, res/mastodon.css                                | Sync-time cache refresh, no-HTTP render, versioned CSS, avatar alt text and language tests.            |
| P14 | Frontend comment author-link rendering                                                | Theme comment rendering for imported replies and normal comments                                                                                                                                 | Uses `modifier.is_external_url.php` so relative URLs, configured blog-base URLs and recognized root-install FlatPress routes/assets stay in the same tab, while absolute URLs outside the configured blog base or unknown same-host root paths get `target="_blank"` plus `noopener noreferrer`.                                                                                    | comment `url`, `fp_config['general']['www']`, BLOG_BASEURL, BLOG_ROOT                   | External Mastodon profile URL, internal blog URL and root-install same-host target-decision tests.     |

The compact profile widget remains outside the frontend rendering critical path: `plugin_mastodon_run_sync()` refreshes profile data through the already authenticated `verify_credentials` path during scheduled and manual synchronization, including explicit one-way/export-only runs. Normal widget rendering only reads local cache files and hides itself if the cache is incomplete. The widget markup contains no inline stylesheet; `plugin_mastodon_head()` emits the versioned `fp-plugins/mastodon/res/mastodon.css` link only when the local cache is complete enough for the widget.

One-way admin rendering is treated as part of the synchronization contract: admin save preserves hidden import options because `plugin_mastodon_admin_apply_save_post()` keeps the hidden values from the previous configuration. The UI therefore communicates the active FlatPress-to-Mastodon direction without erasing the administrator's stored bidirectional preferences.

For P2c, CommentCenter moderation is an explicit edge case: when a visitor sets the Mastodon opt-in but the comment is held for approval, `commentcenter_comment_logged` stores the `comment_reply_optins` grant immediately together with the pending-file basename. Later admin approval reaches `comment_saved`, clears the pending-file marker and queues the dirty comment from the stored grant. `commentcenter_comment_discarded` removes the grant after an intentional rejection, while a bounded sync-time prune removes stale pending grants only when neither the pending file nor a final FlatPress comment exists. With CommentCenter disabled, the normal `comment_saved` path stores the same grant directly. The active admin session itself is never treated as visitor consent.

## P1/P2 — Scheduled and manual content synchronization

```mermaid
flowchart TD
	Start[Request or admin action]
	Config{Instance URL and token available?}
	TimeBasis[Stored UTC sync_time and UTC state timestamps]
	Due{Due or forced?}
	Cooldown{Scheduled cooldown active?}
	Lock{sync.lock acquired?}
	Guard[rate-limit guard start]
	Profile[Refresh profile/avatar cache via verify_credentials]
	Remote[Remote to local import]
	Local[Local to remote export]
	Write[Write state and scheduler summary]
	Stop[Return result]

	Start --> Config
	Config -- no --> Write
	Config -- yes --> TimeBasis --> Due
	Due -- no --> Stop
	Due -- yes --> Cooldown
	Cooldown -- yes and not forced --> Stop
	Cooldown -- no or forced --> Lock
	Lock -- no --> Stop
	Lock -- yes --> Guard
	Guard --> Profile
	Profile --> Remote
	Remote -- success or import disabled --> Local
	Remote -- failure --> Write
	Local --> Write
	Write --> Stop
```

Manual sync bypasses the daily due check and can request a full window, but it still uses `sync.lock`, request budgets, media/delete windows, the sync-time profile/avatar refresh and UTC state writes. The automatic due check treats stored `sync_time`, `last_run`, `last_deletion_run` and `deletions_not_before` as UTC so host or plugin changes to PHP's default timezone do not shift the daily 03:00-style FlatPress-local schedule. This matters on shared hosting: manual repair must not become unbounded.

The normal manual action calls `plugin_mastodon_run_sync(true, false)`; the full
manual action uses `plugin_mastodon_run_sync(true, true)`, and the scheduler uses
`plugin_mastodon_run_sync(false)`. All three share the same entry import guard.
Deletion is a separate follow-up, not part of the content import itself. A successful content
run schedules that follow-up only when deletion synchronization is enabled.

At content-run startup, `plugin_mastodon_download_budget_start()` initializes
the shared media budget and `plugin_mastodon_refresh_instance_if_due()` refreshes
stale instance information. See [budgets and refresh policy](04-API-Compatibility.md#instance-information-and-limits).

## P3/P4 — Remote import and explicit one-way mode

```mermaid
flowchart TD
	Verify[verify_credentials]
	Pages[Read bounded account pages using min_id after bootstrap]
	Direct[Optional exclude_direct=true when 4.6/API-v10 support is cached]
	DirectFallback[Retry once without exclude_direct on compatible rejection]
	Filter{Importable? public or unlisted within window}
	Known{Known remote id?}
	MissingEntry{Mapped entry file missing?}
	PreserveEntry[Skip entry import; preserve mapping for deletion sync]
	Entry[Import or update FlatPress entry]
	Context[Fetch context for known threads]
	Tombstone{Reply tombstoned?}
	MissingLocal{Known source=local mapping but local file missing?}
	Protect[Create local_deleted_pending_remote_delete tombstone]
	Conflict{Remote ID already owned by another local comment?}
	Desc[Import descendants as comments]
	Recheck[Queue pending recheck if parent unavailable]
	State[Update mappings and stats. Commit status cursor after successful remote pass]

	Verify --> Pages --> Direct
	Direct --> Valid{Complete valid batch?}
	Direct -- 400/405/422 rejection --> DirectFallback --> Valid
	Valid -- no --> Failed[Fail remote pass and retain status cursor]
	Valid -- yes --> Filter
	Filter -- no --> State
	Filter -- yes --> Known
	Known -- top-level --> MissingEntry
	MissingEntry -- yes --> PreserveEntry --> State
	MissingEntry -- no --> Entry
	Known -- thread target --> Context
	Entry --> Context
	Context --> Tombstone
	Tombstone -- yes --> State
	Tombstone -- no --> MissingLocal
	MissingLocal -- yes --> Protect --> State
	MissingLocal -- no --> Conflict
	Conflict -- yes --> State
	Conflict -- no --> Desc
	Desc --> Recheck
	Desc --> State
	Recheck --> State
```

Remote import must respect local deletion protection. A remote reply with a tombstone must not be recreated as a FlatPress comment merely because it appears again in a context response. The import boundary also performs a targeted reverse-index lookup: when `comments_remote[remoteId]` refers to a missing `source=local` FlatPress comment, it loads only that entry's comment shard, creates `local_deleted_pending_remote_delete`, and skips the import. This defensive path covers legacy/manual file deletions that bypassed the normal hook without turning a partial content sync into a full-shard load.

`comments_remote` is the authoritative one-to-one owner index for replies. A new mapping is rejected when the same remote ID already belongs to a different local comment; a legitimate remap of the same local comment to a new remote ID removes the obsolete reverse-index entry. When `disable_remote_import` is enabled, the whole Mastodon-to-FlatPress import family is skipped before account-status paging, context traversal or notification-hint imports can write local entries/comments. The local-to-remote export family remains active.

For P3, check local existence through the retained entry reverse mapping before converting
HTML/media or comparing hashes. A missing mapped entry must return false, preventing both a
replacement entry and its immediate thread-context import. Keep the forward/reverse mapping,
hash and source unchanged for P9. This also protects matching-hash, edited-status and
bypassed-hook cases. Unmapped remote statuses still follow the normal new-entry import path.

Media import (P8) uses `plugin_mastodon_download_to_file()`. Each candidate and redirect must pass the destination check before transfer.
If every primary candidate fails, the import stops before the cursor update. A blocked or
unavailable optional poster is omitted. If a received poster fails image validation, the
import stops before publishing new references. See
[download safety](04-API-Compatibility.md#import-streamed-downloads) and
[retry/cursor state](02-State-Model.md#media-retries-and-instance-freshness).

### Saving comments

`plugin_mastodon_import_remote_comment()` calls `comment_save()` for new replies.
For a remote edit, it rewrites the existing file directly and preserves the
original local timestamp. When a parent comment disappears,
`plugin_mastodon_reattach_local_comment_to_entry_status()` also rewrites the
file directly to attach the reply to the entry.

Both direct writes must pass the comment through `comment_storage_fields()`
in `fp-includes/core/core.comment.php` before calling `utils_kimplode()`.
The helper encodes literal `|` characters as `&#124;` and keeps only recognized
fields, including supported parent references. It accepts only valid HTTP or
HTTPS author links. The mapping stores the Mastodon status URL separately.

Imported replies never receive the authenticated-author marker. During
reattachment, preserve that marker only if `comment_parse()` returned it.
The [regression tests](05-Regression-Test-Matrix.md#comment-fields-and-export-permissions)
read the file back after each write.

## P5/P6/P7 — Local export and media lifecycle

```mermaid
flowchart TD
	Dirty[Dirty entry or comment]
	Parent{Reply target known?}
	Text["Entry: first [more], then server/URL budget; comment: normal reply text"]
	MediaPlan{Entry media plan}
	Upload[POST api v2 media]
	Poll[GET api v1 media id until ready]
	Reuse[Reuse existing media ids]
	Attr[Use media_attributes if supported]
	Create[POST api v1 statuses]
	Update[PUT api v1 statuses id]
	Cleanup[DELETE unattached media on failure]
	Mapping[Update successful mappings signatures dirty flags]
	Deferred[Keep unresolved comment dirty for retry]
	WriteNeeded{New status or changed entry hash?}
	Unchanged[Skip status write and clear stale dirty marker]

	Dirty --> Parent
	Parent -- missing eligible parent --> Deferred
	Parent -- known or entry --> Text
	Text --> MediaPlan
	MediaPlan -- upload --> Upload --> Poll
	MediaPlan -- reuse --> Reuse
	MediaPlan -- description-only on >= 4.1 --> Attr
	Poll --> WriteNeeded
	Reuse --> WriteNeeded
	Attr --> WriteNeeded
	MediaPlan -- no media --> WriteNeeded
	WriteNeeded -- new --> Create
	WriteNeeded -- mapped and changed --> Update
	WriteNeeded -- mapped and unchanged --> Unchanged
	Create --> Mapping
	Update --> Mapping
	Create -- failure after upload --> Cleanup
	Update -- failure after upload --> Cleanup
```

For entries, the first case-insensitive `[more]` limits only the body before BBCode conversion. Tags and media are still collected from the complete entry, and the title/link/tag suffixes still count against the server limit. Comments keep their existing text path. URL-aware text budgeting runs before the media plan. `plugin_mastodon_status_text_url_spans()` extracts only the Mastodon-countable URL core, so punctuation after `https://...` such as commas and full stops remains in the normal text budget instead of being hidden in `characters_reserved_per_url`.

The media plan is one of the most important extension points. It compares attachment signatures and description signatures. If attachments did not change, the plugin can reuse remote media IDs. If only descriptions changed and the instance supports status `media_attributes` according to `api_versions[mastodon]` or the version fallback, it updates alt text without re-uploading. Otherwise it re-uploads.

Before the media plan computes signatures or uploads anything, it applies the Mastodon status media-family policy:

```text
if images exist: export images only, up to the instance image/media limit
else if audio exists: export exactly one audio attachment
else if video exists: export exactly one video attachment, with poster as thumbnail only
```

This policy belongs in the export planner, not in the raw collector. The collector still finds images, galleries, audio and video so diagnostics and change detection remain transparent. The planner then reduces the collected set to the one media family Mastodon will accept for a single status.

Export preflight validates posters and checks available video metadata through
`plugin_mastodon_validate_video_metadata()`.
[API/media safety](04-API-Compatibility.md#export-poster-validation) defines
limits and hosting fallbacks.

Without a `[more]` marker, export keeps the complete body; a leading marker
produces an empty body, and the marker adds no ellipsis. ReadMore plugin settings
do not control this boundary. Unchanged mappings are not forcibly migrated.
See [the text pipeline](06-Process-Flow.md#21-local-to-remote-status-text-pipeline).

## P9 — Deletion synchronization

```mermaid
flowchart TD
	EntryDelete[FlatPress entry_deleted hook]
	EntryPending[Preserve mapping and first per-entry deadline: marking plus 300s]
	LocalDelete[FlatPress comment_deleted hook]
	Source{Mapping source}
	Immediate[For source=local create tombstone immediately and preserve mapping]
	Ignore[For source=remote create ignore tombstone and remove mapping]
	Start[Scheduled follow-up or admin deletion sync]
	Enabled{delete_sync_enabled?}
	Pending{pending or forced?}
	UtcCooldown[Check fixed entry deadlines and independent retry barrier as UTC]
	Due{due?}
	Lock{sync.lock acquired?}
	Entries[Find missing mapped entries; skip each future deadline]
	Comments[Find missing local mapped comments]
	RemoteMissing[Check remote mapped statuses]
	Version{Cached API-v4 capability; version fallback}
	Old[DELETE api v1 statuses id]
	New[DELETE api v1 statuses id delete_media=1]
	Retry{Legacy error 400 405 422 or delete_media message?}
	RetryOld[Retry DELETE without delete_media]
	Tombstone[Write tombstone or queue descendants recheck]
	State[Update cursors pending stats last_deletion_run UTC]

	EntryDelete --> EntryPending --> Start
	LocalDelete --> Source
	Source -- local --> Immediate --> Start
	Source -- remote --> Ignore --> State
	Start --> Enabled
	Enabled -- no --> State
	Enabled -- yes --> Pending
	Pending -- no and not forced --> State
	Pending --> UtcCooldown --> Due
	Due -- no --> State
	Due -- yes --> Lock
	Lock -- yes --> Entries --> Version
	Lock -- yes --> Comments --> Version
	Lock -- yes --> RemoteMissing --> Tombstone
	Version -- unsupported --> Old
	Version -- supported --> New
	Version -- unknown --> New
	New --> Retry
	Retry -- yes --> RetryOld
	Retry -- no --> Tombstone
	Old --> Tombstone
	RetryOld --> Tombstone
	Tombstone --> State
```

For an exported `source=local` comment, `plugin_mastodon_on_comment_deleted()` creates the `local_deleted_pending_remote_delete` tombstone in the same hook transaction that marks deletion work pending. It deliberately preserves the mapping so deletion sync still knows which owned Mastodon reply to delete. Content sync may run first, but both the tombstone and the import-boundary fallback prevent a stale context response from recreating the FlatPress comment.

For Mastodon before 4.4.0, the status delete endpoint exists, but the optional `delete_media` parameter is not documented. The plugin therefore omits it when the cached version is known to be older and retries without it for unknown-version legacy failures.

A locally deleted mapped entry remains absent during intervening content syncs. P9 continues
to delete its remote status, removing both entry mappings only after success or an already
missing status response. Failed remote deletion retains the mapping and pending work for retry.
With deletion sync disabled, content import still refuses to restore that missing entry; P9
keeps its mapping and sends no DELETE. The start-date gate, locks and request budgets remain in force; fixed entry deadlines and retry barriers govern the timing below.

### Fixed entry timing and retry precedence

The entry-delete hook records its first per-entry deadline once: marking plus 300 seconds.
The defensive entry-import boundary also records a first observation when a delete hook was
bypassed. P1/P2 content completion preserves these deadlines instead of postponing them.
`plugin_mastodon_scheduled_job()` prioritizes due entry work subject to enabled
deletion sync and retry backoff. Each P9 DELETE rechecks that particular entry deadline even
for a forced run. Future entry shards and descendant rechecks stay deferred.

Successful removal clears mapping and deadline together. Failed deletion retains ownership
and records retry backoff separately, honoring a later server reset. Restoration cancels the
old decision. A sync-start exclusion removes the queue marker without a remote delete.

## P10 — Dirty tracking and remote-write guard

```mermaid
stateDiagram-v2
	[*] --> LocalManualSave
	LocalManualSave --> DirtyEntry: mapped local entry changed
	LocalManualSave --> DirtyComment: eligible comment with export grant
	LocalManualDelete --> DeletionsPending: mapped entry/comment deleted

	[*] --> PluginOwnedImport
	PluginOwnedImport --> Clean: remote-write guard active
	Clean --> [*]

	DirtyEntry --> LocalToRemoteSync
	DirtyComment --> LocalToRemoteSync
	DeletionsPending --> DeletionSync
```

A remote import writes FlatPress files too. The remote-write guard prevents those plugin-owned writes from being treated as local user edits that would immediately export back to Mastodon.

## P11/P12 — OAuth, capability setup and admin diagnostics

```mermaid
sequenceDiagram
	participant Admin
	participant Plugin
	participant Mastodon
	participant State

	Admin->>Plugin: register new app, authorize and verify
	Plugin->>Mastodon: GET /.well-known/oauth-authorization-server
	Mastodon-->>Plugin: scopes_supported or 404
	Plugin->>Mastodon: POST /api/v1/apps
	Plugin->>Admin: authorization URL
	Admin->>Plugin: authorization code
	Plugin->>Mastodon: POST /oauth/token
	Plugin->>Mastodon: GET /api/v1/accounts/verify_credentials
	Plugin->>Mastodon: GET /api/v2/instance
	Plugin->>State: store compact instance info and status
	Plugin->>Admin: diagnostics rows and manual results
```

Admin diagnostics should remain cheap enough for normal admin page loads while still showing enough information to diagnose missing credentials, stale state, companion plugin availability and last sync/deletion results.

### Dedicated maintenance UI

Comment-shard diagnostics and repair are reachable from a separate admin action/template instead of being embedded directly in the main configuration form. This keeps the everyday plugin page readable while preserving the same repair primitives for the CLI and admin UI.

| Surface              | Purpose                                               | Mutates state             |
| -------------------- | ----------------------------------------------------- | ------------------------- |
| Main admin page      | Configuration, authorization, manual sync and status. | Yes                       |
| Maintenance page     | Comment-shard diagnostics and repair result display.  | Diagnose: no; repair: yes |
| CLI maintenance tool | Scriptable diagnostics and repair for administrators. | Diagnose: no; repair: yes |

## P13 — Compact Mastodon profile widget

```mermaid
flowchart TD
	Sync[plugin_mastodon_run_sync]
	Verify[verify_credentials response]
	Account[Public account fields display_name acct url avatar_static avatar_description]
	CacheDir[fp-content/plugin_mastodon/profile/]
	ProfileJson[profile.json without tokens or secrets]
	Avatar[local avatar image]
	Widget[plugin_mastodon_widget]
	Complete{complete local cache?}
	Render[subject Mastodon plus avatar name and handle]
	Hide[return no widget]

	Sync --> Verify
	Verify --> Account
	Account --> CacheDir
	CacheDir --> ProfileJson
	CacheDir --> Avatar
	Widget --> ProfileJson
	Widget --> Avatar
	Widget --> Complete
	Complete -- yes --> Render
	Complete -- no --> Hide
```

The widget callback never calls the Mastodon API and never downloads a remote avatar. Profile cache refresh is triggered at the start of scheduled/manual `plugin_mastodon_run_sync()` runs through account verification code that already talks to Mastodon, then the public cache stores only display name, account handle, profile URL, avatar metadata and alt-text data. This keeps normal CMS response time independent from the Mastodon instance and still refreshes the profile in pure export mode.

## P14 — Frontend comment author-link rendering

Imported Mastodon replies are stored as ordinary FlatPress comments. The author name and author URL are stored separately: the name comes from the Mastodon account display data, while the URL remains the profile URL from `account.url`. The Leggero comment template therefore treats the URL as a normal comment author URL and delegates the external/internal decision to `modifier.is_external_url.php`.

```mermaid
flowchart TD
	Comment["FlatPress comment author URL"]
	Empty{"URL present?"}
	Relative{"Relative URL or configured blog-base match?"}
	Plain["Render plain author name"]
	Internal["Render author link without target"]
	External["Render author link with target=&quot;_blank&quot;"]
	Rel["rel=&quot;nofollow noopener noreferrer&quot;"]

	Comment --> Empty
	Empty -- no --> Plain
	Empty -- yes --> Relative
	Relative -- yes --> Internal
	Relative -- no --> External
	External --> Rel
```

Imported status source footer links are separate from comment author links: `plugin_mastodon_imported_status_footer_bbcode()` uses Mastodon `Status.url`, appends the single-toot source link to the FlatPress entry as BBCode and relies on the FlatPress BBCode URL renderer for `target="_blank"` plus `rel="nofollow noopener noreferrer"`.

The process intentionally limits new-tab behavior to absolute URLs outside the configured FlatPress blog base. Internal absolute links such as `https://blog.example/flatpress/entry...`, root-relative links and plain relative links keep the browser in the current tab. External Mastodon profile URLs receive `target="_blank"` and `rel="nofollow noopener noreferrer"`.

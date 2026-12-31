# 02 — State Model

## Files and responsibilities

| File                                                            | Responsibility                                                                        | Read by                                            | Written by                                    |
| --------------------------------------------------------------- | ------------------------------------------------------------------------------------- | -------------------------------------------------- | --------------------------------------------- |
| `fp-content/plugin_mastodon/state.json`                         | Compact main synchronization index, global cursors, reverse maps and queues.          | Sync, deletion sync, admin diagnostics.            | `plugin_mastodon_state_write()` / repair.     |
| `fp-content/plugin_mastodon/state-comments/YY/MM/entry*.json`   | Per-entry comment mapping shards for high-volume comment metadata.                    | StateStore helpers, sync and deletion paths.       | Shard write helpers via temp file + rename.   |
| `fp-content/plugin_mastodon/state.json.migration-backup-*.json` | Timestamped safety copy of a legacy inline-comment state before split migration.      | Manual recovery and diagnostics.                   | Legacy migration before any shard rewrite.    |
| `fp-content/plugin_mastodon/scheduler-state.json`               | Compact request-time status summary.                                                  | `plugin_mastodon_maybe_sync()`, admin diagnostics. | state writes and scheduler helpers.           |
| `fp-content/plugin_mastodon/sync.lock`                          | Non-blocking file lock preventing concurrent content/deletion runs.                   | content and deletion orchestrators.                | Opened/locked by run functions.               |
| `fp-content/plugin_mastodon/state-write.lock`                   | Short lock serializing multi-file state mutations outside and inside sync runs.       | state read/write and repair helpers.               | `plugin_mastodon_state_write_lock_acquire()`. |
| `fp-plugins/mastodon/mastodon-state-cli.php`                    | CLI diagnostics (legacy reads may migrate state) or explicit shard repair.            | CLI operators on development/hosting shells.       | Invokes diagnostic or repair helpers only.    |
| `fp-content/plugin_mastodon/sync.guard.json`                    | File-backed cooldown guard; APCu uses the same key suffix through FlatPress wrappers. | scheduled content/deletion paths.                  | `plugin_mastodon_sync_guard_mark()`.          |
| `fp-content/plugin_mastodon/rate-limit-windows.json`            | Persistent cross-run upload/delete/status-page budgets.                               | rate-limit guard.                                  | rate-limit guard.                             |
| `fp-content/plugin_mastodon/sync.log`                           | Append-only operational log with bounded rotation.                                    | administrators and tests.                          | `plugin_mastodon_log()`.                      |
| `fp-content/plugin_mastodon/profile/profile.json`               | Regenerable public account/avatar cache, separate from authoritative mappings.        | Head/widget cache readers.                         | Authenticated sync/account refresh.           |
| `fp-content/plugin_mastodon/profile/avatar.*`                   | Locally served, validated avatar referenced by the public profile cache.              | Widget rendering.                                  | Profile refresh.                              |

## Public profile cache lifecycle

`profile/profile.json` stores `version`, `account_id`, `display_name`, `acct`,
`username`, `profile_url`, `avatar_file`, `avatar_source_url`, `avatar_mime_type`,
`avatar_bytes`, `avatar_description` and `fetched_at`. These public fields and
the local avatar are regenerable cache artifacts. They are not synchronization
mappings and contain no access token, client secret or authorization header.

`plugin_mastodon_run_sync()` refreshes them through authenticated account work,
including scheduled, manual and one-way/export-only runs. Cache refresh failure
does not by itself decide the content-sync result. Rendering reads only a
complete local cache and otherwise hides the widget; it makes no HTTP request.
See [P13](01-Process-Map.md#p13--compact-mastodon-profile-widget) for rendering
and CSS, and [API field sources](04-API-Compatibility.md#profile-widget-account-cache).

## Split comment-shard model

`state.json` remains the main authoritative index, but high-volume comment mappings are now
stored in per-entry shard files under `state-comments/YY/MM/entryYYMMDD-HHMMSS.json`.

The main file keeps `entries`, `entries_remote`, `comments_remote`, dirty queues, notification and rotation cursors,
tombstones, pending rechecks, counters and `comment_shards` metadata. The inline `comments`
array in new `state.json` writes is intentionally empty. `plugin_mastodon_state_read()`
reconstructs the runtime state from the main file and referenced shards so existing call
sites continue to receive the familiar `$state['comments']` array.

Legacy monolithic states remain readable. When `plugin_mastodon_state_read()` sees a legacy
state with inline comments, it creates a timestamped `state.json.migration-backup-*.json`,
streams the top-level `comments` object into per-entry shards and rewrites a compact main state
without inline comment mappings.

The split is local to FlatPress storage. It does not change Mastodon API payloads or the
semantics of entry/comment mappings.

`plugin_mastodon_state_read(array(...))` can now load only the comment shards required for a
known working set. Partial states carry internal loaded-shard markers so
`plugin_mastodon_state_write()` can update the loaded shards without deleting untouched shards.
This is used by dirty-entry/comment hooks and by content-sync paths that process a bounded set
of local or imported entry threads. Deletion synchronization reads the main index without all comment
shards, then traverses entry/comment cursors and loads the required shards on demand
after acquiring the deletion lock; the scheduler fast path still uses `scheduler-state.json`
and does not load comment shards.

A short-lived `state-write.lock` serializes every main-state and shard mutation,
including dirty hooks outside the long sync lock. Partial writes preserve
unloaded shards.

### Shard loading policy

| Path                      | Comment-shard loading policy                                                                                |
| ------------------------- | ----------------------------------------------------------------------------------------------------------- |
| Frontend due check        | No comment shards; uses `scheduler-state.json`.                                                             |
| Scheduled content sync    | Initially loads active-window/dirty shards plus pending-recheck parent shards when comment sync is enabled. |
| Dirty entry/comment hooks | Loads only the affected parent-entry shard.                                                                 |
| Full local-to-remote sync | Iterates entries and loads each processed entry shard on demand.                                            |
| Deletion sync             | Iterates comment shards by cursor and avoids loading all shards up front.                                   |
| Full state diagnostics    | May still request a full state when explicitly needed by admin tooling.                                     |

## Legacy migration safety

The streaming legacy migration is intentionally narrow. It only handles the known Mastodon plugin state shape: a top-level JSON object with a high-volume top-level `comments` object. It does not attempt to be a general JSON parser for arbitrary files.

Migration is fail-closed: if the migration backup, a shard write or the compact main-state write fails, the read path falls back to the legacy state instead of claiming success. Re-running the migration is safe because a later flush for the same entry merges already-written shard comments with the current legacy batch before replacing the shard.

Very large states are inspected before ordinary `json_decode()`. The streaming
path backs up the legacy state and extracts top-level comments into shards.
Non-contiguous comment batches for one entry are merged with its existing shard
before replacement, preventing overwrite loss.

## UTC timestamp policy

Scheduler and deletion due checks parse technical datetimes as UTC and write
new timestamps with `gmdate()`. FlatPress `locale.timeoffset` applies only to
admin-local display and FlatPress-local date keys.

## `state.json` fields

| Field                           | Type                                         | Meaning                                                                                                                                          | Usually written by                                                                                                           | Usually read by                                                                                                           |
| ------------------------------- | -------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| version                         | integer                                      | State schema version, currently 5.                                                                                                               | default_state; normalization on read.                                                                                        | state read/write, migrations, diagnostics.                                                                                |
| last_run                        | UTC datetime string                          | Last completed content sync timestamp.                                                                                                           | run_sync via `gmdate()`.                                                                                                     | scheduler-state summary and UTC due check.                                                                                |
| last_deletion_run               | UTC datetime string                          | Last completed deletion sync timestamp.                                                                                                          | run_deletion_sync via `gmdate()`.                                                                                            | scheduler-state summary and admin display.                                                                                |
| deletions_pending               | 0/1                                          | Whether follow-up deletion sync work exists.                                                                                                     | delete hooks, state_set_deletions_pending.                                                                                   | maybe_sync, run_deletion_sync.                                                                                            |
| deletions_pending_scope         | full / comment_rechecks                      | Limits what deletion work is currently needed.                                                                                                   | state_set_deletions_pending.                                                                                                 | deletion sync candidate selection.                                                                                        |
| deletions_not_before            | UTC datetime string                          | Earliest follow-up deletion run time.                                                                                                            | state_set_deletions_pending.                                                                                                 | UTC deletion_sync_due cooldown.                                                                                           |
| deletion_retry_not_before       | UTC datetime string                          | Retry lower bound retained independently of entry deadlines.                                                                                     | deletion failure handling                                                                                                    | scheduler and deletion sync                                                                                               |
| local_entry_deletions           | map entryId -> UTC deadline                  | First local deletion marking plus 300 seconds, preserved through content runs.                                                                   | local delete hook/import guard                                                                                               | deletion sync and compact scheduler derivation                                                                            |
| last_error                      | string                                       | Last operational error or rate-limit reason.                                                                                                     | sync and deletion paths.                                                                                                     | admin diagnostics, scheduler summary.                                                                                     |
| last_remote_status_id           | string                                       | Last examined status in the successful batch.                                                                                                    | remote-to-local sync.                                                                                                        | next remote import min_id.                                                                                    |
| last_remote_notification_id     | string                                       | Newest processed mention notification hint.                                                                                                      | notification hint pass.                                                                                                      | next notifications min_id.                                                                                        |
| entries                         | map localEntryId -> meta                     | Local FlatPress entry mapped to a Mastodon status.                                                                                               | local export, remote import.                                                                                                 | updates, media reuse, deletions; one-way unlink/re-export.                                                                |
| entries_remote                  | map remoteStatusId -> localEntryId           | Reverse lookup preventing duplicate imported entries.                                                                                            | state_set_entry_mapping.                                                                                                     | remote import, context import.                                                                                            |
| comments                        | map entryId:commentId -> meta                | Local FlatPress comment mapped to a Mastodon reply.                                                                                              | comment export/import.                                                                                                       | reply export, deletion sync; one-way unlink/re-export.                                                                    |
| comments_remote                 | map remoteStatusId -> {entry_id, comment_id} | Authoritative one-to-one owner index for imported/exported replies.                                                                              | state_set_comment_mapping.                                                                                                   | targeted shard lookup, context import, duplicate/conflict prevention.                                                     |
| comment_shards                  | object                                       | Shard schema/version, storage mode, count and per-entry metadata; inline comments are empty on disk after migration.                             | shard write/migration/repair helpers                                                                                         | partial reads, cursor traversal, diagnostics                                                                              |
| dirty_entries                   | map localEntryId -> metadata                 | Local entries that need export/update.                                                                                                           | entry saved hook, admin/manual paths, one-way remote-missing repair.                                                         | local-to-remote sync.                                                                                                     |
| dirty_comments                  | map commentKey -> metadata                   | Local comments queued for export/update.                                                                                                         | comment saved hook incl. fresh comments, one-way remote-missing repair.                                                      | comment export and pending resolution; cleared when `disable_comment_reply_sync` is on.                                   |
| comment_reply_optins            | map commentKey -> metadata                   | Visitor approval or authenticated-author grant for Mastodon/Fediverse reply export, optionally carrying a CommentCenter `pending_file` basename. | `{comment_mastodon}` opt-in handling, logged-in comment save hook, CommentCenter pending hook and credential-deferred saves. | Local export guard; pending marker finalized on approval and removed after export, deletion, rejection or orphan pruning. |
| comment_tombstones              | map remoteStatusId -> metadata               | Remote replies intentionally not to be re-imported.                                                                                              | deletion sync, local deletion protection, imported-reply local delete.                                                       | remote reply import.                                                                                                      |
| pending_comment_remote_rechecks | map scope -> metadata                        | Remote reply descendants to revisit later.                                                                                                       | context import, deletion sync.                                                                                               | follow-up deletion/comment reconciliation.                                                                                |
| old_thread_context_cursor       | string                                       | Cursor for rotating known old thread context checks.                                                                                             | remote context collection.                                                                                                   | old_thread_reply_check and context limit.                                                                                 |
| deletion_cursor_entries         | string                                       | Cursor for large entry deletion sweeps.                                                                                                          | run_deletion_sync.                                                                                                           | next deletion pass.                                                                                                       |
| deletion_cursor_comments        | string                                       | Cursor for large comment deletion sweeps.                                                                                                        | run_deletion_sync.                                                                                                           | next deletion pass.                                                                                                       |
| content_stats                   | object                                       | Counters for the last content sync.                                                                                                              | run_sync.                                                                                                                    | admin diagnostics.                                                                                                        |
| deletion_stats                  | object                                       | Counters for the last deletion sync.                                                                                                             | run_deletion_sync.                                                                                                           | admin diagnostics.                                                                                                        |

CommentCenter moderation stores pending visitor comments outside the normal FlatPress comment directory. When a moderated visitor has set the Mastodon checkbox, the `commentcenter_comment_logged` hook stores the `comment_reply_optins` grant plus only the portable pending-file basename. No FlatPress comment file rewrite is needed. Later approval reuses the grant, clears `pending_file` and queues `dirty_comments`; intentional rejection emits `commentcenter_comment_discarded` and removes the grant.

## Important nested metadata

### Entry metadata in `entries`

A mapped entry typically carries:

| Key                                                        | Meaning                                                                                                                          |
| ---------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- |
| `remote_id`                                                | Mastodon status ID for the local entry.                                                                                          |
| `hash`                                                     | Content hash used to skip unchanged local entries.                                                                               |
| `import_fingerprint`                                       | SHA-1 of the imported JSON status; together with the unchanged local `hash`, skips repeated downloads. Not a security guarantee. |
| `local_date_key` / `remote_date_key` / `remote_updated_at` | Used for sync window decisions.                                                                                                  |
| `remote_media`                                             | Stored remote media descriptors for the effective Mastodon media selection, used for reuse and cleanup decisions.                |
| `media_attachment_signature`                               | Signature of the selected local status media files/paths/types, not every media tag found in the FlatPress entry.                |
| `media_description_signature`                              | Signature of descriptions/alt text for the selected status media set.                                                            |
| `source` (`local` or `remote`)                             | Indicates whether a local entry originated from Mastodon.                                                                        |

The media signatures are computed after `plugin_mastodon_select_status_media_items()` has reduced the collected media to one Mastodon-compatible family. For example, if an entry contains images, audio, and video, only the selected image set contributes to the stored media signatures and remote media descriptors. The raw FlatPress content hash still includes the content itself, so ignored media changes can still make the entry dirty, but they do not force an invalid mixed-media Mastodon status.

The entry hash covers the complete stored content, including `[more]` and the body after it. The marker changes only the exported body, not state schema, dirty detection, tag extraction or selected-media signatures.

### Comment metadata in `comments`

A mapped comment typically carries:

| Key                            | Meaning                                                                                             |
| ------------------------------ | --------------------------------------------------------------------------------------------------- |
| `remote_id`                    | Mastodon reply status ID.                                                                           |
| `hash`                         | Export hash used to skip unchanged comments.                                                        |
| `parent_comment_id`            | Local parent comment ID for nested replies.                                                         |
| `in_reply_to_remote_id`        | Remote status ID that the reply must target.                                                        |
| `source` (`local` or `remote`) | Indicates whether a local comment originated from Mastodon.                                         |
| `optin_comment_to_reply`       | Preserves that an exported local visitor comment had explicit Mastodon/Fediverse approval.          |
| `optin_comment_to_reply_at`    | Stores the approval timestamp copied from `comment_reply_optins` when the reply mapping is created. |

When reattaching a reply to the entry, the plugin removes local parent
references, including legacy aliases such as `parent_id`. It clears
`parent_comment_id` and sets `in_reply_to_remote_id` to the Mastodon status ID
of the entry. It preserves `source`, `remote_id` and the reverse mapping in
`comments_remote`.

The `source=local` flag records where a comment originated. It does not prove
that the author was signed in. An unmapped guest comment requires the visitor's
consent for export. Approval in CommentCenter leaves the original author intact.

### Comment-to-reply export grants (Comment-to-reply opt-in markers)

`comment_reply_optins` is intentionally kept in the main state instead of rewriting FlatPress comment files or creating one file per comment. It is needed for public visitor approvals; authenticated FlatPress/admin comments are recognized from the stored comment payload. The marker is small, uses the same `entryId:commentId` key as comment mappings and can contain `entry_id`, `comment_id`, `granted_at`, `source` and an optional `pending_file` basename. Ordinary grants do not trigger filesystem checks. Only pending-file grants are checked by the bounded orphan pruner. If the visitor does not tick the checkbox, no error is shown: the comment remains local and the later local-to-remote export guard skips it.

When a moderated comment is approved, `plugin_mastodon_state_finalize_comment_reply_optin()` clears `pending_file` while keeping the export grant. When a marked comment is successfully exported, `plugin_mastodon_state_set_comment_mapping()` copies the approval metadata into the durable comment mapping and the temporary marker is removed. Deleting a final comment or rejecting a pending CommentCenter record removes the marker. `plugin_mastodon_state_prune_orphaned_pending_comment_reply_optins()` provides a fallback for externally removed pending files and preserves the grant whenever the final FlatPress comment already exists.

The opt-in checkbox remains checked when another validator redisplays the submitted form.
Approval finalizes a pending grant; rejection or a later bounded sync prune removes orphaned pending grants.
This lifecycle applies with or without CommentCenter; the frontend bridge and
moderation events are illustrated in [the opt-in flow](06-Process-Flow.md#10b-visitor-opt-in-for-flatpress-comment-to-mastodon-reply-export).

### Tombstones and rechecks

Context refreshes must preserve existing `source=local` comment ownership when a locally exported FlatPress comment is seen again in Mastodon context; otherwise a later local deletion could be misclassified as an imported remote reply ignore instead of a remote deletion candidate.

| State area                                             | Purpose                                                                                                                                                                      |
| ------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `comment_tombstones`                                   | Prevents a locally deleted remote/imported reply from being imported again from a later context response, even if that remote reply was edited after the FlatPress deletion. |
| `pending_comment_remote_rechecks`                      | Keeps a small queue for remote descendants whose parent or deletion state could not be resolved yet.                                                                         |
| `deletion_cursor_entries` / `deletion_cursor_comments` | Allows large sites to spread deletion work over multiple runs.                                                                                                               |

### Locally deleted mapped replies

When a FlatPress admin deletes a comment whose mapping has `source=remote`, the deletion is treated as a local ignore decision. `plugin_mastodon_on_comment_deleted()` sets a `comment_tombstone`, removes the `comments_remote` reverse mapping and clears pending rechecks without marking the remote status for deletion. A later content sync that sees the same Mastodon status through `/api/v1/statuses/:id/context` must skip it before comparing hashes or writing a new FlatPress comment.

When the deleted comment has `source=local`, the same hook immediately creates `local_deleted_pending_remote_delete`, clears pending descendant rechecks and marks full deletion work pending. It intentionally preserves both the forward comment mapping and `comments_remote` owner entry so the later deletion run can delete the FlatPress-owned Mastodon reply. This immediate tombstone is the primary invariant and does not depend on whether the old entry's comment shard belongs to the next partial content-sync workset.

`plugin_mastodon_import_remote_comment()` independently enforces the invariant at the remote-import boundary. If a remote ID still resolves through `comments_remote` to a missing `source=local` file, the helper loads only that referenced entry shard, creates the same tombstone and refuses the import. This is a compatibility and repair path for legacy states, manual file deletion or an earlier hook failure; it is not a reason to load every comment shard.

Deletion sync also handles legacy or already-pending states where the local file is gone but the `source=remote` mapping still exists. If the parent entry still exists, the plugin writes the same tombstone reason (`local_deleted_imported_remote_ignored`) and removes the mapping without an outbound status `DELETE`; if the parent entry itself was removed because its remote status disappeared, the existing mirrored-content cleanup path may still remove the related remote-mirrored child mappings as part of the remote deletion workflow.

### Locally deleted mapped entries

A retained `entries_remote` reference to a missing local entry is a deletion decision,
not permission to restore that entry from Mastodon. `plugin_mastodon_import_remote_entry()`
checks local existence before content/media conversion and hash comparison and returns false
without changing either mapping, its source or its hash. This covers entries originally
exported from FlatPress and entries imported from the configured Mastodon account. It does
not adopt the different external-reply comment ignore policy.

The delete hook still marks deletion work pending. A successful content run schedules its later deletion follow-up only when deletion synchronization is enabled and advances the remote status cursor even when a mapped missing
entry is skipped. A manual file removal is protected without requiring a prior hook or flag.
If deletion sync is disabled, the missing entry stays absent and its mapping stays available
for a later enabled deletion run. Entry ownership still uses the existing mappings; the
optional deadline fields below extend version 5 without requiring a version migration.

After a successful remote DELETE (or an already missing remote status response), deletion sync
removes the forward and reverse entry mappings. A failed DELETE keeps both mappings and
pending work, so an edited status replay cannot recreate the entry before the retry.

### Fixed local-entry deletion deadlines

The version-5 state gains optional additive fields; legacy files remain readable:

| Field                             | Storage                       | Contract                                                                                                                                  |
| --------------------------------- | ----------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| `local_entry_deletions`           | Main state                    | Entry ID to fixed UTC deadline: first marking plus 300 seconds. Repeated marking does not change it.                                      |
| `local_entry_deletion_not_before` | Compact scheduler             | Earliest queue deadline; no mapping/shard load in the fresh scheduler fast path.                                                          |
| `deletion_retry_not_before`       | Main state and scheduler      | Retry lower bound independent of original entry deadlines; content and new delete hooks retain it.                                        |
| `deletions_not_before`            | Existing main/scheduler field | General follow-up time. Content completion uses a fixed entry deadline when available, otherwise its existing completion-plus-300 policy. |

Each entry retains its own deadline. The deletion loop skips future entries, their comment
shards and descendant rechecks. Success or an already missing status removes mapping and
deadline; restoration via entry-save or reconciliation cancels the marker. Normalization drops
invalid dates and orphaned queue keys. Sync-start exclusions discard markers without deleting
the excluded mappings.

The entry-delete hook performs no network I/O. A defensive import observation records the first
deadline for a missing mapped entry when the hook was bypassed. Missing legacy mappings with no
recorded marking keep their existing sweep behavior until such an observation; historical
deletion times are not invented. Comment-only tombstone/ignore policies remain separate.

A successful content run retains original deadlines. Its state write merges missing-entry
markers committed after its initial read under the existing state-write lock, preserving
earlier deadlines and retry barriers. Ordinary successful deletion writes can still remove
completed markers. This handles an interleaved delete hook without overwriting its decision.

Failures preserve mappings and deadlines and set a separate retry barrier: at least the existing
300-second retry delay, extended for a later observed Mastodon reset. Manual and automatic calls
respect it. Success clears completed retry state, keeps future entry work pending and uses full
scope while entry work remains. Disabling deletion sync clears ordinary pending flags but
retains deadlines/retry state; re-enabling can schedule a due queue before another content run.

Due fixed-entry work precedes the daily content job. When none is due, normal content/general
deletion selection remains. Locks, per-run budgets, cross-run deletion windows and cooldown
guards still apply.

## State invariants

1. `entries` and `entries_remote` must remain consistent in both directions.
2. `comments` and `comments_remote` must remain consistent in both directions.
3. One remote reply ID may be owned by exactly one local comment key; conflicting mappings are rejected instead of overwriting `comments_remote`.
4. A legitimate remap of the same local comment to another remote ID must remove the previous reverse-index entry.
5. A missing exported `source=local` comment must have `local_deleted_pending_remote_delete` before any remote reply import can write a replacement.
6. `comment_shards.entries`, shard files and `comments_remote` must be repairable from shard files.
7. A dirty marker should be removed only after the corresponding remote create/update is known to be successful or intentionally skipped.
8. Plugin-owned remote imports must not set dirty markers; the remote-write guard protects this.
9. Tombstones must be consulted before importing remote replies from a context response.
10. Large `state.json` files must not be loaded during the ordinary fast scheduler path when `scheduler-state.json` is fresh.
11. Every state write should refresh the compact scheduler state so admin and frontend checks remain cheap.
12. `state.json` writes use compact JSON without `JSON_PRETTY_PRINT`; old pretty-printed files remain readable because both forms are ordinary JSON.
13. A missing mapped entry must not be restored by remote import; retain its mapping unchanged until deletion reconciliation succeeds.

## Compact scheduler fields

`scheduler-state.json` is derived from the main state, not an independent
mapping store. It carries `version`, `last_run`, `last_deletion_run`,
`deletions_pending`, `deletions_pending_scope`, `deletions_not_before`,
`deletion_retry_not_before`, `local_entry_deletion_not_before`, `last_error`,
`content_stats`, `deletion_stats`, `source_state_signature` and `updated_at`.
The signature detects a stale summary; the earliest entry deadline is a scalar,
so an ordinary fresh due check needs no full mapping or shard load.

## Full-state write format

`state.json` is intentionally written as compact JSON. This keeps the authoritative mapping state human-inspectable enough for diagnostics while avoiding the whitespace overhead of pretty-printed JSON on large installations. The read path still accepts legacy pretty-printed files without migration, and `scheduler-state.json` remains the small request-time summary that protects normal frontend requests from loading the full mapping state.

## Content and deletion counters

`content_stats` contains:

- `imported_entries`
- `updated_entries`
- `exported_entries`
- `updated_remote_entries`
- `imported_comments`
- `updated_local_comments`
- `exported_comments`
- `updated_remote_comments`

`deletion_stats` contains:

- `deleted_local_entries`
- `deleted_local_comments`
- `deleted_remote_entries`
- `deleted_remote_comments`

Counters describe the last run; they are diagnostics, not authoritative mappings.

## Mapping ownership lifecycle

```mermaid
flowchart TD
	LocalCreate[Local entry/comment saved]
	Dirty[dirty_entries or dirty_comments]
	Export[Local to remote export]
	Map[entries/comments plus reverse maps]
	LocalDelete[Local mapped object deleted]
	ImportedRemoteDelete{comment source remote?}
	IgnoreRemote[Ignore tombstone and remove reverse mapping]
	ProtectLocal[Pending-delete tombstone and preserve mapping]
	Pending[deletions_pending and not_before]
	DeleteSync[Deletion sync]
	Tombstone[comment_tombstones or mapping removal]
	RemoteImport[Remote reply import]
	MissingLocal{Known source=local comment file missing?}
	Defensive[Targeted shard load and pending-delete tombstone]
	Conflict{Remote ID already owned elsewhere?}
	Guard[remote-write guard]
	Clean[No dirty marker]

	LocalCreate --> Dirty --> Export --> Map
	Map --> LocalDelete --> ObjectKind{Entry or comment?}
	ObjectKind -->|entry| EntryDeadline[Queue fixed entry deadline; preserve mapping; no comment tombstone]
	EntryDeadline --> DeleteSync
	ObjectKind -->|comment| ImportedRemoteDelete
	ImportedRemoteDelete -->|yes| IgnoreRemote --> Tombstone
	ImportedRemoteDelete -->|no| ProtectLocal --> Pending --> DeleteSync --> Tombstone
	RemoteImport --> MissingLocal
	MissingLocal -->|yes| Defensive --> Tombstone
	MissingLocal -->|no| Conflict
	Conflict -->|yes reject| Tombstone
	Conflict -->|no| Guard --> Map
	Guard --> Clean
```

## State ownership rules

| State area                         | Owner                                                                                    | Do not update directly from                                                   |
| ---------------------------------- | ---------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------- |
| `dirty_entries`                    | FlatPress entry hooks and explicit admin/full sync preparation                           | Remote import helper unless the remote-write guard is intentionally bypassed. |
| `dirty_comments`                   | FlatPress comment hooks and comment export preparation                                   | Remote reply import.                                                          |
| `entries` / `entries_remote`       | Mapping helpers only                                                                     | Ad-hoc array writes in API wrappers.                                          |
| `comments` / `comments_remote`     | Mapping helpers with remote-ID conflict checks                                           | Text conversion, media helpers or direct reverse-index overwrite.             |
| `comment_tombstones`               | Deletion sync, deletion-protection helpers and imported-reply local delete               | Normal import unless explicitly preventing reimport.                          |
| `pending_comment_remote_rechecks`  | Context import and deletion sync                                                         | Pure text/media functions.                                                    |
| `content_stats` / `deletion_stats` | Orchestrators initialize/persist; import, export and deletion/recheck helpers increment. | Unrelated rendering, formatting or transport helpers.                         |

## Failure-state policy

- A transient API failure should set `last_error` and keep enough dirty/pending state for a later retry.
- A confirmed `404` or `410` for a remote status is treated as missing/deleted, not as a retryable transport failure.
- A state-write failure after successful remote work is dangerous; callers should surface the error because mappings may not reflect remote side effects.
- Budget/rate-limit blocks are intentional partial failures and should not be "fixed" by retry loops in lower-level helpers.

### State-write error marker

The state-write path now records the concrete request-local failure reason with
`plugin_mastodon_state_write_error_set()` and exposes it through
`plugin_mastodon_state_write_last_error()`. Orchestrators use
`plugin_mastodon_state_write_with_last_error()` so a failed shard write, lock
acquisition, JSON encode or compact-main-state write is copied into the runtime
`last_error` field before the caller reports failure.

## Comment-shard diagnostics and repair

`plugin_mastodon_state_diagnose_comment_shards()` is available from the admin
maintenance panel and from `fp-plugins/mastodon/mastodon-state-cli.php diagnose`.
`plugin_mastodon_state_repair_comment_shards()` is intentionally explicit and is
triggered only by the admin repair button or `mastodon-state-cli.php repair`.
Both entry points use the same diagnostics payload so web UI and CLI checks are
machine-comparable.

| Function                                          | Role                                                                 | Persistence behavior                                                                       |
| ------------------------------------------------- | -------------------------------------------------------------------- | ------------------------------------------------------------------------------------------ |
| `plugin_mastodon_state_create_migration_backup()` | Copies legacy `state.json` before split migration.                   | Fails closed: no migration when backup creation fails.                                     |
| `plugin_mastodon_state_diagnose_comment_shards()` | Scans shard files, metadata and `comments_remote`.                   | Reports errors and rebuilt maps; reading legacy state can trigger migration.               |
| `plugin_mastodon_state_repair_comment_shards()`   | Rebuilds `comment_shards.entries` and `comments_remote` from shards. | Writes the compact main state under `state-write.lock` and refreshes scheduler-state.json. |

The repair helper defaults to `$persist=false`: it returns diagnostics without
persisting the repaired index. Repair persistence requires `$persist=true` and
no diagnostic errors. Admin/CLI repair explicitly enables persistence. An implicit
state read can still trigger migration even when repair persistence is disabled.

Diagnostics with an explicit state inspect that state. Without an explicit state,
diagnostics read the main state and can trigger legacy migration: a backup and
comment shards are created and the main state is rewritten. Repair writes the
compact main state under `state-write.lock` and refreshes `scheduler-state.json`. The [maintenance process](01-Process-Map.md#p11p12--oauth-capability-setup-and-admin-diagnostics)
and [UI/CLI flows](06-Process-Flow.md#9-admin-maintenance-page-separation)
describe access, templates and results.

## Explicit one-way mode state lifecycle

`disable_remote_import` is a configuration value rather than a new state file. Its state effects are intentionally limited:

| Situation                                 | State action in one-way mode                                                                     | Reason                                                                                       |
| ----------------------------------------- | ------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------- |
| Remote account-status/content import      | Do not create or update `entries`, `entries_remote`, `comments` or `comments_remote`.            | Mastodon must not become a local-content source.                                             |
| Remote status missing for a local entry   | Remove `entries[entry_id]` and matching `entries_remote[remote_id]`, then add `dirty_entries`.   | The local entry remains authoritative and should be exported again with a new remote status. |
| Remote reply missing for a local comment  | Remove the comment mapping and matching `comments_remote[remote_id]`, then add `dirty_comments`. | The local comment remains authoritative and should be exported again as a new reply.         |
| Pending descendant recheck remote missing | Drop the stale recheck/mapping and add `dirty_comments`; do not create a tombstone.              | A tombstone would block the intended re-export of still-local content.                       |
| Admin save with hidden import UI          | Keep stored import options; save visible one-way, export and deletion options.                   | Hiding controls must not erase bidirectional preferences.                                    |

Local deletions are not changed by this option: if a mapped FlatPress entry or comment disappears locally, deletion sync may still delete the corresponding Mastodon status and remove the mapping.

The admin page does not add one-way state. It only suppresses import-only controls, notification hints, import-only companion diagnostics and local-write counters while the save path keeps the previously stored import settings intact.

## Comment/reply synchronization gate lifecycle

`disable_comment_reply_sync` is a configuration value, not a new state file. It is intentionally narrower than `disable_remote_import`: entry synchronization keeps running in the configured direction, while comment and reply synchronization is blocked at every comment/reply processing boundary.

| Situation                       | State/action when gate is enabled                                                                                        | Reason                                                                               |
| ------------------------------- | ------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------ |
| Local FlatPress comment saved   | Do not add `dirty_comments`; remove an existing dirty marker for that entry/comment.                                     | A visitor comment must not be exported later by a stale queue.                       |
| Local FlatPress comment deleted | Do not add a comment deletion tombstone or pending remote-delete work; clear matching dirty/recheck work.                | Disabling synchronization should not trigger reply deletion follow-ups.              |
| Local-to-remote sync            | Keep entry export/update active; clear `dirty_comments` and skip comment candidates.                                     | Entries must still synchronize while comments stay local.                            |
| Remote-to-local sync            | Keep top-level status import active when one-way mode is off; skip context descendants and notification replies.         | Mastodon replies must not become FlatPress comments.                                 |
| Deletion sync                   | Keep entry deletion reconciliation active; skip comment/reply mapping deletion and clear pending reply rechecks/cursors. | Existing mappings remain safe, but no comment/reply side effects run while disabled. |
| Re-enabling the option          | Existing mappings are retained and can be used again by later sync runs.                                                 | The option is reversible and does not destroy synchronization history.               |

## Import cursors

Existing cursor strings remain valid in 2.8.5. No state migration is required.
[Import pagination](04-API-Compatibility.md#import-pagination) returns each batch
oldest first. The remote pass examines filtered statuses as well as imported
ones. It commits the last status ID after the pass succeeds. A failed page,
primary media error or active rate-limit block preserves the previous status
cursor. Earlier local writes and mappings can already exist on retry.

Mention hints have a separate cursor. The first reply that still needs a context
when the shared budget is empty stops the loop. The next run resumes after
the last processed hint. A failed list request advances no hint. A transient
context failure preserves the processed prefix and fails the remote pass.
A missing context (404/410) consumes the hint. A successful lookup can also
consume a hint without a matching local thread.

The first run reads a bounded recent history. Deleted or older items already
behind a saved cursor are outside incremental recovery. An upgrade cannot
reconstruct gaps left by earlier versions.

## Media retries and instance freshness

A failed primary media download discards the temporary status directory.
Previously published media for that status remain unchanged on this download
failure. No entry is created or updated and no new mapping is written for the
failed status. The import coordinator stops before advancing
`last_remote_status_id`. Previously successful imports remain in place.
A blocked or unavailable optional video poster is omitted. A downloaded poster that fails
image validation sets `media_import_invalid_content` and aborts the import.

`entries[entryId].import_fingerprint` is the SHA-1 of the JSON status, not a
security guarantee. Together with the existing local `hash`, it prevents
unchanged successful imports from consuming the download budget again on retry.
Changed statuses or local content are checked normally. The importer publishes verified files in revision directories before saving
the entry and its mapping. It checks filenames and hashes before reusing an existing revision.
If a later publication or entry save fails, earlier references still resolve. A completed
revision can remain on disk without a corresponding entry reference.

The budget and current media error marker are request-local, not new state
files. `instance_info_fetched_at` is persisted after every successful refresh,
even when limits are unchanged. `instance_info_error_at` controls the five-minute
retry cooldown; the last known limits remain available.
See [download safety limits](04-API-Compatibility.md#import-streamed-downloads)
and [instance freshness](04-API-Compatibility.md#instance-information-and-limits).

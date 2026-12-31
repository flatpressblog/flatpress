# 05 - Regression Matrix

## Harness model

The distributed `fp-plugins/mastodon/regression-test/simulate_mastodon_plugin.ph_`
loads the real plugin from an isolated copy of the FlatPress tree. HTTP
responses, fixture content, media and selected FlatPress boundaries are
controlled by the harness. It resolves the root three directories above its
location when `defaults.php` is not beside the script. An optional root
`simulate_mastodon_plugin.php` or regression-directory executable `.php` copy
must be content-identical after CRLF/LF normalization; neither is required.
For browser use where `.ph_` files are not executed, create the root `.php`
copy temporarily and remove it afterwards.

The sandbox excludes live `fp-content/content` by default and seeds deterministic
fixtures. The harness freezes the plugin clock around date-window-sensitive fixture groups,
snapshots and restores mutable option fixtures, and mocks Mastodon HTTP unless
live authentication is explicitly requested. Output modes keep the same assertions
and always end with `Exit-code`, `[OK]`, `[FAIL]`, `[WARN]` and `[SKIP]` counters.

Recorded deterministic implementation result (not rerun by a documentation check):

```text
php fp-plugins/mastodon/regression-test/simulate_mastodon_plugin.ph_ --summary
Exit-code: 0
[OK]: 353
[FAIL]: 0
[WARN]: 0
[SKIP]: 0
```

Static `test_result()` calls found in the script: `354`.
One authentication check is optional and runs only with `--live-auth`:

```text
Configured credentials verify (read-only smoke test)
```

### Simulation parameters

| Parameter or query string                             | Environment variable                       | Description                                                                                                              |
| ----------------------------------------------------- | ------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------ |
| `--summary` or `?summary=1`                           | `SIMULATE_MASTODON_SUMMARY=1`              | Prints compact per-test details for browser/shared-hosting runs while keeping all assertions.                            |
| `--include-live-content` or `?include-live-content=1` | `SIMULATE_MASTODON_INCLUDE_LIVE_CONTENT=1` | Copies the source `fp-content/content` tree into the sandbox for explicit live-content smoke tests.                      |
| `--live-auth` or `?live-auth=1`                       | —                                          | Enables the optional read-only credential smoke test and allows the harness to contact the configured Mastodon instance. |
| —                                                     | `SIMULATE_MASTODON_DISABLE_MEMORY_RAISE=1` | Prevents CI memory-limit raising so the large-state `[SKIP]` branch can be tested deterministically.                     |

### Recommended commands

| Use case                        | Command                                                                                                                                             |
| ------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| Full local regression           | `php fp-plugins/mastodon/regression-test/simulate_mastodon_plugin.ph_`                                                                              |
| Browser/shared-hosting output   | `php fp-plugins/mastodon/regression-test/simulate_mastodon_plugin.ph_ --summary`                                                                    |
| Environment-driven summary mode | `SIMULATE_MASTODON_SUMMARY=1 php fp-plugins/mastodon/regression-test/simulate_mastodon_plugin.ph_`                                                  |
| Explicit live-content smoke run | `php fp-plugins/mastodon/regression-test/simulate_mastodon_plugin.ph_ --include-live-content --summary`                                             |
| Optional live credential smoke  | `php fp-plugins/mastodon/regression-test/simulate_mastodon_plugin.ph_ --live-auth --summary`                                                        |
| CI large-state skip branch      | `CI=1 SIMULATE_MASTODON_DISABLE_MEMORY_RAISE=1 php -d memory_limit=128M fp-plugins/mastodon/regression-test/simulate_mastodon_plugin.ph_ --summary` |


## Category summary

The catalog below is generated from all static `test_result()` calls and therefore remains the canonical line-reference list for the consistency checker.

| Category                           | Static tests |
| ---------------------------------- | ------------ |
| Regular simulation tests           | 353          |
| Optional live/auth smoke           | 1            |
| Total static `test_result()` calls | 354          |

## Comment fields and export permissions

The simulation covers six cases using local fixture files.
Each test calls `comment_parse(..., true)` to bypass the file cache. The remote
edit test also checks the raw file so that filtering on read cannot hide a
write error.

| Scenario                                 | Expected result                                                                                                                              |
| ---------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------- |
| New Mastodon reply                       | The name and body store each separator as `&#124;`. The HTTPS author link and parent reference survive. The author receives no admin marker. |
| Edited reply                             | The local ID and original timestamp stay the same. The file contains no FTP profile URL.                                                     |
| Reattached imported reply                | Only the parent reference disappears from the comment fields. The remote ID still maps to the same local reply.                              |
| Reattached legacy admin comment          | The plugin removes `parent_id` and retains the authenticated-author marker, HTTP link and previously encoded separator.                      |
| Guest without an authenticated session   | A supplied `loggedin` value cannot grant export permission.                                                                                  |
| Legacy record with duplicate name fields | The first name remains visible. The record supplies neither an author link nor an authenticated export grant.                                |

For the author and moderation tests, the simulation signs in a temporary
account in the isolated copy before producing output. It checks
`user_loggedin()` before each of the three saves and restores the previous
session after each save. The widget test also verifies that the versioned
stylesheet link carries the `RANDOM_HEX` nonce.

## Import pagination regressions

Snapshot, plugin 2.8.5, Windows and PHP 8.5.5. The 15 additional checks
run with simulated HTTP responses. The harness writes a real local entry
and reply in its isolated copy. The optional credential check remains separate.

| Scenario                                                                         | Expected result                                                                                 |
| -------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------- |
| 41 statuses, including one public entry at the oldest edge                       | Retry after page-two HTTP 503 imports the entry once. An empty follow-up succeeds.              |
| Invalid JSON, wrong top-level shape, invalid rows, repeated IDs, HTTP 503 or 429 | The remote pass fails and the status cursor stays put. The rate guard keeps its specific error. |
| 31 mentions, including a mapped reply at the oldest edge                         | A malformed second page leaves the cursor unchanged. Retry imports the reply.                   |
| Context budget exhausted or lookup unavailable                                   | Resume at the first unresolved hint before processing later hints.                              |
| 201 incremental statuses and an initial two-page history                         | Resume at the five-page boundary across different ID lengths. Initial history uses `max_id`.    |
| Filter rejected on page two                                                      | Retry the same `min_id` without `exclude_direct`.                                               |

The two-feed matrix checks the first stable release of each 4.0–4.6 line and
5.0.0 through 5.0.4. The fixtures omit `api_versions` before 4.3 and use
Mastodon API versions 2, 6, 7, 10 and 12 for the subsequent release lines.
These tests check request parameters, ordering and results against fixtures.
They do not run a Mastodon server.

## What the harness proves well

| Protected area                  | Coverage                                                                                                                                                                                                                                                                                                |
| ------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Visitor approval and moderation | Real `comment_validate` chain, direct saves with CommentCenter removed, retained checked POST state, hook priorities/signatures, rejected/orphaned grant cleanup; CommentCenter-specific cases become not applicable when disabled while direct saves remain exercised.                                 |
| Export grants                   | `{comment_mastodon}` appears only when comments may be exported; stored `LOGGEDIN` comments get authenticated grants. Visitor opt-ins persist before credentials are complete; a current admin session alone does not approve a visitor comment. Opted-in children can bypass ineligible local parents. |
| Comment/reply gate              | `disable_comment_reply_sync` blocks local comment export, remote replies, reply notifications/contexts and reply deletion follow-ups while keeping entry synchronization active.                                                                                                                        |
| One-way mode                    | Blocks remote-created local writes while retaining local exports, hidden import preferences and export helper diagnostics; missing remote mappings queue local re-export.                                                                                                                               |
| Reply deletion ownership        | Deleted imported replies remain tombstoned even after remote edits; exported local comments retain their owned remote ID for deletion.                                                                                                                                                                  |
| Source and author links         | Imported status footers render with `target="_blank"` and `rel="nofollow noopener noreferrer"`; outbound status text strips those BBCode URL attributes. Comment author targets cover external, blog-relative and root-install routes.                                                                  |
| Status length                   | URL-aware status budgeting at punctuation boundaries keeps adjacent commas and full stops outside the URL placeholder budget.                                                                                                                                                                           |
| Maintenance UI                  | Shard controls live on a dedicated maintenance template rather than the main settings page.                                                                                                                                                                                                             |
| Reply discovery                 | Notification hints precede context rotation; notification fallback payloads are ignored when a normal mention status is present.                                                                                                                                                                        |
| Instance capabilities           | Machine-readable `api_versions[mastodon]` takes precedence; nightly strings and compact `configuration.accounts` snapshots are covered. Failed instance fetches are cached per request and safe defaults remain available.                                                                              |
| Account privacy                 | `exclude_direct=true` is sent only with known support and retried without it for compatible server rejections.                                                                                                                                                                                          |
| Media                           | Long remote descriptions survive import; unattached cleanup uses its version gate. Detailed download, upload and memory checks are covered below.                                                                                                                                                       |
| Profile widget                  | Automatic/manual one-way sync refreshes cache; `plugin_mastodon_head()` loads versioned `res/mastodon.css`; rendering reads public local cache/avatar only.                                                                                                                                             |

| Area                                     | What is real                                                                                                                 | What is simulated                                                               |
| ---------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| State read/write and scheduler summaries | Plugin state logic and actual files in the sandbox.                                                                          | Test-specific content directory and fixture state.                              |
| Mastodon API behavior                    | Plugin API selection, payload building, fallback handling and response parsing.                                              | HTTP responses and remote status/media payloads.                                |
| Media handling                           | Local extraction, MIME/type decisions, media-family selection, upload planning, thumbnail payloads, reuse and cleanup logic. | Actual remote processing, CDN behavior and instance-specific media transcoding. |
| Text conversion                          | Real conversion helpers.                                                                                                     | Fixture strings and expected results.                                           |
| Deletion sync                            | Real deletion orchestration and status delete fallback.                                                                      | Remote deletion responses and missing-status scenarios.                         |
| Imported remote reply ignores            | Real tombstone checks, comment mapping cleanup and no-DELETE cleanup for `source=remote` comments.                           | External reply edits and legacy pending-deletion cleanup states.                |
| Admin assignment                         | Real admin assignment function and Smarty variable preparation.                                                              | Test harness Smarty object.                                                     |
| Entry scanner pruning                    | Real direct `YY/MM/entry*.txt` collector, scheduled-window month pruning and dirty-parent augmentation.                      | Synthetic trees with entry-like files below `comments/` plus targeted fixtures. |
| Profile widget                           | Real cache reader, widget callback, local avatar path validation and language files.                                         | Mocked `verify_credentials` account payload and avatar download.                |

The harness additionally verifies that external Mastodon profile URLs receive `target="_blank"` while relative and configured blog-base comment author URLs stay in the current tab. For FlatPress installations directly in the domain root, the same test also covers recognized PrettyURLs/PATH_INFO/GET routes, FlatPress-owned asset paths, existing static pages and unknown same-host root paths.

## Sandbox-content isolation policy

The harness no longer copies live `fp-content/content` into the simulation sandbox by default. This keeps regression runs independent of production-like blog size and avoids shared-host request timeouts before the first assertion. The sandbox still copies configuration and plugin files, creates an empty `fp-content/content` directory, and then seeds deterministic entry/comment/media fixtures.

Explicit live-content smoke coverage remains available with `--include-live-content` or `SIMULATE_MASTODON_INCLUDE_LIVE_CONTENT=1`, but it is intentionally outside the normal deterministic regression run.

## Large-state memory policy

The simulation verifies that `state.json` is written as compact JSON, then runs a small always-on scheduler-state test (`300x10`) and a heavy `3000x10` test. The heavy test is guarded before the synthetic state is built, because creating the large PHP array and full JSON string can exceed 128 MiB shared-hosting limits. Non-CI low-memory runs emit `[WARN]`; CI runs first try to raise `memory_limit` to 384M and emit `[SKIP]` if that is not possible. A skipped or warned heavy test does not make the regression run fail, but the coverage should be repeated in a better-resourced environment. The skip branch can be exercised by setting `CI=1` and `SIMULATE_MASTODON_DISABLE_MEMORY_RAISE=1` together with a low `memory_limit`.

The small `300x10` test always runs. CI detection accepts `CI`,
`GITHUB_ACTIONS`, `GITLAB_CI`, `JENKINS_URL`, `BUILDKITE`, `CIRCLECI`,
`TRAVIS`, `APPVEYOR`, `TEAMCITY_VERSION` and `TF_BUILD`.

## Scheduled-guard isolation policy

The dirty-comment scheduled-run regression clears the `content` sync guard
immediately before `plugin_mastodon_run_sync(false)`. An APCu guard can survive
sandbox directory cleanup and produce `sync_cooldown` before the dirty path is
exercised. The cooldown regression separately verifies that a marked guard is
inactive after `plugin_mastodon_sync_guard_clear()`, covering both file and
FlatPress-wrapper APCu keys.


## Date-window fixture isolation policy

Date-window-sensitive comment-export regressions use the plugin's existing `$GLOBALS['plugin_mastodon_test_now']` clock hook with a fixed UTC timestamp. The harness freezes the clock for the complete related fixture group and unsets the hook afterwards. Fixed entry/comment dates, FlatPress IDs, filenames, request payloads and diagnostics therefore remain reproducible without widening the configured synchronization window or replacing production logic with forced synchronization.

## Mutable option fixture isolation policy

The admin-assignment regression snapshots the normalized options returned by `plugin_mastodon_get_options()`, saves explicit values for `sync_scheduled_window_days`, `old_thread_reply_check` and `delete_sync_enabled`, asserts the assigned values against that local fixture, and restores the previous options afterwards. This prevents a preceding regression scenario from changing the test result while still exercising the real option persistence and admin-assignment paths.

## Locally deleted imported remote replies

When a FlatPress admin deletes a comment that originally came from a Mastodon reply (`source=remote`), the harness now treats that deletion as a local ignore decision. The comment-deleted hook must set `comment_tombstones`, remove the reverse `comments_remote` mapping and avoid queuing a Mastodon `DELETE` for a status that may belong to another account. Regression coverage verifies both the unchanged reply and the edited-remote-reply case so a later `/api/v1/statuses/:id/context` pass cannot re-create the local comment, and it preserves `source=local` ownership for already exported FlatPress comments seen again in the context response.

The deletion-sync cleanup regression also builds a legacy pending state with a missing local `source=remote` comment. It must mark the remote status as locally ignored, clear the mapping, leave `deleted_remote_comments` unchanged and record no outbound `DELETE` request.

## Locally deleted mapped entries

Eight static regression groups use the real export/delete/import/deletion functions. They
cover the exact normal manual reproduction, scheduled and full manual content runs, enabled
remote updates with comment/reply synchronization enabled, direct file removal without the hook,
matching hashes, remote-sourced entry
mappings, disabled deletion synchronization, HTTP 500 with protected replay and successful
retry, and an already missing remote status. The disabled-deletion case asserts no outbound
DELETE and retained mappings. The successful cases assert one deletion counter increment,
removed forward/reverse mappings, cleared pending work and no recreated entry.

The replay includes remote media in changed-content cases: there must be no media download,
remote write or immediate thread-context request. Skipped entries still advance the remote
status cursor. A direct import-boundary assertion requires false with unchanged state and zero
requests, including matching hashes. A version matrix covers 4.0.0, 4.3.0, 4.4.0, 4.5.0, 4.6.0 and
5.0.0-nightly.2026-10-22, asserting the exact DELETE URL. An unknown-capability fixture asserts
the legacy retry without the media parameter. Existing comment/reply, one-way, deletion cursor
and descendant reconciliation tests remain part of the full run.

## Fixed local-entry deletion deadlines

Eight additional groups test exact 299/300-second boundaries, repeated marking, independent
deadlines for two entries, repeated content scheduling, compact scheduler priority, retry
barriers and normalization of legacy/malformed/orphaned deadline fields.

A real sandbox lifecycle exercises entry-delete/save hooks, normal/full/scheduled content,
an interleaved old content write after a newer delete-hook commit, restore/re-delete,
disable/re-enable, and a sweep containing due and future entries. It asserts no early DELETE,
only the due entry deleted, retained future pending work and final cleanup. HTTP 500 followed
by content and another deletion must retain backoff. HTTP 429 with a reset 1800 seconds ahead
must block even a forced call without sending requests.

The explicit `simulate_allow_pending_deletion_sync()` helper advances general,
per-entry and retry timestamps to simulate elapsed waits without sleeping. The scheduled-window
fixture uses it before asserting propagation after the delay. Existing comment, sync-start,
one-way, cursor, media/API-version and request/delete-budget regressions remain active.

## Locally deleted exported comments and remote-ID ownership

Four focused regressions protect the exported-comment invariant without loading every shard. The normal manual partial-sync and automatic scheduled partial-sync cases place the mapped comment outside the configured content window, delete it through the FlatPress hook, and then make the old thread visible through context rotation. Both runs must already contain `local_deleted_pending_remote_delete`, import zero replacement comments, preserve the original `source=local` mapping for deletion sync and keep `comments_remote` pointed at that owner.

A bypass-hook case removes the local file directly to model legacy state, manual filesystem changes or an earlier hook failure. The remote-import boundary must load only the reverse-indexed shard, create the same tombstone and refuse the stale reply. A mapping-ownership case proves that a duplicate remote ID cannot overwrite another local comment's owner while a legitimate remap of the same local comment removes its previous reverse-index entry.

## What still needs real-world testing
- Real Mastodon instances with different configuration values, moderation modes and server-side media validation messages.
- Real audio/video/image processing latency, storage/CDN failures, thumbnail generation and server-specific MIME policies.
- Webhost-specific file locking, permissions and long request timeouts.
- OAuth app registration on instances with custom policies.
- Browser/Admin UI rendering with the actual FlatPress theme and Smarty version.
- Sidebar/widget rendering in the active theme with real narrow mobile and desktop widget columns.

## Media-family selection regression focus
The media-family policy is protected by dedicated tests. These tests call the real plugin media collector, planner and upload helper. They verify that raw FlatPress content may contain multiple media families, but the export plan only forwards a Mastodon-compatible selected set to uploads and status requests.

| Scenario                | Expected selected media                                                                             |
| ----------------------- | --------------------------------------------------------------------------------------------------- |
| Image + audio + video   | Images only, up to the instance media limit.                                                        |
| Audio + video           | Exactly one audio attachment.                                                                       |
| Video only with poster  | Exactly one video attachment; poster is a `/api/v2/media` thumbnail field, not a second `media_id`. |
| Multiple images/gallery | Images up to `configuration.statuses.max_media_attachments`.                                        |

## More tag in entry exports

The More regressions cover the first marker, case-insensitive matching, markers
at the beginning/end, unchanged exports without a marker, Unicode and escaped
text. Further assertions protect the title, entry link, tags after the marker
and unchanged input data. Long teasers with URLs and optional tags must still
fit within 80 or 500 characters. Cached instance data for Mastodon 4.0.0 through
5.0.0-nightly.2026-10-22 also exercises a URL reservation of 30 characters and
a limit of 180 without additional HTTP requests. The chronology test additionally
checks the boundary through actual export paths with mocked POST and PUT calls.

See [historical verification events](#historical-verification-events) for the
original More/PHPStan audit and [static analysis setup](README.md#static-analysis)
for current commands.

## Additional media regressions

27 new simulator groups cover byte and request budgets, failed downloads,
redirect credentials, retries, posters, video metadata, and fresh, stale or
failed instance refreshes. Another 14 real local transport checks exercise cURL
and PHP streams outside this static `test_result()` catalog.
See [media verification and evidence limitations](#media-verification-and-evidence-limitations)
for prerequisites and the limitations of simulated ffprobe metadata.

## Multipart memory preflight

Seven simulation groups cover quantity parsing, exact memory boundaries,
32/64/128 MiB configurations, unlimited and invalid limits, multipart binary
and poster contents, missing files, an actual temporary reduction of PHP's
memory limit, and combined file/poster/framing size using sparse fixtures.
See [the fallback design](04-API-Compatibility.md#export-without-curl-memory-aware-multipart-fallback).

## Historical verification events

### More implementation analysis

In the verified Windows run with PHP 8.5.5, the combined PHPStan Level 5 analysis
of the plugin and simulator exceeded the previous 3200 MB recommendation.
The limit was raised using `-d memory_limit=4800M` and `--memory-limit=4800M`
for this check; the configuration and rules were unchanged. The initial implementation check created an optional content-identical root
`simulate_mastodon_plugin.php` copy. Current README commands and the updated
checker use the distributed `.ph_` file directly, without requiring that copy. The regression test itself ran directly using the documented `.ph_`
variant.

### Documentation-checker regression coverage

The October 26, 2026 audit additionally exercised the checker in isolated copies
of the documentation and source files. It accepted the distributed harness
without a root copy and accepted an identical optional copy with CRLF line
endings. It rejected stale normal/static/category totals, an unknown helper in
the README, a missing local Markdown target, the wrong Smarty scan version, an
incorrect physical function line, an incorrect declaration count and a drifting
optional root harness. An inventory check confirmed descriptions for all 456
distinct callable names across 459 named declarations. These 12 audit cases
are separate from the 278 regular plugin simulations in that October 26 event;
the current simulation totals are listed above.

All 69 Mermaid blocks in that historical documentation set were parsed and rendered
with Mermaid 12.2.0. Rendering success checks syntax and SVG generation;
comparison with the PHP control flow remains a separate review step.

### Modularization verification

Function names and signatures are preserved. At the modularization stages,
all 476 existing named function and method declarations, including those in
`media-safety.php`, matched the original source by SHA-256. The CRLF follow-up
confirmed the same comparison after line-ending normalization. Subsequent
formatting edits are outside that historical byte-for-byte comparison.

The baseline and each of the three successive stages were checked with the full
simulator: 321 OK, 0 FAIL, 0 WARN, and 0 SKIP in every run. The names, statuses,
and order of all 321 checks match the baseline. The stages covered text/profile/
admin, infrastructure/media, and finally state/synchronization.

Local runtime checks used Windows and PHP 8.5.5. The syntax target remains PHP
7.2–8.5; templates and Smarty calls were not changed. These local checks do not
constitute a complete PHP/Smarty/web-server matrix or a live Mastodon instance
test. The complete regression and PHPStan results were obtained before the
subsequent CRLF conversion; syntax and documentation consistency were checked
again after that conversion.

These are historical implementation checks, not a fresh full runtime test of
this documentation redistribution. [Loading checks](#loading-checks-after-modularization)
are separate from the 321 simulator assertions.

## Loading checks after modularization

Plugin 2.8.5 registers 479 top-level plugin functions including the media safety helpers.
The isolated loader checks the count and the presence of the shared import paging helper.

In separate PHP processes,
`regression-test/check-module-loading.ph_` also exercises the `frontend`, `admin`,
`scoped`, `cwd`, `overrides`, and `repeat` cases. It checks callback availability,
hook priorities/argument counts, admin classes, constant overrides, absence of
output, and absence of runtime-file creation during loading. The main simulator
already copies all of `inc` into its sandbox. The `[more]` text boundary and its
existing regression coverage remain unchanged.

```text
php fp-plugins/mastodon/regression-test/check-module-loading.ph_ frontend
php fp-plugins/mastodon/regression-test/check-module-loading.ph_ admin
php fp-plugins/mastodon/regression-test/check-module-loading.ph_ scoped
php fp-plugins/mastodon/regression-test/check-module-loading.ph_ cwd
php fp-plugins/mastodon/regression-test/check-module-loading.ph_ overrides
php fp-plugins/mastodon/regression-test/check-module-loading.ph_ repeat
```

These six isolated loader cases use no instance configuration. The `.ph_`
extension keeps core/admin test stubs outside normal PHPStan symbol discovery.
See [the module loading contract](03-Function-Process-Matrix.md#entry-point-and-loading-behavior).

## Media verification and evidence limitations

The following records the media-hardening implementation evidence, not a new
application runtime test of this documentation reorganization.

The baseline run passed 294 checks. That revision of the simulator had 321 regular
checks; one additional authentication check remains explicitly optional.
27 new groups cover media limits, failure and retry paths, posters, video
metadata and instance refresh.

`regression-test/media-transport-test.py` invokes `media-transport-test.ph_` for 18 HTTP transport checks
on a local fixture server across cURL and PHP streams. They cover byte and request handling, redirects, changes
to DNS results, and denial before a second connection. Address-policy fixtures also exercise
IPv4, IPv6, ambiguous authorities and mixed DNS replies without contacting those targets.
Pass `--tls` to exercise the same transfers over HTTPS plus two certificate-name rejection
checks (20 transport checks). This option uses Python's `cryptography` package to create a
temporary CA and certificate, and requires PHP OpenSSL for the stream transport. The fixture
requires the expected HTTP Host and TLS server name. No Mastodon credentials are loaded.

```text
python fp-plugins/mastodon/regression-test/media-transport-test.py --php <php.exe> --extension-dir <php/ext>
php fp-plugins/mastodon/regression-test/simulate_mastodon_plugin.ph_ --summary
php -d memory_limit=4800M .dist/phpstan.phar analyse -c .dist/phpstan.neon.dist --memory-limit=4800M --debug --no-progress
php fp-plugins/mastodon/developer-docs/check-consistency.php
```

On an installed instance the project bootstrap loads the hidden setup permission helper
for symbol discovery. Keep the project configuration selected for the full run.
See [the installed-instance PHPStan note](README.md#phpstan-on-an-installed-instance).
The developer analysis requires the complete source tree, including setup.
The optional `.ph_` simulator must be passed explicitly as a file argument for
its own static analysis; the normal project search discovers PHP files.
Run the simulator and PHPStan sequentially: concurrent symbol discovery can
otherwise select files from a temporary simulator copy that is removed before
analysis finishes.

The historical media-hardening checks used PHP 8.5.5. Snapshot declares PHP 7.2
through 8.6 in the PHPStan configuration. Runtime coverage for this snapshot is recorded below.
Video parameters are injected deterministically in the simulator. ffprobe was
not installed on that test system: an actual codec/ffprobe run and uploads to
a production Mastodon instance are outside this evidence. No specific nightly
version is declared fully tested solely on the basis of its version name.

## Full static test catalog

| Line  | Static test name                                                                                                                                                |
| ----- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 3240  | Simulation summary mode shortens verbose JSON details                                                                                                           |
| 3252  | Simulation final summary reports exit code and status counters                                                                                                  |
| 3273  | Simulation sandbox excludes live fp-content/content by default                                                                                                  |
| 3284  | Simulation sandbox can include live fp-content/content only when explicitly requested                                                                           |
| 3308  | Entry file scanner skips comment directories while keeping real FlatPress entries                                                                               |
| 3367  | Scheduled direct YY/MM scanner keeps active-window entries and dirty-comment parents                                                                            |
| 3416  | Scheduled direct scanner honors the 7-day admin window at parse stage                                                                                           |
| 3451  | Scheduled direct scanner honors the 14-day admin window across a month boundary                                                                                 |
| 3486  | Scheduled direct scanner honors the 30-day admin window across a year boundary                                                                                  |
| 3520  | Scheduled direct scanner treats more than three dirty entries as mandatory candidates                                                                           |
| 3560  | Scheduled direct scanner treats more than three dirty-comment parents as mandatory candidates                                                                   |
| 3587  | Manual force sync keeps the direct all-YY/MM scanner repair path                                                                                                |
| 3611  | Mastodon companion-plugin detection uses FlatPress central enabled-plugin state                                                                                 |
| 3620  | Mastodon companion-plugin detection respects FlatPress plugin_exists() for missing configured plugins                                                           |
| 3633  | Mastodon admin companion-plugin diagnostics cover BBCode, PhotoSwipe, AudioVideo, Tag and Emoticons                                                             |
| 3663  | One-way companion-plugin diagnostics hide import-only helpers and describe export helpers                                                                       |
| 3682  | FlatPress locale is normalized to a Mastodon language code                                                                                                      |
| 3700  | Mastodon HTML -> FlatPress BBCode                                                                                                                               |
| 3721  | Mastodon mention noise is cleaned for FlatPress                                                                                                                 |
| 3726  | Imported Mastodon entry keeps the Mastodon status link on a new line with target blank                                                                          |
| 3733  | Imported Mastodon status footer BBCode opens the single toot in a new tab                                                                                       |
| 3739  | Imported Mastodon status footer attributes are stripped for outbound Mastodon text                                                                              |
| 3747  | Imported Mastodon status footer renders target blank HTML for the single toot                                                                                   |
| 3757  | Mastodon emojis become FlatPress emoticons                                                                                                                      |
| 3765  | FlatPress BBCode -> Mastodon text                                                                                                                               |
| 3773  | FlatPress URLs lose HTML-like attributes and omit localhost links                                                                                               |
| 3851  | Comment author target blank is limited to external URLs                                                                                                         |
| 3866  | FlatPress entry tags become a Mastodon hashtag footer                                                                                                           |
| 3891  | Mastodon tags become FlatPress tag BBCode without a visible hashtag footer                                                                                      |
| 3914  | Removing Mastodon tags removes FlatPress tag BBCode on update                                                                                                   |
| 3927  | FlatPress entry without tag BBCode has no Mastodon hashtag footer                                                                                               |
| 3940  | Mastodon head metadata uses the configured instance URL and username                                                                                            |
| 3953  | Mastodon head metadata tolerates usernames stored with a leading at-sign                                                                                        |
| 3966  | Mastodon head metadata omits profile metadata when no username is configured                                                                                    |
| 3981  | Actual FlatPress comment exports as readable Mastodon reply                                                                                                     |
| 3991  | FlatPress comment export appends the public comment link on a new line                                                                                          |
| 4002  | FlatPress entry export converts Emoticons plugin shortcodes in titles and bodies to Unicode emoji for Mastodon                                                  |
| 4021  | FlatPress comment export converts Emoticons plugin shortcodes in author lines and bodies to Unicode emoji for Mastodon                                          |
| 4039  | Long local entry export is limited even without a public permalink                                                                                              |
| 4063  | Entry More boundary handles first marker, empty teaser, Unicode and literal text                                                                                |
| 4083  | Entry More boundary preserves title, permalink, tag footer and original entry data                                                                              |
| 4112  | Entry More teaser still respects server character and URL budgets with and without tags                                                                         |
| 4122  | FlatPress single-image entry exposes one uploadable media item                                                                                                  |
| 4132  | FlatPress gallery entry exposes uploadable media items and keeps raw gallery BBCode out of Mastodon text                                                        |
| 4185  | FlatPress AudioVideo entry exposes described audio/video media items and strips raw player BBCode from Mastodon text                                            |
| 4205  | AudioVideo BBCode parser renders optional description endtags as media attributes and keeps legacy single tags working                                          |
| 4241  | Mastodon media upload sends AudioVideo files with descriptions and video thumbnail                                                                              |
| 4266  | Mastodon media planner exports only images when an entry mixes image, audio and video media                                                                     |
| 4277  | Mastodon media planner exports exactly one audio attachment when an entry mixes audio and video media                                                           |
| 4291  | Mastodon media planner exports one video and keeps its poster as an upload thumbnail only                                                                       |
| 4304  | Mastodon media planner keeps multiple images up to the Mastodon media limit                                                                                     |
| 4333  | Mastodon export uploads only the selected audio item from an audio/video FlatPress entry                                                                        |
| 4363  | Mastodon export sends a video poster as upload thumbnail instead of a second media ID                                                                           |
| 4403  | Mastodon single image imports into a FlatPress image tag and stored file                                                                                        |
| 4429  | Mastodon import preserves long remote media descriptions without corrupting FlatPress image markup                                                              |
| 4474  | Mastodon multiple images import into a FlatPress gallery with captions                                                                                          |
| 4525  | Mastodon audio and video attachments import into FlatPress AudioVideo BBCode and stored files                                                                   |
| 4565  | Mastodon audio/video import retries alternate direct media URLs when the first download candidate fails                                                         |
| 4586  | A real PNG from a single misleading suffix gets only the generated PNG name                                                                                     |
| 4600  | Text, SVG, truncated PNG and wrong-family reimports preserve the published image                                                                                |
| 4604  | A damaged existing media revision is never referenced by a new import                                                                                           |
| 4613  | GIFV and a double-suffix poster keep their verified formats, loop flag and old image reference                                                                  |
| 4616  | Invalid replacement poster aborts the whole import and preserves the previous player                                                                            |
| 4619  | A container brand without tracks or sample data is rejected                                                                                                     |
| 4627  | First sync is immediately due                                                                                                                                   |
| 4630  | Next day after 23:00 is due                                                                                                                                     |
| 4631  | Before configured time is not due                                                                                                                               |
| 4652  | Scheduled synchronization due checks use stored UTC time regardless of PHP default timezone                                                                     |
| 4674  | Pending deletion synchronization due checks use UTC cooldowns regardless of PHP default timezone                                                                |
| 4705  | Admin state timestamps are formatted with FlatPress timeoffset regardless of PHP default timezone                                                               |
| 4720  | Scheduled content synchronization uses a short file/APCu cooldown guard                                                                                         |
| 4737  | Full Mastodon state fallback is not stored in APCu                                                                                                              |
| 4765  | Central Mastodon rate-limit guard stops requests after the per-run request budget                                                                               |
| 4799  | Central Mastodon rate-limit guard stops media uploads after the per-run media budget                                                                            |
| 4823  | Central Mastodon rate-limit guard stops status deletions after the per-run delete budget                                                                        |
| 4847  | Cached Mastodon versions before 4.4 delete statuses without the delete_media query parameter                                                                    |
| 4871  | Status deletion retries without delete_media when an older Mastodon server rejects the query parameter                                                          |
| 4901  | Persistent Mastodon media-upload window budget is shared across forced runs                                                                                     |
| 4931  | Persistent media-upload window budget is written to the synchronization last error                                                                              |
| 4958  | Persistent Mastodon delete window budget is shared across forced runs                                                                                           |
| 4982  | Persistent delete window budget is written to the synchronization last error                                                                                    |
| 5009  | Persistent Mastodon account-status paging window budget is shared across forced runs                                                                            |
| 5032  | Persistent account-status paging window budget is written to the synchronization last error                                                                     |
| 5055  | Admin synchronization time converts stored UTC to FlatPress local time and back                                                                                 |
| 5078  | Admin synchronization time conversion supports fractional FlatPress offsets                                                                                     |
| 5093  | Sync start date normalization accepts valid ISO dates                                                                                                           |
| 5099  | Local and remote date helpers derive stable date keys                                                                                                           |
| 5108  | Remote-to-local update toggle normalizes safely                                                                                                                 |
| 5119  | Comment-as-entry import toggle normalizes safely                                                                                                                |
| 5141  | Comment/reply synchronization disable toggle normalizes and saves safely                                                                                        |
| 5172  | Mastodon comment opt-in is required only when local comments may be exported                                                                                    |
| 5198  | Mastodon comment opt-in markup is shown only while comment/reply sync is active                                                                                 |
| 5215  | State entry mapping created                                                                                                                                     |
| 5216  | State comment mapping created                                                                                                                                   |
| 5218  | State comment-to-reply opt-in marker created                                                                                                                    |
| 5219  | Local visitor comment without Mastodon opt-in is not eligible for Mastodon export                                                                               |
| 5270  | Mastodon runtime files in fp-content/plugin_mastodon use FlatPress FILE_PERMISSIONS                                                                             |
| 5309  | Initial local thread comment/reply sync is enabled                                                                                                              |
| 5468  | OAuth code exchange                                                                                                                                             |
| 5476  | State cache stays fresh after writing state.json                                                                                                                |
| 5497  | Pretty-printed legacy state.json remains readable after compact-state optimization                                                                              |
| 5545  | State write persists compact split state.json while preserving round-trip mappings                                                                              |
| 5609  | Split comment shards support bounded per-entry state reads                                                                                                      |
| 5633  | Partial split-state writes preserve unloaded comment shards                                                                                                     |
| 5677  | Legacy inline comment state migrates to per-entry comment shards on write                                                                                       |
| 5752  | Legacy inline migration preserves non-contiguous comments and creates a migration backup                                                                        |
| 5811  | Comment-shard diagnostics detect stale metadata and repair the reverse index from shards                                                                        |
| 5832  | CLI comment-shard diagnostics entry point returns a machine-checkable status                                                                                    |
| 5867  | Shard-write failures leave the main state unchanged and return failure                                                                                          |
| 5906  | Main-state write failures after shard writes remain repairable from shard files                                                                                 |
| 5943  | Legacy combined stats are migrated into separate content and deletion counters                                                                                  |
| 5967  | Instance configuration cache avoids repeated /api/v2/instance requests                                                                                          |
| 5994  | Nightly Mastodon versions use cached api_versions for status edit and delete capabilities                                                                       |
| 6017  | Machine-readable api_versions are preferred over complex human-readable Mastodon version strings                                                                |
| 6046  | api_versions below delete_media support suppress the delete_media query even with a nightly version string                                                      |
| 6072  | api_versions below unattached media delete support skip uploaded media cleanup DELETE requests                                                                  |
| 6095  | Cached Mastodon versions before 4.4 skip unattached media DELETE cleanup requests                                                                               |
| 6129  | Unknown unattached media delete capability stays best-effort without an instance lookup                                                                         |
| 6168  | Mastodon API version 4 deletes unattached uploaded media during cleanup                                                                                         |
| 6199  | Mastodon 4.6 configuration.accounts limits survive compact instance snapshots                                                                                   |
| 6231  | Mastodon 4.6.0-nightly account-status import sends exclude_direct for privacy                                                                                   |
| 6263  | Mastodon API version 10 account-status import sends exclude_direct even on forked version strings                                                               |
| 6299  | Account-status import retries without exclude_direct when a compatible server rejects the parameter                                                             |
| 6334  | Cached Mastodon versions before 4.6 keep account-status import compatible without exclude_direct                                                                |
| 6363  | Failed instance-information lookups are negatively cached per request and fall back to defaults                                                                 |
| 6400  | Mastodon URL budgeting respects characters_reserved_per_url when limiting plain-text exports                                                                    |
| 6419  | Mastodon URL budgeting counts trailing punctuation outside the URL placeholder                                                                                  |
| 6449  | Configured credentials verify (read-only smoke test)                                                                                                            |
| 6461  | Entry export uses clean Mastodon text and suppresses localhost permalinks                                                                                       |
| 6469  | Comment export is reply-like, localized and emoji-aware                                                                                                         |
| 6506  | Remote entry imported through sync with Mastodon media visible in FlatPress                                                                                     |
| 6512  | Deletion sync is queued for a follow-up request instead of running inside the content sync request                                                              |
| 6518  | Content sync updates the synchronization timestamp and counters while leaving the deletion timestamp for the follow-up request                                  |
| 6537  | Private mention status is skipped during Mastodon import                                                                                                        |
| 6543  | Remote imported entry keeps a stable FlatPress date                                                                                                             |
| 6549  | Remote comment imported through sync                                                                                                                            |
| 6555  | Nested remote comment keeps parent mapping metadata                                                                                                             |
| 6561  | Private mention reply is skipped during Mastodon import                                                                                                         |
| 6599  | Entry export creates a top-level Mastodon status                                                                                                                |
| 6605  | Comment to entry exports with in_reply_to_id on the entry status                                                                                                |
| 6611  | Comment to comment exports with in_reply_to_id on the parent reply                                                                                              |
| 6617  | Entry and comment exports include the configured Mastodon language code                                                                                         |
| 6636  | Deletion sync waits at least five minutes after a completed content sync                                                                                        |
| 6688  | Create and update status requests include the configured Mastodon language code                                                                                 |
| 6731  | Initial Mastodon media uploads include the attachment description in POST /api/v2/media                                                                         |
| 6763  | Unchanged entry media is reused without a new upload when only the post text changes                                                                            |
| 6836  | Mastodon 4.1+ updates changed image descriptions through status media_attributes without re-uploading media                                                     |
| 6873  | Older Mastodon versions fall back to a fresh upload when only the media description changes                                                                     |
| 6960  | Full local-to-remote sync reuses stored media IDs when the attachments did not change                                                                           |
| 7060  | Full sync updates changed media descriptions through status media_attributes on Mastodon 4.1+                                                                   |
| 7185  | Batch entry export keeps older FlatPress entries below newer ones on Mastodon                                                                                   |
| 7222  | Entry More boundary applies to status creation and mapped status updates                                                                                        |
| 7320  | New local comment on an already synchronized older entry is exported to Mastodon                                                                                |
| 7399  | Disabled comment/reply sync keeps local comments off Mastodon                                                                                                   |
| 7478  | Disabled comment/reply sync skips remote reply deletion follow-up                                                                                               |
| 7574  | Known synchronized entry mappings older than the sync start date do not trigger context refreshes                                                               |
| 7648  | Scheduled content synchronization respects the automatic recent-content window                                                                                  |
| 7674  | Productive content-sync workset loads only active scheduled comment shards                                                                                      |
| 7733  | Normal manual synchronization bypasses the daily due check but still respects the automatic window                                                              |
| 7795  | Explicit full manual synchronization bypasses the automatic window while keeping normal limits                                                                  |
| 7874  | Older changed mapped FlatPress entries are synchronized through the dirty queue                                                                                 |
| 7926  | Post-success comment hook queues older changed mapped comments                                                                                                  |
| 7956  | Scheduled sync updates older dirty comments through direct YY/MM dirty-parent candidates                                                                        |
| 8003  | Remote-write guard suppresses dirty tracking for Mastodon-owned entry_save calls                                                                                |
| 8092  | Large scheduled dirty-tracking sync parses only active-window and dirty entries                                                                                 |
| 8175  | Optional old-thread reply checks rotate through known synchronized threads                                                                                      |
| 8216  | Disabled old-thread reply checks do not refresh known synchronized entry contexts                                                                               |
| 8297  | Disabled comment/reply sync imports Mastodon entries without fetching reply contexts or notifications                                                           |
| 8376  | Automatic scheduled synchronization rotates known synchronized threads through the full sync path                                                               |
| 8462  | Notification hints import a new reply on an old mapped Mastodon entry without context rotation                                                                  |
| 8478  | Notification fallback payloads are ignored when a normal mention status is available                                                                            |
| 8547  | Notification hints import a new reply on an old mapped Mastodon reply with reply metadata                                                                       |
| 8652  | Notification context hints use the old-thread budget before normal rotation                                                                                     |
| 8703  | Reply-notification polling is skipped until read:notifications is authorized                                                                                    |
| 8826  | Remote updates do not overwrite existing local content when the toggle is disabled                                                                              |
| 8846  | Remote updates overwrite existing local content when the toggle is enabled                                                                                      |
| 8871  | FlatPress single-image entry exports Mastodon media_ids and strips raw image BBCode                                                                             |
| 8882  | FlatPress gallery entry exports Mastodon media_ids up to the instance limit and strips raw gallery BBCode                                                       |
| 9020  | Sync start date filters local exports by entry and comment date                                                                                                 |
| 9106  | Sync start date filters remote imports by status and reply date                                                                                                 |
| 9198  | Remote Mastodon imports honor the FlatPress timeoffset for stored entry/comment dates and ordering keys                                                         |
| 9269  | Remote sync start filtering respects the FlatPress timeoffset near midnight                                                                                     |
| 9334  | Sync reports local export failures instead of silently succeeding                                                                                               |
| 9352  | Shared-request synchronization refreshes the PHP execution budget for long Mastodon work                                                                        |
| 9435  | Synchronized local comments are not imported as duplicate entries from Mastodon by default                                                                      |
| 9527  | Synchronized local comments may be imported as entries when the toggle is enabled                                                                               |
| 9662  | Local FlatPress comments on imported Mastodon entries sync back to Mastodon, including nested replies                                                           |
| 9738  | Asynchronous Mastodon media uploads are polled until the attachment is ready                                                                                    |
| 9762  | Long-running Mastodon media uploads refresh the PHP execution budget for upload and polling                                                                     |
| 9834  | Slow asynchronous Mastodon video uploads keep polling beyond the old short retry window                                                                         |
| 9900  | Mastodon audio uploads keep polling even when pending responses have no preview_url                                                                             |
| 9965  | Follow-up deletion sync removes remote Mastodon content after local FlatPress deletion                                                                          |
| 9990  | Follow-up deletion sync updates last_deletion_run without overwriting the last synchronization timestamp or content counters                                    |
| 10046 | Deletion sync falls back to DELETE without delete_media for older Mastodon servers                                                                              |
| 10109 | Follow-up deletion sync removes mirrored FlatPress content after remote Mastodon deletion                                                                       |
| 10164 | Deletion sync skips old locally deleted mappings outside the sync start date window                                                                             |
| 10214 | Deletion sync skips old remotely mirrored mappings outside the sync start date window                                                                           |
| 10271 | Scheduled deletion sync skips remote lookups outside the automatic scheduled window                                                                             |
| 10345 | Scheduled deletion sync still propagates old local deletions outside the automatic window                                                                       |
| 10406 | Large scheduled deletion syncs resume from the saved entry cursor                                                                                               |
| 10490 | Large scheduled deletion syncs resume from the saved comment cursor inside one entry shard                                                                      |
| 10535 | Disabling deletion synchronization clears pending delete work without issuing deletion requests                                                                 |
| 10555 | Content sync before deletion sync protects a locally deleted exported FlatPress comment from stale re-import                                                    |
| 10574 | Deletion sync after the protected content sync reattaches the imported descendant reply to the synchronized entry status and keeps a later verification pending |
| 10617 | Normal manual partial content sync keeps an old locally deleted exported comment tombstoned without stale re-import                                             |
| 10656 | Automatic scheduled partial content sync keeps an old locally deleted exported comment tombstoned without stale re-import                                       |
| 10693 | Remote import defensively tombstones a missing source=local comment when the deletion hook was bypassed                                                         |
| 10720 | Comment mapping rejects duplicate remote ids and removes the previous reverse id on a legitimate remap                                                          |
| 10747 | Deletion sync keeps imported descendants for a later follow-up verification when Mastodon still returns the child reply once                                    |
| 10764 | Tombstones prevent re-importing the deleted exported parent comment while descendant rechecks are still pending                                                 |
| 10777 | A later follow-up deletion sync removes the imported descendant once Mastodon reports the child reply missing                                                   |
| 10808 | Content sync before deletion sync also protects a locally deleted exported FlatPress comment when the imported descendant reply already has its own child       |
| 10828 | Deletion sync after the protected content sync keeps the descendant child below the reattached reply and verifies both remote replies in the same pass          |
| 10868 | Deletion sync removes imported descendants immediately when Mastodon already reports the child reply missing in the first follow-up pass                        |
| 10899 | Hybrid descendant rechecks keep only the direct child queued after the first stale follow-up pass of a deeper reply chain                                       |
| 10918 | Hybrid descendant rechecks remove the direct child and its direct child within the same targeted follow-up request                                              |
| 10943 | Locally deleted imported external Mastodon reply is tombstoned immediately and not re-imported unchanged                                                        |
| 10968 | Locally deleted imported external Mastodon reply is not re-imported after the remote author edits it                                                            |
| 10991 | Deletion sync treats locally deleted imported remote replies as local ignore decisions without remote DELETE                                                    |
| 11073 | Remote Mastodon comment updates increment the local-comment update counter instead of the entry counter                                                         |
| 11114 | Admin assignment exposes split sync counters, local timestamps, old-thread and deletion-sync options                                                            |
| 11207 | Admin maintenance actions are separated into a dedicated template reached from the main plugin page                                                             |
| 11298 | Media upload cleanup deletes already uploaded attachments when a later media upload fails                                                                       |
| 11365 | Media upload cleanup deletes uploaded attachments when final status creation fails                                                                              |
| 11423 | OAuth scope discovery prefers the profile scope on current Mastodon instances                                                                                   |
| 11469 | OAuth scope discovery falls back to read:accounts plus notifications on older Mastodon instances                                                                |
| 11521 | Existing registered apps keep the legacy read:accounts scope until they are re-registered                                                                       |
| 11612 | Instance information refresh persists a compact snapshot including the exact Mastodon version                                                                   |
| 11658 | Admin assignment exposes cached instance-information rows without triggering another live instance request                                                      |
| 11675 | Changing the configured instance URL invalidates the saved instance-information snapshot                                                                        |
| 11713 | Sync-related instance limit helpers reuse the stored instance snapshot without another /api/v2/instance request                                                 |
| 11751 | Entry More export uses cached limits across Mastodon 4.0 through 5.0 nightly without extra requests                                                             |
| 11763 | Manual sync exports FlatPress comments on remote-sourced entries to Mastodon replies                                                                            |
| 11781 | Replies to FlatPress comments on remote-sourced entries are exported as replies to the parent Mastodon reply                                                    |
| 11811 | Unsynchronized local parent comment is exported before local child reply                                                                                        |
| 11831 | Non-forced sync exports FlatPress comments on remote-sourced entries to Mastodon replies                                                                        |
| 11854 | Manual sync exports Emoticons plugin shortcodes from FlatPress entries to Unicode emoji in Mastodon status requests                                             |
| 11870 | Manual sync exports Emoticons plugin shortcodes from FlatPress comments to Unicode emoji in Mastodon reply requests                                             |
| 11891 | Manual sync imports another Mastodon member reply to an exported FlatPress comment only as a FlatPress comment when comment-as-entry import is disabled         |
| 11917 | Non-forced sync imports another Mastodon member reply to an exported FlatPress comment only as a FlatPress comment when comment-as-entry import is disabled     |
| 11940 | Another Mastodon member reply to an exported FlatPress comment is still imported as a FlatPress comment when comment-as-entry import is enabled                 |
| 11957 | Disabling the quote option imports a Mastodon reply to an exported FlatPress comment without a leading quote block                                              |
| 11971 | Imported Mastodon replies to another Mastodon reply quote the replied-to Mastodon user and text by default                                                      |
| 11990 | Disabling the quote option imports Mastodon reply-to-reply comments without a leading quote block                                                               |
| 12004 | Manual sync imports a Mastodon self-reply to an exported FlatPress comment only as a FlatPress comment                                                          |
| 12028 | Non-forced sync imports a Mastodon self-reply to an exported FlatPress comment only as a FlatPress comment                                                      |
| 12081 | Scheduler state is written as a compact summary without full mapping arrays                                                                                     |
| 12100 | Fresh scheduler-state read uses the APCu-capable FlatPress I/O path and does not load full state.json                                                           |
| 12129 | Stale scheduler-state falls back to the full state and rebuilds the summary                                                                                     |
| 12150 | Manual admin synchronization still loads the full state before reporting configuration errors                                                                   |
| 12169 | sync.log uses append-only writes with size-based rotation                                                                                                       |
| 12195 | Large skip volumes are logged as aggregate summaries                                                                                                            |
| 12208 | Small 300x10 state keeps scheduler-state compact and disables full APCu fallback                                                                                |
| 12230 | Fresh small scheduler-state read avoids full state.json and uses APCu-capable file I/O                                                                          |
| 12253 | Large 3000x10 state keeps scheduler-state compact and disables full APCu fallback                                                                               |
| 12276 | Fresh large scheduler-state read avoids full state.json and uses APCu-capable file I/O                                                                          |
| 12392 | Automatic scheduled sync exports a new current comment on an old mapped entry through dirty_comments                                                            |
| 12495 | Authenticated FlatPress comments export after a stored LOGGEDIN marker without visitor opt-in                                                                   |
| 12599 | Admin session does not grant Mastodon export to visitor comments without opt-in                                                                                 |
| 12665 | Visitor Mastodon opt-in checkbox preserves POST state and hook priorities/signatures are explicit                                                               |
| 12767 | Visitor opt-in persists through the direct FlatPress save path when CommentCenter is disabled                                                                   |
| 12941 | CommentCenter preserves visitor Mastodon opt-in until admin approval and export                                                                                 |
| 13079 | CommentCenter rejection and bounded pruning remove orphaned pending opt-in grants                                                                               |
| 13185 | Visitor opt-in is stored without complete credentials and later permits comment export                                                                          |
| 13290 | Opted-in visitor replies export even when their local parent has no Mastodon opt-in                                                                             |
| 13351 | One-way mode option is disabled by default, normalized, assigned to admin UI, templated and translated                                                          |
| 13391 | One-way admin save preserves hidden import options while keeping one-way mode enabled                                                                           |
| 13408 | One-way admin save preserves hidden import options when one-way mode is disabled in the same submit                                                             |
| 13428 | Bidirectional admin save still stores visible unchecked import options as disabled                                                                              |
| 13460 | One-way admin template hides import controls, notification hints and import-only counters                                                                       |
| 13486 | One-way admin template keeps export, OAuth, instance, token, state and deletion outputs visible                                                                 |
| 13502 | One-way admin assignment hides import-only companion plugins and uses one-way companion intro                                                                   |
| 13608 | One-way mode blocks Mastodon-to-FlatPress imports while FlatPress-to-Mastodon export still runs                                                                 |
| 13695 | Automatic one-way content sync refreshes the Mastodon widget profile cache without remote import reads                                                          |
| 13770 | One-way deletion sync keeps local content, removes stale remote mappings and queues re-export                                                                   |
| 13845 | One-way content sync re-exports local objects whose remote mappings were unlinked after remote deletion                                                         |
| 13914 | One-way pending descendant rechecks keep local comments and queue them for re-export instead of deleting them                                                   |
| 13935 | Mastodon widget remains hidden and performs no HTTP requests while its local profile cache is missing                                                           |
| 13977 | Mastodon widget profile cache is refreshed from verify_credentials and stores only public profile data plus a local avatar                                      |
| 14002 | Mastodon widget renders compact local-cache markup without remote API calls or inline CSS                                                                       |
| 14026 | Mastodon widget stylesheet is loaded by plugin_mastodon_head as a versioned CSS asset                                                                           |
| 14041 | Mastodon widget profile refresh reuses the cached avatar when the Mastodon avatar URL is unchanged                                                              |
| 14068 | Mastodon widget uses a localized fallback avatar alt text for Mastodon 4.0-4.5 account payloads without avatar_description                                      |
| 14087 | Mastodon widget hides incomplete local profile caches instead of falling back to remote avatar URLs                                                             |
| 14112 | Mastodon widget is registered and translated in all FlatPress plugin language files                                                                             |
| 14295 | Normal content sync preserves a deleted exported entry and its mapping until deletion sync removes the Mastodon status                                          |
| 14303 | Scheduled and full content sync cannot resurrect deleted mapped entries even when remote updates are enabled                                                    |
| 14310 | Entry import deletion protection precedes matching hashes and covers bypassed hooks and remote-sourced mappings                                                 |
| 14315 | Disabling deletion sync preserves missing entry mappings without recreating local content or deleting remote statuses                                           |
| 14320 | Failed remote entry deletion retains import protection and mapping ownership until a successful retry                                                           |
| 14325 | Entry deletion after a protected content replay accepts an already missing Mastodon status                                                                      |
| 14336 | Deleted entry replay and deletion remain compatible with Mastodon 4.0 through 5.0 nightly API capability gates                                                  |
| 14341 | Protected entry deletion retains the legacy retry without delete_media when instance capability is unknown                                                      |
| 14511 | Local entry deletion deadlines are fixed at five minutes per entry and repeated markings do not postpone them                                                   |
| 14527 | Repeated content scheduling preserves fixed entry deadlines and the compact scheduler prioritizes due deletions                                                 |
| 14538 | New entry deletion markings and content runs cannot bypass a persisted deletion retry deadline                                                                  |
| 14554 | Legacy deletion states keep their previous follow-up timing while malformed or orphaned fixed deadlines are discarded                                           |
| 14564 | Real entry hooks and every content mode preserve fixed deadlines including an interleaved content-state write                                                   |
| 14569 | Deletion sweeps never remove a queued entry early and retain future entries after deleting a due entry                                                          |
| 14574 | Restoring an entry resets its deletion decision and disabled deletion sync retains original deadlines for re-enabling                                           |
| 14579 | Entry deadline processing preserves failed-delete retries and Mastodon rate-limit resets through final successful cleanup                                       |
| 14591 | Media download defaults are initialized centrally and exposed by the limit helper                                                                               |
| 14608 | Streamed media accepts the exact byte boundary and returns a path without a binary body                                                                         |
| 14611 | Streamed media rejects one byte over the per-file limit and removes partial files                                                                               |
| 14614 | Failed media attempts consume the shared byte budget and cannot exceed it on retry                                                                              |
| 14619 | Media request budget spans multiple downloads and blocks further requests                                                                                       |
| 14624 | Truncated media responses fail without publishing a partial file                                                                                                |
| 14633 | Media redirects share request budgets and remove cross-origin credentials                                                                                       |
| 14635 | Media downloads reject non-HTTP URLs before transport                                                                                                           |
| 14648 | Failed streamed imports preserve existing published media and expose a retryable error                                                                          |
| 14652 | Failed media import does not create an entry or advance its mapping                                                                                             |
| 14660 | Successful media imports resume after failure and unchanged replays consume no downloads                                                                        |
| 14675 | A changed remote entry with invalid media retains its saved content and mapping                                                                                 |
| 14688 | Oversized video posters are omitted while valid videos remain exportable                                                                                        |
| 14692 | Valid video posters survive MIME size and pixel preflight                                                                                                       |
| 14696 | Video metadata rejects dimensions above the advertised instance matrix                                                                                          |
| 14699 | Video metadata rejects frame rates above the advertised instance limit                                                                                          |
| 14702 | Video metadata rejects missing or invalid frame rates without division by zero                                                                                  |
| 14705 | Hosts without ffprobe retain server-validated video export                                                                                                      |
| 14712 | Fresh instance information avoids a redundant synchronization request                                                                                           |
| 14717 | Stale instance information refreshes and persists its timestamp even when limits are unchanged                                                                  |
| 14724 | Failed instance refresh preserves previous limits and respects the retry cooldown                                                                               |
| 14730 | Multipart memory parser handles bytes K M G unlimited and invalid values                                                                                        |
| 14740 | Multipart memory preflight includes current usage copies and reserve at the exact boundary                                                                      |
| 14747 | Multipart unlimited PHP memory retains the local cap and unknown limits fail closed                                                                             |
| 14766 | Multipart builder preserves binary data poster text fields and closing boundary                                                                                 |
| 14776 | Multipart builder rejects missing files without exposing a partial body                                                                                         |
| 14786 | Multipart builder honors the actual PHP memory limit before reading payloads                                                                                    |
| 14804 | Multipart total cap includes file poster and framing before any large reads                                                                                     |
| 14824 | Media import skips a denied candidate and downloads the public CDN fallback without credentials                                                                 |
| 14831 | A blocked optional poster is never requested and the verified video remains usable                                                                              |
| 14834 | The widget avatar downloader rejects mixed DNS answers before HTTP                                                                                              |
| 14847 | Origin credentials stay stripped when a public redirect chain returns to the instance                                                                           |
| 14902 | HTTP 503 on status page two rejects the partial batch without moving the cursor                                                                                 |
| 14910 | Retry imports the oldest public status among 41 rows and commits the newest ID                                                                                  |
| 14914 | A valid empty status list succeeds without duplicating entries or changing the cursor                                                                           |
| 14923 | Invalid JSON objects rows and nonadvancing status IDs fail without cursor movement                                                                              |
| 14926 | An initial HTTP 503 fails the remote pass and retains the previous status cursor                                                                                |
| 14938 | Malformed second mention page preserves the notification cursor and discards partial hints                                                                      |
| 14944 | Retry imports the oldest mapped reply among 31 mentions and commits the final ID                                                                                |
| 14951 | A later cheap mention cannot skip an unresolved reply when context budget is exhausted                                                                          |
| 14956 | A failed hint context retains the cursor before the unresolved reply                                                                                            |
| 14960 | The next context budget resumes deferred mentions in order                                                                                                      |
| 14974 | Five status pages stop at 200 rows and resume across a decimal ID width change                                                                                  |
| 14980 | Initial history uses exclusive max_id and returns both pages oldest first                                                                                       |
| 15006 | Mastodon 4.0.0 through 5.0.4 page both feeds with version-aware direct filtering                                                                                |
| 15010 | A rejected exclude_direct filter retries exactly the failed forward page                                                                                        |
| 15016 | A rate limit on page two keeps the old cursor and specific rate error                                                                                           |
| 15041 | New remote replies preserve literal separators and a valid author link without admin status                                                                     |
| 15054 | Remote edits encode fields once and remove non-HTTP author links from disk                                                                                      |
| 15065 | Reattaching a remote reply changes only its parent and keeps the original mapping                                                                               |
| 15079 | Reattaching an authenticated local reply keeps its author marker and removes the legacy parent alias                                                            |
| 15088 | An unauthenticated save cannot obtain a Mastodon export grant from a supplied author marker                                                                     |
| 15098 | Ambiguous legacy comments cannot authorize export or expose an author link                                                                                      |

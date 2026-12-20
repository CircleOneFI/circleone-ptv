# circleone-ptv

WordPress plugin that syncs Suomi.fi Palvelutietovaranto (PTV, API v12) services into local hidden post types (incremental runs five times a day) and provides the `ptv/service` Gutenberg block for showing one service with its channels. PHP in `includes/`, block source in `src/`, build output in `build/` (gitignored, `npm run build`).

## Rules that come from PTV documentation

- Only connected channels are shown; general description channel suggestions are never used.
- General description (pohjakuvaus) text is shown first, the service's own text supplements it.
- Connection (liitos) service hours and contacts override the channel's own when present.
- Formatted text fields are Markdown without images or links. `Ptv_Markdown` renders them and escapes everything else.
- Incremental sync at 6, 9, 12, 15 and 18 plus a full sync weekly on Sunday at 3 (ADR-0002). The clock times come from server cron (`wp ptv sync --incremental`, `wp ptv sync`) with the "sync enabled" setting off; the plugin's own WP-Cron schedule (`twicedaily`, `weekly`) is the fallback when there is no server cron. The translation budget is per run, so five runs a day raise the daily ceiling to five budgets. An incremental run merges connections: `connection/archived` pairs are removed, connections published since the last run are added or replaced (published wins when a pair is in both), both searched country-wide by time and filtered to local services; a service that changed in the run gets its connections in full, and a run that looks back more than `Ptv_Sync::CONNECTION_WINDOW` (a day) asks by service like a full run.
- Every paged search of a run sends the same `snapshotAtTimestamp` (run start minus `Ptv_Sync::SNAPSHOT_MARGIN`, two minutes), so content published or archived during the run cannot duplicate or drop items between pages. PTV rejects a snapshot less than 60 seconds old, archive searches reject the parameter, and single fetches do not take it. The margin must stay below `SINCE_SLACK` so the next incremental run also sees what was published after the snapshot.
- The sync's `codes` step (after `organizations`) fetches the code lists the renderer names codes with (languages, municipalities, regions, wellbeing services counties, postal codes) into `ptv_codes`, one page per request with the names of the list being read waiting in the state (`code_names`) until its last page. Full runs refresh every list, incremental runs fetch only lists that have no names (`Ptv_Codes::missing_lists()`), so the first run of a site is enough; postal codes alone are about 5 100 rows, 52 pages. A failed or empty list keeps the old names, is logged and never fails the run. `wp ptv codes` does the same by hand.
- A reader never sees a raw code: `Ptv_Codes::name()` gives an empty string for a code without a name, and the renderers leave that value, or the whole row, out.
- Rendering never calls the API (ADR-0001). Organisation names the block may show (responsible, other responsible, producers) are fetched in the sync's `organizations` step into `ptv_codes['organization']`; full runs refresh every name, incremental runs fetch only unknown ones, and a failed fetch keeps the old name without failing the run.
- Missing site languages are machine translated through Polylang Pro's DeepL client at sync time (ADR-0003). Translations live in post meta `_ptv_mt` keyed by language: `fields` (the language version, rich fields as HTML), `nested` and `maps` (dotted paths for strings inside the version and for `{fi: ..}` language maps elsewhere in the entity), `connections` (per channel id, stored on the service), all with per-path source hashes. `Ptv_Lang::pick_version()` prefers PTV's own versions; `Ptv_Translator::apply()` and `apply_connection()` inject maps before rendering. Keep DeepL usage low: default scope is services in `ptv/service` blocks (attributes via `parse_blocks()`, synced patterns followed) of published, private or scheduled posts of viewable post types, never drafts, pending posts or hidden types such as stored form messages, default budget 50 000 characters per run, `wp ptv translate --dry-run` shows the queue.

## Phone numbers

`Ptv_Phone::format()` groups Finnish landline and mobile numbers ("02 83 281", "044 517 1014"): national form on Finnish and Swedish pages, international ("+358 2 83 281") elsewhere. It returns an empty string for everything else (foreign numbers, 0800/0600 service numbers, 010/020/029 company numbers, unusual lengths), and the channel card then shows the number as PTV has it: a wrongly grouped number is worse than an ungrouped one. The `tel:` link never changes with the display form. Test it through the channel-card seam.

## Block styles

`src/service/style.scss` reads every `--ptv-*` custom property with `var()` and never defines one on the block's own elements, so a theme can set them on any ancestor, for example `body`. Two ways of reading: a property whose default is a value of the stylesheet uses `var(--x, default)`; a property whose default is the theme's or the browser's own style (heading sizes, link colours, focus ring, text width, button and muted text colour) has its declaration inside `@container style(--x)`, because `var()` without a fallback would not fall back to the theme's rule (and `revert-layer` in a layered `!important` declaration reverts past the theme to the browser's style, tried 2026-12-20). A new property goes into the README table with its default. Without theme values the block must look as it did before the property existed.

## API quirks found in production (2026-10-31)

- List filters (`serviceContentIds`, `organizationContentIds`, ...) must be sent as repeated query parameters, not comma separated as the docs say. More than 20 ids in one request returns 400 "Schema validation failed". `Ptv_Api_Client` handles both.
- API keys are environment specific: a production key gets 403 from the trn gateway with the text "issued for this environment: customer test".
- V12 `contentId` values equal V11 ids, so V11's open (keyless) API can be used to look up organization ids: `GET https://api.palvelutietovaranto.suomi.fi/api/v11/Organization/area/Municipality/code/<kuntakoodi>` then `/api/v11/Organization/list?guids=...`.
- Phone numbers come with `dialCode` "358" without a plus sign.
- A 400 validation error carries its reasons in an `errors` list (`message`, `path`) and only "See errors list for more information" in `detail`. `Ptv_Api_Client` puts the reasons in the error message.

## Logging

`Ptv_Logger::log()` appends one line per event to `/data/log/ptv-sync.log` on Seravo (or `PTV_LOG_FILE`), otherwise to PHP `error_log()`. The short in-database log in `ptv_sync_state` is only for the admin page. Use `wp ptv log` to read the file.

## Testing

`php tests/run.php` runs dependency-free PHP tests with WordPress functions stubbed in `tests/bootstrap.php` and an in-memory `Ptv_Store` double. `tests/fakes.php` has `Fake_Api_Client` (canned responses per path), `Fake_Translator` (fixed cost per entity, for sync tests) and `Translator_With_Fake_Deepl` (the real `Ptv_Translator` logic with a DeepL stand-in, for translator tests); `sync_setup()` wires the fakes into `Ptv_Sync` through its `$client_factory` and `$translator_factory` seams. `tests/bootstrap.php` stubs WordPress functions, the pomo `Translations` classes and `PLL()`. Test `Ptv_Sync` only through `start()`, `tick()` and `run_to_completion()`, observing the state option, the store and the fakes. Work TDD style: one failing test, then the smallest change that passes it.

`tests/test-sync-codes.php` has `code_page()` and `code_list_responses()` for the codes step. `Fake_Api_Client` answers an unknown path with an empty page, so a sync test that gives no code lists gets five extra requests and stores nothing.

Rendering has two seams. `Ptv_Renderer::render($attributes)` is the block seam: store lookups, general description precedence, language fallback, channel grouping and order, organisation names (from the `ptv_codes` option, never from the API at render time). `Ptv_Channel_Renderer::render($channel, $connection, $lang, $options)` is the channel-card seam: contacts, addresses, phones, hours, forms and the accordion, testable without the store. `tests/fixtures.php` has the shared channel fixtures (`location_channel()`, `eservice_channel()`, `weekly_hours()`, `empty_connection()`, `ptv_codes_fixture()`) and `contact_rows()`, which turns a card's contact list into `label => values` for assertions. Everything else in the renderers is private; `Ptv_Html` is a shared helper, not a seam.

wp-admin has two more seams (and `Ptv_Admin::codes_status_text()` for the status table's code list row): `Ptv_Admin_Columns::value($column, $post_id)` (PTV languages, machine translated languages, organisation, PTV publication date in the services list) and `Ptv_Capabilities::map_meta_cap()` (synced posts are read-only for people; the sync's `wp_insert_post()`/`wp_delete_post()` do not check capabilities). `Ptv_Lang::resolve()` falls back to the rendered post's Polylang language when the request has none, which is what makes the editor's block preview follow the page language.

Concurrency rules in `Ptv_Sync`: `work()`, `start()` and `cancel()` run under the `ptv_sync_lock` option (created with `INSERT IGNORE`, since `add_option()` is not atomic across processes; stale after 10 minutes and taken over with a compare-and-swap `UPDATE`, so only one of several processes that saw the same stale lock gets it; released only by its owner with a conditional `DELETE`), and only the lock holder writes the state option. `cancel()` during active work leaves a request in `ptv_sync_cancel`; the worker re-reads the state and that request (past the option cache) before each request and before saving, and saves nothing over a run that was cancelled or replaced. The same checks, plus the batch deadline and request limit, run inside the Translate step before every DeepL request (`Ptv_Translator::stop_when()`): an interrupted entity keeps what it already translated and resumes in the next batch. A `work()` batch starts steps for at most `BATCH_TIME_LIMIT` seconds (tests move `Ptv_Sync::$clock`); callers that run the sync themselves pass `start($mode, false)` so cron does not become a second worker; the translation character budget is per run (`remaining_budget()`), not per translator instance.

## Updates and releases

`Ptv_Updater` answers WordPress's update check (`update_plugins_github.com`, matched through the `Update URI` header) with the latest release of the public repo `CircleOneFI/circleone-ptv`; no token, one hour cache, cleared by "Check again". Its seam is `check()`, `details()` and `forget()`, tested with queued `wp_remote_get()` responses (`$GLOBALS['ptv_test_http']`). A release is a pushed tag `vX.Y.Z`: `.github/workflows/release.yml` refuses a tag that differs from any of the five version numbers (plugin header, `CIRCLEONE_PTV_VERSION`, `readme.txt` stable tag, `package.json`, `src/service/block.json`), builds `circleone-ptv.zip` with `npm run plugin-zip`, writes the SBOMs (`sbom-cyclonedx.json`, `sbom-spdx.json`) with `npm sbom` and takes the release notes from the `readme.txt` changelog. `ci.yml` runs the tests on PHP 8.4 and 8.5, `composer lint` and the zip build.

## Conventions

- PHP 8.4 is the minimum; keep `php -d error_reporting=E_ALL tests/run.php` free of deprecations on 8.5. Every method has a return type (`array|WP_Error` for API results).
- Sync steps, sync modes and channel types are enums (`Ptv_Sync_Step` with `next($mode)`, `Ptv_Sync_Mode`, `Ptv_Channel_Type` with `ordered()`, `label_key()`, `css()`). The state option and block attributes keep the string values; convert with `from()`/`tryFrom()` at the boundary and treat an unknown channel type as a plain card.
- No em dashes in text. No commit attribution lines.
- WordPress formatting (tabs, spaces inside parentheses, braces on the same line); `composer lint:fix` (phpcbf) applies it. `composer lint` must pass: PHPCS with WordPress-Core formatting for all PHP, and security, database, i18n and WordPress API rules for the plugin code (tests stub WordPress, so only their formatting is checked). A deliberate exception gets `phpcs:ignore <sniff> -- <reason>`. Yoda conditions and the short ternary `?:` are allowed, WordPress-Docs (a docblock on every function) is not used, and test stubs may keep WordPress's function names and several classes per file; the reasons are in `phpcs.xml.dist`. Parameters never use reserved words (`$new`, `$list`, `$class`, ...), and assignments stay out of conditions. Composer is a dev tool only, the plugin loads nothing from it.
- Never commit without explicit approval.

## Agent skills

### Issue tracker

Issues are tracked in GitHub Issues (`CircleOneFI/circleone-ptv`) via the `gh` CLI. See `docs/agents/issue-tracker.md`.

### Triage labels

Canonical triage vocabulary (`needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`) used as-is. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: `GLOSSARY.md` and `docs/adr/` at the repo root (created lazily). See `docs/agents/domain.md`.

# wp-ptv-blocks

WordPress plugin that syncs Suomi.fi Palvelutietovaranto (PTV, API v12) services into local hidden post types twice a day and provides the `ptv/service` Gutenberg block for showing one service with its channels. PHP in `includes/`, block source in `src/`, build output in `build/` (gitignored, `npm run build`).

## Rules that come from PTV documentation

- Only connected channels are shown; general description channel suggestions are never used.
- General description (pohjakuvaus) text is shown first, the service's own text supplements it.
- Connection (liitos) service hours and contacts override the channel's own when present.
- Formatted text fields are Markdown without images or links. `Ptv_Markdown` renders them and escapes everything else.
- Full sync only (no incremental): the API offers `publishedAtOrAfter` and `archived` endpoints, but a full run is small and avoids missing channel changes from other organizations.

## API quirks found in production (2026-10-31)

- List filters (`serviceContentIds`, `organizationContentIds`, ...) must be sent as repeated query parameters, not comma separated as the docs say. More than 20 ids in one request returns 400 "Schema validation failed". `Ptv_Api_Client` handles both.
- API keys are environment specific: a production key gets 403 from the trn gateway with the text "issued for this environment: customer test".
- V12 `contentId` values equal V11 ids, so V11's open (keyless) API can be used to look up organization ids: `GET https://api.palvelutietovaranto.suomi.fi/api/v11/Organization/area/Municipality/code/<kuntakoodi>` then `/api/v11/Organization/list?guids=...`.
- Phone numbers come with `dialCode` "358" without a plus sign.

## Testing

`php tests/run.php` runs dependency-free PHP tests against the formatter, markdown and renderer classes with WordPress functions stubbed in `tests/bootstrap.php`.

## Conventions

- No em dashes in text. No commit attribution lines.
- Never commit without explicit approval.

## Agent skills

### Issue tracker

Issues are tracked in GitHub Issues (`teemujonkkari/wp-ptv-blocks`) via the `gh` CLI. See `docs/agents/issue-tracker.md`.

### Triage labels

Canonical triage vocabulary (`needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`) used as-is. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: `GLOSSARY.md` and `docs/adr/` at the repo root (created lazily). See `docs/agents/domain.md`.

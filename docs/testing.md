# PressWOW Teaser System Testing

## Plugin Verification Setup

- `wp-env` ports: dev `8968` (`.wp-env.json`), test `8969` (`.wp-env.test.json`).
- Run plugin PHPUnit gates via `composer test` (unit + integration) and `qa/phpunittests` (unit suite).
- Intentional difference: `npm run build` is an explicit no-op because JS and CSS assets under `assets/` and `blocks/teaser/` are checked in without a bundler step. `jest.config.js` excludes `<rootDir>/.wp-env-home/` and `<rootDir>/.worktrees/`, and `npm run lint:js` runs ESLint with `--max-warnings=0`.
- `.wp-env.test.json` maps `tests/e2e/theme` and `tests/e2e/mu-plugins` (providing capability-gated `pwts-test/v1` Polylang fixture routes) and installs Polylang for browser E2E and multilingual provider runs.
- `tests/provider-bootstrap.php` and `bin/run-multilingual-provider-phpunit.sh` execute the provider-switched multilingual PHPUnit suite against both Polylang and PressWOW Multi-Language.

## Multilingual Provider Feature Matrix

| Feature / scenario | Shared or provider-specific | Polylang only | PressWOW Multi-Language only |
| --- | --- | --- | --- |
| Provider exclusivity assertion | Shared | Required | Required |
| Linked template and target resolution plus translation IDs | Shared | Required | Required |
| Linked source IDs render translated template content, target content, link, and wrapper IDs | Shared | Required | Required |
| `/templates` and `/preview` prefer the translated context | Shared | Required | Required |
| Broad search across real language-separated records | Shared | Required | Required |
| Assignment/default metadata creation and update synchronization | Shared | Required | Required |
| Missing target/template translation fallback | Shared | Required | Required |
| Unreadable target and unavailable template translation fallback | Shared | Required | Required |
| Denied guarded all-language scope falls back to request language | Provider-specific (PressWOW Multi-Language) | Not applicable | Required |
| Integrated/off keeps one unchanged record | Provider-specific (PressWOW Multi-Language) | Not applicable | Required |

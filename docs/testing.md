# PressWOW Teaser System Testing

## Plugin Verification Setup

- `wp-env` ports: dev `8968` (`.wp-env.json`), test `8969` (`.wp-env.test.json`).
- Three-tier gates: Tier 1 offline (`composer qa`, `composer test:unit` via `qa/phpunittests/`, `pnpm run release:gate` for lint + Jest in `tests/js/`), Tier 2 WordPress integration (`composer test:integration` via `tests/phpunit/` and `composer test:multilingual` via `phpunit-multilanguage.xml.dist` + `tests/bootstrap-multilingual.php` + `tests/multilingual/`), and Tier 3 Playwright E2E (`pnpm run test:e2e` via `tests/e2e/`).
- Intentional difference: `pnpm run build` is an explicit no-op because JS and CSS assets under `assets/` and `blocks/teaser/` are static files without a bundler step. `pnpm run lint:js` runs ESLint with `--max-warnings=0`.
- `.wp-env.test.json` maps `tests/e2e/theme` and `tests/e2e/mu-plugins` (providing capability-gated `POST /pwts-test/v1/reset` for fast per-test state cleanup in Playwright specs). All E2E specs run with shared `pageerror` and failed-asset/5xx guards.
- `bin/run-multilingual-provider-matrix.sh` runs `tests/multilingual/MultiLanguageBehaviorIntegrationTest.php` against sibling `presswow-multilanguage` through `bin/run-wp-env-phpunit.sh`.

## Multilingual Provider Feature Matrix

| Feature / scenario | Shared or provider-specific | PressWOW Multi-Language only |
| --- | --- | --- |
| Provider exclusivity assertion | Shared | Required |
| Linked template and target resolution across statuses, assignment gates, and translation IDs | Shared | Required |
| Linked source IDs render translated template content, target content, whole-clickable link, defaults, and wrapper IDs | Shared | Required |
| `/templates` and `/preview` resolve translated context and expose `translationIds` | Shared | Required |
| Broad search across real language-separated records | Shared | Required |
| Assignment/default metadata creation, update synchronization, and sibling-preserving default normalization | Shared | Required |
| Missing, unreadable, and trashed translation fallback | Shared | Required |
| Denied guarded all-language scope falls back to request language | Provider-specific (PressWOW Multi-Language) | Required |
| Integrated and off modes keep one unchanged record | Provider-specific (PressWOW Multi-Language) | Required |

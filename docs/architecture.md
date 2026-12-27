# PressWOW Teaser System Architecture

## Runtime and Asset Shape

`presswow-teasersystem` is a self-contained plugin under the `PressWOW\TeaserSystem` namespace targeting PHP 8.5 and WordPress 7.2, with Update URI `https://console.presswow.com/plugins/presswow-teasersystem`.

- Constants: `PWTS_VERSION`, `PWTS_FILE`, `PWTS_PATH`, `PWTS_URL`, and `PWTS_BASENAME`.
- Request audiences and lifecycle: `Plugin::init()` is idempotent (`$initialized`), wires shared services explicitly on `plugins_loaded` without calling `load_plugin_textdomain()` (no `.mo` files ship), wires admin services (`Template_Status_UI`, `Editor_Assets`) only when `is_admin()`, defers `Teaser_Controller` to `rest_api_init` at priority `5`, and defers `Abilities_Registrar` to `wp_abilities_api_categories_init` and `wp_abilities_api_init`. `Plugin::get_service()` returns `null` before initialization and never re-registers hooks. `pwts_activate()` and `pwts_deactivate()` flush rewrite rules (the plugin registers no cron hooks). `uninstall.php` checks `WP_UNINSTALL_PLUGIN`, handles Multisite via `get_sites()`, deletes all `pwts_template` posts in bounded 100-post batches across all statuses, and removes all seven `_pwts_*` meta keys.
- Options: zero-option plugin with no `wp_options` settings or `Settings_Repository`; all configuration is stored in template CPT metadata and per-post metadata.
- Browser assets: editor script and styles (`assets/js/editor.js`, `assets/css/editor.css`) and block styles (`blocks/teaser/editor.css`, `blocks/teaser/teaser.css`) are static files. `Editor_Assets` gates `wp_enqueue_media()` to eligible public post edit screens for users with `upload_files`, registers `pwts-editor` with a `wp-editor` dependency, deferred loading, script translations (`wp_set_script_translations()`), and inline `window.pwtsEditorConfig`. `assets/js/editor.js` uses inline `config.postTypes` without a mount `/post-types` request, and `blocks/teaser/index.js` passes numeric `contextPostId` to `GET /templates` and `POST /preview`. Editor CSS includes explicit fallbacks for `--wpds-*` tokens.

## Template CPT and Eligibility Rules

- `Teaser_Template_Post_Type` registers `pwts_template` (`public => false`, `show_ui => true`, `show_in_rest => true`, `rest_base => 'pwts_template'`, `supports => ['title', 'editor', 'revisions', 'custom-fields', 'page-attributes', 'multilanguage']`).
- Saved `pwts_template` posts remain usable across `publish`, `draft`, `pending`, `future`, and `private`. Only `trash`, `auto-draft`, and `inherit` (in `WP_Query`) are excluded. `Teaser_Template_Post_Type::is_usable_template()` centralizes that eligibility rule across services and multilingual adapters.
- `Template_Status_UI` hides status badges, date status indicators, and status filter views in the admin list table, keeping `all`, `mine`, and `trash`.
- `Post_Type_Service` collects public post types excluding `attachment` and `pwts_template`, applies `pwts_public_post_types`, and centralizes `sanitize_post_type_names()` for meta registration, template normalization, and Polylang sync.
- `Template_Service` fetches usable `pwts_template` records in bounded 100-post paginated batches (`no_found_rows => true`, capped at 100 pages) ordered by `menu_order ASC, title ASC, ID ASC`, memoizes the result per request/scope with a non-persistent object cache token, and invalidates on template post mutations (`save_post_pwts_template`, `deleted_post`, `trashed_post`, `untrashed_post`, `transition_post_status`, `clean_post_cache`, `switch_blog`).

## Default Normalization and Clone Repair

`Template_Service::normalize_defaults_on_save()` runs on `save_post_pwts_template` at priority 20 to keep default-template assignments consistent across saves and post-cloning plugins:

- Reads all `_pwts_default_post_types` meta rows (`get_post_meta(..., false)`), keeps index `0` as canonical, and intersects it with `_pwts_assigned_post_types`.
- Avoids inserting an empty `_pwts_default_post_types` row when none existed.
- Collapses duplicate rows produced by cloning tools down to one unique row.
- Removes newly claimed default post types from all other `pwts_template` posts (skipping sibling translation IDs of the saved template) so each post type has at most one default template group.

## Template Resolution Order

`Template_Service` resolves the active template for a target post using the first match below (reading type defaults and first-assigned fallback from one `get_templates_for_post_type()` lookup), then passes the ID through `pwts_resolved_template_id`:

1. Explicit block `templateId > 0` (translated to the target language when linked multilingual mode applies) if assigned to the target post type.
2. Target post's `_pwts_default_template_id > 0` (translated when applicable) if assigned to the target post type.
3. A template whose `_pwts_default_post_types` matches the target post type.
4. The first assigned template ordered by `menu_order ASC, title ASC, ID ASC`.
5. `0` when no usable assigned template exists.

## Rendering Pipeline and Security Boundaries

- Recursion guard: `Teaser_Renderer` limits teaser nesting depth to `5` (`render_depth >= 5` stops depth 6+ and returns `''` on the frontend or `.pwts-teaser-notice--error` in editor previews). `pwts/teaser` is removed from the `pwts_template` editor inserter via `allowed_block_types_all` (priority 100), and `Teaser_Block::render_callback()` always executes with `$is_preview = false`.
- Readability gate: target posts must be `publish` and `is_post_publicly_viewable()`, or the current user must satisfy `current_user_can('read_post', $post->ID)`. Unreadable targets render `''` on the frontend and during public REST block rendering.
- Context swap: global `$post` and `setup_postdata()` are swapped inside a `try...finally` block. `render_block_context` uses a per-call closure, while priority-1 filters on `the_title`, `get_the_excerpt`, and `post_thumbnail_id` attach on entering depth `1` and detach only when exiting back to depth `0` so outer overrides stay active after nested teasers finish (`_pwts_image_override_id > 0` overrides the thumbnail; `0` falls back to the post's featured image).
- Placeholders and wrapper: `%title%` (`esc_html`), `%excerpt%` (`esc_html`), and `%link%` (`esc_url`) are replaced after `render_block()` and before `pwts_teaser_rendered_content`. The wrapper adds `data-pwts-teaser`, `data-pwts-post-id`, and `data-pwts-template-id`. When `_pwts_whole_clickable` is true, inner HTML is wrapped in `<a class="pwts-teaser__link" href="...">` without stripping nested links.
- Capability enforcement: meta writes require `edit_post`; REST routes (`pwts/v1`) require `edit_posts`, check `read_post` on `post_id` / `postId` and `contextPostId`, and scope `search_posts()` post statuses by `edit_others_posts` / `read_private_posts` (plus an author-scoped query for the caller's own non-public posts); Abilities (`presswow-teasersystem`) require `edit_posts` with `read_post` checked on `context_post_id` and `post_id` in `resolve-template`.

## Multilingual Integration

`Multilingual_Integration` prioritizes PressWOW Multi-Language (`pwmlang_get_post_translations`) over Polylang (`pll_get_post_translations`), falling back to `'none'`:

- In linked mode, template and target post IDs resolve via `pwmlang_*` or `pll_*`, falling back to the stored ID if a translated target is unreadable or a translated template is missing, trashed, or `auto-draft`.
- When `pwmlang_with_all_languages()` is denied under guarded scope, the callback runs once under the normal request language filter.
- `pwts_assigned_post_types` and `pwts_default_post_types` are registered on `pwmlang_post_fields` (`copy`/`link`).
- `Polylang_Integration` hooks `plugins_loaded` at priority `0` (before Polylang priority `1`), excludes `pwts_template` from `pll_get_post_types` when `$is_settings` is true or PressWOW Multi-Language is active, checks optional Polylang functions consistently via `$this->has_function()`, and synchronizes template metadata on `wp_after_insert_post` at priority `30`.

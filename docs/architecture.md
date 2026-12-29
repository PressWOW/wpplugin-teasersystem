# PressWOW Teaser System Architecture

## Runtime and Asset Shape

`presswow-teasersystem` is a self-contained plugin under the `PressWOW\TeaserSystem` namespace targeting PHP 8.5 and WordPress 7.2, with Update URI `https://console.presswow.com/plugins/presswow-teasersystem`.

- Constants: `PWTS_VERSION`, `PWTS_FILE`, `PWTS_PATH`, `PWTS_URL`, and `PWTS_BASENAME`.
- Entry file and lifecycle: `presswow-teasersystem.php` binds boot and Console update checks via `Plugin_Kernel::register_hooks()` and passes `( null, null )` to `Plugin_Kernel::register_lifecycle_hooks()` (`pwts_template` uses `'rewrite' => false` and the plugin registers no cron hooks). `uninstall.php` checks `WP_UNINSTALL_PLUGIN`, handles Multisite via `get_sites()`, deletes all `pwts_template` posts in bounded 100-post batches across all statuses, and removes all seven `_pwts_*` meta keys.
- Request audiences and container: `Plugin::init()` is idempotent (`$initialized`), resolves services through a lazy service map, wires shared services on `plugins_loaded` without calling `load_plugin_textdomain()` (no `.mo` files ship), wires admin services (`Template_Status_UI`, `Editor_Assets`) only when `is_admin()`, defers `Teaser_Controller::register_routes()` to `rest_api_init` at priority `5`, and defers `Abilities_Registrar` to `wp_abilities_api_categories_init` and `wp_abilities_api_init`. `Plugin::get_service()` returns `null` before initialization and never re-registers hooks.
- Options: zero-option plugin with no `wp_options` settings or `Settings_Repository`; all configuration is stored in template CPT metadata and per-post metadata.
- Browser assets and Gutenberg styling: editor script/styles (`assets/js/editor.js`, `assets/css/editor.css`) and block script/styles (`blocks/teaser/index.js`, `blocks/teaser/editor.css`, `blocks/teaser/teaser.css`) are static files. `Editor_Assets` gates `wp_enqueue_media()` to eligible public post edit screens for users with `upload_files`, registers `pwts-editor` with deferred loading, `wp_set_script_translations()`, and inline `window.pwtsEditorConfig`. `assets/js/editor.js` uses inline `config.postTypes` without a mount `/post-types` request and batches `setMeta` in a single dispatch when unchecking an assigned post type. `blocks/teaser/index.js` reads numeric `contextPostId` reactively via `useSelect`, parallelizes `POST /preview` with `GET /search-posts` on mount when `postId > 0`, and includes `url` in optimistic post selection. Frontend `blocks/teaser/teaser.css` scopes zero-specificity defaults and public `--pwts-focus-*` tokens under `:where(.pwts-teaser)` / `:where(.pwts-teaser__link)`; editor CSS (`assets/css/editor.css`, `blocks/teaser/editor.css`) uses WP 7.2 `--wpds-*` tokens directly (keeping a fallback only on `--wp-admin-theme-color`) and styles `.pwts-teaser-notice*` in `blocks/teaser/editor.css`. A monochrome 24x24 SVG icon is used across the block, block category, and editor plugin.

## Template CPT and Eligibility Rules

- `Teaser_Template_Post_Type` registers `pwts_template` (`public => false`, `show_ui => true`, `show_in_rest => true`, `rest_base => 'pwts_template'`, `rewrite => false`, `supports => ['title', 'editor', 'revisions', 'custom-fields', 'page-attributes', 'multilanguage']`).
- Saved `pwts_template` posts remain usable across `publish`, `draft`, `pending`, `future`, and `private`. Only `trash`, `auto-draft`, and `inherit` are excluded via `Teaser_Template_Post_Type::EXCLUDED_TEMPLATE_STATUSES`, centralized in `is_usable_post()` / `is_usable_template()`.
- `Template_Status_UI` hides status badges, date status indicators, and status filter views in the admin list table, keeping `all`, `mine`, and `trash`.
- `Post_Type_Service` collects public post types excluding `attachment` and `pwts_template`, applies `pwts_public_post_types`, and provides `sanitize_post_type_names()` and `filter_post_type_names()` so callers can validate against a precomputed allowed list inside loops.
- `Template_Service` fetches usable `pwts_template` records in bounded 100-post paginated batches (`no_found_rows => true`, capped at 100 pages) ordered by `menu_order ASC, title ASC, ID ASC`, memoizes them keyed by template ID per request/scope (blog, user, multilingual provider, active language) with a non-persistent object cache token, reuses precomputed allowed post types and skips per-template translation calls when `pwts_template` is not in linked mode, and invalidates via `invalidate_template_cache()` / `maybe_invalidate_template_cache()` on `save_post_pwts_template`, `deleted_post`, `trashed_post`, `untrashed_post`, `transition_post_status`, `clean_post_cache`, and `switch_blog`.

## Default Normalization and Clone Repair

`Template_Service::normalize_defaults_on_save()` runs on `save_post_pwts_template` at priority 20 to keep default-template assignments consistent across saves and post-cloning plugins:

- Reads all `_pwts_default_post_types` meta rows (`get_post_meta(..., false)`), keeps index `0` as canonical, and intersects it with `_pwts_assigned_post_types`.
- Avoids inserting an empty `_pwts_default_post_types` row when none existed, and skips no-op `update_post_meta()` writes when the single stored row already equals the normalized defaults.
- Collapses duplicate rows produced by cloning tools down to one unique row.
- Removes newly claimed default post types from all other `pwts_template` posts (skipping sibling translation IDs of the saved template) so each post type has at most one default template group.

## Template Resolution Order

`Template_Service` resolves the active template for a target post using the first match below (scanning matching templates lazily without formatting when no `pwts_templates_for_post_type` filter is attached, or using `get_templates_for_post_type()` when filtered), then passes the ID through `pwts_resolved_template_id`:

1. Explicit block `templateId > 0` (translated to the target language when linked multilingual mode applies) if assigned to the target post type.
2. Target post's `_pwts_default_template_id > 0` (translated when applicable) if assigned to the target post type.
3. A template whose `_pwts_default_post_types` matches the target post type.
4. The first assigned template ordered by `menu_order ASC, title ASC, ID ASC`.
5. `0` when no usable assigned template exists.

## Rendering Pipeline and Security Boundaries

- Recursion guard: `Teaser_Renderer` limits teaser nesting depth to `5` (`render_depth >= 5` stops depth 6+ and returns `''` on the frontend or `.pwts-teaser-notice--error` in editor previews). `pwts/teaser` is removed from the `pwts_template` editor inserter via `allowed_block_types_all` (priority 100), and `Teaser_Block::render_callback()` always executes with `$is_preview = false`.
- Readability gate: target posts must be `publish` and `is_post_publicly_viewable()`, or the current user must satisfy `current_user_can('read_post', $post->ID)`. Unreadable targets render `''` on the frontend and during public REST block rendering.
- Context swap and block parsing: global `$post` and `setup_postdata()` are swapped inside a `try...finally` block. `Teaser_Renderer` memoizes `parse_blocks( $template->post_content )` per template ID (invalidated on content change) to avoid re-parsing the same template across repeated teasers. `render_block_context` uses a per-call closure, while priority-1 filters on `the_title`, `get_the_excerpt`, and `post_thumbnail_id` attach on entering depth `1` and detach only when exiting back to depth `0` so outer overrides stay active after nested teasers finish (`_pwts_image_override_id > 0` overrides the thumbnail; `0` falls back to the post's featured image).
- Placeholders and wrapper: `%title%` (`esc_html`), `%excerpt%` (`esc_html`), and `%link%` (`esc_url`) are computed lazily only for placeholders present in rendered content, after `render_block()` and before `pwts_teaser_rendered_content`. The wrapper adds `data-pwts-teaser`, `data-pwts-post-id`, and `data-pwts-template-id`. When `_pwts_whole_clickable` is true, inner HTML is wrapped in `<a class="pwts-teaser__link" href="...">` without stripping nested links.
- Capability enforcement: meta writes require `edit_post`; REST routes (`pwts/v1`) require `edit_posts`, check `read_post` on `post_id` / `postId` and `contextPostId`, and scope `search_posts()` post statuses by `edit_others_posts` / `read_private_posts` (plus an author-scoped query for the caller's own non-public posts); Abilities (`presswow-teasersystem`) require `edit_posts` with `read_post` checked on `context_post_id` in `list-templates` and on `post_id` in `resolve-template`.

## Multilingual Integration

`Multilingual_Integration` detects PressWOW Multi-Language (`pwmlang_get_post_translations`) via direct `function_exists()` checks and falls back to `'none'`:

- In linked mode, template and target post IDs resolve via `pwmlang_*`, falling back to the stored ID if a translated target is unreadable or a translated template is missing, trashed, or `auto-draft`.
- When `pwmlang_with_all_languages()` is denied under guarded scope, the callback runs once under the normal request language filter.
- `pwts_assigned_post_types` and `pwts_default_post_types` are registered on `pwmlang_post_fields` (`copy`/`link`).

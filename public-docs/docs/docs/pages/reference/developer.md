---
# docs-prior-knowledge: Experienced WordPress developer or agent integrating through the WordPress Abilities API, REST API, PHP filters, or wp-config.php.
# docs-task: Look up every public programmatic interface, schema, hook, constant, identifier, and storage or caching detail in PressWOW Teaser System.
# docs-goal: Integrate with, automate, or extend PressWOW Teaser System reliably using documented public contracts.
# docs-scope: WordPress Abilities API category and abilities with schemas and WP_Error codes, pwts/v1 and wp/v2/pwts_template REST API endpoints, PHP filters with runnable examples, WP-CLI note, wp-config.php and plugin constants, public post type and meta key identifiers, and storage, caching, default normalization, and uninstall internals.
# docs-out-of-scope: End-user UI walkthroughs (link to Guides) or private internal PHP service classes.
title: Developer reference
order: 40
seo:
  description: Developer reference for PressWOW Teaser System covering the WordPress Abilities API, REST API endpoints, PHP filters, constants, meta keys, and storage internals.
---

PressWOW Teaser System exposes read-only WordPress Abilities API entries, editor REST endpoints under `pwts/v1`, core REST access for teaser templates, four PHP filters, and public post type and meta identifiers. For WordPress Admin and Gutenberg workflows, see [Teaser templates](./teaser-templates.md), [Post overrides and template resolution](./post-overrides-and-resolution.md), and the [Teaser block reference](./blocks/teaser.md).

## WordPress Abilities API

PressWOW Teaser System registers one ability category and two read-only abilities through the WordPress Abilities API. Both abilities are public and exposed over the WordPress Abilities REST API.

### Category and shared metadata

The following table lists the category and metadata shared by both registered abilities.

| Property | Value |
| --- | --- |
| Category slug | `presswow-teasersystem` |
| Category label | `PressWOW Teaser System` |
| Category description | `Read-only abilities for listing teaser templates and resolving template assignments.` |
| `required_capabilities` | `["edit_posts"]` |
| `meta.annotations.readonly` | `true` |
| `meta.annotations.destructive` | `false` |
| `meta.annotations.idempotent` | `true` |
| `meta.public` | `true` |
| `meta.show_in_rest` | `true` |

Both abilities enforce per-post `read_post` checks in addition to `edit_posts` whenever an input specifies an existing post ID.

### `presswow-teasersystem/list-templates`

Returns usable teaser templates, optionally filtered to one eligible public post type.

The following table summarizes the metadata and permission rules for `presswow-teasersystem/list-templates`.

| Property | Value |
| --- | --- |
| Label | `List teaser templates` |
| Description | `Return usable teaser templates, optionally filtered to a public post type.` |
| Permission check | Requires `edit_posts`. When `context_post_id` is greater than `0` and matches an existing post, also requires `read_post` for that post. |

The following table defines the input schema (`type: object`, `additionalProperties: false`, default `{}`).

| Property | Type | Required | Constraints | Description |
| --- | --- | --- | --- | --- |
| `post_type` | `string` | No | Sanitized with `sanitize_key()` | Eligible public post type slug used to filter assigned templates. Omit or pass an empty string to return all usable templates. |
| `context_post_id` | `integer` | No | `minimum: 0` | Readable context post ID used for language preference when filtering by `post_type`. |

The output schema is an object (`additionalProperties: false`) with one required property, `templates`, which contains an array of template objects. Every property in the following table is required on each template object.

| Property | Type | Description |
| --- | --- | --- |
| `id` | `integer` | Template post ID. |
| `title` | `string` | Template title, falling back to `Untitled template <id>` when empty. |
| `assigned_post_types` | `string[]` | Eligible public post type slugs assigned to the template. |
| `default_post_types` | `string[]` | Eligible public post type slugs where the template is the default. |
| `whole_clickable` | `boolean` | Whether the rendered teaser wraps its body in a link to the target post. |
| `translation_ids` | `integer[]` | Linked translation post IDs for the template, or `[id]` when linked multilingual mode is inactive. |

The following table lists the `WP_Error` codes returned by `presswow-teasersystem/list-templates`.

| Error code | HTTP status | Condition |
| --- | --- | --- |
| `presswow_teasersystem_post_not_found` | `404` | `context_post_id` is greater than `0` and does not match an existing post. |
| `presswow_teasersystem_invalid_post_type` | `400` | `post_type` is non-empty and is not an eligible public post type. |

### `presswow-teasersystem/resolve-template`

Resolves the effective teaser template ID for a target post using the standard template resolution order.

The following table summarizes the metadata and permission rules for `presswow-teasersystem/resolve-template`.

| Property | Value |
| --- | --- |
| Label | `Resolve teaser template` |
| Description | `Resolve the effective teaser template ID for a target post.` |
| Permission check | Requires `edit_posts`, a positive `post_id`, and `read_post` for that post when it exists. |

The following table defines the input schema (`type: object`, `additionalProperties: false`).

| Property | Type | Required | Constraints | Description |
| --- | --- | --- | --- | --- |
| `post_id` | `integer` | Yes | `minimum: 1` | Target post ID to resolve a template for. |
| `explicit_template_id` | `integer` | No | `minimum: 0`, default `0` | Optional explicit teaser template ID from a block override. |

The output schema is an object (`additionalProperties: false`) with all three properties in the following table required.

| Property | Type | Description |
| --- | --- | --- |
| `post_id` | `integer` | Resolved target post ID. |
| `template_id` | `integer` | Effective teaser template ID, or `0` when no template resolves. |
| `resolved` | `boolean` | `true` when `template_id` is greater than `0`; otherwise `false`. |

The following table lists the `WP_Error` codes returned by `presswow-teasersystem/resolve-template`.

| Error code | HTTP status | Condition |
| --- | --- | --- |
| `presswow_teasersystem_post_not_found` | `404` | `post_id` does not match an existing post. |
| `presswow_teasersystem_invalid_post_type` | `400` | The target post belongs to a post type that is not eligible for teaser templates. |

### Abilities API examples

The following PHP snippet calls both abilities for a target post. Replace `42` with a readable post ID on your site.

```php
<?php
$list_ability = wp_get_ability( 'presswow-teasersystem/list-templates' );
if ( null !== $list_ability ) {
	$templates = $list_ability->execute(
		array(
			'post_type' => 'post',
		)
	);
}

$resolve_ability = wp_get_ability( 'presswow-teasersystem/resolve-template' );
if ( null !== $resolve_ability ) {
	$resolution = $resolve_ability->execute(
		array(
			'post_id'              => 42,
			'explicit_template_id' => 0,
		)
	);
}
```

Because both abilities declare `readonly: true`, invoke them over the WordPress Abilities REST API with `GET`. The following commands call both endpoints with WordPress Application Password credentials stored in environment variables. Replace `example.com` with your site domain and `42` with a readable post ID.

```bash
curl -sS -G \
  -u "$WP_USER:$WP_APP_PASSWORD" \
  --data-urlencode "input[post_type]=post" \
  "https://example.com/wp-json/wp-abilities/v1/abilities/presswow-teasersystem/list-templates/run"

curl -sS -G \
  -u "$WP_USER:$WP_APP_PASSWORD" \
  --data-urlencode "input[post_id]=42" \
  "https://example.com/wp-json/wp-abilities/v1/abilities/presswow-teasersystem/resolve-template/run"
```

## REST API endpoints

PressWOW Teaser System registers four authenticated endpoints under the `pwts/v1` namespace for editor controls and previews, and exposes the `pwts_template` post type through the core `wp/v2` namespace.

Every `pwts/v1` endpoint requires `edit_posts` in its route permission callback. Endpoints that accept a post ID also verify `read_post` on each supplied post.

### `GET /wp-json/pwts/v1/post-types`

Returns eligible public post types for template assignment and post selection.

- **Parameters:** None.
- **Response:** JSON array of objects, each containing `name` (`string` post type slug) and `label` (`string` singular label, falling back to the post type label).

### `GET /wp-json/pwts/v1/templates`

Returns usable teaser templates, optionally filtered to an eligible public post type and language context.

The following table lists the accepted query parameters.

| Parameter | Type | Required | Default | Constraints and behavior |
| --- | --- | --- | --- | --- |
| `post_type` | `string` | No | `""` | Sanitized with `sanitize_key()`. When empty, returns all usable templates. |
| `post_id` | `integer` | No | `0` | `minimum: 0`, sanitized with `absint()`. Requires `read_post` when greater than `0`. |
| `contextPostId` | `integer` | No | `0` | `minimum: 0`, sanitized with `absint()`. Requires `read_post` when greater than `0`. |

When both `post_id` and `contextPostId` are positive and PressWOW Multi-Language resolves a readable translated target post for `contextPostId`, the endpoint uses that translated post ID as the effective language context.

The response is a JSON array of template objects with camelCase keys: `id` (`integer`), `title` (`string`), `assignedPostTypes` (`string[]`), `defaultPostTypes` (`string[]`), `wholeClickable` (`boolean`), and `translationIds` (`integer[]`).

The following table lists the error responses for `GET /wp-json/pwts/v1/templates`.

| Error code | HTTP status | Condition |
| --- | --- | --- |
| `cannot_read_post` | `403` | `post_id` is greater than `0` and the current user cannot read that post. |
| `cannot_read_context_post` | `403` | `contextPostId` is greater than `0` and the current user cannot read that post. |
| `invalid_post_type` | `400` | `post_type` is non-empty and is not an eligible public post type. |

### `GET /wp-json/pwts/v1/search-posts`

Searches eligible public posts across languages or looks up one selected post by ID. The Gutenberg **Teaser** block uses WordPress core search in its post picker and calls this endpoint with `post_id` to resolve metadata for the currently selected post.

The following table lists the accepted query parameters.

| Parameter | Type | Required | Default | Constraints and behavior |
| --- | --- | --- | --- | --- |
| `search` | `string` | No | `""` | Sanitized with `sanitize_text_field()`. Ignored when `post_id` is greater than `0`. |
| `post_id` | `integer` | No | `0` | `minimum: 0`, sanitized with `absint()`. Returns a one-element array if readable and eligible, or `[]` otherwise. |

When `post_id` is `0`, the endpoint searches across all eligible public post types (and across all languages when PressWOW Multi-Language is active), returning up to 20 readable posts sorted by `date DESC` and `ID DESC`. The query includes published posts for all accounts with `edit_posts`. Viewing `draft`, `pending`, and `future` posts from other authors requires `edit_others_posts`, and viewing `private` posts from other authors requires `read_private_posts`. For statuses the authenticated account cannot view globally, the query includes only posts authored by that account.

The response is a JSON array of objects with the following keys: `id` (`integer`), `title` (`string`), `url` (`string`), `postType` (`string`), `postTypeLabel` (`string`), `status` (`string`), and `statusLabel` (`string`).

### `POST /wp-json/pwts/v1/preview`

Renders a live teaser preview HTML string for a target post in preview mode.

The following table lists the accepted JSON body or request parameters.

| Parameter | Type | Required | Default | Constraints and behavior |
| --- | --- | --- | --- | --- |
| `postId` | `integer` | Yes | - | `minimum: 0`, sanitized with `absint()`. Target post ID to render. |
| `templateId` | `integer` | No | `0` | `minimum: 0`, sanitized with `absint()`. Explicit teaser template ID, or `0` for automatic resolution. |
| `contextPostId` | `integer` | No | `0` | `minimum: 0`, sanitized with `absint()`. Context post ID used for multilingual target resolution. |

The response is a JSON object with one property, `html` (`string`). Because this endpoint renders in preview mode, missing template assignments, empty templates, unreadable posts, or recursion-depth overflow return a `.pwts-teaser-notice--error` HTML notice inside `html` instead of an empty string.

The following table lists the error responses for `POST /wp-json/pwts/v1/preview`.

| Error code | HTTP status | Condition |
| --- | --- | --- |
| `missing_post` | `404` | `postId` does not match an existing post. |
| `cannot_read_post` | `403` | The current user cannot read `postId`. |
| `cannot_read_context_post` | `403` | `contextPostId` is greater than `0` and the current user cannot read that post. |

### REST API examples

The following commands query templates for `post` and request a rendered teaser preview. Replace `example.com` with your site domain and `42` with a readable post ID.

```bash
curl -sS -G \
  -u "$WP_USER:$WP_APP_PASSWORD" \
  --data-urlencode "post_type=post" \
  "https://example.com/wp-json/pwts/v1/templates"

curl -sS -X POST \
  -u "$WP_USER:$WP_APP_PASSWORD" \
  -H "Content-Type: application/json" \
  -d '{"postId": 42, "templateId": 0, "contextPostId": 0}' \
  "https://example.com/wp-json/pwts/v1/preview"
```

### Core template endpoint (`wp/v2/pwts_template`)

Teaser templates are exposed through the core WordPress REST API at `/wp-json/wp/v2/pwts_template`. Use this endpoint to create, read, update, or delete templates and to read or write template meta (`_pwts_assigned_post_types`, `_pwts_default_post_types`, and `_pwts_whole_clickable`) inside the `meta` object. Standard WordPress post capabilities apply.

## PHP filters

PressWOW Teaser System provides four PHP filters. The plugin registers no public PHP action hooks and no global PHP helper functions.

### `pwts_public_post_types`

Filters the map of public post types eligible for teaser templates, per-post teaser overrides, and post search.

- **Signature:** `apply_filters( 'pwts_public_post_types', array $post_types ): array`.
- **Return value:** `array<string, WP_Post_Type>`. Non-array return values fall back to the unfiltered map, and the plugin discards entries that are not string-keyed `WP_Post_Type` instances.
- **Execution timing:** Runs whenever eligible post types are resolved, including post meta registration on `init` (priority `20`), editor script localization, PressWOW Bulk Edit field registration, REST endpoints, Abilities API callbacks, and template resolution.

The following table describes the filter parameter.

| Parameter | Type | Description |
| --- | --- | --- |
| `$post_types` | `array<string, WP_Post_Type>` | Public post type objects keyed by slug, after `attachment` and `pwts_template` are removed. |

The following example removes a custom `landing_page` post type from teaser eligibility. Replace `landing_page` with your post type slug.

```php
<?php
add_filter(
	'pwts_public_post_types',
	static function ( array $post_types ): array {
		unset( $post_types['landing_page'] );
		return $post_types;
	}
);
```

### `pwts_templates_for_post_type`

Filters the formatted list of usable teaser templates assigned to a post type.

- **Signature:** `apply_filters( 'pwts_templates_for_post_type', array $templates, string $post_type, int $context_post_id ): array`.
- **Return value:** `array<int, array<string, mixed>>`. Non-array return values fall back to `$templates`, and returned arrays are re-indexed with `array_values()`.
- **Execution timing:** Runs when `GET /wp-json/pwts/v1/templates` or `presswow-teasersystem/list-templates` filters by post type, and during automatic template resolution whenever at least one callback is attached to this filter.

The following table describes the filter parameters.

| Parameter | Type | Description |
| --- | --- | --- |
| `$templates` | `array<int, array<string, mixed>>` | Template records with keys `id`, `title`, `assignedPostTypes`, `defaultPostTypes`, `wholeClickable`, and `translationIds`, sorted by `menu_order ASC`, `title ASC`, `ID ASC`. |
| `$post_type` | `string` | Target eligible public post type slug. |
| `$context_post_id` | `int` | Context post ID used for language preference, or `0` when omitted. |

The following example excludes template ID `12` from choices for the `page` post type. Replace `12` and `page` with your template ID and post type slug.

```php
<?php
add_filter(
	'pwts_templates_for_post_type',
	static function ( array $templates, string $post_type, int $context_post_id ): array {
		unset( $context_post_id );
		if ( 'page' !== $post_type ) {
			return $templates;
		}
		return array_values(
			array_filter(
				$templates,
				static fn( array $template ): bool => 12 !== (int) ( $template['id'] ?? 0 )
			)
		);
	},
	10,
	3
);
```

### `pwts_resolved_template_id`

Filters the final teaser template ID resolved for a target post.

- **Signature:** `apply_filters( 'pwts_resolved_template_id', int $resolved, int $post_id, int $explicit_template_id ): int`.
- **Return value:** `int` (sanitized with `absint()`).
- **Execution timing:** Runs at the end of template resolution for eligible public post types during teaser rendering and inside `presswow-teasersystem/resolve-template`.

The following table describes the filter parameters.

| Parameter | Type | Description |
| --- | --- | --- |
| `$resolved` | `int` | Resolved teaser template ID, or `0` when no template matches. |
| `$post_id` | `int` | Target post ID. |
| `$explicit_template_id` | `int` | Explicit block `templateId` attribute, or `0` for automatic resolution. |

The following example forces template ID `25` for posts in the `featured` category when the block specifies no explicit template. Replace `featured` and `25` with your category slug and template ID.

```php
<?php
add_filter(
	'pwts_resolved_template_id',
	static function ( int $resolved, int $post_id, int $explicit_template_id ): int {
		if ( 0 === $explicit_template_id && has_category( 'featured', $post_id ) ) {
			return 25;
		}
		return $resolved;
	},
	10,
	3
);
```

### `pwts_teaser_rendered_content`

Filters the rendered template block HTML after placeholder replacement (`%title%`, `%excerpt%`, `%link%`) and before the renderer adds the outer `.pwts-teaser` wrapper `<div>` and optional `.pwts-teaser__link` anchor.

- **Signature:** `apply_filters( 'pwts_teaser_rendered_content', string $content, WP_Post $post, WP_Post $template ): string`.
- **Return value:** `string`. Non-string return values fall back to `$content`. If the trimmed result is empty, the renderer treats the teaser as empty output.
- **Execution timing:** Runs during both frontend rendering and editor preview requests.

The following table describes the filter parameters.

| Parameter | Type | Description |
| --- | --- | --- |
| `$content` | `string` | Rendered teaser inner HTML. |
| `$post` | `WP_Post` | Target post being teased (after multilingual target resolution). |
| `$template` | `WP_Post` | Teaser template post. |

The following example appends a reading-time badge to rendered teasers for posts.

```php
<?php
add_filter(
	'pwts_teaser_rendered_content',
	static function ( string $content, WP_Post $post, WP_Post $template ): string {
		unset( $template );
		if ( 'post' !== $post->post_type ) {
			return $content;
		}
		$words   = str_word_count( wp_strip_all_tags( $post->post_content ) );
		$minutes = max( 1, (int) ceil( $words / 200 ) );
		return $content . sprintf( '<p class="pwts-reading-time">%d min read</p>', $minutes );
	},
	10,
	3
);
```

## WP-CLI

PressWOW Teaser System registers no custom WP-CLI commands. Because teaser templates use a standard custom post type (`pwts_template`) and the plugin stores all settings in post meta, core `wp post` and `wp post meta` commands manage them directly.

The following commands list teaser templates and inspect the assigned post types of template ID `15`. Replace `15` with a template post ID on your site.

```bash
wp post list --post_type=pwts_template --fields=ID,post_title,post_status,menu_order
wp post meta get 15 _pwts_assigned_post_types
```

## Configuration and runtime constants

PressWOW Teaser System reads two optional `wp-config.php` constants for automated updates and defines five read-only runtime constants when loaded.

### Optional `wp-config.php` update constants

If you want WordPress to check for and install automated plugin updates from `https://console.presswow.com`, define `PW_CONSOLE_USER` and `PW_CONSOLE_LICENSE` in `wp-config.php`. Both constants are optional; the plugin operates without them when updated manually.

The following table describes the optional update constants.

| Constant | Type | Purpose |
| --- | --- | --- |
| `PW_CONSOLE_USER` | `string` | Optional PressWOW Console account identifier sent with HTTP Basic authentication. |
| `PW_CONSOLE_LICENSE` | `string` | Optional PressWOW Console license key paired with `PW_CONSOLE_USER`. |

The following snippet shows how to define both constants in `wp-config.php`. Replace the placeholder values with your PressWOW Console credentials.

```php
<?php
define( 'PW_CONSOLE_USER', 'your-console-user' );
define( 'PW_CONSOLE_LICENSE', 'your-console-license-key' );
```

The updater registers only in WordPress Admin, WP-Cron, or WP-CLI. Before WordPress installs a downloaded package, the updater verifies that the package URL matches the cached update offer from `https://console.presswow.com` and validates the downloaded archive against its SHA-256 digest.

### Read-only plugin constants

PressWOW Teaser System defines the following constants in its main plugin file.

| Constant | Type | Value |
| --- | --- | --- |
| `PWTS_VERSION` | `string` | Installed plugin version string. |
| `PWTS_FILE` | `string` | Absolute file system path to `presswow-teasersystem.php`. |
| `PWTS_PATH` | `string` | Trailing-slashed plugin directory path (`plugin_dir_path()`). |
| `PWTS_URL` | `string` | Trailing-slashed plugin directory URL (`plugin_dir_url()`). |
| `PWTS_BASENAME` | `string` | Plugin basename (`plugin_basename()`). |

## Public identifiers

Use the identifiers in this section when building themes, companion plugins, REST integrations, or custom styling.

### Post type and Gutenberg block

The following table summarizes the registered post type, block, and block category.

| Identifier | Kind | Details |
| --- | --- | --- |
| `pwts_template` | Custom post type | Non-public (`public: false`, `publicly_queryable: false`, `exclude_from_search: true`), `show_ui: true`, `show_in_rest: true` (`wp/v2/pwts_template`), `capability_type: post`, `map_meta_cap: true`, `menu_position: 26`. Supports `title`, `editor`, `revisions`, `custom-fields`, `page-attributes`, and `multilanguage`. Excluded statuses: `trash`, `auto-draft`, `inherit`. |
| `pwts/teaser` | Gutenberg block | `apiVersion: 3`, attributes `postId` (`integer`, default `0`) and `templateId` (`integer`, default `0`), supports `anchor`, `align`, and disables `html`. Excluded from the block inserter when editing `pwts_template` posts. |
| `pwts` | Block category | Registered as **Teasers**. |

### Post meta keys

All seven post meta keys are registered on `init` (priority `20`) with `single: true`, `show_in_rest` enabled, and an authorization callback requiring `edit_post` for the target post ID.

The following table documents every `_pwts_*` meta key.

| Meta key | Post types | Type | Default | Sanitizer | REST schema |
| --- | --- | --- | --- | --- | --- |
| `_pwts_assigned_post_types` | `pwts_template` | `array` | `[]` | Filters to eligible public post type slugs | `array` of `string` |
| `_pwts_default_post_types` | `pwts_template` | `array` | `[]` | Filters to eligible public post type slugs | `array` of `string` |
| `_pwts_whole_clickable` | `pwts_template` | `boolean` | `false` | Boolean cast | `boolean` |
| `_pwts_default_template_id` | Eligible public post types | `integer` | `0` | `absint()` | `integer` |
| `_pwts_title_override` | Eligible public post types | `string` | `""` | `sanitize_text_field()` | `string` |
| `_pwts_excerpt_override` | Eligible public post types | `string` | `""` | `sanitize_textarea_field()` | `string` |
| `_pwts_image_override_id` | Eligible public post types | `integer` | `0` | `absint()` | `integer` |

### Integration field keys

When companion PressWOW plugins are active, PressWOW Teaser System registers the following integration fields.

| Integration | Hook | Field keys | Details |
| --- | --- | --- | --- |
| PressWOW Multi-Language | `pwmlang_post_fields` | `pwts_assigned_post_types`, `pwts_default_post_types` | Registered for `pwts_template` with `storage: post_meta`, `copy: true`, `link: true`, and an array validator. Map to `_pwts_assigned_post_types` and `_pwts_default_post_types`. |
| PressWOW Bulk Edit | `pwbulk_register_fields` | `_pwts_title_override` (`text`), `_pwts_excerpt_override` (`textarea`) | Registered when `PWBULK_VERSION` is defined, with `field_type: meta` and `default: false` (hidden column by default) across all eligible public post types. |

### Frontend markup and CSS custom properties

Every rendered teaser wraps its template output in a `<div>` element with the following classes, data attributes, and zero-specificity `:where()` CSS custom properties.

| Selector or token | Default or format | Purpose |
| --- | --- | --- |
| `.pwts-teaser` | Wrapper class | Root container class merged with WordPress block wrapper attributes. |
| `data-pwts-teaser` | Boolean attribute | Marks a rendered teaser container. |
| `data-pwts-post-id` | Target post ID (`integer`) | Identifies the teased post rendered inside the wrapper. |
| `data-pwts-template-id` | Template post ID (`integer`) | Identifies the teaser template used to render the wrapper. |
| `.pwts-teaser__link` | `<a class="pwts-teaser__link" href="...">` | Wraps inner content when `_pwts_whole_clickable` is `true`. |
| `.pwts-teaser-notice--error` | `<div class="pwts-teaser-notice pwts-teaser-notice--error">` | Error notice markup emitted only in editor preview mode. |
| `--pwts-focus-color` | `currentcolor` | Outline color for `:focus-visible` on `.pwts-teaser__link`. |
| `--pwts-focus-width` | `2px` | Outline width for `:focus-visible` on `.pwts-teaser__link`. |
| `--pwts-focus-offset` | `3px` | Outline offset for `:focus-visible` on `.pwts-teaser__link`. |
| `--pwts-focus-radius` | `4px` | Border radius for `:focus-visible` on `.pwts-teaser__link`. |

## Storage, caching, and uninstall internals

PressWOW Teaser System stores all data inside standard WordPress post tables and cleans up its records on uninstall.

### Storage and `wp_options`

The plugin writes zero rows to `wp_options` and creates no custom database tables. The plugin stores all teaser templates as `pwts_template` posts and keeps all template and post settings in the seven `_pwts_*` post meta keys.

### Request-scoped caching and template queries

Template lookups load all usable `pwts_template` posts (every registered post status except `trash`, `auto-draft`, and `inherit`) in paginated batches of 100, capped at 100 pages (10,000 templates maximum). Each query orders results by `menu_order ASC`, `title ASC`, `ID ASC` with `no_found_rows: true`, `update_post_meta_cache: true`, and `update_post_term_cache: false`.

The plugin caches the loaded template list in memory for each request and pairs it with a non-persistent WordPress object cache token (`all_templates_token` in cache group `pwts_runtime`, registered through `wp_cache_add_non_persistent_groups()`). The cache scope key combines the current blog ID, current user ID, active multilingual provider, and current language.

Cache invalidation runs on `save_post_pwts_template` (priority `10`), `switch_blog`, `deleted_post`, `trashed_post`, `untrashed_post`, `transition_post_status`, and `clean_post_cache` (filtered to `pwts_template` posts). The plugin also caches parsed template block arrays in memory for each request, keyed by template ID and template `post_content`.

### Default-template normalization and clone repair

On `save_post_pwts_template` (priority `20`, skipping autosaves and revisions), the plugin enforces two invariants:

1. **Subset and single-row repair:** The plugin intersects `_pwts_default_post_types` with `_pwts_assigned_post_types`. If duplicate `_pwts_default_post_types` meta rows exist (for example after a post-duplicating plugin clones meta rows), the plugin deletes the duplicates and stores one normalized row.
2. **Cross-template exclusivity:** The plugin removes any post type slug remaining in `_pwts_default_post_types` from `_pwts_default_post_types` on every other template, except linked translation siblings of the saved template in PressWOW Multi-Language.

### Recursion guard and rendering boundary

Teaser rendering tracks nesting depth and stops at depth `5`. During rendering, the plugin temporarily replaces global `$post`, calls `setup_postdata()`, injects `postId` and `postType` through `render_block_context` (priority `1`), and attaches `the_title`, `get_the_excerpt`, and `post_thumbnail_id` override filters at depth `1`. A `finally` block restores global `$post`, resets post data, and removes the temporary filters.

The `pwts/teaser` block `render_callback` always invokes rendering with preview mode disabled (`$is_preview = false`). On the frontend and in core REST responses, missing posts, unreadable posts, unassigned post types, empty templates, and recursion-depth overflow return an empty string (`""`). Only `POST /wp-json/pwts/v1/preview` enables preview mode to emit `.pwts-teaser-notice--error` markup.

### Uninstall cleanup

When you delete PressWOW Teaser System through WordPress, `uninstall.php` removes all plugin data:

1. Deletes every `pwts_template` post across all registered post statuses in batches of `100` using `wp_delete_post( $id, true )`.
2. Removes all seven `_pwts_*` meta keys across all post types using `delete_post_meta_by_key()`.

On Multisite installations, `uninstall.php` iterates over every site returned by `get_sites( array( 'fields' => 'ids', 'number' => 0 ) )` using `switch_to_blog()` and `restore_current_blog()` so each site is cleaned individually.

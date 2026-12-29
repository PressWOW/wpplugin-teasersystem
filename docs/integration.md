# PressWOW Teaser System Integration

## Plugin Identity

- Update URI: `https://console.presswow.com/plugins/presswow-teasersystem`
- Namespace: `PressWOW\TeaserSystem`
- Constants: `PWTS_VERSION`, `PWTS_FILE`, `PWTS_PATH`, `PWTS_URL`, `PWTS_BASENAME`

## Post Type and Metadata

- Custom post type: `pwts_template` (`show_in_rest => true`, `rest_base => 'pwts_template'`, `rewrite => false`).
- Template meta on `pwts_template` (REST-exposed, `edit_post` auth):
  - `_pwts_assigned_post_types` (`string[]`)
  - `_pwts_default_post_types` (`string[]`)
  - `_pwts_whole_clickable` (`bool`)
- Post meta on eligible public post types (REST-exposed, `edit_post` auth):
  - `_pwts_default_template_id` (`int`)
  - `_pwts_title_override` (`string`, sanitized with `sanitize_text_field`)
  - `_pwts_excerpt_override` (`string`, sanitized with `sanitize_textarea_field`)
  - `_pwts_image_override_id` (`int` attachment ID; `0` falls back to featured image)

## Block Contract

- Block name: `pwts/teaser`
- Attributes:
  - `postId` (`integer`, default `0`)
  - `templateId` (`integer`, default `0`)
- Supports: `anchor`, `align`, `html: false`
- Example preview: `viewportWidth: 360`, `attributes: { postId: 0, templateId: 0 }`
- Styles and scripts: editor style handle `pwts-teaser-editor-style` (`blocks/teaser/editor.css`, includes `.pwts-teaser-notice*`), frontend block style `blocks/teaser/teaser.css` (zero-specificity `:where(.pwts-teaser)` / `:where(.pwts-teaser__link)` defaults with `--pwts-focus-color`, `--pwts-focus-width`, `--pwts-focus-offset`, `--pwts-focus-radius` tokens), editor bundle `pwts-editor` (`assets/js/editor.js`, receives `window.pwtsEditorConfig`).
- Supported template placeholders: `%title%`, `%excerpt%`, `%link%`.
- Dynamic rendering boundary: `pwts/teaser` `render_callback` always renders in non-preview mode (`$is_preview = false`), returning `''` for missing, unreadable, or unassigned targets even on JSON or core REST requests (`GET /wp/v2/posts/{id}` or `GET /wp/v2/pages/{id}`). Authenticated editor previews with status notices are served only through `POST /pwts/v1/preview`.

## REST API

Namespace `pwts/v1` (permission check `edit_posts`):

- `GET /pwts/v1/post-types`: lists eligible public post types.
- `GET /pwts/v1/templates`: lists usable templates (`post_type`, `post_id`, and `contextPostId` query parameters; enforces `read_post` on `post_id` and `contextPostId`, and prefers the translated context when linked multilingual mode is active).
- `GET /pwts/v1/search-posts`: searches eligible posts (`search`, `post_id` query parameters; restricts searched statuses to what the current user can read across `edit_others_posts` / `read_private_posts` plus the caller's own non-public posts, and queries across real language-separated records when supported).
- `POST /pwts/v1/preview`: renders teaser preview HTML (`postId` required, optional `templateId`, `contextPostId`; enforces `read_post` on `postId` and `contextPostId`).

## WordPress Abilities API

Category `presswow-teasersystem` (`edit_posts` capability, `public: true`, `show_in_rest: true`):

- `presswow-teasersystem/list-templates` (enforces `read_post` on `context_post_id` when provided)
- `presswow-teasersystem/resolve-template` (enforces `read_post` on `post_id`)

## PHP Filters

- `pwts_public_post_types`: filters the eligible public post types returned by `Post_Type_Service`.
- `pwts_templates_for_post_type`: filters the list of assigned templates for a post type.
- `pwts_resolved_template_id`: filters the final resolved `pwts_template` ID for a teaser render.
- `pwts_teaser_rendered_content`: filters rendered teaser HTML after placeholder replacement.

## Sibling Plugin Integrations

- PressWOW Bulk Edit: when `PWBULK_VERSION` is defined, hooks `pwbulk_register_fields` to register hidden-by-default `_pwts_title_override` (`text`) and `_pwts_excerpt_override` (`textarea`) fields on eligible public post types.
- PressWOW Multi-Language: registers `pwts_assigned_post_types` and `pwts_default_post_types` on `pwmlang_post_fields` (`copy`/`link`), and uses `pwmlang_get_post_translations`, `pwmlang_get_post_translation`, `pwmlang_get_post_language`, `pwmlang_get_current_language`, `pwmlang_get_post_type_mode`, and `pwmlang_with_all_languages()` when active.

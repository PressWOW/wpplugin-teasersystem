---
# docs-prior-knowledge: Understands teaser templates and how templates are assigned to public post types.
# docs-task: Look up every per-post teaser setting, the exact template resolution order, eligible post types, PressWOW Bulk Edit integration, and PressWOW Multi-Language behavior.
# docs-goal: Predict and control which template renders and how per-post overrides behave across single-language and multilingual sites.
# docs-scope: Complete 4-column settings table for Default teaser template, Teaser title override, Teaser excerpt override, and Teaser image override; eligible public post types; 5-step template resolution order; PressWOW Bulk Edit optional columns; and PressWOW Multi-Language linked, integrated, and off mode behavior.
# docs-out-of-scope: Editing walkthrough (link to Guides > Customize a post's teaser), Teaser block controls (link to Blocks > Teaser), or programmatic APIs and meta keys (link to Developer reference).
title: Post overrides and template resolution
order: 20
seo:
  description: Reference for per-post teaser overrides, eligible post types, template resolution order, PressWOW Bulk Edit fields, and PressWOW Multi-Language behavior.
---

You can override the teaser title, excerpt, image, and default template for any eligible public post in the **Teaser** panel of the Gutenberg document settings sidebar. For a step-by-step walkthrough of editing these fields, see [Customize a post’s teaser](../guides/customize-a-posts-teaser.md).

## Per-post Teaser panel settings

Open the **Teaser** document settings panel on any eligible public post type in Gutenberg to configure these four settings.

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **Default teaser template** | `Default` | Dropdown listing `Default` followed by every usable teaser template assigned to the current post type. In linked mode with PressWOW Multi-Language, opening a post automatically maps a saved template from another language to its matching translation when available. | Sets the fallback teaser template for this post when a **Teaser** block leaves its template set to `Default`. Selecting `Default` defers to post type template resolution. |
| **Teaser title override** | Empty | Single-line plain text. | Replaces the post title inside rendered teasers for both the `%title%` placeholder and core **Post Title** blocks without altering the post’s main title. |
| **Teaser excerpt override** | Empty | Multi-line plain text. | Replaces the post excerpt inside rendered teasers for both the `%excerpt%` placeholder and core **Post Excerpt** blocks without altering the post’s main excerpt. |
| **Teaser image override** | Empty | WordPress Media Library image picker with **Select image**, **Replace image**, and **Remove** buttons. Choosing or replacing an image requires file upload permission. | Replaces the post’s featured image inside rendered teasers. If empty or if the selected media item is deleted, the teaser falls back to the post’s featured image. |

For the underlying post meta keys and programmatic access to these fields, see [Developer reference](./developer.md).

## Eligible public post types

All public WordPress post types except Media and Teaser Templates are eligible by default. Eligible post types display the **Teaser** document settings panel in Gutenberg, appear in teaser template assignment lists, can be selected in the **Teaser** block, and receive the optional teaser columns in PressWOW Bulk Edit.

To customize which post types are eligible through PHP, see [Developer reference](./developer.md).

## Template resolution order

When WordPress renders a **Teaser** block for a target post, PressWOW Teaser System checks five steps in order and uses the first matching template.

1. **Explicit block template:** Uses the template selected in the **Teaser** block’s **Teaser template** panel if that template is usable and assigned to the target post’s post type.
2. **Per-post default template:** Uses the template set in **Default teaser template** on the target post if that template is usable and assigned to the target post’s post type.
3. **Post type default template:** Uses the usable template marked under **Default post types** for the target post’s post type.
4. **First assigned template by order:** Uses the first usable template assigned to the target post’s post type, sorted by **Order** ascending, then template title ascending, then ID ascending.
5. **No match:** Renders empty output on the frontend and displays the warning `No teaser template is assigned to this post type.` in the Gutenberg **Teaser** block status bar.

For usable template statuses, default assignment rules, and **Order**, see [Teaser templates](./teaser-templates.md). For block-level template selection, see [Teaser](./blocks/teaser.md). To override the resolved template through a PHP filter, see [Developer reference](./developer.md).

## PressWOW Bulk Edit integration

When PressWOW Bulk Edit is active, PressWOW Teaser System adds two optional columns for all eligible public post types. Both columns are hidden by default until you enable them in PressWOW Bulk Edit.

- **Teaser title override:** Single-line text column for editing the post’s teaser title override inline.
- **Teaser excerpt override:** Multi-line text column for editing the post’s teaser excerpt override inline.

In the post editor’s **Teaser** panel, set **Default teaser template** and **Teaser image override**; those two fields do not appear in PressWOW Bulk Edit.

## PressWOW Multi-Language behavior

When PressWOW Multi-Language is active, PressWOW Teaser System checks the configured content mode for each post type and for teaser templates.

### Linked mode

In linked mode, PressWOW Multi-Language stores each language as a separate linked WordPress record, and PressWOW Teaser System resolves both target posts and templates across translations.

- **Automatic target post translation:** When a **Teaser** block links to a post in linked mode, PressWOW Teaser System renders the translation matching the enclosing page’s language (or the active site language). If that translation is missing or unreadable by the current visitor, the block falls back to the stored target post.
- **Automatic teaser template translation:** When teaser templates use linked mode, PressWOW Teaser System renders the template translation matching the target post’s language (or the active language). If the translated template is missing, trashed, or an auto-draft, it falls back to the stored template.
- **Synchronized template settings:** PressWOW Teaser System registers **Assigned post types** and **Default post types** with PressWOW Multi-Language for synchronization, so you can copy or link those settings across template translations.
- **Preserved defaults for sibling translations:** Saving a template as the default for a post type clears that default from other templates while preserving sibling translations of the same template.
- **Editor template normalization:** Opening a post in Gutenberg automatically updates a saved **Default teaser template** from another language to the matching translation for the post’s language when available.
- **Post search:** Searching in the Gutenberg **Teaser** block toolbar uses WordPress core search for the active editor context. For cross-language post search over the REST API, see [Developer reference](./developer.md).

### Integrated mode and off mode

In integrated mode and off mode, PressWOW Teaser System uses single-record behavior with no translation ID swapping. The **Teaser** block renders the exact stored target post and resolved template directly.

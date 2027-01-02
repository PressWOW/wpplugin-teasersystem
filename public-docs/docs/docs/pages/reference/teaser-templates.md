---
# docs-prior-knowledge: Knows how to open Teasers in WordPress Admin.
# docs-task: Look up every teaser template setting, placeholder, dynamic post block context rule, status behavior, ordering rule, and limit.
# docs-goal: Understand every setting, default, valid value, and behavior that controls teaser templates.
# docs-scope: Complete 4-column settings table for Assigned post types, Default post types, Whole teaser clickable, and template Order; %title%, %excerpt%, and %link% placeholders; dynamic post block context; usable vs excluded statuses and hidden status UI; default exclusivity; and limits.
# docs-out-of-scope: Step-by-step creation guide (link to Guides > Create a teaser template), per-post overrides (link to Post overrides and template resolution), or PHP/REST contracts (link to Developer reference).
# docs-screenshot: template-settings-panel.png captured on WordPress 7.2 (en_US, light WordPress Admin theme), editing the Feature card teaser template with the Teaser document settings panel expanded, 1440x900 viewport cropped tightly to the panel.
title: Teaser templates
order: 10
seo:
  description: Reference for PressWOW Teaser System teaser templates, including every template setting, placeholder, post block context rule, status behavior, and limit.
---

A teaser template is a reusable Gutenberg layout stored under **Teasers** > **Teaser Templates**. Each template defines how a linked post appears when rendered by a [Teaser](./blocks/teaser.md) block. For a step-by-step walkthrough of creating one, see [Create a teaser template](../guides/create-a-teaser-template.md).

## Template settings

Configure template assignment, default selection, and click behavior in the **Teaser** panel of the Gutenberg document settings sidebar, and control tie-breaking sort order with **Order**.

![Teaser document settings panel in Gutenberg with Post and Page checked under Assigned post types, Post checked and Page unchecked under Default post types, and Whole teaser clickable switched on.](./template-settings-panel.png)

Each teaser template has four settings:

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **Assigned post types** | None selected | Checkboxes for every eligible public post type (all public post types except **Media** and **Teaser Templates**). Clearing a post type also clears it under **Default post types**. | Controls which post types can use the template in the **Teaser** block and in each post’s **Teaser** panel. |
| **Default post types** | None selected | Checkboxes for the same eligible public post types. Each checkbox stays disabled until you select the matching post type under **Assigned post types**. Marking a post type as default clears that post type’s default setting on all other templates when you save, except linked translations of the same template in PressWOW Multi-Language. | Selects this template automatically when neither the **Teaser** block nor the target post has a specific template set. |
| **Whole teaser clickable** | `Off` | On/off toggle. Wraps the rendered teaser markup in a single link to the target post’s permalink without removing inner links. | Makes the entire teaser area clickable on the frontend. |
| **Order** | `0` | Integer page-attribute order value, opened from the **Actions** (`⋮`) menu next to the template title in the document settings sidebar or from **Quick Edit** under **Teasers** > **Teaser Templates**. | Sets the primary sort key for template pickers and for fallback tie-breaking when no explicit or default template applies: **Order** ascending, then title ascending, then ID ascending. |

For the full five-step template selection order and multilingual synchronization details, see [Post overrides and template resolution](./post-overrides-and-resolution.md).

## Dynamic post blocks and placeholders

Core dynamic post blocks placed inside a teaser template receive the target post as their context automatically when the teaser renders. Blocks such as **Post Title**, **Post Excerpt**, **Post Featured Image**, **Post Date**, **Post Author**, **Post Terms**, and **Read More** display data from the target post rather than the page that contains the **Teaser** block.

When you set **Teaser title override**, **Teaser excerpt override**, or **Teaser image override** in a target post’s **Teaser** panel, dynamic post blocks inside the template use those override values instead of the post’s own title, excerpt, or featured image.

You can also insert text placeholders anywhere in a template’s blocks (for example, inside a **Paragraph** or **Heading** block). PressWOW Teaser System replaces these placeholders after inner blocks render:

| Placeholder | Replaced with | Escaping |
| --- | --- | --- |
| `%title%` | The target post’s title, or **Teaser title override** when set. | HTML-escaped |
| `%excerpt%` | The target post’s excerpt, or **Teaser excerpt override** when set. | HTML-escaped |
| `%link%` | The target post’s permalink URL. | URL-escaped |

## Template statuses and list table

Saved teaser templates remain usable regardless of WordPress post status: published, draft, pending, scheduled, and private templates all work in template pickers and frontend rendering. PressWOW Teaser System excludes only templates in **Trash**, unsaved auto-drafts, and revisions from selection and rendering.

Because post status does not activate or deactivate a template, PressWOW Teaser System hides status controls on teaser templates:

- In Gutenberg, PressWOW Teaser System hides the standard post status panel.
- Under **Teasers** > **Teaser Templates**, the list table omits status badges next to template titles, date status labels, and status filter links, leaving **All**, **Mine**, and **Trash**.

## Limits

Three constraints apply to every teaser template:

- **No nested Teaser block:** When you edit a teaser template, PressWOW Teaser System hides the **Teaser** block from the block inserter to prevent recursive templates.
- **Nested links:** When you enable **Whole teaser clickable**, avoid placing inner links inside the template (such as linked **Post Title** or **Post Featured Image** blocks, **Read More**, or **Buttons** blocks). Browsers split nested links, which breaks click behavior or layout.
- **Empty output:** A template that renders empty HTML produces no output on the frontend and displays the notice “This teaser template rendered no content.” in the Gutenberg editor preview.

For programmatic template identifiers, meta keys, REST endpoints, and PHP filters, see [Developer reference](./developer.md).

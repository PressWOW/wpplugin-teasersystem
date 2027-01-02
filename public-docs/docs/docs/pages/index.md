---
# docs-prior-knowledge: Familiar with WordPress Admin and editing pages in Gutenberg; no prior knowledge of PressWOW Teaser System.
# docs-task: Understand what PressWOW Teaser System does, how templates, blocks, and post overrides work together, and choose where to go next.
# docs-goal: Grasp the central teaser workflow quickly and navigate directly to Guides, Reference, or Help.
# docs-scope: Plain opening description, short workflow overview (create a template, place a Teaser block, optionally customize a post's teaser), and cards routing to Guides, Reference, and Help.
# docs-out-of-scope: Link to draft Getting started page, installation steps, exhaustive settings tables, internal post type or meta keys, or developer API details.
title: PressWOW Teaser System
seo:
  description: Manage reusable Gutenberg teaser templates in WordPress so posts and pages share one central teaser layout.
---

PressWOW Teaser System manages reusable Gutenberg teaser templates so posts and pages share one central teaser layout. When you edit a template, every page that displays it shows the change. You can also override the teaser title, excerpt, image, or template for an individual post without changing the post’s own content.

## How it works

1. **Build reusable templates:** In WordPress Admin, select **Teasers** > **Teaser Templates** to design a teaser layout with Gutenberg blocks or text placeholders. Assign the template to one or more public post types, mark defaults where needed, and optionally make the whole teaser clickable.
2. **Insert the Teaser block:** Add the **Teaser** block to any page or post. In the block toolbar, select a linked post, and in the **Block** settings sidebar, keep the default template or select another assigned template.
3. **Override individual posts:** In the post editor, open the **Teaser** panel to replace a post’s teaser title, excerpt, image, or default template without changing the post itself.

## Explore the documentation

::::cards
:::card {"title": "Guides", "href": "./guides/index.md"}
Follow step-by-step walkthroughs to create a teaser template, add a Teaser block to a page, and customize a post’s teaser.
:::
:::card {"title": "Reference", "href": "./reference/index.md"}
Look up every template setting, post override, template resolution rule, Teaser block option, and developer interface.
:::
:::card {"title": "Help", "href": "./help/index.md"}
Diagnose display and template issues in Troubleshooting and read the MIT License terms.
:::
::::

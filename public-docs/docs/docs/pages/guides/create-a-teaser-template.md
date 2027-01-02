---
# docs-prior-knowledge: Familiar with creating layouts in Gutenberg.
# docs-task: Create a reusable teaser template, design its layout with post blocks or placeholders, assign it to public post types, mark defaults, and optionally make the whole teaser clickable.
# docs-goal: Save an assigned teaser template ready for editors to use in the Teaser block.
# docs-scope: Opening Teasers > Add New Teaser Template, adding post blocks or %title%/%excerpt%/%link% placeholders, configuring Assigned post types, Default post types, and Whole teaser clickable in the Teaser panel, saving, and confirming in Teasers > Teaser Templates.
# docs-out-of-scope: Complete settings reference tables (link to Reference > Teaser templates), placing a Teaser block on a page (link to Add a teaser to a page), or internal post type and meta keys.
# docs-screenshot: teaser-template-editor.png - WordPress 7.2 (en_US), light WordPress Admin theme, editing the Feature card teaser template with Post Featured Image, Post Title, and Post Excerpt blocks and the Teaser document settings panel expanded (Post and Page assigned, Post default, Whole teaser clickable enabled), 1440x960 viewport cropped to editor workspace and sidebar.
title: Create a teaser template
order: 10
seo:
  description: Create a reusable Gutenberg teaser template in PressWOW Teaser System, assign it to post types, set defaults, and optionally make the whole teaser clickable.
---

A teaser template defines a reusable Gutenberg layout that PressWOW Teaser System fills with content from whichever post a **Teaser** block links to. You design the layout once, assign it to one or more public post types, and reuse it across your site.

## Prerequisites

You need WordPress Admin access with a Contributor, Author, Editor, or Administrator role (or a custom role with the `edit_posts` capability) so you can open **Teasers** in WordPress Admin.

## Design the template layout

1. In WordPress Admin, select **Teasers** > **Add New Teaser Template**.
2. Enter a descriptive template title (for example, `Feature card`).
3. In the editor canvas, build the teaser layout using core post blocks (such as **Post Featured Image**, **Post Title**, and **Post Excerpt**) or text blocks containing `%title%`, `%excerpt%`, and `%link%` placeholders. Both post blocks and placeholders pull values automatically from whichever post the teaser links to.

## Configure teaser settings and save

:::warning
If you plan to make the whole teaser clickable, do not add inner links inside the template. Turn off link options on **Post Title** and **Post Featured Image**, and omit blocks such as **Read More** or **Buttons**, because nested links break HTML validity and click behavior.
:::

1. In the right sidebar, select the **Teaser Template** tab and expand the **Teaser** panel.
2. Under **Assigned post types**, select one or more public post types (for example, **Post** and **Page**). Only the post types you select here can use this template.
3. Optional: Under **Default post types**, select any assigned post type that should use this template automatically when you do not choose a specific template. Marking a post type here replaces any previous default template for that post type.
4. Optional: If you want the entire teaser area to link to the linked post, turn on **Whole teaser clickable**.
5. In the editor top bar, select **Save** (or **Publish**). Saved templates work immediately regardless of draft or published status.

![Gutenberg editor for the Feature card teaser template showing Post Featured Image, Post Title, and Post Excerpt blocks on the canvas and the expanded Teaser document settings panel in the right sidebar with Post and Page selected under Assigned post types, Post selected under Default post types, and Whole teaser clickable turned on.](./teaser-template-editor.png)

## Confirm the template is available

In WordPress Admin, select **Teasers** > **Teaser Templates** and confirm that your template appears in the list. You can select it when adding a teaser to a page.

## Next steps

- Follow [Add a teaser to a page](./add-a-teaser-to-a-page.md) to insert a **Teaser** block and link it to a post.
- Read about every template setting, placeholder, and limit in [Teaser templates](../reference/teaser-templates.md).

---
# docs-prior-knowledge: Has at least one teaser template assigned to the post type they want to display (link to Create a teaser template as a prerequisite).
# docs-task: Insert the Teaser block on a page or post, select a target post, optionally choose a specific teaser template, preview the result, and publish.
# docs-goal: Display a live teaser rendered through a reusable teaser template on a published WordPress page or post.
# docs-scope: Inserting the Teaser block, selecting or changing a linked post from the block toolbar, switching templates in the Block settings sidebar, understanding editor status messages, and confirming the published teaser on the frontend.
# docs-out-of-scope: Complete block settings and CSS custom properties (link to Reference > Blocks > Teaser), building templates (link to Create a teaser template), or per-post overrides (link to Customize a post's teaser).
# docs-screenshot: teaser-block-picker.png — WordPress 7.2 (en_US), default light admin theme, editing the "News overview" page, 1440x960 viewport cropped tightly to the Teaser block toolbar and open Select linked post search popover showing "Quarterly product update".
# docs-screenshot: teaser-block-sidebar.png — WordPress 7.2 (en_US), default light admin theme, editing the "News overview" page, 1440x960 viewport cropped tightly to the live Teaser block preview for "Quarterly product update" alongside the Block settings sidebar Teaser template panel showing Default, Feature card, and Compact list item.
title: Add a teaser to a page
order: 20
seo:
  description: Insert the Teaser block in Gutenberg, select a linked post, choose a teaser template, and preview the output in PressWOW Teaser System.
---

Use the **Teaser** block to display a post or page through a reusable teaser template on any Gutenberg page or post.

## Prerequisites

Before you insert a **Teaser** block, you must have at least one teaser template assigned to the post type you want to display. If you have not created one yet, follow [Create a teaser template](./create-a-teaser-template.md).

## Insert the Teaser block and select a post

1. In Gutenberg, open the page or post where you want the teaser to appear.
2. Open the block inserter, locate the **Teasers** category, and select the **Teaser** block. The empty block prompts you to use the block toolbar to select a post.
3. In the block toolbar, select **Select linked post** (the link icon).
4. In the **Search for a post to tease…** field, enter the title of the post you want to display, and select it from the results.

![Block toolbar for the Teaser block on the News overview page with the Select linked post popover open, showing a search for Quarterly and the matching result Quarterly product update.](./teaser-block-picker.png)

The **Teaser** block renders a live preview inside Gutenberg using the resolved template for that post (its per-post default template, the post type’s default template, or the first assigned template). Selecting links inside the preview does not leave the editor.

## Choose a template and publish

1. Optional: To use a different template for this block, open the **Block** settings sidebar, go to the **Teaser template** panel, and under **Template**, select one of the assigned templates (or leave **Default** selected). If you change the linked post later, **Template** resets to **Default**.
2. Optional: To replace or clear the linked post, in the block toolbar, select **Change linked post** or **Remove linked post**.
3. If the **Teaser** status bar at the top of the block displays a warning (for example, when the linked post is still a draft or has no assigned template), resolve the warning before you publish. For fixes to specific status messages, see [Troubleshooting](../help/troubleshooting.md).
4. Select **Save** or **Publish**.

![Live teaser preview for Quarterly product update in the Gutenberg editor next to the Block settings sidebar, where the Teaser template panel lists Default (selected), Feature card, and Compact list item.](./teaser-block-sidebar.png)

## Confirm the result

View the published page on your site. Confirm that the teaser displays the expected post in the selected template layout and opens the linked post when you select it.

## Next steps

- Learn how to override a post’s teaser title, excerpt, image, or default template in [Customize a post’s teaser](./customize-a-posts-teaser.md).
- Review every toolbar control, sidebar option, styling hook, and limit in the [Teaser block reference](../reference/blocks/teaser.md).

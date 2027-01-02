---
# docs-prior-knowledge: Has at least one teaser template assigned to the post's post type and understands how teasers appear on pages.
# docs-task: Override a post's teaser title, excerpt, image, or default template without altering the post's main title, excerpt, or featured image.
# docs-goal: Save per-post teaser overrides from the post editor and see them reflected wherever that post is teased.
# docs-scope: Opening the Teaser panel in the post editor's document settings sidebar, configuring Default teaser template, Teaser title override, Teaser excerpt override, and Teaser image override, saving, confirming on a teased page, and a brief note on editing text overrides in PressWOW Bulk Edit when installed.
# docs-out-of-scope: Full template resolution order and multilingual behavior (link to Reference > Post overrides and template resolution) or meta keys (link to Developer reference).
# docs-screenshot: post-teaser-overrides.png - WordPress 7.2 (en_US), light WordPress Admin theme, editing the Quarterly product update post with the Teaser document settings panel expanded showing Default teaser template (Feature card), Teaser title override (Q2 release highlights), Teaser excerpt override, and Teaser image override thumbnail with Replace image and Remove buttons, 1440x960 viewport cropped tightly to the panel.
title: Customize a post's teaser
order: 30
seo:
  description: Override a post's teaser title, excerpt, image, or default teaser template in WordPress without changing the post itself.
---

You can override a post’s teaser title, excerpt, image, or default teaser template in Gutenberg. Your overrides apply wherever a **Teaser** block displays that post, and the post keeps its original title, excerpt, and featured image.

## Prerequisites

Before you customize a post’s teaser, verify these requirements:

- At least one teaser template is assigned to the post’s post type. If you have not created one yet, follow [Create a teaser template](./create-a-teaser-template.md).
- If you want to set **Teaser image override**, your WordPress user account must have permission to upload media files.

## Set teaser overrides on a post

To customize how a post appears inside teasers, update its **Teaser** document settings panel in Gutenberg:

1. In Gutenberg, open the post or page that you want to customize.
2. In the document settings sidebar, expand the **Teaser** panel.
3. Optional: Under **Default teaser template**, select a template to use for this post whenever a **Teaser** block has **Template** set to **Default**, or keep **Default** to use the post type’s default template.
4. Optional: In **Teaser title override**, enter a shorter or teaser-specific title. Teasers display this title instead of the post’s main title.
5. Optional: In **Teaser excerpt override**, enter a teaser-specific summary. Teasers display this summary instead of the post’s main excerpt.
6. Optional: Under **Teaser image override**, select **Select image** (or **Replace image**), choose an image in the Media Library, and select **Select**. Teasers display the chosen image instead of the post’s featured image. To revert to the post’s featured image later, select **Remove**.
7. In the editor top bar, select **Save** (or **Publish**).

![Expanded Teaser document settings panel in Gutenberg showing Default teaser template set to Feature card, Teaser title override set to Q2 release highlights, a custom summary in Teaser excerpt override, and a preview thumbnail under Teaser image override with Replace image and Remove buttons.](./post-teaser-overrides.png)

## Confirm the result

Open a page on your site that includes a **Teaser** block linked to this post, or preview that page in Gutenberg. Confirm that the teaser displays your override title, excerpt, image, or template and that the post itself keeps its original title, excerpt, and featured image.

## Edit teaser text overrides in bulk

If your site runs PressWOW Bulk Edit, you can enable its optional **Teaser title override** and **Teaser excerpt override** columns to update teaser copy across multiple posts inline. Set **Default teaser template** and **Teaser image override** in the **Teaser** document settings panel in Gutenberg.

## Next steps

Continue with these related pages:

- Read about every post-level teaser setting, template resolution order, and multilingual behavior in [Post overrides and template resolution](../reference/post-overrides-and-resolution.md).
- Follow [Add a teaser to a page](./add-a-teaser-to-a-page.md) to place a **Teaser** block and link it to your post.

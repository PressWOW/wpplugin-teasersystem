---
# docs-prior-knowledge: Uses PressWOW Teaser System in WordPress Admin and Gutenberg.
# docs-task: Diagnose and resolve a problem with teaser templates, the Teaser block, post overrides, or multilingual display.
# docs-goal: Identify the cause of a symptom, apply the fix in WordPress Admin or Gutenberg, and confirm the expected behavior.
# docs-scope: Symptom-based entries (Cause, Fix, Confirm) for empty frontend teasers, unassigned post types, unpublished or private targets, unavailable explicit templates, nesting depth limits, missing Teaser block in template editor, whole-clickable nested links, image override issues, and multilingual template or language mismatches.
# docs-out-of-scope: General setup walkthroughs (link to Guides) or custom PHP filter debugging (link to Developer reference).
title: Troubleshooting
order: 10
seo:
  description: Troubleshoot common PressWOW Teaser System issues, including missing frontend output, editor status bar warnings, nesting limits, and multilingual display.
---

Use this page to diagnose missing teasers, Gutenberg status bar warnings, link or layout issues, image overrides, and multilingual mismatches in PressWOW Teaser System.

## A teaser does not appear on the published page

**Cause:** On the published frontend, PressWOW Teaser System outputs nothing instead of an error box when a teaser cannot render. This happens if the linked post was deleted, the linked post is unpublished or private and the visitor cannot view it, no teaser template is assigned to that post type, the selected template is in **Trash**, or the template renders empty content. A custom theme or plugin filter can also clear teaser output or return no template.

**Fix:** Check the block in Gutenberg and repair the missing piece:

1. Open the page that contains the **Teaser** block in Gutenberg and select the block.
2. Read the **Teaser** status bar at the top of the block for a specific warning, then take the matching action:
   - If the status bar shows “No post selected.” or “Selected post is not available.”, in the block toolbar, select **Select linked post** or **Change linked post**, select a published post, and select **Save**.
   - If no template is assigned or the template is in **Trash**, follow the steps under **The Teaser block shows “No teaser template is assigned to this post type.”** on this page.
   - If the editor preview displays “This teaser template rendered no content.”, select **Teasers** > **Teaser Templates**, open the template, add at least one block that outputs content (such as **Post Title**, **Post Excerpt**, or a paragraph with `%title%`), and select **Save**.
   - If the template and post are both valid but the teaser stays empty, ask an administrator to check for custom filters that alter template resolution or rendered output. For details about those hooks, see [Developer reference](../reference/developer.md).

**Confirm:** Open the published page in a private browser window (signed out of WordPress) and verify that the teaser appears with the expected layout and content.

## The Teaser block shows “No teaser template is assigned to this post type.”

**Cause:** PressWOW Teaser System can render a post only when at least one active teaser template is assigned to that post’s post type. Either no template has that post type selected under **Assigned post types**, or the only assigned template is in **Trash**.

**Fix:** Assign a teaser template to the target post type:

1. In WordPress Admin, select **Teasers** > **Teaser Templates**.
2. Open an existing template, or select **Add New Teaser Template** to create one. If the template you want is in **Trash**, restore it first.
3. In the document settings sidebar, expand the **Teaser** panel.
4. Under **Assigned post types**, select the checkbox for the post type you want to tease.
5. Optional: If you want this template used by default, under **Default post types**, select the same post type.
6. Select **Save**.

For a full walkthrough of building and assigning templates, see [Create a teaser template](../guides/create-a-teaser-template.md).

**Confirm:** Reload the page in Gutenberg and select the **Teaser** block. The status bar warning clears, and the block renders a live preview.

## The Teaser block shows “Target post is unpublished or private.”

**Cause:** The linked post is a draft, pending review, scheduled for later, or set to private visibility. Signed-in editors who have permission to read that post still see a preview in Gutenberg, but signed-out visitors see nothing on the published page.

**Fix:** Publish the target post or link a different published post:

- To publish the linked post:
  1. Open the linked post in Gutenberg.
  2. If the post is private, set its visibility to **Public**.
  3. Select **Publish**.
- To link a different published post instead:
  1. Open the page containing the **Teaser** block in Gutenberg and select the block.
  2. In the block toolbar, select **Change linked post** and select a published post.
  3. Select **Save**.

**Confirm:** Open the page containing the **Teaser** block in Gutenberg and confirm that the warning no longer appears in the status bar. Then view the published page in a private browser window and verify that the teaser is visible.

## The Teaser block shows “Selected teaser template is not available for this post type.”

**Cause:** The **Teaser** block has a specific template saved in its **Block** settings sidebar, and that template is no longer valid for the linked post’s post type. This occurs when the template was moved to **Trash**, deleted, or unassigned from that post type.

**Fix:** Select an available template or restore the assignment:

- To select another available template on the block:
  1. Open the page in Gutenberg and select the **Teaser** block.
  2. In the **Block** settings sidebar, open the **Teaser template** panel.
  3. Under **Template**, select **Default** or another template listed for this post type, and then select **Save**.
- To keep using the original template instead:
  1. Select **Teasers** > **Teaser Templates**.
  2. If the template is in **Trash**, restore it, and then open the template.
  3. In the document settings sidebar, expand the **Teaser** panel.
  4. Under **Assigned post types**, select the target post type.
  5. Select **Save**.

For details about how template selection falls back when no specific template is set, see [Post overrides and template resolution](../reference/post-overrides-and-resolution.md).

**Confirm:** Reload the page in Gutenberg and select the **Teaser** block. Confirm that the status bar warning disappears and the expected template renders in the preview.

## The Teaser block shows “Teaser rendering stopped because templates are nested too deeply.”

**Cause:** PressWOW Teaser System stops rendering after five nested levels to prevent infinite loops. Even though the **Teaser** block is blocked inside the teaser template editor, nesting can still happen when a teaser template renders a target post’s content (for example, through a **Post Content** block) and that post itself contains a **Teaser** block that loops back to the same post or chains through more than five teasers.

**Fix:** Break the loop or remove the nested content block:

- To remove the nested content block from the template:
  1. Select **Teasers** > **Teaser Templates** and open the template.
  2. Replace **Post Content** with **Post Excerpt** or a manual summary block.
  3. Select **Save**.
- To break the loop in the linked post instead:
  1. Open the linked post in Gutenberg.
  2. Remove any **Teaser** block that points back to the current page or continues the chain past five levels.
  3. Select **Save**.

**Confirm:** Return to the page in Gutenberg, select the **Teaser** block, and confirm that the preview renders without the nesting warning. View the published page to verify that the teaser appears.

## The Teaser block is missing when editing a teaser template

**Cause:** PressWOW Teaser System intentionally hides the **Teaser** block from the block inserter while you edit a teaser template. Excluding the block prevents accidental self-referential templates and runaway nesting.

**Fix:** Build the template layout with standard blocks, then place the **Teaser** block on a regular page or post:

1. Inside the teaser template editor, insert core post blocks (such as **Post Featured Image**, **Post Title**, and **Post Excerpt**) or text blocks with `%title%`, `%excerpt%`, and `%link%` placeholders, and select **Save**.
2. Open the page or post where you want the teaser to appear and open the block inserter.
3. Under **Teasers**, select the **Teaser** block.

For all supported template blocks and placeholders, see [Teaser templates](../reference/teaser-templates.md). For block placement steps, see [Add a teaser to a page](../guides/add-a-teaser-to-a-page.md).

**Confirm:** Open a regular page or post in Gutenberg, open the block inserter, and verify that **Teaser** appears under **Teasers**.

## A whole-clickable teaser opens the wrong link or breaks layout

**Cause:** Enabling **Whole teaser clickable** wraps the entire rendered teaser in one outer link pointing to the target post. If the template also contains inner links (such as a **Post Title** block with **Make title a link** enabled, a **Post Featured Image** block with **Link to post** enabled, a **Read More** block, a **Buttons** block, or inline links in text), browsers split the nested link markup. That broken markup causes clicks to open the wrong URL or disrupts the teaser’s styling.

**Fix:** Remove inner links from the template or turn off **Whole teaser clickable**:

- To keep **Whole teaser clickable** enabled:
  1. In WordPress Admin, select **Teasers** > **Teaser Templates** and open the affected template.
  2. Inspect each block in the template, turn off its link setting (such as **Make title a link** on **Post Title** and **Link to post** on **Post Featured Image**), and remove any **Read More**, **Buttons**, or inline links.
  3. Select **Save**.
- To allow separate clickable links in the template (such as a category link or an action button):
  1. In WordPress Admin, select **Teasers** > **Teaser Templates** and open the affected template.
  2. In the document settings sidebar, expand the **Teaser** panel and turn off **Whole teaser clickable**.
  3. Select **Save**.

For details about how whole-clickable markup renders, see the [Teaser block reference](../reference/blocks/teaser.md).

**Confirm:** Open a published page that displays the teaser, verify that the layout looks intact, and select different areas of the teaser to confirm that each click opens the expected URL.

## The Teaser image override control is missing or shows the featured image

**Cause:** Two separate issues affect **Teaser image override** in a post’s **Teaser** panel:

- **Missing button:** WordPress shows the **Select image** and **Replace image** controls only to user roles that have permission to upload media files. Roles without upload permission (such as Contributor) cannot pick or change a teaser override image.
- **Fallback to featured image:** If a previously selected override image was deleted from the **Media** library, PressWOW Teaser System falls back to the post’s featured image when rendering the teaser.

**Fix:** Resolve the permission issue or replace the deleted image:

- If the **Select image** button is missing inside **Teaser image override**, ask an administrator to assign your account a role that can upload media (such as Author or Editor), or ask an editor to set the override image for you.
- If the teaser shows the post’s featured image instead of your override:
  1. Open the post in Gutenberg.
  2. In the document settings sidebar, expand the **Teaser** panel.
  3. Under **Teaser image override**, select **Replace image** (or select **Remove**, then **Select image**).
  4. In the **Media** library, select an existing image.
  5. Select **Save**.

For full steps on setting teaser overrides on a post, see [Customize a post’s teaser](../guides/customize-a-posts-teaser.md).

**Confirm:** Reload a page that contains a **Teaser** block for that post in Gutenberg, or view the published page, and verify that the teaser displays the selected override image.

## A teaser displays the wrong language or wrong template on a multilingual site

**Cause:** PressWOW Teaser System integrates with PressWOW Multi-Language and follows each post type’s configured content mode:

- **Linked mode:** Automatic target-post translation applies only when the target post’s post type uses **linked mode**. Automatic template translation applies only when **Teaser Templates** uses **linked mode**. In **integrated mode** or **off mode**, the block renders the originally selected record.
- **Missing or unreadable translation:** If no linked translation exists for the current language, or if the translated target post is unpublished or private for visitors, PressWOW Teaser System falls back to the original target post. If a translated template does not exist or is in **Trash**, PressWOW Teaser System falls back to the original template.
- **Unsynced template assignments:** Each translated template must be assigned to the target post type under **Assigned post types**. If assignments were not synced when the template was translated, PressWOW Teaser System skips the unassigned translation and renders another matching template or falls back.

**Fix:** Verify content modes, linked translations, and template assignments in WordPress Admin:

1. If you expect separate translated records to switch automatically, open PressWOW Multi-Language settings and confirm that the target post type and **Teaser Templates** both use **linked mode**.
2. Open the linked target post in WordPress Admin, verify that a linked translation exists for the target language, and confirm that the translated post is published.
3. Select **Teasers** > **Teaser Templates**, verify that the translated template exists and is not in **Trash**, and open it.
4. In the document settings sidebar, expand the **Teaser** panel.
5. Confirm that **Assigned post types** (and **Default post types**, if used) match the original template.
6. Select **Save**.
7. Optional: To keep assignments aligned automatically, in PressWOW Multi-Language, enable field synchronization for **Teaser assigned post types** and **Teaser default post types**.

For full multilingual resolution rules, see [Post overrides and template resolution](../reference/post-overrides-and-resolution.md).

**Confirm:** Open the published page in each language in a private browser window and verify that the teaser displays the translated post with the translated template.

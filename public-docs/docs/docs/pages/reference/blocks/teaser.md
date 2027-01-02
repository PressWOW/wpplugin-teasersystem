---
# docs-prior-knowledge: Familiar with inserting and configuring blocks in Gutenberg.
# docs-task: Look up the Teaser block's toolbar controls, sidebar settings, live preview behavior, frontend HTML and CSS tokens, and limits.
# docs-goal: Configure, style, and troubleshoot the pwts/teaser block accurately.
# docs-scope: Six standard block reference sections (What it does, Example, In Gutenberg, Block settings, Frontend output and styling, Limits) covering every toolbar control, sidebar option, block support, status message, CSS custom property, Query Loop non-inheritance, and nesting limit.
# docs-out-of-scope: Building teaser templates (link to Guides > Create a teaser template) or PHP filters and REST endpoints (link to Developer reference).
# docs-screenshot: teaser-editor.png — WordPress 7.2 en_US, light theme; News overview page displaying Q2 release highlights through the Feature card template; 1440x960 cropped to the block toolbar, live preview, and Block settings sidebar.
# docs-screenshot: teaser-frontend.png — WordPress 7.2 en_US, light theme; News overview page displaying Q2 release highlights through the Feature card template; 1280x800 in Twenty Twenty-Five cropped tightly to the rendered card.
title: Teaser
order: 10
seo:
  description: Reference for the PressWOW Teaser System Teaser block (pwts/teaser), including toolbar controls, sidebar settings, frontend HTML, CSS tokens, and limits.
---

## What it does

The **Teaser** block (`pwts/teaser`) renders a selected post through an assigned teaser template. PressWOW Teaser System registers the block in the **Teasers** block category (`pwts`) with the inserter keywords `teaser`, `post`, and `template`.

You can insert the **Teaser** block in any regular post, page, or block template outside the teaser template editor. You can link any eligible public post type, which includes every public post type except Media and Teaser Templates. Because the block renders on the server from the current template and linked post, updating a teaser template or a post’s teaser overrides updates every page that displays that teaser.

## Example

The Gutenberg editor view shows the **Teaser** block selected on the News overview page with the block toolbar, a live preview of Q2 release highlights, and the **Teaser template** panel open in the **Block** settings sidebar.

![Gutenberg editor showing the selected Teaser block on the News overview page, with the Change linked post and Remove linked post toolbar icons, a live preview of Q2 release highlights, and the Block settings sidebar open to the Teaser template panel with Default selected alongside Feature card and Compact list item](./teaser-editor.png)

The frontend view shows the same **Teaser** block published in Twenty Twenty-Five using the Feature card template.

![Published Feature card teaser on the News overview page in Twenty Twenty-Five displaying a bordered card with the Q2 release highlights visual, title, and excerpt](./teaser-frontend.png)

## In Gutenberg

Add a **Teaser** block to display a linked post on any regular post, page, or block template.

1. Open the post, page, or block template where you want to display a teaser.
2. Open the block inserter, search for `Teaser`, and select **Teaser** from the **Teasers** category.
3. In the block toolbar, select **Select linked post** (the link icon).
4. In the search field, enter the title of an eligible post, then select the matching result. The block loads a live preview rendered through the post’s resolved teaser template.
5. Optional: In the **Block** settings sidebar under **Teaser template**, select a template radio button to override the default template for this block.
6. Select **Save** or **Publish**.

For a full editing walkthrough, see [Add a teaser to a page](../../guides/add-a-teaser-to-a-page.md).

## Block settings

Use these toolbar controls, **Block** settings sidebar options, and core block supports to configure the **Teaser** block.

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **Select linked post** / **Change linked post** (`postId`) | `0` (none selected) | Toolbar link icon that opens a Gutenberg post search popover scoped to eligible public post types. Direct URL entry and create-post suggestions are disabled. Choosing a different post resets **Template** to **Default**. | Sets the linked post to render and updates the live preview. |
| **Remove linked post** | Hidden until you select a post | Toolbar close icon shown only when you select a linked post. | Clears `postId` and resets `templateId` to `0`, returning the block to its empty state. |
| **Template** (`templateId`) | **Default** (`0`) | Radio buttons in the **Teaser template** panel of the **Block** settings sidebar. Unavailable until you select a linked post. Lists **Default** plus every usable template assigned to the linked post’s post type. In linked multilingual mode, saved translated template IDs map automatically to the active language’s template ID. | Applies a specific teaser template to this block instance, or follows normal template resolution when set to **Default**. |
| **Alignment** (`align`) | None | Standard Gutenberg alignment toolbar control. Has wide, full, left, center, and right alignments when your active theme supports them. | Adds the matching Gutenberg alignment class to the outer teaser wrapper. |
| **HTML anchor** (`anchor`) | Empty | Text input in the **Advanced** panel of the **Block** settings sidebar. Accepts a URL-safe anchor identifier without `#`. | Adds an `id` attribute to the outer teaser wrapper for in-page anchor links. |

### Editor status bar

When a configuration issue or preview error affects the block in Gutenberg, a **Teaser:** status bar appears at the top of the block canvas. Multiple active warnings appear on one line separated by `·`.

The status bar can display these messages:

- `No post selected.` The block has no linked post (`postId` is `0`).
- `Selected post is not available.` The linked post was deleted, belongs to an ineligible post type, or is not readable by your account.
- `Target post is unpublished or private.` The linked post does not have the `publish` status. Visitors without permission to read that post see nothing on the frontend.
- `No teaser template is assigned to this post type.` No usable teaser template is assigned to the linked post’s post type.
- `Selected teaser template is not available for this post type.` The saved `templateId` is no longer usable or is not assigned to the linked post’s post type.
- Server preview errors (such as `Preview failed.` or a permission error message). The editor preview request returns an error from the server.

## Frontend output and styling

On the frontend, the **Teaser** block outputs a `<div>` wrapper with the block class, the `.pwts-teaser` class, and three `data-pwts-*` attributes identifying the rendered post and template.

```html
<div class="wp-block-pwts-teaser pwts-teaser" data-pwts-teaser data-pwts-post-id="42" data-pwts-template-id="15">
  <!-- Rendered teaser template blocks -->
</div>
```

When the resolved teaser template has **Whole teaser clickable** enabled, the block wraps the rendered template HTML in an anchor element that links to the linked post’s permalink.

```html
<div class="wp-block-pwts-teaser pwts-teaser" data-pwts-teaser data-pwts-post-id="42" data-pwts-template-id="15">
  <a class="pwts-teaser__link" href="https://example.com/q2-release-highlights/">
    <!-- Rendered teaser template blocks -->
  </a>
</div>
```

The block stylesheet defines its defaults inside `:where(.pwts-teaser)` and `:where(.pwts-teaser__link)`. Because `:where()` has zero specificity, your theme can override layout, color, text decoration, or spacing with plain class selectors without `!important`. By default, `.pwts-teaser` sets `display: block`, and `.pwts-teaser__link` sets `display: block`, `color: inherit`, and `text-decoration: none`.

Four CSS custom properties control the `:focus-visible` outline on `.pwts-teaser__link`.

| Custom property | Default | Effect |
| --- | --- | --- |
| `--pwts-focus-color` | `currentcolor` | Sets the `:focus-visible` outline color on `.pwts-teaser__link`. |
| `--pwts-focus-width` | `2px` | Sets the `:focus-visible` outline width on `.pwts-teaser__link`. |
| `--pwts-focus-offset` | `3px` | Sets the `:focus-visible` outline offset on `.pwts-teaser__link`. |
| `--pwts-focus-radius` | `4px` | Sets the `:focus-visible` border radius on `.pwts-teaser__link`. |

Set all four focus properties on `.pwts-teaser` in your theme stylesheet, replacing the color and pixel values with your theme’s focus tokens.

```css
.pwts-teaser {
  --pwts-focus-color: #0b57d0;
  --pwts-focus-width: 3px;
  --pwts-focus-offset: 4px;
  --pwts-focus-radius: 6px;
}
```

## Limits

These limits apply to the **Teaser** block:

- **No Query Loop context inheritance:** The **Teaser** block does not read the current post from a **Query Loop** (`core/query`) block. It always renders the post explicitly chosen in the block toolbar (`postId`). Inner blocks inside the teaser template receive the linked post’s block context.
- **Excluded from teaser templates:** You cannot insert the **Teaser** block inside the teaser template editor.
- **Nesting depth limit of 5:** Nested teaser rendering stops at depth 5. Level 6 and deeper output nothing on the frontend and display an error notice inside the editor preview.
- **No HTML editing mode:** The block disables the **Edit as HTML** option in Gutenberg (`html: false`) because it renders dynamically on the server.
- **Silent empty output:** The block outputs nothing on the frontend when the block has no linked post, the post is missing or unreadable (for example, a draft, private, or trashed post for visitors without permission), no template is assigned to the post type, the selected template is unavailable, or the template renders empty HTML.
- **Disabled preview links:** The block prevents clicks on links inside the Gutenberg preview so selecting the block does not leave the editor.

For more information about templates, resolution rules, and extensibility, see [Teaser templates](../teaser-templates.md), [Post overrides and template resolution](../post-overrides-and-resolution.md), and [Developer reference](../developer.md).

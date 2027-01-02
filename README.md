# PressWOW Teaser System

Manages reusable Gutenberg teaser templates so posts and pages share one central teaser layout.

With PressWOW Teaser System, you design teaser layouts once in WordPress Admin, assign them to public post types, and place live teasers anywhere in Gutenberg with the **Teaser** block. When you update a template, every teaser that uses that template reflects the new layout automatically. You can also override a post’s teaser title, excerpt, image, or default template without changing the post’s own content.

- [Documentation](https://plugins.presswow.com/docs/teasersystem/)
- [Guides](https://plugins.presswow.com/docs/teasersystem/guides/)
- [Reference](https://plugins.presswow.com/docs/teasersystem/reference/)
- [Source](https://github.com/PressWOW/wpplugin-teasersystem)

## Requirements

PressWOW Teaser System requires WordPress 7.2 or later and PHP 8.5 or later.

## Features

- **Reusable Gutenberg teaser templates:** Build teaser layouts with core post blocks and the `%title%`, `%excerpt%`, and `%link%` placeholders.
- **Post type assignment and defaults:** Assign each template to specific public post types, set a default template for each post type, and make an entire teaser clickable when needed.
- **Teaser Gutenberg block:** Insert teasers into any page or post with a live editor preview and template selection for each block.
- **Post-level teaser overrides:** Customize the teaser title, excerpt, image, and default template for individual posts without editing the post’s own headline, excerpt, or featured image.
- **PressWOW plugin integrations:** Synchronize teaser templates and resolve translated targets with PressWOW Multi-Language, and edit teaser title and excerpt overrides inline with PressWOW Bulk Edit.
- **Developer and agent interfaces:** Extend and automate teaser workflows through the WordPress Abilities API, REST API endpoints, and PHP filters.

## Documentation

Read the full documentation on the [PressWOW Teaser System documentation site](https://plugins.presswow.com/docs/teasersystem/):

- [Guides](https://plugins.presswow.com/docs/teasersystem/guides/): Step-by-step walkthroughs for creating teaser templates, adding teasers to pages, and customizing a post’s teaser.
- [Reference](https://plugins.presswow.com/docs/teasersystem/reference/): Complete settings tables, placeholder behavior, and template resolution rules.
- [Blocks](https://plugins.presswow.com/docs/teasersystem/reference/blocks/): Controls, frontend output, styling tokens, and limits for the **Teaser** block.
- [Developer reference](https://plugins.presswow.com/docs/teasersystem/reference/developer/): WordPress Abilities API schemas, REST API routes, PHP filters, constants, and public identifiers.
- [Troubleshooting](https://plugins.presswow.com/docs/teasersystem/help/troubleshooting/): Causes and fixes for common teaser display and editor issues.

## License

PressWOW Teaser System uses the [MIT License](LICENSE.md). You can also read the license and third-party notices on the [License documentation page](https://plugins.presswow.com/docs/teasersystem/help/license/).

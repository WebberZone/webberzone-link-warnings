---
slug: override-link-warnings-for-a-post-or-link
title: "Override link warnings for a post or a single link"
products: [link-warnings]
sections: ["01-wlw-getting-started"]
tags: [link-warnings, overrides]
status: publish
order: 0
toc: true
---

[toc]

[WebberZone Link Warnings](https://webberzone.com/plugins/webberzone-link-warnings/) applies your site-wide settings to every post. From version 1.8.0, you can change the warnings for one post, or for one link, without editing your settings.

## Override warnings for a post

Open the post in the editor and find the **Link Warnings** box. It appears for the post types selected in **Enabled Post Types**. Anyone who can edit the post can change it.

| Setting | Options | Effect |
| --- | --- | --- |
| **Warnings** | Default, Disable, Force modal | Turns warnings off for the links in this content, or shows the modal dialog for them. |
| **Treat links as** | Default, External, Affiliate | Treats every web link in this content as external or affiliate. `mailto:` links and `#` anchors are not changed. |
| **Affiliate disclosure** | Default, Disable | Hides the [affiliate disclosure](https://webberzone.com/support/knowledgebase/add-an-affiliate-disclosure/) on this post. |

**Disable** removes the warning, redirect, and icon. Links that open in a new tab keep their hidden screen reader text, and your Link Attributes are still added.

**Force modal** replaces a redirect or inline-only method with the modal dialog. Icons stay as your warning method sets them.

A post override beats your [link rules](https://webberzone.com/support/knowledgebase/webberzone-link-warnings-settings-reference/), and link rules beat the Warning Method.

Overrides apply to the post's content on its own page. Blog and archive listings, menus, widgets, comments, and template parts follow the site settings.

## Override warnings for a single link

In the block editor, place the cursor in a link and open the **More** menu in the toolbar:

- **Suppress link warning** turns off the warning, redirect, and icon for that link.
- **Treat as external link** applies your external link settings to it.

Select the option again to remove it. A link can have one of the two options at a time.

The options add CSS classes to the link. In the classic editor or in custom HTML, add the classes yourself:

```html
<a href="https://example.com" class="wzlw-skip-warning">No warning</a>
<a href="/go/product/" class="wzlw-force-external">Treated as external</a>
```

`wzlw-skip-warning` beats post overrides and link rules. It is ignored in comments and on `rel="ugc"` links. For more classes, see [Suppress or force link warnings using CSS classes](https://webberzone.com/support/knowledgebase/suppress-or-force-link-warnings-using-css-classes/).

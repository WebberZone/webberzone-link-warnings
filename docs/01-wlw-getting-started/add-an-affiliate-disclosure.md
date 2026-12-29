---
slug: add-an-affiliate-disclosure
title: "Add an affiliate disclosure notice"
products: [link-warnings]
sections: ["01-wlw-getting-started"]
tags: [affiliate, link-warnings]
status: publish
order: 0
toc: true
---

[toc]

[WebberZone Link Warnings](https://webberzone.com/plugins/webberzone-link-warnings/) can add a disclosure notice to posts that contain affiliate links. The feature is new in version 1.8.0 and is off until you turn it on.

## Mark your affiliate links

The notice appears only when a post has at least one affiliate link. A link counts when:

- It has the `wzlw-affiliate` class.
- It sits inside an element with the `wzlw-affiliate-wrapper` class.
- The post's **Treat links as** setting is **Affiliate**.

You can rename the two classes under **Settings > Link Warnings > Advanced**.

## Turn on the notice

1. Go to **Settings > Link Warnings > Display**.
2. Under **Affiliate Disclosure**, choose a **Disclosure Position**.
3. Edit **Disclosure Text** if you want different wording. Basic HTML is allowed, such as a link to your disclosure policy.
4. Save your changes.

## Positions

| Position | Where the notice appears |
| --- | --- |
| **Do not show** | Nowhere. This is the default. |
| **Top of the content** | Above the post text. |
| **Before the first affiliate link** | Above the outermost block that holds the link. A link inside a Group or Columns block puts the notice above the whole block. |
| **Bottom of the content** | Directly after the post text, above related posts and other items that plugins add below it. |

The notice appears on the post's own page, for enabled post types. It does not appear on blog or archive listings, or in feeds, excerpts, widgets, or menus.

To hide it on one post, set **Affiliate disclosure** to **Disable** in the **Link Warnings** box.

## Style the notice

The notice has the `wzlw-disclosure` class. The plugin adds no styling of its own, so it follows your theme. See [Styling WebberZone Link Warnings](https://webberzone.com/support/knowledgebase/styling-webberzone-link-warnings/).

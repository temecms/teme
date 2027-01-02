# Changelog

All notable changes to Teme SEO are listed here. Teme SEO follows [Semantic Versioning](https://semver.org/); its version is its own, apart from Teme's.

## 1.5.1

### Added

- **An icon,** shown on Plugins, in the menu and in the directory (#2172).

## 1.5.0

### Added

- **A connected app or AI assistant can use Teme SEO:** it can read what the checks say of a post or page, and set its target keyword after showing what would change. It works as the person who connected it. Updating asks you to allow this (#2163).

## 1.4.0

It needs Teme 5.0.

### Changed

- **The target keyword is on the Search tab** of Search and social, above the SEO title and the description that are written for it. The Teme SEO tab, which held only that field, is gone. Every keyword you have is kept (#1933).
- **A line under the keyword says how well it is used,** such as "Used in 3 of 5 places", with a link to the details (#1933).

### Added

- **The target keyword in Quick edit,** so you can set it from the Posts and Pages lists (#1841).

## 1.3.1

### Fixed

- An item in the trash keeps its cornerstone mark when every item's links are read again (#1735).
- Words are counted right beside links and bold, so a short article no longer passes for a longer one (#1736).
- When Google can't answer, the Search Console fetch says it will try again. It told you to check credentials that were right (#1738).
- The package says its own version, which had stayed at 1.1.1 (#1714).

## 1.3.0

### Added

- **Another plugin can give an item its target keyword**, such as one that brings articles in with the keyword they were written for: the action `set-keyword`, for someone who may edit the item. A keyword the item already has is never replaced (#1303).

## 1.2.0

### Changed

- It needs Teme 2.4.
- **Search Console keeps 16 months of daily figures,** as long as Google does, instead of 56 days. They arrive with the next daily fetch (#1274).

### Fixed

- **The period menu on Search Console works.** The figures and charts follow the period you choose, and are compared with the period before when its days are kept. They always showed the last 28 days (#1274).
- **A suggested link goes where it was meant to,** even after you type above it: the editor finds its sentence, or says it is gone (#540).
- The tables say "Post" and "Page" instead of "post" and "page" (#506).

## 1.1.1

### Fixed

- Teme's directory reads which Teme it works with, 2.1 or later, so sites can install it (#1278). 1.1.0 was never offered; everything in it is here.

## 1.1.0

### Added

- **A target keyword for each post and page**, under Teme SEO in the editor's Search and social box. The editor's Checks say where the item uses it, how often, and whether another published item targets the same words. Letter case, accents and hyphens make no difference (#1219).
- A **Keyword** column and filter for the Posts and Pages lists, and the target keyword in **Titles and descriptions** (#1219).
- A **Sitemap** section in Teme SEO's settings. **List my site in a sitemap** turns the site's sitemap off: /sitemap.xml goes away, and robots.txt drops its Sitemap line. It needs Teme 1.16, and asks for the `sitemaps` capability, so enabling this release asks you to agree again.
- **What it lists**, in the Sitemap section: a switch for each part of the sitemap, such as Posts, Tags or Date archives. Parts hidden from search in Settings › Search and social show greyed, with that reason, and anything hidden from search engines is left out anyway. The switches grey while the sitemap is off.
- Teme SEO declares itself safe for long-running workers (`"workerSafe": true`): its code keeps nothing from one request to the next, and Teme checks that when it is enabled.

- **Target keywords from Yoast SEO and Rank Math** come across when a WordPress site is imported, from the live site or an export file. A site imported before gets them with **Bring what changed**. Where a post has several, the first is used and the others are kept, unseen. A keyword already typed in Teme is never replaced. It asks for the WordPress import, so enabling this release asks you to agree again (#1219).
- **Open in the editor**, on the form of an item in Teme SEO's pages (#492).

### Changed

- It needs Teme 2.1.
- **Keyphrase rewrite** is now **Rewrite for a keyword**, and uses the item's target keyword unless you give another (#1219).

### Fixed

- **Titles and descriptions** lists every item, not only those with a problem (#1270).
- Teme SEO's pages no longer offer **Add item** or **Add search**: nothing can be added there (#496).
- The Search Console page asks you to connect only while it isn't connected (#497).
- Search Console's charts are named once: "Clicks by day", not "Clicks by day by day".
- Link suggestions look at the whole site, not only its first 5,000 items (#486).
- A link suggestion names its phrase and the item it leads to once, not three times (#499).

## 1.0.2

### Fixed

- The Search Console job fails once when the site isn’t connected, instead of retrying.
- Search Console rows no longer open an edit form whose save always refused.
- The Audit with no filter lists only published items that have a problem, not drafts.
- The Titles and descriptions table drops Status so the description and the rest fit; Status stays as a filter.
- A keyphrase rewrite is no longer offered once the draft has moved on from the revision it was made from, so using it can’t undo later edits.

## 1.0.1

### Changed

- Teme SEO has its own repository, temecms/teme-seo, and is listed in Teme's directory. It needs Teme 1.3.1 or later, the first Teme that installs plugins requiring teme/contracts.

### Fixed

- A better average position on Search Console (a lower number) shows as a good change, not a drop.
- Posts without a featured image are counted on their own at the top of the Audit; they no longer make every post look like it has a problem.
- Cornerstone content is one line (Yes or No) with a **Change** action, instead of a choice that stays open in the editor panel.
- The area is named **Teme SEO**, matching the plugin and the menu.
- Search Console draws clicks and impressions as two charts, so the clicks line is readable.
- The Audit table reads problems the hourly job already stored, so it stays within its time budget on larger sites.

## 1.0.0

Shipped inside Teme's own repository, before Teme SEO had a download of its own; 1.0.1 is the first release here.

### Added

- Internal link suggestions in the editor's **Internal links** panel, from the draft's phrases to your published items, cornerstone items first, and more ideas from your site's AI connection.
- **Links in** and **Links out** columns for the content lists, and the **Links** page listing orphaned items.
- Cornerstone content, set from the Internal links panel or Teme SEO's forms.
- The **Audit** page: every published item with a problem, filterable by problem.
- The **Titles and descriptions** page, to find and fix items' titles, SEO titles and descriptions one after another, each saved as a new revision.
- The **Keyphrase rewrite** panel, which asks your site's AI connection to rewrite the introduction, the headings or a few paragraphs around a keyphrase, shown word by word before you use it.
- The **Search Console** page: clicks, impressions, click rate and position over the last 28 days, by day, with the top searches and pages.
- Translations into German, Spanish, French, Hindi, Italian, Japanese and Brazilian Portuguese.

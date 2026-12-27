---
title: Import from an export file
audience: editors
kind: task
who: Administrators
screens:
  - tools.importer.show
sources:
  - resources/js/pages/tools/import
  - resources/js/components/import
  - resources/js/lib/nav-sections.ts
  - app/Domain/Import/Planning/PluginLeftovers.php
---

# Import from an export file

Teme can move a WordPress site across in two ways. Connecting the live site with the Teme Companion plugin brings everything: see [Import from a live site](import-from-a-live-site.md). Its export file brings the site's content, and needs nothing installed on the old site. Use the file when the plugin can't be installed there, or the old site is gone. Open **Tools › Import**.

The file brings posts, pages and custom types with their categories, tags and authors, comments, menus and featured images. Every item keeps its address: each one answers at the same address on Teme.

## To export the file from WordPress

In WordPress, open Tools › Export, choose All content and download the file. It is an `.xml` file. Nothing needs installing on the old site.

## To upload it

1. On **Tools › Import**, under **Add a site**, choose **Upload a file**.
2. Drop the file where the form asks, or choose it. Only the `.xml` file from WordPress's Tools › Export will do; Teme says so if it is another file.
3. Wait while it goes up. It goes up in pieces, so a dropped connection carries on where it was. If you close the page, open **Import** again and choose the same file: the upload picks up where it stopped. **Cancel the upload** keeps nothing.

When the file is up, Teme reads it and counts its posts, pages, media and authors. Then the site's plan opens.

## What the file can't bring

The plan lists what isn't in an export file, under **Not in an export file**:

- **Passwords and roles**: people you add get the role you choose, and set a password with "Forgotten your password?" the first time they sign in.
- **Where menus sit**: the menus come across unplaced. Place them under **Structure › Navigation** after the import; the report says how many came.
- **Redirects made by plugins**: each item's own address comes across. Redirects kept by a plugin such as Redirection don't.
- **Custom types Teme doesn’t have**: their items stay behind until the site has such a type. Add one with a plugin or a types file, then import again. WordPress’s own records, such as a theme’s custom CSS, styles and templates, aren’t content and are never listed.
- **Widgets and theme settings**: set up in Teme’s theme.
- The logo and the site icon: the file doesn’t say which picture was which. Choose them in the theme’s settings, under Logo and icon; the report reminds you.
- **Spam comments**: WordPress leaves them out of the export.

To bring these too, [connect the live site](import-from-a-live-site.md) with Teme Companion instead.

What the file holds but Teme doesn't bring is under **Not brought from this file**. That list ends with the data plugins keep on posts that Teme doesn't have a place for yet: one line per plugin, named by the plugin it most likely belongs to (**Probably** means Teme guessed from names), and one for settings no plugin matched, with counts only. An export file holds no plugin tables, so none are counted. Nothing in them is deleted: it stays on the old site. The finished import's report lists the same.

A plugin installed on Teme that says it imports another plugin's data brings what it can from the file: the settings that plugin kept on posts. An export file doesn't hold a plugin's options, or what it kept on people and on categories and tags, so the report says when a plugin needed those; import from the live site to bring them. Teme reads a plugin's settings when it reads the file, so if you turn such a plugin on after uploading the file, upload the file again before you import; the report says so too.

If the plan has the wrong file, choose **Use another file**.

A very large site takes longer and needs more of the server. Ask the operator to read "Moving a large site" in the operators' guide to sizing a server.

## To leave something behind

Under **Your choices**, every row of **What comes across** starts ticked. Untick a kind to leave it in the file: a yellow line under the row says what that does to the rest, and the list ends with **Bringing everything** or with *Leaving behind:* and the kinds you left. A later import of a newer file keeps those choices until you change them. Changing the ticks later means a full import again, not catching up from a newer file; the plan says so.

- Untick **posts** or **pages**, and their old addresses answer "not found" after the switch; links to them in other items stay as links to the old site. Untick both, and comments stay behind too.
- Untick **media**, and pictures stay on the old site as links (featured images keep showing from there).
- Untick **people**, and every item belongs to the person you choose under **Items whose author is gone**.
- Untick **categories** or **tags**, and posts come without them; their old addresses get no redirect.

The report lists what you left under **Left behind by your choice**. Those rows are not warnings, and they never stop the report from saying the site is ready to switch.

## To bring posts from some categories only

Under the tick for posts, choose **Only the categories I choose**, then tick them. Ticking a category ticks the ones under it; you can untick any of them. The line below says about how many posts that is: a post in two ticked categories is counted in both, so the real number can be a little lower.

- A post in two categories comes when either one is ticked. It comes once, and keeps both categories.
- Only the pictures the chosen posts and your pages use are copied, after the articles. You can also keep them on the old site as links. Other files, such as PDFs, all come.
- Comments, people and tags: only those of the chosen posts and your pages.
- Pages, menus and settings aren't affected.
- The other posts stay on the old site, and their old addresses answer "not found" after the switch.

The report says how many posts and pictures were left. To add more later, choose **Bring more categories** there: the plan opens again with the same choices, and you tick the others. What you already have stays.

## To make your choices and start

Under **Your choices**, the plan asks what the file can't say. Teme uses these for this import, and again if you import a newer file of the same site.

- **What comes across**: tick each kind to bring, or leave it behind (see [To leave something behind](#to-leave-something-behind)).
- **Authors**: each author in the file is matched by email to a person on this site. Choose for each one: the person here, adding them with a role, or crediting their posts and pages to someone. The import emails no one. Shown when people are ticked.
- **Items whose author is gone**: shown when people are left behind. Every item belongs to the person you choose.
- **Drafts, scheduled and private items too**: whether those statuses come with the posts and pages. Posts in statuses Teme doesn't have, such as the *Pitch* of an editorial plugin, come across as drafts with them, and Teme never publishes them for you.
- Each custom type Teme has, when the file holds such items, with its count.
- **Media files**: the file lists the media, but the files themselves are on the old site. Shown when media is ticked. Download them from it while it answers, bring the articles first and the pictures after, or keep them there as links. Links break when the old site closes. The plan says whether the old site answers now.
  - **Bring the articles first, then the pictures** gets the posts and pages up sooner. Until each picture is copied here, posts show it from the old site, so keep that site up. When the import finishes, a picture pass starts by itself: it copies the pictures posts use first, then the rest, and puts each one in place as it arrives. The import's report shows how far it has got. A post you change before its pictures arrive keeps showing them from the old site: replace them in the editor, where each one is marked *Shown from* and the old site's address. If some couldn't be copied, *Bring the pictures again* tries them once more.
- **Old attachment pages**: WordPress gave every uploaded file a page of its own, which Teme doesn't have. Shown when media is ticked. Teme sends anyone who follows an old one on, as one choice for the whole import: **Send them to the file**, or **Send them to the post or page the file was uploaded for** (to the file when it has none). With **Don't keep them**, each old one answers "not found". One line on **Tools › Redirects** answers for all of them, with a button to switch them off and on. The plan starts with what the site's SEO plugin did: the file for Yoast SEO or no plugin, the post for Rank Math. The report counts these in one line, and they don't hold up "Ready to switch".
- **Category and tag addresses**: the first part of the old address of the category and tag pages. Teme fills them from the file's links; change them if the old site used others.

Choose **Start the import**. Teme asks for your password first. The import runs in the background: you can leave the page, and the result reaches your inbox.

## To read the report

The report says what came across, with each warning and error. **Download the full report** gives you every item as a spreadsheet; **Download what needs attention**, only the ones with a problem. Fix them on WordPress and upload a newer file, or fix them here.

## To bring what changed

Under **Bring what changed**, choose **Upload a newer file**, after exporting the site again in WordPress. Teme brings what's new or edited since the last import, and leaves alone what you've changed here. Anything missing from the new file is listed on the report, never deleted.

## To change your choices, or run a full import again

While Teme still has the file, choose **Change what comes across** on the latest report. The plan opens again with the choices of the last import. Tick something you left behind, or leave the choices as they are, then choose **Start the import**. What came before isn't brought twice, what you've changed here stays, and what failed is tried again.

## To delete the uploaded file

The export file holds drafts, private posts and people's email addresses. When the import is done, choose **Delete the file…** under **Delete the uploaded file** on the report. What was imported stays, and so does the report. Teme deletes the file by itself 30 days after the last import from it ended; the report gives the date.

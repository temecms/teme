---
title: Import from a live site
audience: editors
kind: task
who: Administrators
screens:
  - tools.importer.show
sources:
  - resources/js/pages/tools/import
  - resources/js/components/import
  - app/Domain/Import/Planning/PluginLeftovers.php
---

# Import from a live site

Teme can move a WordPress site across in two ways. Its export file brings the site's content, and needs nothing installed on the old site: see [Import from an export file](import-from-an-export-file.md). Connecting the live site brings everything: posts, pages and media, people with their roles and passwords, comments, menus in their places, redirects, each post's search and social fields, the site's settings and its languages. Use it while the old site is up and you can install a plugin on it. Open **Tools › Import**.

Every item keeps its address: each one answers at the same address on Teme, or through a permanent redirect to its new one. The old site stays live while Teme reads it, and Teme changes nothing there.

## What the old site needs

Three things, all done in WordPress:

1. *The Teme Companion plugin*, installed and active. It is how Teme reads the site: it adds a site report under Tools › Teme site report, and lets Teme read the content, people, menus and redirects with an application password. Teme only reads through it. Teme needs version 0.2.0 or later; a site with Polylang needs 0.3.0 or later for its languages to come across, and 0.4.0 or later brings posts in other statuses, such as an editorial plugin's *Pitch*, across as drafts. Download it from [its releases page](https://github.com/temecms/teme-companion/releases); Tools › Import links there too.
2. *The site report*, made once: open Tools › Teme site report and run it. Teme reads it to count what comes across before anything is imported.
3. *An application password*: open Users › Profile for an administrator's account, and add an application password named Teme. Copy it: WordPress shows it once. Teme reads with that account, so it must be an administrator's. WordPress offers application passwords only over HTTPS.

## To connect the site

1. On **Tools › Import**, under **Add a site**, choose **Connect a site**.
2. Enter the **Site address**, the address readers use, such as `https://example.com`. Typed without `https://`, Teme adds it.
3. Enter the **WordPress user name** of the account that made the application password, and the **Application password**.
4. Choose **Connect**. It can take up to two minutes if the site is slow to answer.

Teme checks, in order, that:

- the address answers, isn't one Teme won't reach, and doesn't send Teme on to another address;
- the Teme Companion plugin is active there, and new enough;
- application passwords are switched on;
- WordPress accepts the user name and the application password, and the account is an administrator's.

If one fails, the form says which, in words, and keeps what you typed. Two causes are outside WordPress: a firewall or a bot check in front of the site blocking Teme, and a server that removes the sign-in before WordPress sees it. Whoever looks after the old site's hosting can let Teme through.

Teme keeps the application password encrypted, and never shows it again. The site then has its own page, with five steps: **Connect**, **Analyze**, **Choose**, **Import** and **Report**.

## What the plan shows

Teme reads the site report and shows the plan.

- **What comes across** counts the posts, pages, media files, categories, tags, people, comments, menus, redirects and site settings, and the languages when the site has Polylang. When posts and pages have their own SEO fields, it names the plugin they come from. On **Your choices**, each of those kinds has a tick so you can leave some behind. Posts in statuses Teme doesn't have, such as the *Pitch* or *Assigned* of an editorial plugin, are named in a line under the counts: they come across as drafts, and Teme never publishes them for you. The report says how many came across that way. They need Teme Companion 0.4.0 or later; with an older one the line says they stay on the old site.
- **Not imported** lists what stays behind for other reasons, each with why: custom types and custom taxonomies Teme doesn't have (those it has are counted under **What comes across**; see [What isn't brought](#what-isnt-brought)), subscribers, revisions, widgets and theme settings, and comments that plugins kept as likes, mentions or notes. It ends with the data plugins keep that Teme doesn't have a place for yet: settings stored on posts, settings no plugin matched, the plugins' own database tables, each named by the plugin it most likely belongs to (**Probably** means Teme guessed from names), with counts only. Nothing in them is deleted: it stays on the old site. The finished import's report lists the same.
- When custom types hold most of the site's published items, the plan warns you first: those addresses would answer "not found" after the switch. It counts only the custom types Teme doesn't have.

The counts are as of the site report. If the site has changed since, run Tools › Teme site report in WordPress again, then choose **Analyze again**.

## To leave something behind

Under **Your choices**, every row of **What comes across** starts ticked. Untick a kind to leave it on the old site: a yellow line under the row says what that does to the rest, and the list ends with **Bringing everything** or with *Leaving behind:* and the kinds you left. Catch-ups keep those choices. Changing the ticks later means a full import again, not a catch-up; the plan says so.

- Untick **posts** or **pages**, and their old addresses answer "not found" after the switch; links to them in other items stay as links to the old site. Untick both, and comments stay behind too.
- Untick **media**, and pictures stay on the old site as links (featured images keep showing from there).
- Untick **people**, and every item belongs to the person you choose under **Items whose author is gone**.
- Untick **categories** or **tags**, and posts come without them; their old addresses get no redirect.

The report lists what you left under **Left behind by your choice**. Those rows are not warnings, and they never stop the report from saying the site is ready to switch.

## To bring posts from some categories only

Under the tick for posts, choose **Only the categories I choose**, then tick them. Ticking a category ticks the ones under it; you can untick any of them. The line below says about how many posts that is: a post in two ticked categories is counted in both, so the real number can be a little lower.

- A post in two categories comes when either one is ticked. It comes once, and keeps both categories.
- Only the pictures the chosen posts and your pages use are copied, after the articles. Other files, such as PDFs, all come.
- Comments, people and tags: only those of the chosen posts and your pages.
- Pages, menus and settings aren't affected.
- The other posts stay on the old site, and their old addresses answer "not found" after the switch.

The report says how many posts and pictures were left. To add more later, choose **Bring more categories** there: the plan opens again with the same choices, and you tick the others. What you already have stays.

## To list the site's other addresses

Posts are often written under more than one address: a staging copy, an old domain the site once had, or a separate host that once served the site's uploads. Links and pictures on those addresses would otherwise come across as links to another site. Under **Other addresses of this site**, list them, and Teme treats them like the site's own: a link to a post there becomes a link to the post here, and a picture there from the site's uploads is matched to its file in the media library.

- **Suggested from this site’s links** lists the hosts under the site's own domain that its posts link to, such as `stage.example.com`, with how many links each has. Tick the ones that are this site.
- **Add a host** takes another one, typed as a host name only, such as `old-example.com`. An old domain or a storage service is never suggested, so type it here.
- **Saved addresses** lists those already kept. Untick one to drop it.

Choose **Save**; Teme asks for your password first. Up to ten can be listed. You don't need to list the address with or without `www.`: Teme treats both as the same.

The list can be changed from the report too, between imports. It can't while an import is running, and it applies from the next import or catch-up.

## To make your choices and start

Under **Your choices**, the plan asks what the site can't say. Teme uses these for this import and for each catch-up after it.

- **Custom roles**: WordPress roles Teme doesn't have. Choose the Teme role people with each one get, or to leave them behind. Shown only when the site has such roles.
- **What comes across**: tick each kind to bring, or leave it behind (see [To leave something behind](#to-leave-something-behind)).
- **Include drafts and scheduled items**: whether those statuses come with the posts and pages.
- **Items whose author is gone**: posts and pages whose WordPress author was deleted belong to the person you choose. When people are left behind, every item belongs to this person.
- **Images from other sites**: posts that show images kept on other sites. Your posts go on showing them from there, as they do now; an image disappears if its site removes it, and the editor names the site under each one. Tick a site to copy its images into the media library instead. Shown only when posts have such images.
- **Media files**: how the files come across, when media is ticked. With only some categories chosen, there is nothing to choose: the pictures they use follow the articles.
  - **Download them with the articles** copies each file as the import reaches it.
  - **Bring the articles first, then the pictures** gets the posts and pages up sooner. Until each picture is copied here, posts show it from the old site, so keep that site up. When the import finishes, a picture pass starts by itself: it copies the pictures posts use first, then the rest, and puts each one in place as it arrives.
- **Old attachment pages**: WordPress gave every uploaded file a page of its own, which Teme doesn't have. Teme sends anyone who follows an old one on, as one choice for the whole import: **Send them to the file**, or **Send them to the post or page the file was uploaded for** (to the file when it has none). With **Don't keep them**, each old one answers "not found". One line on **Tools › Redirects** answers for all of them, with a button to switch them off and on. The plan starts with what the site's SEO plugin did: the file for Yoast SEO or no plugin, the post for Rank Math. The report counts these in one line, and they don't hold up "Ready to switch".
- **Pause between requests**: how long Teme waits between its requests to the old site, from none to five seconds. The old site stays live while Teme reads it, and a pause keeps it quick for its readers.

People come across with their WordPress roles and their passwords.

Choose **Start the import**. Teme asks for your password first.

A very large site takes longer and needs more of the server. Ask the operator to read "Moving a large site" in the operators' guide to sizing a server.

## To bring a copy of the uploads folder

When the old site is closed or only on a local address, or when many pictures would load a live site, make a copy of its `wp-content/uploads` folder and zip it. Under **Copy of the uploads folder** on the plan, choose the zip. It uploads in pieces, and a dropped connection carries on. Teme then takes each picture from the copy and asks the old site only for pictures the copy lacks. The copy is kept for later catch-ups. The report says how many pictures came from the copy and how many from the old site. A copy of up to 10 GB can be uploaded here; a larger one is attached by an operator. The copy never brings the files in the folders of protected plugins, such as order forms and logs, and the report says how many were left out. To delete the copy, choose **Delete the copy now** on the plan; it can't be deleted while an import from the site is running.

## To follow, stop and carry on

The import runs in the background. You can leave the page: it carries on, and the result reaches your inbox. Open the site on **Tools › Import** to see how far it has got. The page shows the imported, warning and failed counts and the time left, then a timeline with a block for each run, newest first: every step with how long it took, and the running step with its own bar, how many are done, how many are to go and how long that step has left. Time left appears once the step has run for two minutes and a percent is done.

**Stop the import** stops it where it is. **Carry on** picks up where it stopped; Teme asks for your password first. Carrying on never brings anything twice.

An import also stops by itself when the old site refuses in a way trying again won't help, or stops answering for about an hour. The page says why. Put that right, then choose **Carry on**.

## To follow the picture pass

When you chose **Bring the articles first, then the pictures**, the report has a **Pictures** section: how the picture pass stands, how many files it has brought, and how many posts still show pictures from the old site. **Show the picture pass** opens its own page.

A post you change before its pictures arrive keeps showing them from the old site: replace them in the editor, where each one is marked *Shown from* and the old site's address. If some couldn't be copied, **Bring the pictures again** tries them once more.

## To read the report

The **Report** says what came across, by kind, with each warning and error. It ends with a verdict: ready to switch when nothing failed and every old address answers on Teme, or how many problems need attention. Warnings never hold it up.

**Download the full report** gives you every item as a spreadsheet; **Download what needs attention**, only the ones that failed or have a warning. Fix them on WordPress or here, then catch up.

**The whole import** lists both runs when the pictures came after the articles, what each brought and a file for each run. **Whole import (CSV)** and **Needs attention (CSV)** cover both runs together, with the run each line came from.

## To bring what changed

Import early, check the site on Teme, and bring what changed on WordPress just before you switch. On the latest report, choose **Catch up**. Teme brings the posts and pages that are new or edited since the last import, new comments and new redirects, with the choices you made then; Teme asks for your password first.

Anything deleted on WordPress since is listed on the report, never deleted here. A catch-up reads only what changed, so an item that failed before and hasn't changed isn't tried again: the report says how many. Run a full import to retry them.

## To change your choices, or run a full import again

On the latest report, choose **Change what comes across**. The plan opens again with the choices of the last import. Tick something you left behind, or leave the choices as they are, then choose **Start the import**. What came before isn't brought twice, what you've changed here stays, and what failed is tried again.

## To forget the site

When you've switched to Teme, choose **Forget this site** on the report, then revoke the application password in WordPress, under Users › Profile. Teme deletes its copy of the password. What was imported stays, and so does the report. To import from the site again, choose **Connect again** and enter a new application password.

## What isn't brought

Some things stay behind, and the plan or the report says so:

- *Custom types and custom taxonomies Teme doesn't have*: a custom type comes across only when Teme already has a type for it, added by a plugin or a types file that names the WordPress type it takes. Items of any other custom type are skipped, and the report says each one is a type Teme doesn't import yet. Their addresses would answer "not found" after the switch. Custom taxonomies work the same way: terms come across only for a taxonomy Teme has. To bring them, add the type or taxonomy on Teme first, then import again. The plan tells you which are which: those Teme has are counted under **What comes across**, and the others are listed under **Not imported**.
- *Layouts made by other plugins*: blocks from a page builder or a blocks plugin that Teme can't turn into its own come across as an *Imported content* card holding their markup as it was. You can read it, move it or delete it. WordPress's own layout blocks, such as columns and groups, keep what they held, in order, without their layout: Teme's theme owns the layout. Blocks WordPress drew when the page loaded, such as the latest posts, are left out, since the theme does that job.
- *Data that plugins kept for themselves*: it comes across only when a plugin installed on Teme says it imports that plugin's data. Otherwise it stays behind.
- *Widgets and theme settings*: set up in Teme's theme. The site's logo and icon do come across, and so does the SEO plugin's default social image when Teme has none yet; the report says when one was a picture the import didn't bring.
- *Subscribers*: readers can't have accounts on Teme yet. Their comments come across, and those who have published posts come as contributors.
- *Revisions*: earlier versions stay in WordPress.

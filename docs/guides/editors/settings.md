---
title: The site's settings
audience: editors
kind: task
who: Administrators change settings; other roles can read this page to know what exists
screens:
  - settings.show
  - settings.email
  - settings.discussion
  - settings.seo
  - settings.addresses.show
  - settings.ai
  - settings.site-code
  - settings.fediverse
  - themes.index
sources:
  - resources/js/pages/settings
  - resources/js/lib/nav-sections.ts
  - resources/js/components/fields
  - resources/js/components/plugins
  - resources/js/layouts/settings
  - resources/js/pages/themes
  - resources/js/components/themes
  - app/Domain/Settings
  - app/Domain/Mail
  - resources/js/components/email
  - app/Domain/Seo
  - app/Domain/Addresses
  - app/Domain/SiteCode
  - resources/js/components/seo
  - resources/js/components/regions
  - resources/js/components/editor/cards/site-code-card.tsx
  - resources/js/components/media/regenerate-copies.tsx
  - app/Domain/Ai
  - resources/js/components/ai
  - resources/js/pages/tools/ai-activity.tsx
  - app/Providers/SettingsServiceProvider.php
---

# The site's settings

**Settings** is for the things that apply to the whole site. It opens on a list of the Settings pages you may open, by subject: **Site**, **Content**, **Being found and followed**, **Security and access** and **Advanced**. A plugin's settings are on the plugin's own page: open it from **Plugins**. Changing most settings takes the administrator role; the [roles table](README.md#what-you-can-do) says who can. Every setting and its default is listed in the [settings reference](../../reference/settings.md), which this page does not copy.

Each Settings page shows only itself. On a wide screen, a long one lists its sections at the side: choose one to jump to it. Choose **Settings** at the top to go back to the list.

## To change the site's name, tagline, time zone and language

1. Open **Settings › General**.
2. Under **Site**, change the **Site title** and the **Tagline**.
3. Under **Contact**, change the **Administration email**.
4. Under **Time and language**, choose the **Time zone** and the **Language**.
5. Choose **Save** in the bar that appears.

The time zone decides how dates are shown and when scheduled items go live. Changing the language rebuilds search in the background, and a banner at the top of the admin says so until it is done; see [status banners](status-banners.md).

## To choose the site's color

The **Brand colour** is on **Settings › General** too, in its own section, and **Save** saves it with the rest of the page. Beside it, a line says how well text reads on it. It is used by the theme, so it can look different from theme to theme. The site's name, tagline and brand color stay when you change theme.

## To add the site's social links

1. Open **Settings › General**, and find **Social links**.
2. Choose **Add a link** and paste the address of your page there, such as your Facebook or YouTube page. Teme knows the well-known networks from their address and gives each its icon and name. For any other site, type a name.
3. Move the links into the order you want, and choose **Save**.

Your theme decides where they show, and not every theme shows them yet: the theme that comes with Teme doesn't. When **Settings › Search and social** says who the site represents, search engines are also told that these pages are yours.

## To choose the home page and how many items a list shows

Open **Settings › Home page and lists**. Choose what the home page shows: your latest posts, or a page you choose. Then set how many items each page of a list shows. Leaving it at 0 uses the theme's own number. Under **Types on the home page and in the main feed**, tick the kinds of item the latest list and the site's feed carry: only Posts are ticked until you change it, and a new kind of item is never added on its own. A category's or a tag's page always lists everything filed under it. Choose **Save**. That saves the home page too.

The feeds are set on this page too, under **Feeds**: choose how many of the newest items each RSS feed holds, and whether it carries the full text or only the excerpt.

## To change how items are addressed

Open **Settings › Addresses**. It shows the shape of the addresses of every public kind of item, category, tag and author, with examples of how a real one will read. Each kind of item with an archive page, other than posts, also has the address of that page here, one word: it lists every published one, newest first, and its feed is that address followed by `feed/`.

1. Choose a shape for posts, such as **Post name** or **Day and name**, or **Custom** and write your own **Pattern**. **Add a token** puts a part such as {slug} at its end.
2. Check the box under it, which shows where a post would be, and the **Valid** mark beside it.
3. Choose **Save**.

The page then shows progress while the addresses are updated: "Every address is up to date." means it has finished. Old addresses keep working: visitors and search engines are sent to the new one. If two kinds would share one address, the page says so and does not save.

## To control what search engines and social sites see

Open **Settings › Search and social**. It sets the titles search engines show, what they may list, the cards social sites show, the sitemap and what robots.txt says. The feeds are set under **Settings › Home page and lists**. Choose **Save**.

While **Discourage search engines** is on, the whole site is hidden, so the switches that hide one kind of page are greyed out. They keep what you chose and work again when you switch it off.

A copy of the site that isn't the live one asks search engines to stay away, whatever these settings say.

To change these for one item, see [writing](writing.md).

## To say what search engines and social sites show for the home page

While the home page shows your latest posts, open **Settings › Search and social**. **Home page** is its first part.

1. Under **Description**, write one or two sentences on what the site is about. Left empty, your tagline is used. The preview under the fields shows the result as you write.
2. To choose what a shared link shows, open **When someone shares the link**: a **Picture**, a title and a text. Each one left empty uses what the line under it says.
3. With more than one language, choose each in turn. A language with no description of its own uses its own tagline.
4. Choose **Save**. It saves every language at once.

While a page is the home page, all of this is in that page's own **Search and social** box, and a button here opens it.

## To set up the site's email

Open **Settings › Email**. The site sends email by itself: password resets, invitations, notices about comments and backup warnings. It needs an account with an email service; some are free for a small number of emails. This isn't for newsletters, and it reads no mail.

1. Choose **Your email service**. The ones made for sending from a website are best. A mailbox you already have works for a small site, but it limits how many emails it sends in an hour. If yours isn't listed, choose **Another service** and fill in its mail server and port.
2. Fill in the two boxes with what the service gives you, usually on a page of its own about SMTP. They are often not what you sign in to its website with.
3. Under **Who it comes from**, give an address of your own site. Your email service asks you to confirm that you own its domain, once. The name is the site's own unless you type another.
4. Choose **Send a test email**. It goes to your own address and uses what is on the page, saved or not. If it fails, the page says what to do, with the mail server's answer under it.
5. Choose **Save**. Teme asks for your password.

The password or key is kept encrypted and never shown again; choose **Replace** to type a new one. If the page says your server's own settings come first, whoever runs the server set the email up, and changes it there. The test still works.

## To add code to every page

Open **Settings › Site code**. Use it for code that belongs on every public page, such as analytics. Code here runs in every reader's browser, so add only code you trust.

1. Choose **Add code to every page** and name it, so everyone can tell what it is.
2. Choose where it goes, then paste the code.
3. Leave **Switched on** on to add it to every page, and choose **Save code**.

Each piece of code is a card saying where it goes and whether it is on; **Switch off** keeps it without adding it to any page. Saving may ask for your password. Every change is logged, with what it was before. If the host has switched site code off, the page says so; nothing is added to any page and nothing here can be changed.

If the code loads from websites it doesn't name itself, list them under **This code also loads from**, under what each is used for: scripts, connections, frames and images, or open **More kinds: styles, fonts, audio and video, forms** for the rest. Write one a line, such as `plausible.io`, or `*.example.com` for every website under it. A website joins pages only for its kind, and forms only when you list it under forms. Wide names such as `*.com`, and shared hosts where anyone can publish a script, are refused.

This page is for the site's own code. An ad or another piece of code in a plugin's form is approved where it is written: when someone who may change site code saves it, their save approves its scripts and the websites it names. When someone else saves it, it waits, and is blocked, until a person who may change site code chooses **Approve** under the code; **Refuse** keeps it blocked. A line under the code says which websites it loads from. If the code turns out to need one it doesn't name, open that line and add it. An ad network whose websites keep changing, such as AdSense, isn't kept working by a list of websites.

To see everything a plugin may run and load, open **Plugins**, then **What it may do** in the menu on its row. It lists each script and website, who allowed it and when, and lets you take one back or allow one that was refused. A website allowed there applies to everything the plugin shows. One marked as kept on the update was already in code saved before Teme asked about websites.

Code for one spot, such as an ad in a sidebar, goes in a theme region instead: open the region under **Structure › Regions**, add a **Custom HTML** card and paste the code into its **Code** box. If the code loads from hosts it doesn't name itself, add them under **More: hosts this code loads from** in the card's settings. Only administrators see or change that code, and saving or publishing a change asks for your password again. To take the code off the site for a while, choose **Hide** on the card and publish; **Show** puts it back, with your password asked again. Removing the card works too, and the region's history brings it back.

## To choose the theme

Open **Themes**. A theme draws the site; it adds no features of its own.

1. Choose **Preview** on a theme's card to see your site with it, beside its settings.
2. Choose where each menu shows under **Menus**.
3. When you are ready, choose **Activate**. Teme says what comes along before anything changes.

[Plugins and themes](plugins-and-themes.md#to-change-the-theme) has the whole of it.

## To set the logo and the site icon

Open **Themes**, then **Customise**. Under **Logo and icon**, choose a **Logo** and a **Site icon** from the media library, then choose **Save**. The logo is a PNG, JPEG, WebP or SVG picture; an SVG stays sharp at any size. The theme shows it in its header, linked to the home page, and shows the site title when there is none. A theme that shows only the site title says so there; the logo is still given to search engines when the publisher under Settings › Search and social has no logo of its own. Moving the logo to the trash puts the site title back in the header.

## What each Settings page is for

### General

The site's name, tagline, contact address, time zone, language and brand color. Administrators change it.

### Email

How the site sends email, and who it comes from. Administrators change it.

### Trash

How long the trash keeps items and comments. Administrators change it.

### Home page and lists

What the home page shows, and how many items each page of a list holds. Administrators change it.

### Comments

Whether the site has comments, who can comment, which comments wait for approval, and the emails they send. Administrators change it; see [comments](comments.md).

### Search and social

Titles in search results, what search engines may list, social cards, feeds, robots.txt and the 404 log. Administrators change it.

### Addresses

The public addresses of every public kind of item, category, tag and author, and of each archive page. Administrators change it.

### Uploads and images

Limits on the files people can upload, the image widths Teme makes, and the format the copies are made in (**Copies in**). Administrators change it.

**Regenerate copies**, below the form, clears the smaller copies of every image and makes them again as they are asked for. It asks for your password. While it goes the card shows how far it is, with **Stop**; a stopped run has **Carry on**. The same progress shows on Tools › Jobs. The originals are never changed.

### Sign-in

How everyone with an account signs in: password rules, sign-in limits and how long sessions last; and where people's pictures come from. Changing a sign-in rule asks you to confirm your password. Administrators change it.

### Site code

Code added to every public page. Administrators change it.

### AI

The AI services Teme may use, the model each task uses, and how much people may ask. Administrators change it.

A plugin whose AI tasks search the web has a "Web search for" switch here, under its name. It is on once you agree to the plugin, and switching it off stops those tasks. The AI service picks its search words from what the task sends, so a search may quote a draft, and each search adds a fee that counts against the AI budgets.

**Runs with tools** under Models is the model a plugin's runs with tools use. Only models that can use tools are offered, and with none chosen no run can use tools. **Tools the assistant may use** has a switch for each tool a run may offer the model: three read the site (search, read one item, list categories and tags) and two only propose (a new draft, a change), so nothing is ever changed without the person it is for. Every tool runs as that person, with exactly their rights. **Most rounds in one run** caps how many times a run may go back to the model. When every tool is off, no run can start. Tools › AI activity shows each run as one row, with its rounds, the tools it called and what it proposed, never what it was asked or answered. **Runs with tools only** narrows that list to them, and a run's **Details** list every tool it called, in order, with what each came to. **Export CSV** there downloads the requests the filters leave, for a spreadsheet: when, who, the task, the item, the result, the model, the tokens and the cost. A cost Teme doesn't know is left empty.

What a run proposes waits for you in a **Proposals** block that Teme itself draws, on the plugin's page. Each proposal shows what it would change beside what the item holds now. **Use** saves a change as a new revision (or makes the draft), **Discard** puts it aside, and Discard, or Use on a change, can be undone for a few seconds. If someone saved the item after it was proposed, the proposal says who and when, and can no longer be used. A proposal nobody uses within 7 days lapses.

### Languages

The language your site is written in, and the other languages it publishes in. **Default language** names the language every item is in unless it says otherwise; change it on **General**. **Other languages** lists each one with its address prefix, whether readers see it, and how much is written in it: **Add a language** adds another, **Change** changes its prefix or hides it from readers while it is translated, and **Remove** removes it once nothing is written in it. **Translated content** says which content types and taxonomies have versions in other languages. Administrators change it.

### Apps and AI assistants

Whether AI assistants, other apps and scripts may work on the site, what each one may do, and what it did, with **Undo**. Each works as one person and can't do more than that person may. **Limits** holds how much one may do in a minute and in an hour. Connecting one asks you to confirm your password. [Apps and AI assistants](apps-and-ai-assistants.md) says how. Administrators change it.

### Fediverse

Whether people on Mastodon and other fediverse servers can follow the site, and who they can follow: the blog, its authors, or both. Switching it off pauses it and keeps the followers. It also lists the site's accounts, the servers not answering, and the blocked servers. Administrators change it.

### Connected accounts

Accounts on other services, such as Mastodon, that plugins post to or send through. **Connect an account** sends you to the service to sign in; Teme keeps the access key and never shows it. Each plugin lists the accounts it uses, and **Sign in again** appears when a service stops accepting one. Disconnecting stops every plugin from using it straight away. Teme makes its own app on each Mastodon server the first time an account connects there, and **Forget** removes that for a server no account uses. Administrators change it.

### Updates

The Dokploy API key Teme uses to update the site from Tools › Updates, on a site that runs on Dokploy. It is kept encrypted and never shown again, and saving it asks you to confirm your password. When Teme can't use the key, or has none, the page says why in one sentence. Those who may update Teme change it.

## To find a setting

Type in **Find a setting**, at the top of **Settings**, for example "time zone". It finds a plugin's settings too. Press / on that page to start typing there. The settings that match open in a list under the box, the words you typed marked; choose one, or move with the arrow keys and press Enter, to go to it.

## To save your changes

Each page is a set of titled sections. Once you change something, a bar appears that says how many changes wait, with **Save** and **Discard**. On/off settings are switches, and they wait for **Save** like the rest of the page. If a setting can't be saved, the bar says how many need attention. After a save, the title says "Saved just now". On **Comments**, the switch at the top acts at once, with no button; while the rules below have unsaved changes it waits until you save or discard them.

If you leave a page with changes unsaved, the admin asks first. If you may see a Settings page but not change it, the page says so, and names the permission that changes it.

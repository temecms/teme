---
title: The site's status messages
audience: editors
kind: task
who: Whoever the banner is for; most are for administrators
screens:
  - dashboard
  - types.index
sources:
  - resources/js/components/header/site-status.tsx
  - resources/js/components/header/status-sheet.tsx
  - resources/js/components/dashboard/needs-you.tsx
  - resources/js/components/dashboard/site-health.tsx
  - app/Domain/Status
  - app/Domain/Seo
  - app/Domain/Addresses/AddressSettingsGroup.php
  - resources/js/pages/types
  - resources/js/lib/nav-sections.ts
---

# The site's status messages

When something is wrong or in progress that you can fix, the **Site status** mark in the top bar shows how many things need a look. Choose it to read them, each with what to do. On Home, the same problems stand in **Needs you**, and **Site health** names the checks that pass. This page says what each message means and what to do.

## To act on a message

- The most serious comes first.
- Only people who can fix the problem see it. An editor sees the menu message; an administrator sees all of them.
- A message has no dismiss. It goes when the problem does.
- Some messages have a button that takes you where you can fix it. Others have none, because the fix is on the server: tell whoever runs the server what the message says.

## What to do when the banner says the theme can't be used

<!-- banner: ThemeUsable -->

The banner says the site's theme isn't installed, or can't be used, so visitors see a plain fallback. It is the most urgent of all, and administrators see it.

Choose **Choose a theme** and pick one that works. If the theme is yours and was working, tell whoever runs the server: its files may have been removed.

## What to do when the banner says scheduled posts aren't publishing

<!-- banner: SchedulerRunning -->

The banner says the scheduler hasn't run, or when it last did. Scheduled posts, backups and other timed work wait until it does. This banner has no button. Tell whoever runs the server what the banner says, so they can start it.

## What to do when the banner says visitors' addresses are hidden

<!-- banner: VisitorAddressesHidden -->

The banner says a proxy in front of the site passes visitors' addresses along, but Teme doesn't trust that proxy, so every reader looks like the proxy. Comments, sign-in limits and statistics then all see one address. It has no button. Tell whoever runs the server, and give them the banner's words: the setting is `TRUSTED_PROXIES`, in the host's environment, and the site must be deployed again after it is added. When the banner says `TRUSTED_PROXIES` is right as it is, the proxy in front of Teme is what to change: it must trust Cloudflare's addresses. The banner goes by itself once the setting is right and a visitor has come in.

## What to do when the banner says visitors are asking for another address

<!-- banner: SiteAddressAnswers -->

The banner names an address visitors keep asking for, and the only one this site answers to. Everyone who asks for the other one sees "This page can't be shown". It has no button. Tell whoever runs the server, and give them the banner's words. If the address visitors ask for is the right one, they set `APP_URL` to it in the host's environment and deploy again. If it isn't, such as `www` in front of the site's name, they send it on to the site's own address in the proxy or at the DNS provider. The banner goes within an hour of the last visitor who asked for it.

## What to do when the banner says the site can't send email

<!-- banner: EmailSetUp -->

The banner says the site can't send email, so password resets, invitations and backup warnings reach nobody. Administrators see it. Choose **Set up email** to open **Settings › Email**, choose your email service there and send a test: [Settings](settings.md#to-set-up-the-sites-email) says how. The banner goes once email is set up.

## What to do when the banner says background work is waiting

<!-- banner: QueueWorkerRunning -->

The banner says that uploaded images' sizes and other background work are waiting, because no worker is taking jobs. It has no button. Tell whoever runs the server, and give them the banner's words: it names the jobs that are waiting.

## What to do when the banner says rebuilding addresses has stopped

<!-- banner: AddressRebuildStalled -->

After you change how addresses are made, Teme rebuilds them in the background, part by part. This banner says a rebuild hasn't moved for 15 minutes, so some addresses are still the old ones. It has no button.

- When it says the scheduler queues it again, wait: Teme picks the rebuild up where it stopped within a few minutes. If the banner stays, tell whoever runs the server that the scheduler may not be running.
- When it says an administrator needs to start a new rebuild, a part of the rebuild failed or was retried three times. Start it again from Settings › Addresses.

## What to do when the banner says some changes can show late

<!-- banner: PageCacheCdnPurges -->

One of two banners says that some changes can show up to a while late. This one says the service in front of the site refused the last request to clear changed pages. Readers may see old pages until the saved copies run out. It has no button; tell whoever runs the server. Until it is fixed, you can clear the copies Teme holds; see [the page cache](page-cache.md).

<!-- banner: PageCacheFolderShared -->

The other banner has the same lead: some changes can show late. It says that a part of Teme on the server clears saved pages from a folder the web server doesn't read. It has no button either. Tell whoever runs the server, and give them the banner's words, which name the server.

## What to do when the banner says the backups need a look

<!-- banner: BackupsSafe -->

The banner repeats the first thing wrong with the backups, in the words of the backups screen. Choose **See the backups** and read the verdict; the page [backups](backups.md) explains it. An administrator sees this banner.

## What to do when the banner says plugins or themes from the backup couldn't be fetched

<!-- banner: ExtensionsFromBackup -->

After a site is restored, Teme asks for the plugins and themes the backup listed, one after another, once the installer is running. The banner names the ones it couldn't get back: a package from a private source whose key isn't saved here, one its author has removed, or one from a source this server doesn't allow. Choose **See the install requests**, read why on the request that failed, then install the package again from its source on the Plugins or Themes screen. The banner goes when each is installed again, or when a newer restore replaces the list; there is nothing to remove. An administrator sees it.

## What to do when the banner says no menu is chosen

<!-- banner: NavigationSlotsBound -->

The banner says that no menu is chosen for a place in the theme, so visitors see nothing there. Choose **Choose menus**, pick a menu for each place, and save. See [categories, tags, menus and regions](organising.md).

## What to do when the banner says the API now answers an address

<!-- banner: ApiAddressTaken -->

The banner says that every address starting /api/ now belongs to Teme’s API, so something on your site that used one can no longer be reached there. It names what: a post, page or other item; a category, tag or author; a setting in **Settings › Addresses**; or an old address. For an item, a category, a tag or an author, choose **Edit it** and give it another address. For a setting, choose **Open Addresses** and choose another. For an old address, choose **Open Redirects**, then point it at the new address or remove it. Whoever manages the site’s addresses sees this banner.

## What to do when the banner says a redirect no longer answers because of a language

<!-- banner: LanguageHomeShadowsRedirect -->

The banner says that a redirect from an old address, such as /fr/, no longer answers. That address is now the home page for one of the site’s languages, and a home page comes before a redirect. Choose **See the redirect**. It opens **Tools › Redirects** at that redirect. Point the old address somewhere else, or remove the redirect. Whoever manages redirects sees this banner.

## What to do when the banner says the person the site represents has no account

<!-- banner: RepresentedPersonGone -->

The banner says the person the site represents no longer has an account, so search engines are told nobody in particular publishes it. Choose **Choose who publishes the site**. It takes you to **Settings › Search and social**. Pick who publishes the site there. See [the site's settings](settings.md).

## What to do when the banner says search is being rebuilt

<!-- banner: SearchLanguageRebuilding -->

The banner says it is rebuilding search for a language, with the number of items to go. This follows a change of the site's language in **Settings › General**. The banner has no button and goes by itself when the rebuild is done.

## What to do when the banner says a saved type can't be used

<!-- banner: StoredTypesRefused -->

The banner says a content type saved on this site can't be used: its key or admin address now clashes with code, or it names a taxonomy or feature that is gone. One saved type is named with the reason; several are listed together. Administrators who may manage types see it. Choose **Open Types**: the list shows each saved type that can't be used, with the reason. Choose **Edit to fix** to change what the reason names, or delete the type if it has no items. You can also bring a corrected file with `php artisan teme:types:import`.

<!-- banner: StoredTaxonomiesRefused -->

The banner says a taxonomy saved on this site can't be used: its key or admin address now clashes with code, or it names a content type that is gone. One saved taxonomy is named with the reason; several are listed together. Administrators who may manage types see it. Until it is put right, its term screen, its pickers in the editor and its public pages are missing. Choose **Open Types** to see which types use it, or bring a corrected file with `php artisan teme:types:import`.

## What to do when the banner says a Teme release is available

<!-- banner: UpdateAvailable -->

The banner says a newer Teme release exists and which version the site runs. It says so with security fixes when any newer release carries them. Choose **See the update** to read what is new and what updating means for the site. The link is not shown on **Tools › Updates** itself, since you are already there. Administrators see it. It is the least urgent banner, unless it mentions security fixes.

## What to do when the banner says a plugin can't run

<!-- banner: PluginsRunning -->

The banner says an enabled plugin can't run, and why, or that Teme disabled a plugin after it failed to start five times, or that a plugin has stopped part of its work after repeated errors. Administrators see it. Tell whoever runs the server what the banner says: the fix is in the plugin's code or in the site's build. Choose **Open Plugins** to see each plugin's state and why, under **Manage › Plugins**; the link is not shown on that page itself. If a plugin's new version asks for more access, review it there.

<!-- banner: ProviderChoiceGone -->

The banner says a provider slot's chosen plugin is no longer enabled or installed, so Teme's own provider stands until someone chooses again. Choose **Open Provider choices** to pick another plugin for that slot, or none; the link is not shown on that page itself. A choice cleared because its plugin was turned off does not show this banner: the notice on that page says so.

## What to do when the banner says a security plugin's visitors can still see pages

<!-- banner: GatesUnseenPages -->

A security plugin refuses some visitors, but the site's stored pages are served without asking Teme, by the web server or by a CDN in front of the site, so those visitors can still read them. The banner has no button, and an administrator sees it. Tell whoever runs the server: they can keep pages in a store Teme answers from, or refuse the same visitors at the CDN.

<!-- banner: GatesHealth -->

Another banner says a security plugin's rules can't do all they say: a speed limit is off because the site has no fast counter, some addresses in TEME_GATE_ALLOW aren't addresses, or Teme can't read the file the rules are kept in. It has no button. Tell whoever runs the server, and give them the banner's words.

## What to do when the banner says pages are served by Teme because of page headers

<!-- banner: PageHeadersNeedTeme -->

A plugin adds security headers to every page, so Teme serves each page itself, from its page cache, instead of letting the web server hand out the stored file. Pages stay cached and fast; only the web server's own shortcut is off while those headers are on. The banner names the plugin and has no button. Nothing needs doing: if the shortcut matters more than the headers, turn the headers off in that plugin's settings.

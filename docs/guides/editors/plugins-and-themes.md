---
title: Plugins and themes
audience: editors
kind: task
who: Administrators
screens:
  - plugins.index
  - plugins.add
  - plugins.slots
  - themes.index
  - themes.add
sources:
  - resources/js/pages/plugins/index.tsx
  - resources/js/pages/plugins/add.tsx
  - resources/js/pages/plugins/slots.tsx
  - resources/js/pages/themes/index.tsx
  - resources/js/pages/themes/settings.tsx
  - resources/js/pages/themes/add.tsx
  - resources/js/pages/dashboard.tsx
  - resources/js/components/themes
  - resources/js/components/plugins
  - resources/js/lib/nav-sections.ts
  - resources/js/pages/navigation
  - resources/js/components/extensions
  - app/Domain/Plugins
  - app/Domain/Extensions
---

# Plugins and themes

A plugin adds something the site can do. A theme decides how the public site looks. Open **Plugins** or **Themes** in the menu.

Plugins are trusted code: one runs with the same reach as Teme itself. Add only plugins from people you trust.

## To add a plugin

1. On **Plugins**, choose **Add plugin**.
2. Search for what you need under **Browse**, and open a plugin to see its pictures, what it may do and what is new.
3. Choose **Install**, and type your password. Your site keeps running as it is until the plugin is ready.
4. Read what it asks to do, then agree to turn it on. Choose **Later** to leave it installed and off.

For a plugin that isn't listed, use the tabs **Upload a ZIP** or **From GitHub**. Teme's directory hasn't checked those, so add one only when you trust who made it. **Advanced: Packagist, or a vendor's own source**, under both, is for developers, and for plugins sold with a licence key.

If it waits and nothing happens, tell whoever runs the server.

## To add a theme

1. On **Themes**, choose **Add theme**.
2. Search for the kind of site you have under **Browse**. A theme's name opens its pictures and what is new in it.
3. Choose **Install**, and type your password.

You come back to **Themes** when it is ready. It isn't in use until you activate it: see [To change the theme](#to-change-the-theme). A theme that isn't listed is added from a ZIP or from GitHub, as a plugin is.

## To turn a plugin on

On its row, choose **Turn on**. The first time, and whenever it wants more than you agreed to, Teme shows what it asks to do first.

## To update a plugin

Teme looks for new versions every hour. The number beside **Plugins** in the menu says how many are ready, and each shows on its own row, with **What's new** when its maker says.

- Choose the button on its row, or **Update all**. They are updated one after another, and you can leave the page.
- When a new version asks for more access, the row says it needs your yes. Choose **Read what it asks**. The version you have stays until you agree.
- After an update, the row offers the way back to the version before it.
- For any other version, open the row's menu and choose **Another version…**.

Teme can't find new versions of a plugin you uploaded as a ZIP, or one that is part of your site's build. It also tells you when a new version doesn't work with your Teme yet.

## To open a plugin

On **Plugins**, choose **Open** on its row. Everything the plugin has is there, as tabs: its own screens, then its **Settings**. When the plugin has a line of its own in your menu, they are listed under that line instead. A plugin with no **Open** button works in the background and has nothing to open.

If you don't manage plugins, **Plugins** in your menu lists the ones you may use.

## To keep a plugin in your menu

On the plugin's page, choose **Add to menu**. It goes in the part of the menu it fits, such as **Structure**, and its pages are listed under its line.

To move it or take it out, choose **In your menu** on the same page. The menu with three dots (⋯) on its row in **Plugins** has the same choices:

- **At the top** puts it under **Pinned**, for a plugin you use every day.
- The next choice names the part it fits, such as Structure, and puts it there.
- **Under Plugins** gives it a smaller line there. Its pages are then tabs on its own page.
- **Take it out of the menu** leaves it on **Plugins** only.

The message that follows has **Undo**, which puts the plugin back where it was. Only your own menu changes. The top and **Under Plugins** hold ten plugins each.

If you manage plugins, the same menu can show a plugin to everyone who may use it. Some plugins ask for this when you turn them on: untick **Show it in everyone’s menu** if you don't want it. Each person can still move it or take it out of their own menu.

## To see what a plugin may do

Open the menu on its row and choose **What it may do**. It lists what you agreed to and when, the websites it may reach, and what it adds to the admin.

## To find where a plugin shows

A plugin can add parts of its own to Teme's screens: on **Home**, around a list, beside an article, in the picture picker, in a file's details, on a Settings page, or above, below or beside any other screen. Each part names its plugin.

- On **Home**, move, resize or hide a plugin's panel with **Customise**.
- Everywhere else, fold a part with the arrow at its end. It stays folded in your browser.
- Where several parts stand together, someone who manages plugins can move one. Open the menu with three dots (⋯) on the part, then **Move up** or **Move down**. Everyone sees the new order.

**Provider choices**, on the **Plugins** page, lists every place parts share under **Order**. Use it for the tools beside an article and the tabs of the picture picker, which have no such menu.

When a plugin's part breaks, one line says so and names the plugin. The rest of the page still works, and nothing you wrote is lost.

## To let a plugin draw a whole screen

Some plugins offer their own version of a screen, such as a board in place of the list of posts. Nothing changes until you choose it.

1. Open **Provider choices** from the **Plugins** page.
2. Under **Screens**, find the screen and choose the plugin.
3. Read what it changes, then choose **Use it**. Everyone who opens that screen now sees the plugin's version.

To go back, choose **Use Teme's instead** at the top of that screen. **Just this once** is for you, now. **For everyone, from now on** ends the choice, and only someone who manages plugins sees it.

If the plugin's version breaks, Teme's own screen shows by itself. Signing in, Plugins, Settings, People, Backups and Updates are always Teme's.

## To turn a plugin off, or uninstall it

- **Turn off** stops the plugin and keeps its settings and data. Its parts disappear from every screen.
- **Uninstall…**, in the row's menu, takes it out. Its data is kept, and comes back if you install it again, unless you tick **Also delete its data and settings**.

To change several at once, tick them and use the bar that appears.

## If something goes wrong

If the admin or the site misbehaves, find out whether a plugin causes it. On **Plugins**, open **More** and choose **Turn every plugin off**. If the fault goes, turn them on one at a time until it comes back. **Turn back on what was on** undoes it.

The **Plugins** page always opens, because plugins don't run on it.

## To change how the site looks

On **Themes**, choose **Customise**. The theme's settings open beside your site, one group at a time. Your changes show in the preview as you make them, and nothing reaches readers until you choose **Save**. You can look at the home page, an article or an archive, at the width of a phone, a tablet or a desktop.

On a site in more than one language, choose a language under **Words in** to write the theme's words in it, such as a button's or a line in the footer. Those boxes are marked with the language, and the preview shows a page in it. Under each box is what readers see while it is empty: the theme's own words in that language, if it brings any, or yours in the site's default language. Every other setting is the same in all languages.

## To try another theme

Choose **Preview** on its card. It opens beside its own settings, and you can change them. They are kept as you go, and visitors still see the theme in use. **Close** goes back to Themes, where **Stop previewing** ends the preview and drops what you changed in it.

## To change the theme

Choose **Activate** on its card, or in its preview. Teme asks first, and says what comes along:

- **Menus**: each place in the new theme with the same name as one in the old takes its menu, unless you had already chosen one for it. Choose a menu there for a place that would show none, or leave it for later.
- **What you placed**: what stands in a region is copied to the region with the same name in the new theme. Untick it to leave that region empty.

Visitors see the new theme at once. Your posts, pages and pictures stay as they are. The old theme stays installed with its menus, its settings and what you placed in it, so all of that is there if you go back.

## To update a theme

The number beside **Themes** in the menu says how many have a new version. Each says so on its card, with **What's new** when its maker says, and a button to update it.

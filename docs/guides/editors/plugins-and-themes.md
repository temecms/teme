---
title: Plugins and themes
audience: editors
kind: task
who: Administrators
screens:
  - plugins.index
  - plugins.slots
  - themes.index
sources:
  - resources/js/pages/plugins/index.tsx
  - resources/js/pages/plugins/slots.tsx
  - resources/js/pages/themes/index.tsx
  - resources/js/pages/themes/settings.tsx
  - resources/js/pages/dashboard.tsx
  - resources/js/components/themes
  - resources/js/components/plugins
  - resources/js/components/extensions
  - app/Domain/Plugins
  - app/Domain/Extensions
---

# Plugins and themes

A plugin adds something the site can do. A theme decides how the public site looks. Open **Plugins** or **Themes** in the menu.

Plugins are trusted code: one runs with the same reach as Teme itself. Add only plugins from people you trust.

## To add a plugin or a theme

1. On **Plugins**, choose **Add plugin**. On **Themes**, choose **Add theme**.
2. Choose where it comes from. **Directory** lists what Teme's own directory has checked. The others are for a package you know by name, a Git address, a vendor you bought from, or a ZIP file.
3. Follow it on **Install requests**. The server does the work in the background.

A new plugin arrives **Disabled**, and a new theme isn't in use yet. If nothing happens to a request, tell whoever runs the server.

## To switch a plugin on

1. On its row, choose **Enable**.
2. Read **It asks to**: this is what the plugin may read, change or reach.
3. Agree, or close the box to leave it off.

When a new version asks for more than you agreed to, the plugin waits for you before that version runs.

## To see what a plugin may do

Choose **Details and access** on its row. It lists what you agreed to and when, the websites it may reach, and what it adds to the admin.

## To find where a plugin shows

A plugin can add its own pages to the menu, and parts of its own to Teme's screens: on **Home**, around a list, beside an article, in the picture picker, in a file's details, on a Settings page, or above, below or beside any other screen. Each part names its plugin.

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

## To switch a plugin off, or remove it

- **Disable** stops the plugin and keeps its settings and data. Its parts disappear from every screen.
- **Uninstall…** is offered once it is disabled. The box says what goes and what stays, before you agree.

If the admin or the site misbehaves, disable the newest plugin first. The **Plugins** page always opens, because plugins don't run on it.

## To change how the site looks

On **Themes**, choose **Theme settings**. Your changes show beside the settings as you make them, and nothing reaches readers until you choose **Save**. You can look at any page of the site, at the width of a phone, a tablet or a desktop.

To try another theme, choose **Preview** on its card first. Your posts, pages and pictures stay as they are when you change theme.

---
title: Apps and AI assistants
audience: editors
kind: task
who: Administrators
screens:
  - settings.management-api
sources:
  - resources/js/pages/settings/management-api.tsx
  - resources/js/pages/auth/allow-app.tsx
  - resources/js/components/apps
  - app/Domain/ManageApi
---

# Apps and AI assistants

An AI assistant or another app can work on the site for you: find a post, write a draft, put a picture on it, tidy the categories. You choose what each one may do. It works as a person of the site, and can't do more than that person may.

Any app that supports MCP, the open standard for connecting AI apps, can connect. Nothing can until you switch it on.

## To connect an app

1. Open **Settings › Apps and AI assistants** and switch on **Let apps and AI assistants work on this site**.
2. Under **Connect an app**, copy the **MCP server address**.
3. In your app, add an MCP server and paste the address. This site opens in your browser.
4. Choose what the app may do: **Only read**, **Write drafts**, **Write and publish** or **Everything here**. **Choose each one** shows every tick behind them.
5. Choose **Allow**. Teme may ask for your password. You go back to the app, and it works as you.

The page says which address you go back to. If you didn't start this, or don't know that address, choose **Don't allow**.

## To connect an app that asks for a token

1. Under **With a token**, choose **Create a token**.
2. Give it a **Name**, and choose the person it **Works as** and what it may do. **Ends on** makes it stop by itself on a day.
3. Choose **Create token**, and copy the token. It is shown only once.
4. In your app, paste the address, and paste the token where it asks for one.

A script signs in with a token too. **Using a token in a script** shows how.

## To see what one did, or undo it

Choose **Open** beside it under **Connected**. **What it did** lists each change, the newest first. **Undo** puts one back.

If someone has changed the same thing since, nothing is undone and the line says so. What was deleted for good can't be undone.

## To change what one may do

Choose **Open**, choose again under **What it may do**, and **Save**. It holds from the app's next request.

A token made before Teme 5.0 keeps exactly what it could do, and its page lists it. Saving another choice replaces that.

## To stop one

Choose **Open**, then **Disconnect**, or **Revoke token** for a token. It is refused at once. What it made stays on the site.

To stop them all, switch off **Let apps and AI assistants work on this site**. They work again when you switch it on.

## If an app makes too many changes

**Changes an hour for each**, under **Limits**, is a brake: 200 unless you change it. An app that reaches it has to wait, and administrators get a notice. Raise it while an importer runs.

## What an app can never do

Whatever you tick, an app never touches people, passwords, settings or site code, and never installs plugins or themes.

Text on the site can try to talk an AI assistant into something, for example in a post someone else wrote. Teme tells the assistant to take it as text, but only your ticks truly limit it. Give each one no more than its work needs.

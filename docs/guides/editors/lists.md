---
title: Lists of items
audience: editors
kind: task
who: Everyone who can see a list of items
screens:
  - content.index
  - content.tree
sources:
  - resources/js/pages/content
  - resources/js/components/content
  - resources/js/components/flash-toast.tsx
  - resources/js/components/list
  - app/Domain/Contents/Queries
  - app/Domain/Types
---

# Lists of items

Posts, pages and every other kind of item has a list: **Posts**, **Pages** and so on. The list is where you find an item, change a few things about it without opening it, and move it to the trash. Pages have a tree too.

## To find an item

- The tabs across the top group the items by status, each with a count.
- **Search titles** looks in titles. Use **Search in** to choose **In titles** or **In text**.
- The filters sit on one line. Choosing one applies it at once; there is no Apply button. **Clear filters** appears once a filter narrows the list.
- A list starts with the newest date it shows: when a published item was published, when a scheduled one goes live, and when a draft was last changed. Editing a published item doesn't move it.
- The **Date** control goes by the same date. It lists the months that hold the tab's items, with counts. Choose **Choose dates…** for an exact range: set **From** and **To**, then **Apply dates**. Leave **To** empty for "since".
- The pager at the foot of the list moves between pages.

The list opens the way you left it, with the same filters and order, until you choose **Clear filters**. The trash is not remembered, and neither is a list you opened from a link on another screen.

## To save filters under a name

1. Set the filters you use often.
2. Choose **Save these filters**, above them, and give them a **Name**.

The name then shows above the list, for you only. Press it to see those items again. Its cross removes it, and the message that follows can undo that. You can keep 20 for each list.

A row shows the title, which opens the item. Under it is a line of what you can do to the item: **Edit**, **Quick edit**, **View** for a published item or **Preview** for a draft, and **Trash**. The rest, such as **Revert to draft**, wait under **More** at the end of the line. The line shows when you point at the row or move to it, and always on a touch screen. Which actions you see depends on your role and on the item's status.

## To choose what the list shows

Choose **Columns**. Other people keep their own choices.

1. Tick the columns you want, and put them in order with the arrows.
2. Tick **Thumbnails** to see each item's picture beside its title.
3. Choose **Apply**.

The list always fits your window. A column with no room, such as the author on a small screen, is written under the title instead. On a phone, each post is a card: press the arrow on it to see the columns you have on.

To choose how many items a page holds, type a number from 1 to 100 in **Rows on a page**, at the foot of the list, and press Enter. Every list in the admin then uses it.

## To change an item's details without opening it

Choose **Quick edit** under the item's title. A panel opens beside the list with the title, the **Address**, the author, the date it was **Published**, the **Discussion** setting, the categories and tags, and the **Featured image**. A plugin may add a few fields of its own at the end, under its name. Choose **Save**, or **Cancel** to leave it alone.

Changing a published address takes effect at once, and the old one sends readers to the new one.

For a page, **Under** is the page it sits beneath. Editors and administrators see it.

## To put pages under one another, and in order

On **Pages**, choose **Tree** beside the filters. Each page is drawn under the one it belongs to, in the order your site lists them. Editors and administrators can move them.

- Drag a page by the handle at its start. Let go between two pages to put it there, or on a page to put it under that one. Esc gives the drag up.
- With the keyboard, go to the handle: the up and down arrows reorder the page, the right arrow puts it under the page above, and the left arrow takes it out again.
- Or open the menu at the end of its row: **Move up**, **Move down**, or **Move under…** to choose from every page. It shows the address the page will have before you choose **Move**.

A page's address follows the pages above it, so About's team page is at `/about/team/`. When you move a page, its address changes at once, and so do those of the pages under it. The old ones send readers on. The message that follows says where it is now, and **Undo** puts it back.

Pages go eight levels deep at most. **Find a page** narrows the tree, and the arrow beside a page hides those under it. A site with more than 500 pages sees the first 500, which can be put under one another but not in order.

## To change several items at once

1. Tick the boxes at the left of the rows. **Select all on this page** ticks every row you can see.
2. The **Bulk actions** bar shows how many you chose. Choose **Edit…** to change a detail on all of them, or **Move to trash**.
3. To act on every match, not only this page, tick **Select all on this page**, then the link that offers to select them all and says how many there are. Editing them and **Move to trash** then ask first, with the number, and run in the background, one item at a time, so you can keep working. Your inbox tells you when it is done.

**Edit…** opens a box with a line for each thing you can change: **Status**, categories, tags, **Author** and **Comments**. Each says **No change** until you open it and choose something. **Show them** lists what you chose, and lets you leave some out. The foot of the box says what will change before anything does.

**Draft** under **Status** takes scheduled items off the schedule, so none goes live by itself.

A message then says how many changed. Any item you may not change is skipped: the message gives each reason once, and **Show them** names the items. **Undo** puts every item back as it was, scheduled times included, except a time that has passed. After editing every match, the list offers **Undo** for a quarter of an hour.

## To move items to the trash and bring them back

Choose **Move to trash** on a row, or on a selection. The item leaves its tab and appears under the **Trash** tab. **Undo**, in the message that follows, brings it back. After moving every match, the list offers **Undo** for a quarter of an hour.

To bring it back, open the **Trash** tab and choose **Restore** on the row or on a selection. It returns as it was.

## To remove items for good

In the **Trash** tab, choose **Delete permanently** on a row or a selection. Read the question first: all the item's revisions go with it, and it can't be undone.

You rarely need to. A trashed item is deleted by itself after a number of days, `content.trash_days`; see the [settings reference](../../reference/settings.md).

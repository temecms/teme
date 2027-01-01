---
title: Home
audience: editors
kind: task
who: Everyone
screens:
  - dashboard
sources:
  - resources/js/pages/dashboard.tsx
  - resources/js/components/dashboard
  - app/Domain/Dashboard
  - app/Domain/Figures/Queries
---

# Home

Home is the first screen after you sign in. It shows what waits for you, how your posts do and what you worked on last. What you see follows what you may do: someone who edits everyone's posts sees the whole site's, and a writer sees their own.

## To deal with what waits for you

**Needs you** comes first. It lists each thing that waits, the most serious at the top, with one button that takes you to it:

- a problem with the site, if you are someone who can fix it;
- a post of yours that came back from review, with the reviewer's note;
- posts that wait for your review. You can also open the first few from here, one by one;
- comments that wait for an answer;
- plugins and themes with a new version, if you may install them.

When nothing waits, it says so in one line.

## To see how your posts do

- **Readers** shows views, visitors and what is read most, for **7 days** or **28 days**, with the change from as many days before. A plugin counts them. Until one is chosen, the panel says so, and an administrator sees **Choose what counts them**. Visitors show when the plugin counts them. With Teme Counter, someone who comes on two days counts once on each.
- **Latest posts** shows the last five published, each with its comments and, when something counts them, its views over 30 days.
- **Publishing** shows how many went out this week and last week, and how many are published, drafts and scheduled.
- **Coming up** shows what is scheduled, the soonest first.

## To go on with your work

- **Recent work** lists what you edited last, with where each stands: a draft, sent for review, scheduled or published. Whoever edits everyone's posts can choose **Everyone’s** to see what happened last across the site.
- **Quick draft** keeps an idea for later. Type a few words and choose **Save**. They become the title of a new draft, at the top of your recent work.

## To answer a comment from Home

**New comments** shows the newest three that wait, to people who look after everyone's comments. Choose **Approve** or **Spam**. The message that follows has **Undo**. **All comments** opens the whole list.

## To arrange Home your way

1. Choose **Customise**.
2. Drag a panel by its handle, or use its arrows. Choose **S** to put it at the side, and **M** or **L** for the wide column.
3. Hide a panel with the eye. **Add a panel** brings one back, or adds one that Home doesn't show at first.
4. Choose **Done**.

Only you see your changes. **Reset** gives you back the Home you started with.

If you arranged Home before Teme 5.0, it stays as you left it. Choose **Customise**, then **Reset**, to get the new one.

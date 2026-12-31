---
title: People
audience: editors
kind: task
who: Administrators
screens:
  - users.index
  - users.profile.edit
sources:
  - resources/js/pages/users
  - resources/js/components/people
  - resources/js/components/account/author-page-fields.tsx
  - resources/js/components/patterns/save-bar.tsx
  - app/Domain/People
  - app/Domain/Users
---

# People

**People** lists everyone who can sign in, and the writers your articles credit who can't. The views across the top are **All**, **Suspended**, **Invited** and **Writers with no account**, each with a count. **Search people** finds someone by name or email address.

## To invite someone

1. Choose **Invite someone**.
2. Type their **Name** and **Email address**, and choose a **Role**. The [first page of this guide](README.md) says what each role can do.
3. Choose **Send invitation**. They get an email with a link, and choose their own password.

Until they accept, they are under **Invited**, where **Send again** sends a new link and **Revoke invitation** takes it back.

## To change what readers see of someone

1. Under their name, choose **Edit profile**.
2. Under **What readers see**, change their picture, **Name**, **Short biography**, **Title**, **What they cover** or their links. For the picture, choose **Choose from Media**, or **Remove**.
3. Choose **Save**, or **Discard** to put everything back.

Their author page, their articles and lists of writers all show the change. You can't change their email address here: only they can. They are told in their inbox that you changed their profile, and can change it back in [their own account](your-account.md). To change your own, open your account.

## To look after a writer with no account

Someone who left, or who came with an import, stays credited on what they wrote. They are under **Writers with no account**, and **Edit profile** gives them a picture and a biography as it does anyone else.

If they should sign in, open their profile and use the button at the bottom that invites them by name. Their articles, their author page and its address stay theirs. If you revoke the invitation, they go back to being a writer with no account, with nothing lost.

## To change a role, suspend or delete someone

- **Change role…** gives them another role and signs them out everywhere.
- **Suspend** stops them signing in and keeps everything they wrote. **Reactivate** lets them back.
- **Delete…**, in the menu at the end of the row, removes the account. Choose who gets their content; their name stays on what they wrote, with their picture and biography.

You may be asked for your password first.

---
title: Bring a site from a backup
audience: operators
proved: unproved
written_for: the setup page's Bring a site I already have, at Teme's own tag
---

# Bring a site from a backup

> Not proved yet: bringing a site from S3 storage onto a second server has been tested in development only, against folder places.

On a new Teme server, open the setup page and enter the setup code from the deploy log. Choose **Bring a site I already have** and continue.

1. Open **Tools › Backups** on the old site to check the S3 place’s address, bucket, folder and region. Enter those details on the new server, along with an access key ID and secret access key that can read the backups, and the recovery key you kept when you set up backups.
2. Choose a backup from the list and check what it holds. If a move stopped and you try again, your earlier choice of copy or real site is kept. If Teme asks you to update the new server first, do that before starting. If Teme says it can’t fetch a plugin by itself, everything else still comes across: add that plugin from Plugins afterwards, and its settings will be waiting.
3. Choose **A copy, to check first** to leave the old site in charge. A copy holds email, scheduled publishing, outside calls and backups, and asks search engines to stay away. Choose **The real site, from now on** only after you’ve stopped writing on the old site and backed it up.
4. Start the move. You can close the page while Teme works. When it finishes, sign in with the same email and password you used on the old site.

If the move stops, **Try again** keeps your backup and site choice. Type the two access keys and recovery key again. **Change the storage details** lets you choose a backup again.

## Where to find each value

On the old site, **Tools › Backups** lists its backup places. The S3 place's settings show most of what the setup page asks for:

- **Storage address:** the provider's S3 address. Type it with or without `https://`. For example, Backblaze B2 shows `s3.us-west-004.backblazeb2.com` on the bucket's page; Cloudflare R2 shows `<account>.r2.cloudflarestorage.com` under the bucket's settings; Amazon S3 uses `s3.<region>.amazonaws.com`.
- **Bucket:** the bucket's name, as the old site shows it.
- **Folder:** only if the old site keeps its backups in a folder of the bucket. Leave it empty otherwise.
- **Region:** only if the provider needs one, such as `us-west-004` on Backblaze or `auto` on Cloudflare R2.
- **Access key ID and secret access key:** a key that may read the bucket, made on the provider's keys page (Backblaze: **App Keys**; Cloudflare R2: **Manage R2 API Tokens**; Amazon: **IAM**). The secret is shown only once, when the key is made: if you no longer have it, make a new key.
- **Recovery key:** the key Teme showed once when backups were set up on the old site. The old site doesn't show it again.

Finding the backups opens the storage and reads its list, which can take a minute.

## Make a copy the real site

A copy’s dashboard offers two ways to make it the real site. Both are for people who manage backups, and both ask for your password again.

**Use this copy as the real site** keeps the copy as it is. Email, the publishing schedule and search engines start, and nothing on the site changes. Choose it when nothing was written on the old site since the copy was brought. Then set backups up in **Tools › Backups**, in a folder of its own, so the two servers never back up into one place.

**Bring the newest backup** brings anything written on the old site since. Stop writing on the old site and use **Tools › Backups › Back up now** there. On the copy’s dashboard, choose **Bring the newest backup** and enter the S3 details and recovery key again. Teme restores the newest backup over the copy. The restore replaces everything you wrote or changed on the copy, and anything written on the old site after the backup stays behind.

Either way, point your domain here afterwards and keep the old site for a week before switching it off.

See [Restore and moving](restore-and-moving.md) for the terminal route and more about moving domains.

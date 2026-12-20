# Bring a site from a backup

On a new Teme server, open the setup page and enter the setup code from the deploy log. Choose **Bring a site I already have** and continue.

1. Open **Tools › Backups** on the old site to check the S3 place’s address, bucket, folder and region. Enter those details on the new server, along with an access key ID and secret access key that can read the backups, and the recovery key you kept when you set up backups.
2. Choose a backup from the list and check what it holds. If Teme asks you to update the new server first, do that before starting. If a plugin is listed as one you may need to install yourself, you can still bring the site across.
3. Choose **A copy, to check first** to leave the old site in charge. A copy holds email, scheduled publishing, outside calls and backups, and asks search engines to stay away. Choose **The real site, from now on** only after you’ve stopped writing on the old site and backed it up.
4. Start the move. You can close the page while Teme works. When it finishes, sign in with the same email and password you used on the old site.

If the move stops, **Try again** keeps your backup and site choice. Type the two access keys and recovery key again. **Change the storage details** lets you choose a backup again.

## Make a copy the real site

When you’re ready to switch over, stop writing on the old site and use **Tools › Backups › Back up now** there. On the copy’s dashboard, choose **Make this the real site** and confirm your password. Enter the S3 details and recovery key again.

Teme restores the newest backup over the copy. The restore replaces everything you wrote or changed on the copy, and anything written on the old site after the backup stays behind.

Afterwards the new server takes over the backups and the publishing schedule. Point your domain here and keep the old site for a week before switching it off.

See [Restore and moving](restore-and-moving.md) for the terminal route and more about moving domains.

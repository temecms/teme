# Blank

A blank starting point for a Teme theme. `php artisan teme:theme:new my-theme` copies it into a folder of your own.

It has the smallest manifest that is valid, one template for each kind of page core draws (`index`, `latest`, `single`, `archive`, `search`, `notfound` and `error`), a header with one menu place, and one stylesheet in the `teme.theme` layer. It has no settings, no regions and no JavaScript, and `teme:theme:check` passes it with no warnings.

Change the manifest's `name`, `description` and `author`, then add what your theme needs: tokens in `teme-theme.json`, settings, regions and more templates. The handbook's "Your first theme" page walks through it.

The stylesheet is served as it is, from `public/build`. If you add a build step, point `assets.manifest` at its manifest.

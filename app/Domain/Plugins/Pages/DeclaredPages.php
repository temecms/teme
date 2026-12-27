<?php

/**
 * Reads a plugin's declared admin pages, contributes.pages (issue 821): at most ten,
 * each with an id, a label, an icon, the menu section it sits in, a built script and
 * an optional stylesheet inside its package, and an optional permission. It says in
 * plain words what is wrong, and checks the adminApi version a plugin with pages must
 * name.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Pages;

use Teme\Contracts\Plugins\Capability;

final class DeclaredPages
{
    /** At most this many pages per plugin. */
    public const int MOST_PAGES = 50;

    /** The menu sections a page may sit in. */
    public const array MENU = ['content', 'tools', 'settings'];

    /**
     * The spots of Teme's screens a page may fill (issue 1362): a pane beside the article, one of its own
     * fields' control and a tab in the picture picker; a panel on Home, a part above a list, in a file's
     * details, and under one of Settings' own pages; a whole screen in Teme's place, where an
     * administrator chose it; a part on any screen of the admin; and in the plugin's own forms, one
     * field's control and a section's preview.
     */
    public const array SPOTS = ['editor', 'editor-field', 'picker', 'home', 'list', 'media', 'settings-page', 'screen', 'any-screen', 'form-field', 'form-preview'];

    /** Where on its screen a part may stand, by its place; the first is where it stands when it doesn't say. */
    public const array POSITIONS = ['list' => ['top', 'bottom'], 'media' => ['bottom', 'top'], 'settings-page' => ['bottom', 'top'], 'any-screen' => ['top', 'bottom', 'side']];

    /** How wide a part on Home may be drawn to begin with. */
    public const array SIZES = ['small', 'medium', 'large', 'full'];

    /** Everywhere a page may sit. */
    public const array PLACES = [...self::MENU, ...self::SPOTS];

    /** The admin interface version this Teme draws. A plugin with pages must name it. */
    public const int ADMIN_API = 1;

    /** A page's id: a lower-case word, as a link carries it. */
    public const string ID = '/^[a-z][a-z0-9-]{1,39}$/D';

    /** A built file inside the package: a .js or .css path, relative to its root. */
    public const string SCRIPT = '#^(?!/)(?!.*\\\\)(?!.*(^|/)\.\.(/|$)).+\.js$#D';

    /** A built stylesheet inside the package. */
    public const string STYLE = '#^(?!/)(?!.*\\\\)(?!.*(^|/)\.\.(/|$)).+\.css$#D';

    /**
     * The pages a plugin declares, as checked: each one's id, label, icon, place, entry,
     * style and permission, with absent optional keys as null. Pages that are not well
     * formed are left out here; errors() says why.
     *
     * @param  array<string, mixed>  $contributes
     *
     * @return list<array{id: string, label: string, icon: string, place: string, field: string|null, on: list<string>, at: string|null, size: string|null, entry: string, style: string|null, permission: string|null, proposals: bool}>
     */
    public static function entries(array $contributes): array
    {
        $pages = [];

        foreach (is_array($contributes['pages'] ?? null) ? $contributes['pages'] : [] as $page) {
            if (! is_array($page) || ! is_string($page['id'] ?? null) || preg_match(self::ID, $page['id']) !== 1) {
                continue;
            }

            if (! is_string($page['label'] ?? null) || trim($page['label']) === '' || ! is_string($page['entry'] ?? null) || preg_match(self::SCRIPT, $page['entry']) !== 1) {
                continue;
            }

            $pages[] = [
                'id' => $page['id'],
                'label' => $page['label'],
                'icon' => is_string($page['icon'] ?? null) ? $page['icon'] : 'puzzle',
                'place' => is_string($page['place'] ?? null) ? $page['place'] : 'tools',
                // The plugin's own field whose control an editor-field page draws.
                'field' => is_string($page['field'] ?? null) ? $page['field'] : null,
                // The lists or the Settings pages its part shows on; none is every list.
                'on' => is_array($page['on'] ?? null) ? array_values(array_filter($page['on'], is_string(...))) : [],
                'at' => self::positionOf($page),
                'size' => in_array($page['size'] ?? null, self::SIZES, true) ? $page['size'] : null,
                'entry' => $page['entry'],
                'style' => is_string($page['style'] ?? null) ? $page['style'] : null,
                'permission' => is_string($page['permission'] ?? null) ? $page['permission'] : null,
                // Whether core draws its approval block beside the plugin's part.
                'proposals' => ($page['proposals'] ?? false) === true,
            ];
        }

        return $pages;
    }

    /**
     * What is wrong with a plugin's declared pages: its count, each page's shape, the
     * menu section, its files, and the capability that lets it draw its own screens.
     *
     * @param  array<string, mixed>  $contributes
     * @param  list<string>  $capabilities
     *
     * @return list<string>
     */
    public static function errors(array $contributes, array $capabilities): array
    {
        if (! array_key_exists('pages', $contributes)) {
            return [];
        }

        $pages = $contributes['pages'];

        if (! is_array($pages) || ! array_is_list($pages)) {
            return ['contributes.pages must be a list of pages.'];
        }

        $errors = [];

        if (count($pages) > self::MOST_PAGES) {
            $errors[] = __('A plugin may have at most :count pages.', ['count' => self::MOST_PAGES]);
        }

        if ($pages !== [] && ! in_array(Capability::AdminCode->value, $capabilities, true)) {
            $errors[] = __('It declares pages, but the plugin doesn’t ask for admin.code.');
        }

        $ids = [];

        foreach ($pages as $page) {
            if (! is_array($page)) {
                $errors[] = __('Each page must be an object.');

                continue;
            }

            if (! is_string($page['id'] ?? null) || preg_match(self::ID, $page['id']) !== 1) {
                $errors[] = __('A page id must be 2 to 40 lower-case letters, digits and hyphens.');

                continue;
            }

            if (in_array($page['id'], $ids, true)) {
                $errors[] = __('The page :id is declared twice.', ['id' => $page['id']]);
            }

            $ids[] = $page['id'];

            if (! is_string($page['label'] ?? null) || trim($page['label']) === '') {
                $errors[] = __('The page :id needs a label.', ['id' => $page['id']]);
            }

            if (! in_array($page['place'] ?? null, self::PLACES, true)) {
                $errors[] = __('The page :id must sit in :places.', ['id' => $page['id'], 'places' => implode(', ', self::PLACES)]);
            }

            if (($page['place'] ?? null) === 'editor-field' && ! in_array($page['field'] ?? null, self::ownFields($contributes), true)) {
                $errors[] = __('The page :id must name the field it draws, one of those in contributes.searchSection.', ['id' => $page['id']]);
            }

            array_push($errors, ...self::whereErrors($page));

            if (! is_string($page['entry'] ?? null) || preg_match(self::SCRIPT, $page['entry']) !== 1) {
                $errors[] = __('The page :id needs an entry: a .js file inside the plugin’s package.', ['id' => $page['id']]);
            }

            if (array_key_exists('proposals', $page) && ! is_bool($page['proposals'])) {
                $errors[] = __('The page :id’s proposals must be true or false.', ['id' => $page['id']]);
            }

            if (array_key_exists('style', $page) && (! is_string($page['style']) || preg_match(self::STYLE, $page['style']) !== 1)) {
                $errors[] = __('The page :id’s style must be a .css file inside the plugin’s package.', ['id' => $page['id']]);
            }
        }

        return $errors;
    }

    /**
     * Where on its screen a part stands: as it says, or its place's own first position; null where a place has only one.
     *
     * @param  array<array-key, mixed>  $page
     */
    private static function positionOf(array $page): ?string
    {
        $positions = self::POSITIONS[is_string($page['place'] ?? null) ? $page['place'] : ''] ?? [];

        return in_array($page['at'] ?? null, $positions, true) ? $page['at'] : ($positions[0] ?? null);
    }

    /**
     * What is wrong with the lists or Settings pages a part names, and with its width on Home.
     *
     * @param  array<array-key, mixed>  $page
     *
     * @return list<string>
     */
    private static function whereErrors(array $page): array
    {
        $errors = [];
        $place = $page['place'] ?? null;
        $on = $page['on'] ?? null;

        if ($on !== null && (! is_array($on) || ! array_is_list($on) || $on === [] || array_any($on, fn (mixed $one): bool => ! is_string($one) || preg_match($place === 'any-screen' ? '#^(\*|[a-z][a-z0-9_-]*(/(\*|[a-z0-9_-]+)){0,4})$#D' : '/^[a-z][a-z0-9_-]{0,39}$/D', $one) !== 1))) {
            $errors[] = __('The page :id’s on must be a list of names, such as "post" or "media".', ['id' => $page['id']]);
        } elseif ($on !== null && ! in_array($place, ['list', 'settings-page', 'screen', 'any-screen'], true)) {
            $errors[] = __('The page :id names where it shows with on, which only a list, a settings-page, a screen or an any-screen may.', ['id' => $page['id']]);
        } elseif ($on === null && $place === 'screen') {
            $errors[] = __('The page :id must name the screens it can draw, such as "on": ["post"].', ['id' => $page['id']]);
        } elseif ($on === null && $place === 'any-screen') {
            $errors[] = __('The page :id must name the screens it shows on by their address, such as "on": ["comments"], or "*" for every one.', ['id' => $page['id']]);
        } elseif ($on === null && $place === 'settings-page') {
            $errors[] = __('The page :id must name the Settings pages it shows on, such as "on": ["media"].', ['id' => $page['id']]);
        }

        if (array_key_exists('at', $page) && ! in_array($page['at'], self::POSITIONS[is_string($place) ? $place : ''] ?? [], true)) {
            $errors[] = __('The page :id’s at must be top or bottom, or side for any-screen, and only a list, media, a settings-page or any-screen has one.', ['id' => $page['id']]);
        }

        if (array_key_exists('size', $page) && ($place !== 'home' || ! in_array($page['size'], self::SIZES, true))) {
            $errors[] = __('The page :id’s size must be small, medium, large or full, and only a part on Home has one.', ['id' => $page['id']]);
        }

        return $errors;
    }

    /**
     * The keys of the item fields the plugin declares in contributes.searchSection.
     *
     * @param  array<string, mixed>  $contributes
     *
     * @return list<string>
     */
    private static function ownFields(array $contributes): array
    {
        $fields = is_array($contributes['searchSection'] ?? null) ? ($contributes['searchSection']['fields'] ?? []) : [];

        return is_array($fields) ? array_values(array_filter(array_column($fields, 'key'), is_string(...))) : [];
    }

    /**
     * The sentence for a plugin whose pages it draws without naming the admin interface
     * version this Teme draws, or with another. Null when the plugin declares no pages.
     *
     * @param  array<string, mixed>  $manifest
     */
    public static function adminApiError(array $manifest): ?string
    {
        $contributes = is_array($manifest['contributes'] ?? null) ? $manifest['contributes'] : [];

        if (! array_key_exists('pages', $contributes) || $contributes['pages'] === []) {
            return null;
        }

        if (($manifest['adminApi'] ?? null) === self::ADMIN_API) {
            return null;
        }

        return __('A plugin with pages must say "adminApi": 1, the admin interface version this Teme draws.');
    }
}

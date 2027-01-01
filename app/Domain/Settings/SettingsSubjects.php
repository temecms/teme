<?php

/**
 * Teme's own Settings pages by subject (issue 1336): the heading each sits
 * under, in the order Settings lists them, its icon, its line, and the other
 * words people look for it by, the names it had before 4.1.0 among them.
 *
 * @package Teme
 * @since   4.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Settings;

final class SettingsSubjects
{
    /** Where a page no subject names is listed, last. */
    public const string REST = 'Advanced';

    /**
     * Pages with no line on Settings: the directory's switch keeps its address, for whoever runs the site.
     *
     * @var list<string>
     */
    public const array UNLISTED = ['directory'];

    /**
     * Subject => page key => its icon (a Lucide name), its line and its other words.
     *
     * @var array<string, array<string, array{icon: string, line: string, words: string}>>
     */
    private const array PAGES = [
        'Site' => [
            'general' => ['icon' => 'settings', 'line' => 'Name, contact address, time, language, social links and brand colour.', 'words' => 'title tagline clock'],
            'email' => ['icon' => 'mail', 'line' => 'How the site sends email, and who it comes from.', 'words' => 'mail smtp sender password reset brevo mailgun postmark sendgrid zeptomail zoho gmail'],
            'reading' => ['icon' => 'eye', 'line' => 'What the home page shows, how lists are filled and sorted, and what feeds hold.', 'words' => 'reading front homepage rss archives'],
            'languages' => ['icon' => 'globe', 'line' => 'The languages the site publishes in.', 'words' => 'translation multilingual'],
            'addresses' => ['icon' => 'link', 'line' => 'The web addresses of posts, pages, your types and their archives.', 'words' => 'permalinks urls slugs'],
        ],
        'Content' => [
            'discussion' => ['icon' => 'message-square', 'line' => 'Who may comment, what waits for approval, and emails about it.', 'words' => 'discussion moderation spam replies'],
            'media' => ['icon' => 'image', 'line' => 'Upload limits, and the image widths Teme makes.', 'words' => 'media pictures files thumbnails'],
            'writing' => ['icon' => 'archive', 'line' => 'How long deleted items and comments are kept.', 'words' => 'writing bin deleted'],
        ],
        'Being found and followed' => [
            'seo' => ['icon' => 'search', 'line' => 'Titles in search results, what may be listed, and social cards.', 'words' => 'seo google robots sitemap'],
            'fediverse' => ['icon' => 'radio', 'line' => 'Followers on Mastodon and other fediverse servers.', 'words' => 'mastodon activitypub'],
            'connected_accounts' => ['icon' => 'plug', 'line' => 'Accounts on other services that plugins post to or send through.', 'words' => 'services'],
        ],
        'Security and access' => [
            'people' => ['icon' => 'users', 'line' => 'Passwords, limits, how long sessions last, and people’s pictures.', 'words' => 'people security login password gravatar'],
            'management_api' => ['icon' => 'boxes', 'line' => 'AI apps and scripts that work on the site, what each may do, and what it did.', 'words' => 'management api keys tokens mcp agents'],
        ],
        self::REST => [
            'ai' => ['icon' => 'wand-sparkles', 'line' => 'The AI services Teme may use, and the limits.', 'words' => 'artificial intelligence models'],
            'site-code' => ['icon' => 'code', 'line' => 'Code on every page, such as analytics, and ads.txt.', 'words' => 'scripts tracking head'],
            'updates' => ['icon' => 'refresh-cw', 'line' => 'How Teme updates itself.', 'words' => 'version upgrade'],
        ],
    ];

    /**
     * The subject a page is listed under.
     */
    public static function of(string $page): string
    {
        return array_find_key(self::PAGES, fn (array $pages): bool => isset($pages[$page])) ?? self::REST;
    }

    /**
     * A page's place in the whole list; one no subject names comes after them all.
     */
    public static function position(string $page): int
    {
        $place = array_search($page, array_merge(...array_values(array_map(array_keys(...), self::PAGES))), true);

        return $place === false ? PHP_INT_MAX : $place;
    }

    /**
     * What the list says of a page, or null for one no subject names.
     *
     * @return array{icon: string, line: string, words: string}|null
     */
    public static function page(string $page): ?array
    {
        return self::PAGES[self::of($page)][$page] ?? null;
    }
}

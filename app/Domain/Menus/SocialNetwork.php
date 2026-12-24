<?php

/**
 * Names the social network or feed an outside link points at, from its
 * host, so a theme can pick an icon without guessing.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Menus;

final class SocialNetwork
{
    /**
     * The hosts each network lives at, apex domains: a subdomain of one counts.
     *
     * @var array<string, list<string>>
     */
    private const array HOSTS = [
        'mastodon' => ['mastodon.social', 'mastodon.online', 'mastodon.world', 'fosstodon.org', 'hachyderm.io', 'mstdn.social', 'infosec.exchange'],
        'bluesky' => ['bsky.app', 'bsky.social'],
        'x' => ['x.com', 'twitter.com'],
        'facebook' => ['facebook.com', 'fb.com', 'fb.me'],
        'instagram' => ['instagram.com'],
        'linkedin' => ['linkedin.com'],
        'youtube' => ['youtube.com', 'youtu.be'],
        'github' => ['github.com'],
        'threads' => ['threads.net', 'threads.com'],
        'tiktok' => ['tiktok.com'],
        'whatsapp' => ['whatsapp.com', 'wa.me'],
        'telegram' => ['t.me', 'telegram.me'],
        'pinterest' => ['pinterest.com', 'pin.it'],
    ];

    /**
     * The network key an address points at, or null for a site's own page and any other address; an address ending in a feed's name is `rss`.
     *
     * One of mastodon, bluesky, x, facebook, instagram, linkedin, youtube, github, threads, tiktok, whatsapp, telegram, pinterest or rss.
     */
    public static function of(?string $url): ?string
    {
        if ($url === null || preg_match('~^https?://~i', $url) !== 1) {
            // The site's own feed is a site-relative address.
            return $url !== null && preg_match('~^/(?:[a-z]{2}(?:-[a-z]{2,4})?/)?feed/?$~i', $url) === 1 ? 'rss' : null;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('~^www\.~', '', $host) ?? $host;

        foreach (self::HOSTS as $network => $hosts) {
            foreach ($hosts as $known) {
                if ($host === $known || str_ends_with($host, '.'.$known)) {
                    return $network;
                }
            }
        }

        $path = strtolower(rtrim((string) parse_url($url, PHP_URL_PATH), '/'));

        return preg_match('~(?:^|/)(?:feed|rss|rss\.xml|atom\.xml|feed\.xml|index\.xml)$~', $path) === 1 ? 'rss' : null;
    }
}

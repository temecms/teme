<?php

/**
 * Which outside websites a person may allow for ads and plugins (issue
 * 872): a website's name, or a narrow wildcard under a registrable domain;
 * never a scheme, a public suffix (by the public suffix list Teme carries),
 * or a shared host anyone can publish to.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Websites;

use App\Domain\Plugins\HostPattern;
use Pdp\CannotProcessHost;
use Pdp\Domain;
use Pdp\Rules;

/**
 * Checks a website a person enters for ads and plugins: ads.example.com, or
 * *.example.com for every website under a registrable domain. A wildcard on
 * a public suffix, a shared host where anyone can publish a script, and a
 * wildcard over a shared network are refused, since allowing one lets any
 * code there run on the site; one exact address on a network is allowed.
 */
final class WebsiteRules
{
    /** Teme's copy of the public suffix list, from publicsuffix.org, under the base path; updated with a release, never fetched while the site runs. */
    public const string LIST = 'resources/data/public_suffix_list.dat';

    /**
     * Shared hosts and content networks where anyone can publish a file:
     * allowing one, or a wildcard over or under one, lets any script there
     * run. One exact address under a network stays allowed.
     */
    public const array SHARED = [
        'cdn.jsdelivr.net', 'unpkg.com', 'cdnjs.cloudflare.com', 'esm.sh', 'cdn.skypack.dev',
        'esm.run', 'jspm.dev', 'ga.jspm.io', 'raw.githubusercontent.com', 'gist.githubusercontent.com',
        'githubusercontent.com', 'googleusercontent.com', 'storage.googleapis.com',
        'firebasestorage.googleapis.com', 'ajax.googleapis.com', 'cloudfront.net', 'amazonaws.com',
        'blob.core.windows.net', 'azureedge.net', 'rawcdn.githack.com', 'raw.githack.com',
        'cdn.statically.io', 'gitcdn.link', 'pastebin.com', 'codepen.io', 'jsfiddle.net',
    ];

    /**
     * The host as a person typed it, made plain: trimmed, in lower case,
     * without a leading https:// or a trailing slash.
     */
    public static function plain(string $typed): string
    {
        $host = mb_strtolower(trim($typed));
        $host = (string) preg_replace('~^https://~', '', $host);

        return rtrim($host, '/');
    }

    /**
     * What is wrong with this website, in words a person reads; null when it
     * may be allowed. $host is already plain.
     */
    public static function problem(string $host): ?string
    {
        if (preg_match(HostPattern::PATTERN, $host) !== 1) {
            return __('“:value” isn’t a website’s name. Write it as ads.example.com, or *.example.com for every website under it, without a path or a port.', ['value' => $host]);
        }

        $wildcard = str_starts_with($host, '*.');
        $base = $wildcard ? substr($host, 2) : $host;

        // One exact address under a shared network is a single customer's, such as d1234.cloudfront.net; a wildcard over or under one isn't.
        foreach (self::SHARED as $shared) {
            if ($base === $shared || ($wildcard && (HostPattern::covers($host, $shared) || HostPattern::covers('*.'.$shared, $base)))) {
                return __('“:value” is a shared host where anyone can publish a script, so it can’t be allowed for ads or plugins.', ['value' => $host]);
            }
        }

        if (self::isPublicSuffix($base) || ($wildcard && substr_count($base, '.') === 0)) {
            return __('“:value” covers websites anyone can register. Name one website, or a wildcard under a domain you know, such as *.example.com.', ['value' => $host]);
        }

        return null;
    }

    /**
     * Whether anyone may register a name directly under this host: it is a
     * suffix on the public suffix list, such as co.uk, github.io or
     * myshopify.com, by the copy Teme carries; never fetched while the site
     * runs.
     */
    private static function isPublicSuffix(string $host): bool
    {
        try {
            return self::rules()->resolve(Domain::fromIDNA2008($host))->registrableDomain()->value() === null;
        } catch (CannotProcessHost) {
            return true;
        }
    }

    /** The public suffix list, read from Teme's copy once a process. */
    private static function rules(): Rules
    {
        return once(fn (): Rules => Rules::fromPath(base_path(self::LIST)));
    }
}

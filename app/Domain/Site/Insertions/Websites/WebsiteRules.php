<?php

/**
 * Which outside websites a person may allow for ads and plugins (issue
 * 872): a website's name, or a narrow wildcard under a registrable domain;
 * never a scheme, a public suffix, or a shared host anyone can publish to.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Websites;

use App\Domain\Plugins\HostPattern;

/**
 * Checks a website a person enters for ads and plugins: ads.example.com, or
 * *.example.com for every website under a registrable domain. A wildcard on
 * a public suffix, a shared host where anyone can publish a script, and a
 * wildcard over a shared network are refused, since allowing one lets any
 * code there run on the site; one exact address on a network is allowed.
 */
final class WebsiteRules
{
    /**
     * Suffixes under which anyone may register a name, beyond a top-level
     * domain: country second levels and hosting platforms. A wildcard or a
     * website on one of these is refused. Teme carries no public suffix
     * list, so this is the common part of it.
     */
    public const array PUBLIC_SUFFIXES = [
        'co.uk', 'org.uk', 'me.uk', 'ltd.uk', 'plc.uk', 'net.uk', 'ac.uk', 'gov.uk',
        'com.au', 'net.au', 'org.au', 'edu.au', 'gov.au', 'id.au',
        'co.nz', 'org.nz', 'net.nz', 'co.jp', 'ne.jp', 'or.jp', 'ac.jp', 'go.jp',
        'co.kr', 'or.kr', 'co.in', 'net.in', 'org.in', 'co.za', 'org.za', 'co.id', 'co.il', 'co.th',
        'com.br', 'net.br', 'org.br', 'com.cn', 'net.cn', 'org.cn', 'com.mx', 'com.ar', 'com.co',
        'com.tr', 'com.sg', 'com.hk', 'com.tw', 'com.my', 'com.ph', 'com.pk', 'com.ng', 'com.vn',
        'com.ua', 'com.pl', 'com.es', 'com.pe', 'com.eg', 'com.sa', 'com.bd', 'com.gh', 'co.ke',
        'github.io', 'gitlab.io', 'herokuapp.com', 'netlify.app', 'vercel.app', 'pages.dev',
        'workers.dev', 'web.app', 'firebaseapp.com', 'appspot.com', 'azurewebsites.net',
        'blogspot.com', 'wordpress.com', 'wixsite.com', 'glitch.me', 'onrender.com', 'fly.dev',
        'ngrok.io', 'ngrok-free.app', 'trycloudflare.com', 'r2.dev', 'replit.app', 'surge.sh',
    ];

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

        if (in_array($base, self::PUBLIC_SUFFIXES, true) || ($wildcard && substr_count($base, '.') === 0)) {
            return __('“:value” covers websites anyone can register. Name one website, or a wildcard under a domain you know, such as *.example.com.', ['value' => $host]);
        }

        // One exact address under a shared network is a single customer's, such as d1234.cloudfront.net; a wildcard over or under one isn't.
        foreach (self::SHARED as $shared) {
            if ($base === $shared || ($wildcard && (HostPattern::covers($host, $shared) || HostPattern::covers('*.'.$shared, $base)))) {
                return __('“:value” is a shared host where anyone can publish a script, so it can’t be allowed for ads or plugins.', ['value' => $host]);
            }
        }

        return null;
    }
}

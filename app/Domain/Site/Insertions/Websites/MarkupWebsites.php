<?php

/**
 * Decides, as a page is drawn, which outside websites a plugin's markup may
 * load from (issue 872), and suggests the others once the answer is sent.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Websites;

use App\Domain\Plugins\HostPattern;
use App\Domain\Site\Insertions\InsertionCleaner;
use App\Domain\Site\Insertions\InsertionOrigins;
use App\Domain\Site\Insertions\Operations\Input\SuggestPluginWebsiteInput;
use App\Domain\Site\Insertions\Operations\SuggestPluginWebsite;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * One request's view of the websites plugins' markup names: those a person
 * allowed, or the plugin's manifest declared with consent, join the page's
 * policy; the others wait as suggestions, recorded after the answer is
 * sent, so drawing a page writes nothing.
 */
final class MarkupWebsites
{
    /** @var array<string, array{code: string, kind: string, host: string, source: string}> */
    private array $pending = [];

    public function __construct(private readonly InsertionOrigins $origins) {}

    /**
     * The origins this plugin's kept markup may load from, by directive: the
     * websites allowed for it and, when $hosts, those its manifest declares,
     * and of $found, the origins the markup itself names, those either
     * covers, or all of them while the plugin keeps what it loaded before
     * the update. The others are noted, to be suggested.
     *
     * @param  array<string, list<string>>  $found  the markup's own origins by directive, as InsertionCleaner gives them
     *
     * @return array<string, list<string>>
     */
    public function for(string $code, array $found, bool $hosts = true): array
    {
        return $this->decide($code, $found, $hosts, $this->pending);
    }

    /**
     * What for() answers, noting in $noted what it would suggest.
     *
     * @param  array<string, list<string>>  $found
     * @param  array<string, array{code: string, kind: string, host: string, source: string}>  $noted
     *
     * @return array<string, list<string>>
     */
    private function decide(string $code, array $found, bool $hosts, array &$noted): array
    {
        $declared = $this->origins->declared($code);
        $allowed = $hosts ? [...PluginWebsites::allowed($code)] : [];

        if ($hosts) {
            foreach ($declared as $directive => $origins) {
                $allowed[$directive] = array_values(array_unique([...($allowed[$directive] ?? []), ...$origins]));
            }
        }

        $kinds = array_flip(PluginWebsite::KINDS);

        foreach ($found as $directive => $origins) {
            $kind = $kinds[$directive] ?? null;

            foreach ($origins as $origin) {
                $host = substr($origin, strlen('https://'));

                if ($kind === null || ! str_starts_with($origin, 'https://') || str_contains($host, ':')) {
                    continue;
                }

                $declaredHosts = array_map(fn (string $source): string => substr($source, strlen('https://')), $declared[$directive] ?? []);

                if (PluginWebsites::allows($code, $kind, $host) || HostPattern::anyCovers($declaredHosts, $host)) {
                    $allowed[$directive][] = $origin;

                    continue;
                }

                if (PluginWebsites::keeps($code)) {
                    $allowed[$directive][] = $origin;
                    $noted["{$code} {$kind} {$host}"] = ['code' => $code, 'kind' => $kind, 'host' => $host, 'source' => PluginWebsite::KEPT];
                } elseif (! PluginWebsites::known($code, $kind, $host) && ! PluginWebsites::full($code)) {
                    $noted["{$code} {$kind} {$host}"] = ['code' => $code, 'kind' => $kind, 'host' => $host, 'source' => PluginWebsite::FROM_PAGE];
                }
            }
        }

        return array_map(fn (array $origins): array => array_values(array_unique($origins)), $allowed);
    }

    /**
     * Records what this request noted, once its answer was sent: each a
     * suggestion, or kept; one refused, as the twentieth waits or the
     * website breaks a rule, is left out.
     */
    public function record(): void
    {
        $pending = $this->pending;
        $this->pending = [];

        foreach ($pending as $website) {
            try {
                app(SuggestPluginWebsite::class)->execute(new SuggestPluginWebsiteInput($website['code'], $website['kind'], $website['host'], $website['source']));
            } catch (ValidationException|AuthorizationException) {
                continue;
            }
        }
    }

    /**
     * Suggests now, for this person, each website this markup names that
     * nothing allows yet, under the field it was saved in; run inside the
     * save's transaction, so a refused save suggests nothing. One refused,
     * as the twentieth waits or the website breaks a rule, is left out.
     */
    public function suggestFrom(string $code, string $markup, string $actorId, string $place): void
    {
        $found = [];
        $this->decide($code, InsertionCleaner::clean($markup)['origins'], false, $found);

        foreach ($found as $website) {
            try {
                app(SuggestPluginWebsite::class)->execute(new SuggestPluginWebsiteInput($code, $website['kind'], $website['host'], $website['source'], $actorId, $place));
            } catch (ValidationException|AuthorizationException) {
                continue;
            }
        }
    }
}

<?php

/**
 * Decides, as a page is drawn, which outside websites a plugin's markup may
 * load from (issue 872), and suggests the others once the answer is sent.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Websites;

use App\Domain\Plugins\HostPattern;
use App\Domain\Site\Insertions\InsertionCleaner;
use App\Domain\Site\Insertions\InsertionOrigins;
use App\Domain\Site\Insertions\Operations\Input\SuggestPluginWebsiteInput;
use App\Domain\Site\Insertions\Operations\SuggestPluginWebsite;
use Dom\HTMLDocument;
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
    /** The tags whose address a plugin's markup keeps, and the attribute that holds it, as InsertionCleaner keeps them. */
    private const array LOADS = ['script' => 'src', 'iframe' => 'src', 'img' => 'src'];

    /** @var array<string, array{code: string, kind: string, host: string, source: string}> */
    private array $pending = [];

    public function __construct(private readonly InsertionOrigins $origins) {}

    /**
     * The origins this plugin's kept markup may load from, by directive: the
     * websites allowed for it and, when $hosts, those its manifest declares,
     * and of $found, the origins the markup itself names, those either
     * covers. The others are noted, to be suggested: drawing a page never
     * allows one.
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

                if (! PluginWebsites::known($code, $kind, $host) && ! PluginWebsites::full($code)) {
                    $noted["{$code} {$kind} {$host}"] = ['code' => $code, 'kind' => $kind, 'host' => $host, 'source' => PluginWebsite::FROM_PAGE];
                }
            }
        }

        return array_map(fn (array $origins): array => array_values(array_unique($origins)), $allowed);
    }

    /**
     * Records what this request noted, once its answer was sent, each a
     * suggestion that waits; one refused, as the twentieth waits or the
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
     * nothing allows yet, under the field it was saved in, waiting for a
     * person who may change site code; run inside the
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

    /**
     * The websites this markup names, each "kind host", whatever was decided about them.
     *
     * @return list<string>
     */
    public static function names(string $markup): array
    {
        $kinds = array_flip(PluginWebsite::KINDS);
        $names = [];

        foreach (InsertionCleaner::clean($markup)['origins'] as $directive => $origins) {
            foreach ($origins as $origin) {
                if (isset($kinds[$directive]) && str_starts_with($origin, 'https://')) {
                    $names[] = $kinds[$directive].' '.substr($origin, strlen('https://'));
                }
            }
        }

        return $names;
    }

    /**
     * The websites this markup names that a person could allow for this
     * plugin and nobody has decided on: neither allowed, refused, nor
     * declared by its manifest; each by "kind host".
     *
     * @return array<string, array{kind: string, host: string}>
     */
    public function undecided(string $code, string $markup): array
    {
        $kinds = array_flip(PluginWebsite::KINDS);
        $declared = $this->origins->declared($code);
        $refused = PluginWebsite::query()->where('plugin_code', $code)->where('state', PluginWebsite::REFUSED)->get(['kind', 'host'])
            ->map(fn (PluginWebsite $website): string => "{$website->kind} {$website->host}")->all();
        $found = [];

        foreach (InsertionCleaner::clean($markup)['origins'] as $directive => $origins) {
            $kind = $kinds[$directive] ?? null;
            $declaredHosts = array_map(fn (string $source): string => substr($source, strlen('https://')), $declared[$directive] ?? []);

            foreach ($origins as $origin) {
                $host = str_starts_with($origin, 'https://') ? substr($origin, strlen('https://')) : '';

                if ($kind === null || $host === '' || WebsiteRules::problem($host) !== null || in_array("{$kind} {$host}", $refused, true)
                    || PluginWebsites::allows($code, $kind, $host) || HostPattern::anyCovers($declaredHosts, $host)) {
                    continue;
                }

                $found["{$kind} {$host}"] = ['kind' => $kind, 'host' => $host];
            }
        }

        return $found;
    }

    /**
     * The addresses this markup loads from that can never be allowed
     * (issue 883): plain http://, or https:// with a port, each as its
     * origin, once, in the order written. A page drops them; the box under
     * the ad's code says so.
     *
     * @return list<string>
     */
    public static function unusable(string $markup): array
    {
        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$markup, LIBXML_NOERROR, 'UTF-8');
        $found = [];

        foreach ($document->getElementsByTagName('*') as $element) {
            $holder = self::LOADS[strtolower($element->localName)] ?? null;
            $address = $holder === null ? '' : trim((string) $element->getAttribute($holder));
            $address = str_starts_with($address, '//') ? 'https:'.$address : $address;
            $parts = parse_url($address);

            if (! is_array($parts) || ! isset($parts['host'])) {
                continue;
            }

            $scheme = strtolower($parts['scheme'] ?? '');
            $port = $parts['port'] ?? null;

            if ($scheme === 'http' || ($scheme === 'https' && $port !== null)) {
                $found[$scheme.'://'.strtolower($parts['host']).($port !== null ? ':'.$port : '')] = true;
            }
        }

        return array_keys($found);
    }
}

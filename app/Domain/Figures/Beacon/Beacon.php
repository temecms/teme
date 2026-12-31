<?php

/**
 * The counting beacon a figures provider may declare with contributes.figures.beacon (docs/guides/developers/plugins/figures.md): one constant script, a signed path for each page, and the hand-off of each hit to the provider after the response.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Figures\Beacon;

use App\Domain\Figures\FiguresDeclaration;
use App\Domain\Figures\FiguresSource;
use App\Domain\Plugins\Seo\SeoPlugin;
use App\Domain\Plugins\Seo\SeoPlugins;
use Carbon\CarbonImmutable;
use Teme\Contracts\Figures\FigureHit;
use Teme\Contracts\Figures\HandlesFigureHits;

final class Beacon
{
    /** The address hits are sent to. */
    public const string ADDRESS = '/_teme/hit';

    /** The socket's name in a recorded fault. */
    public const string SOCKET = 'figures-hit';

    /** The time a provider has to take one hit, in milliseconds. */
    public const int BUDGET_MS = 200;

    /**
     * The script every page carries: one request for each view, from the page's own signed data. It sends no cookie, skips a prefetch, honours Do Not Track and Global Privacy Control, and stays quiet when core's signed-in marker is set.
     */
    public const string SCRIPT = <<<'JS'
        (function(){var e=document.getElementById('teme-hit'),n=navigator;if(!e||n.doNotTrack==='1'||n.globalPrivacyControl||/(^|;\s*)teme_auth=/.test(document.cookie)||document.prerendering)return;var s=function(){var d=new FormData();d.append('p',e.dataset.p);d.append('s',e.dataset.s);if(e.dataset.i)d.append('i',e.dataset.i);if(n.sendBeacon)n.sendBeacon(e.dataset.u,d);else fetch(e.dataset.u,{method:'POST',body:d,credentials:'omit',keepalive:true})};if(document.visibilityState==='hidden')document.addEventListener('visibilitychange',s,{once:true});else s()})();
        JS;

    public function __construct(
        private readonly FiguresSource $source,
        private readonly SeoPlugins $plugins,
        private readonly VisitorCode $visitors,
    ) {}

    /**
     * The plugin that counts for the site: the chosen figures source, when it declares the beacon and can take hits; else null.
     */
    public function counter(): ?SeoPlugin
    {
        $plugin = $this->source->chosen();

        if ($plugin === null || ! FiguresDeclaration::beacon($plugin->manifest) || ! $plugin->running instanceof HandlesFigureHits) {
            return null;
        }

        return $plugin;
    }

    /**
     * The signature a page carries for its path and item, which only this site can make.
     */
    public static function sign(string $path, ?string $itemId): string
    {
        return hash_hmac('sha256', 'figures-hit|'.$path.'|'.($itemId ?? ''), (string) config('app.key'));
    }

    /**
     * Whether a signature is the one this site makes for the path and item; false while the site has no key.
     */
    public static function valid(string $path, ?string $itemId, string $signature): bool
    {
        return (string) config('app.key') !== '' && hash_equals(self::sign($path, $itemId), $signature);
    }

    /**
     * Hands one hit to the counting plugin; a failure or a slow answer is recorded by SeoPlugins and costs the reader nothing, as the response has gone. The reader's address and browser stay here: the plugin gets the day's code made from them.
     */
    public function deliver(string $path, ?string $itemId, ?string $ip = null, ?string $browser = null): void
    {
        $plugin = $this->counter();
        $running = $plugin?->running;

        if ($plugin === null || ! $running instanceof HandlesFigureHits) {
            return;
        }

        $at = CarbonImmutable::now();
        $hit = new FigureHit($path, $itemId, $at->toIso8601String(), $this->visitors->for($ip, $browser, $at));

        $this->plugins->ask($plugin, self::SOCKET, HandlesFigureHits::class, self::BUDGET_MS, function () use ($running, $hit): null {
            $running->hit($hit);

            return null;
        });
    }
}

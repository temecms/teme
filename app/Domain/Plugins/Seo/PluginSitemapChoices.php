<?php

/**
 * Plugins' choices of which of core's sitemap parts the index lists
 * (issue 585, docs/guides/developers/plugins/seo.md): each enabled plugin
 * granted sitemaps that chooses is offered what core would list now, and
 * may only leave parts out or switch the sitemap off. A plugin that fails
 * is passed over, so the sitemap stays as core lists it.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Seo;

use App\Domain\Cache\RenderRecord;
use Closure;
use Teme\Contracts\Plugins\Capability;
use Teme\Contracts\Sitemaps\ChoosesSitemapParts;
use Teme\Contracts\Sitemaps\SitemapChoice;
use Teme\Contracts\Sitemaps\SitemapParts;

/**
 * Asks each enabled plugin that chooses sitemap parts, in the order
 * SeoPlugins::all() gives, within the sitemap's 2-second budget, and joins
 * their answers: every part any of them leaves out, and whether any of them
 * switched the sitemap off. Asked once a request; every page that reads the
 * answer is tagged with the plugins asked, so saving their settings, or
 * disabling them, purges it. Scoped, so it is forgotten between requests.
 */
final class PluginSitemapChoices
{
    /** The socket's name for its time budget and faults. */
    public const string SOCKET = 'sitemap-parts';

    /** @var array{off: bool, leaveOut: list<string>, codes: list<string>}|null */
    private ?array $answer = null;

    public function __construct(
        private readonly SeoPlugins $plugins,
        private readonly RenderRecord $record,
    ) {}

    /**
     * Whether any plugin switched the sitemap off.
     *
     * @param  Closure(): SitemapParts  $offered  what core would list now, made only when a plugin is asked
     */
    public function off(Closure $offered): bool
    {
        return $this->answer($offered)['off'];
    }

    /**
     * The names of the offered parts some plugin leaves out, in the order
     * they were offered.
     *
     * @param  Closure(): SitemapParts  $offered  what core would list now, made only when a plugin is asked
     *
     * @return list<string>
     */
    public function leftOut(Closure $offered): array
    {
        return $this->answer($offered)['leaveOut'];
    }

    /**
     * The joined answer, asked once a request, with the asked plugins'
     * tags on the page being drawn.
     *
     * @param  Closure(): SitemapParts  $offered
     *
     * @return array{off: bool, leaveOut: list<string>, codes: list<string>}
     */
    private function answer(Closure $offered): array
    {
        $this->answer ??= $this->ask($offered);

        foreach ($this->answer['codes'] as $code) {
            // Its settings, and its being enabled, change what the sitemap and robots.txt say.
            $this->record->tag('plugin:'.$code);
        }

        return $this->answer;
    }

    /**
     * @param  Closure(): SitemapParts  $offered
     *
     * @return array{off: bool, leaveOut: list<string>, codes: list<string>}
     */
    private function ask(Closure $offered): array
    {
        $asked = array_values(array_filter($this->plugins->all(), fn (SeoPlugin $plugin): bool => $plugin->grants(Capability::Sitemaps->value)
            && $plugin->running instanceof ChoosesSitemapParts));

        if ($asked === []) {
            return ['off' => false, 'leaveOut' => [], 'codes' => []];
        }

        $parts = $offered();
        $names = $parts->names();
        $off = false;
        $leaveOut = [];

        foreach ($asked as $plugin) {
            $running = $plugin->running;

            if (! $running instanceof ChoosesSitemapParts) {
                continue;
            }

            $choice = $this->plugins->ask($plugin, self::SOCKET, ChoosesSitemapParts::class, PluginSitemaps::CALL_BUDGET_MS, fn (): SitemapChoice => $running->sitemapParts($parts));

            if (! $choice instanceof SitemapChoice) {
                continue;
            }

            $off = $off || $choice->off;

            foreach ($choice->leaveOut as $name) {
                // Only an offered part: a plugin never adds one, and a name core doesn't list changes nothing.
                if (in_array($name, $names, true)) {
                    $leaveOut[$name] = true;
                }
            }
        }

        return [
            'off' => $off,
            'leaveOut' => array_values(array_filter($names, fn (string $name): bool => isset($leaveOut[$name]))),
            'codes' => array_map(fn (SeoPlugin $plugin): string => $plugin->code, $asked),
        ];
    }
}

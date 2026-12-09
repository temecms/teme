<?php

/**
 * One theme on the test's site: checked as `teme:theme:check` checks it,
 * and made the one the site is drawn with through ActivateTheme.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Testing;

use App\Domain\Demo\SiteBuilder;
use App\Domain\Design\Operations\ActivateTheme;
use App\Domain\Design\Operations\Input\ActivateThemeInput;
use App\Domain\Themes\ActiveTheme;
use App\Domain\Themes\ThemeRegistry;
use Closure;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Assert;
use Teme\Contracts\Content\ItemRef;

final readonly class ThemeUnderTest
{
    /**
     * @param  Closure(): Person  $administrator  a new administrator, for a step no one is named for
     */
    public function __construct(
        public string $code,
        private Acting $acting,
        private Closure $administrator,
    ) {}

    /**
     * Returns the problems `teme:theme:check` finds in the theme, each as it
     * words it; empty when the theme passes.
     *
     * @return list<string>
     */
    public function check(): array
    {
        Artisan::call('teme:theme:check', ['code' => $this->code, '--json' => true]);
        $report = json_decode(Artisan::output(), true);

        return is_array($report) && is_array($report['errors'] ?? null)
            ? array_values(array_map(strval(...), $report['errors']))
            : ['teme:theme:check gave no report.'];
    }

    /**
     * Makes the theme the one the public site is drawn with, through
     * ActivateTheme as this person, a new administrator when none is named.
     * Fails the test with the refusal.
     */
    public function activate(?Person $as = null): self
    {
        $as ??= ($this->administrator)();

        $this->acting->as($as, fn (): mixed => app(ActivateTheme::class)->execute(new ActivateThemeInput($this->code, (string) $as->id)), 'Activating '.$this->code);
        app(ActiveTheme::class)->forget();

        return $this;
    }

    /**
     * Saves these values of the theme's own settings and publishes them, through the design draft and its publish, as
     * this person, a new administrator when none is named. Fails the test with the refusal, such as a key the theme
     * does not declare or a value its setting does not take.
     *
     * @param  array<string, mixed>  $values  setting key => value
     *
     * @since 1.22.0
     */
    public function changeSettings(array $values, ?Person $as = null): self
    {
        $as ??= ($this->administrator)();

        $this->acting->as($as, function () use ($as, $values): mixed {
            (new SiteBuilder((string) $as->id))->themeSettings($this->code, $values);

            return null;
        }, 'Changing '.$this->code.'\'s settings');
        app(ActiveTheme::class)->forget();

        return $this;
    }

    /**
     * Fills one of the theme's regions with these cards and publishes them, through CreateRegion, SaveDraft and
     * PublishRevision, replacing what the region held. A card is `['type' => 'callout', 'attrs' => [...]]`, the way a
     * document holds it; it needs no `attrs.id`. Fails the test when the theme declares no such region or a card is
     * refused.
     *
     * @param  list<array<string, mixed>>  $cards
     *
     * @since 1.22.0
     */
    public function fillRegion(string $region, array $cards, ?Person $as = null): self
    {
        $as ??= ($this->administrator)();

        $this->acting->as($as, function () use ($as, $region, $cards): mixed {
            (new SiteBuilder((string) $as->id))->fillRegion($this->code, $region, $cards);

            return null;
        }, 'Filling the region '.$region);

        return $this;
    }

    /**
     * Makes a menu of these items and shows it at one of the theme's menu places, through CreateNavigation,
     * SaveNavigationItems and BindNavigationSlot. An item is `'home'`, an item the kit made (an ItemRef), a link
     * `['url' => ..., 'label' => ...]`, or any entry SaveNavigationItems takes. Fails the test when the theme has no
     * such place.
     *
     * @param  list<string|ItemRef|array<string, mixed>>  $items
     *
     * @since 1.22.0
     */
    public function menu(string $location, array $items, ?Person $as = null): self
    {
        $as ??= ($this->administrator)();
        $label = app(ThemeRegistry::class)->find($this->code)?->manifest?->navigations()[$location] ?? $location;
        $tree = array_map(fn (string|ItemRef|array $item): array => match (true) {
            $item === 'home' => ['kind' => 'home'],
            is_string($item) => Assert::fail("A menu item is 'home', an item or an array, not \"{$item}\"."),
            $item instanceof ItemRef => ['kind' => 'content', 'target_id' => $item->id],
            isset($item['url']) && ! isset($item['kind']) => ['kind' => 'url', ...$item],
            default => $item,
        }, $items);

        $this->acting->as($as, function () use ($as, $location, $label, $tree): mixed {
            (new SiteBuilder((string) $as->id))->menu($this->code, $location, $label, $tree);

            return null;
        }, 'Making the menu for '.$location);

        return $this;
    }
}

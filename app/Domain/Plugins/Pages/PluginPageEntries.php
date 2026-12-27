<?php

/**
 * The parts plugins draw in the spots of Teme's own screens (issue 1362), as their manifests
 * say. Each shows only to a person allowed its permission, and only while its plugin runs. A
 * plugin's whole pages are tabs of its own page (PluginHomes).
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Pages;

use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Models\User;

final readonly class PluginPageEntries
{
    public function __construct(
        private PluginRecords $records,
        private PluginRegistry $registry,
        private PluginPages $pages,
        private PartOrder $order,
    ) {}

    /**
     * The parts plugins draw in one spot (issue 1362) that this person may see, each with its
     * files' addresses; one whose file is missing is left out, and so is one that names other
     * lists or Settings pages than $where. In the order a person who manages plugins gave them.
     *
     * @return list<array{code: string, id: string, plugin: string, label: string, icon: string, field: string|null, at: string|null, script: string, style: string|null}>
     */
    public function spots(string $spot, User $person, ?string $where = null): array
    {
        $spots = [];

        foreach ($this->placed($spot) as $page) {
            if ($where !== null && $page['on'] !== [] && ! array_any($page['on'], fn (string $on): bool => self::names($on, $where))) {
                continue;
            }

            $found = $person->can($page['permission']) ? $this->pages->find($page['code'], $page['id']) : null;

            if ($found !== null) {
                $spots[] = [
                    'code' => $page['code'],
                    'id' => $page['id'],
                    'plugin' => $page['pluginLabel'],
                    'label' => $page['label'],
                    'icon' => $page['icon'],
                    'field' => $page['field'],
                    'at' => $page['at'],
                    'script' => $found['script'],
                    'style' => $found['style'],
                ];
            }
        }

        return $this->order->sort($spot, $spots);
    }

    /**
     * Whether a part's `on` names this screen: its address, `*` for every
     * one, or an address with `*` where one item's own word stands, such as
     * `plugin/placard/records/ad/*`. The page that adds one is no item's.
     */
    private static function names(string $on, string $where): bool
    {
        if ($on === '*' || $on === $where) {
            return true;
        }

        $asked = explode('/', $on);
        $here = explode('/', $where);

        return in_array('*', $asked, true)
            && count($asked) === count($here)
            && array_all($asked, fn (string $word, int $at): bool => $word === $here[$at] || ($word === '*' && $here[$at] !== 'new'));
    }

    /**
     * The parts of one place (PartOrder), by their names there, as the plugins come.
     *
     * @return list<string>
     *
     * @since 2.14.0
     */
    public function partsAt(string $place): array
    {
        [$spot] = explode('.', $place);
        $parts = array_filter($this->placed($spot), fn (array $page): bool => PartOrder::placeOf($spot, $page['at']) === $place);

        return array_values(array_map(fn (array $page): string => PartOrder::partKey($page['code'], $page['id']), $parts));
    }

    /**
     * Every place where two parts or more can meet on one screen, with those parts in order, for Provider choices.
     *
     * @return list<array{place: string, label: string, parts: list<array{key: string, label: string, plugin: string}>}>
     *
     * @since 2.14.0
     */
    public function shared(): array
    {
        $shared = [];

        foreach (PartOrder::places() as $place => $label) {
            [$spot] = explode('.', $place);
            $all = array_filter($this->placed($spot), fn (array $page): bool => PartOrder::placeOf($spot, $page['at']) === $place);
            $met = array_filter($all, fn (array $page): bool => array_any($all, fn (array $other): bool => $other !== $page && self::meet($page['on'], $other['on'])));

            if ($met !== []) {
                $shared[] = [
                    'place' => $place,
                    'label' => $label,
                    'parts' => array_map(fn (array $page): array => [
                        'key' => PartOrder::partKey($page['code'], $page['id']),
                        'label' => $page['label'],
                        'plugin' => $page['pluginLabel'],
                    ], $this->order->sort($spot, array_values($met))),
                ];
            }
        }

        return $shared;
    }

    /**
     * Whether two parts can be on one screen, from the screens each names; none named is every one.
     *
     * @param  list<string>  $one
     * @param  list<string>  $other
     */
    private static function meet(array $one, array $other): bool
    {
        return $one === [] || $other === [] || in_array('*', $one, true) || in_array('*', $other, true) || array_intersect($one, $other) !== [];
    }

    /**
     * The panels plugins draw themselves on Home, for everyone: Home asks each for whoever opens it.
     *
     * @return list<array{key: string, name: string, label: string, size: string|null, permission: string}>
     *
     * @since 2.11.0
     */
    public function homeParts(): array
    {
        return array_map(fn (array $page): array => [
            'key' => self::homeKey($page['code'], $page['id']),
            'name' => $page['name'],
            'label' => $page['label'],
            'size' => $page['size'],
            'permission' => $page['permission'],
        ], $this->placed('home'));
    }

    /**
     * What Home calls a part, for the person's own order, sizes and hidden panels.
     *
     * @since 2.11.0
     */
    public static function homeKey(string $code, string $id): string
    {
        return "plugin-page.{$code}.{$id}";
    }

    /**
     * The ids of the panes this person may pin to the editor's bar, as its tools are named.
     *
     * @return list<string>
     */
    public function toolIdsFor(?User $person): array
    {
        return $person === null ? [] : array_map(fn (array $spot): string => 'spot:'.$spot['code'].':'.$spot['id'], $this->spots('editor', $person));
    }

    /**
     * The declared pages placed in one spot, of the enabled plugins that run.
     *
     * @return list<array{code: string, name: string, pluginLabel: string, id: string, label: string, icon: string, field: string|null, on: list<string>, at: string|null, size: string|null, permission: string}>
     */
    private function placed(string $place): array
    {
        $placed = [];

        foreach ($this->records->enabled() as $record) {
            $code = (string) $record->code;
            $name = (string) $record->name;
            $manifest = $this->registry->all()[$name]->manifest ?? null;

            if ($manifest === null || $this->pages->running($code) === null) {
                continue;
            }

            foreach (DeclaredPages::entries($manifest->contributes()) as $declared) {
                if ($declared['place'] !== $place) {
                    continue;
                }

                $placed[] = [
                    'code' => $code,
                    'name' => $name,
                    'pluginLabel' => $manifest->label(),
                    'id' => $declared['id'],
                    'label' => $declared['label'],
                    'icon' => $declared['icon'],
                    'field' => $declared['field'],
                    'on' => $declared['on'],
                    'at' => $declared['at'],
                    'size' => $declared['size'],
                    'permission' => $declared['permission'] ?? PluginPages::permissionFor($place),
                ];
            }
        }

        return $placed;
    }
}

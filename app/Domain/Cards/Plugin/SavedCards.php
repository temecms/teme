<?php

/**
 * Tells each plugin when its own cards in a document were placed, changed or
 * removed (issue 1116): compares the document saved with the one before it,
 * and announces CardsSaved to the plugins whose cards differ, for after the
 * commit.
 *
 * @package Teme
 * @since   2.9.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cards\Plugin;

use App\Domain\Cards\BlockIds;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Hooks\HookDispatcher;
use App\Domain\Hooks\PendingNotifications;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Regions\RegionDeclarations;
use App\Domain\Types\CoreTypes;
use Teme\Contracts\Cards\CardsSaved;
use Teme\Contracts\Cards\SavedCard;

final readonly class SavedCards
{
    public function __construct(private HookDispatcher $hooks, private PendingNotifications $pending, private PluginRecords $records) {}

    /**
     * Announces what this save did to each plugin's cards, from inside the
     * Operation that saved it. Reads neither document while no plugin listens.
     *
     * @param  string|null  $from  the working revision before, or null for a new item
     * @param  string  $to  the one saved, or gone back to
     */
    public function announce(Content $content, ?string $from, string $to): void
    {
        if (! $this->hooks->wants(CardsSaved::class)) {
            return;
        }

        $documents = ContentRevision::query()->whereKey(array_filter([$from, $to]))->pluck('document', 'id');
        $was = self::byPlugin((array) ($documents[$from] ?? []));
        $now = self::byPlugin((array) ($documents[$to] ?? []));
        [$theme, $region] = $content->type === CoreTypes::REGION ? RegionDeclarations::parts((string) $content->slug) : [null, null];
        $itemId = (string) $content->id;

        foreach ($this->records->enabled() as $record) {
            $code = (string) $record->code;
            $cards = $now[$code] ?? [];
            $old = $was[$code] ?? [];

            // As their JSON, whatever order the keys came back in: "0012" and "12" differ, as they would not under == (issue 1730).
            if (BlockIds::same(array_map(get_object_vars(...), $cards), array_map(get_object_vars(...), $old))) {
                continue;
            }

            $removed = array_values(array_diff(array_column($old, 'id'), array_column($cards, 'id')));

            $this->pending->add(CardsSaved::class, fn (): CardsSaved => new CardsSaved($itemId, $region, $theme, $to, $cards, $removed), (string) $record->name);
        }
    }

    /**
     * Every plugin card in a document, in order, by its plugin's code.
     *
     * @param  array<array-key, mixed>  $node
     *
     * @return array<string, list<SavedCard>>
     */
    private static function byPlugin(array $node): array
    {
        $found = [];
        $attrs = $node['attrs'] ?? null;

        if (($node['type'] ?? null) === PluginCardNode::NAME && is_array($attrs) && is_string($attrs['card'] ?? null) && is_string($attrs['id'] ?? null) && str_contains($attrs['card'], ':')) {
            [$code, $card] = explode(':', $attrs['card'], 2);
            $found[$code][] = new SavedCard($attrs['id'], $card, is_array($attrs['values'] ?? null) ? $attrs['values'] : []);
        }

        foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
            foreach (is_array($child) ? self::byPlugin($child) : [] as $code => $cards) {
                $found[$code] = [...($found[$code] ?? []), ...$cards];
            }
        }

        return $found;
    }
}

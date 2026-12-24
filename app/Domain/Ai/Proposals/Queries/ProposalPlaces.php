<?php

/**
 * Where a person sees a plugin's AI proposals: the page of its area that
 * holds core's approval block, or its own page that asks for the block.
 * Null when the plugin has neither, or isn't on.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Proposals\Queries;

use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\Pages\DeclaredPages;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;

final readonly class ProposalPlaces
{
    public function __construct(private PluginAreas $areas, private PluginRecords $records, private PluginRegistry $registry) {}

    /**
     * Returns the admin address of the page that shows the plugin's proposals, or null.
     */
    public function address(string $code): ?string
    {
        foreach ($this->areas->find($code)?->area->pages ?? [] as $page) {
            foreach ($page['blocks'] as $block) {
                if (($block['type'] ?? null) === 'proposals') {
                    return route('plugins.area.show', [$code, $page['id']], false);
                }
            }
        }

        foreach ($this->records->enabled() as $record) {
            if ((string) $record->code !== $code) {
                continue;
            }

            $found = $this->registry->all()[(string) $record->name] ?? null;

            foreach ($found === null ? [] : DeclaredPages::entries($found->manifest->contributes()) as $page) {
                if ($page['proposals'] && in_array($page['place'], DeclaredPages::MENU, true)) {
                    return route('plugins.page', [$code, $page['id']], false);
                }
            }
        }

        return null;
    }
}

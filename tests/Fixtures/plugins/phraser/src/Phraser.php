<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Phraser;

use Teme\Contracts\Editor\CheckedItem;
use Teme\Contracts\Editor\CheckResult;
use Teme\Contracts\Editor\HasEditorChecks;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A fixture plugin whose field stands on core's Search tab (issue 1933): its
 * first check speaks of the field, the second of the item's title.
 */
final class Phraser implements HasEditorChecks, Plugin
{
    public function register(Hooks $hooks): void {}

    /**
     * @return list<CheckResult>
     */
    public function checkItem(CheckedItem $item): array
    {
        $phrase = $item->own['phrase'] ?? null;

        if (! is_string($phrase) || $phrase === '') {
            return [new CheckResult('phrase', CheckResult::IMPROVE, 'Nothing is checked until you add one.', ownField: 'phrase')];
        }

        $used = str_contains(mb_strtolower($item->title), mb_strtolower($phrase));

        return [
            new CheckResult('phrase', $used ? CheckResult::OK : CheckResult::IMPROVE, $used ? 'Used in 1 of 1 places.' : 'Used in 0 of 1 places. Not yet in the title.', ownField: 'phrase'),
            new CheckResult('phrase', $used ? CheckResult::OK : CheckResult::IMPROVE, $used ? 'Uses the phrase.' : 'Doesn’t use the phrase.', field: 'title', label: 'Title'),
        ];
    }
}

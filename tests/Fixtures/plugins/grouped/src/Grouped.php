<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Grouped;

use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Insertions\GroupsInsertions;
use Teme\Contracts\Insertions\PageFacts;
use Teme\Contracts\Insertions\PageInsertion;
use Teme\Contracts\Insertions\PageInsertionContributor;
use Teme\Contracts\Insertions\PagePosition;
use Teme\Contracts\Plugins\Plugin;

/**
 * Two page insertions in the group "ads", and one in none.
 */
final class Grouped implements GroupsInsertions, PageInsertionContributor, Plugin
{
    /** @var array<string, string> what insertionGroups() answers; the default puts top and bottom in "ads" */
    public static array $groups = ['top' => 'ads', 'bottom' => 'ads', 'odd' => 'Not A Valid Name'];

    public function register(Hooks $hooks): void
    {
        //
    }

    public function pageInsertions(PageFacts $page): array
    {
        return [
            new PageInsertion('grouped.top', PagePosition::bodyStart(), '<div class="grouped-ad" data-test="grouped-top">Top</div>'),
            new PageInsertion('grouped.bottom', PagePosition::bodyEnd(), '<div class="grouped-ad" data-test="grouped-bottom">Bottom</div>'),
            new PageInsertion('grouped.plain', PagePosition::afterItem(3), '<div data-test="grouped-plain">Plain</div>'),
            new PageInsertion('grouped.odd', PagePosition::afterItem(2), '<div data-test="grouped-odd">Odd</div>'),
        ];
    }

    public function insertionGroups(): array
    {
        return self::$groups;
    }
}

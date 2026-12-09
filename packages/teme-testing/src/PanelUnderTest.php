<?php

/**
 * One editor panel of a plugin in a test: what it shows on an item, read
 * through the same panel reader the editor uses, with the same checks on
 * what the plugin answers.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Testing;

use App\Domain\Plugins\Editor\PanelReads;
use Closure;
use PHPUnit\Framework\Assert;
use Teme\Contracts\Content\ItemRef;

final class PanelUnderTest
{
    /**
     * @param  Closure(?Person): Person  $person  who reads it when none is named
     *
     * @since 1.22.0
     */
    public function __construct(
        private readonly string $name,
        private readonly string $code,
        private readonly string $id,
        private readonly Closure $person,
    ) {}

    /**
     * What the panel shows this person on the item: status, tone, checked
     * suggestions, rows and the rest. Fails the test when the person
     * doesn't see this panel on that item.
     *
     * @return array<string, mixed>
     *
     * @since 1.22.0
     */
    public function view(ItemRef $item, ?Person $as = null): array
    {
        $read = app(PanelReads::class)->forItem($item->id, $this->code, $this->id, (string) ($this->person)($as)->id);

        return $read ?? Assert::fail("{$this->name}'s panel \"{$this->id}\" isn't shown on this item to this person.");
    }
}

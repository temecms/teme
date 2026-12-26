<?php

/**
 * A plugin's content.read door (docs/plans/plugin-sockets-3.md): published,
 * public items for anyone, a published public item's card, and an item's
 * draft and the queue of unpublished items only for the person the work acts
 * for, as far as they may edit them, with the plugin's own values on it
 * (issue 864).
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Queries\ItemBodies;
use App\Domain\Contents\Queries\ItemCards;
use App\Domain\Contents\Queries\ItemMediaFiles;
use App\Domain\Contents\Queries\ItemSnapshots;
use App\Domain\Contents\Queries\PublishedItems;
use App\Domain\Contents\Queries\QueuedItems;
use App\Domain\Users\Actors;
use Illuminate\Support\Facades\Gate;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ItemBody;
use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\ItemCard;
use Teme\Contracts\Content\ItemCardReader;
use Teme\Contracts\Content\ItemMediaReader;
use Teme\Contracts\Content\ItemPage;
use Teme\Contracts\Content\ItemQuery;
use Teme\Contracts\Content\ItemSnapshot;
use Teme\Contracts\Content\PublishedCounter;
use Teme\Contracts\Content\QueueCounter;
use Teme\Contracts\Content\QueuePage;
use Teme\Contracts\Content\QueueQuery;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Content\WriteRefused;

final readonly class PluginContentReader implements ContentReader, ItemBodyReader, ItemCardReader, ItemMediaReader, PublishedCounter, QueueCounter
{
    public function __construct(
        private PublishedItems $published,
        private ItemSnapshots $snapshots,
        private QueuedItems $queued,
        private ItemCards $cards,
        private bool $nameOwners = false,
        private ?string $code = null,
        private ?ItemBodies $bodies = null,
    ) {}

    public function published(ItemQuery $query): ItemPage
    {
        return $this->published->page($query);
    }

    public function draft(string $itemId, string $actingPersonId): ItemSnapshot
    {
        try {
            ActingPerson::require($actingPersonId);
        } catch (WriteRefused $refused) {
            throw new ReadRefused($refused->getMessage());
        }

        $person = app(Actors::class)->find($actingPersonId);
        $content = Content::query()->find($itemId);

        if ($person === null || $content === null || $content->working_revision_id === null || ! Gate::forUser($person)->allows('update', $content)) {
            throw new ReadRefused(__('You can’t edit this item, so its draft can’t be read for you.'));
        }

        return $this->snapshots->of($content, $this->nameOwners, $this->code, $person);
    }

    public function queue(QueueQuery $query, string $actingPersonId): QueuePage
    {
        try {
            ActingPerson::require($actingPersonId);
        } catch (WriteRefused $refused) {
            throw new ReadRefused($refused->getMessage());
        }

        $person = app(Actors::class)->find($actingPersonId);

        if ($person === null) {
            throw new ReadRefused(__('A plugin writes only for the person who started this work.'));
        }

        return $this->queued->page($query, $person);
    }

    public function countPublished(ItemQuery $query): int
    {
        return $this->published->count($query);
    }

    public function count(QueueQuery $query, string $actingPersonId): int
    {
        try {
            ActingPerson::require($actingPersonId);
        } catch (WriteRefused $refused) {
            throw new ReadRefused($refused->getMessage());
        }

        $person = app(Actors::class)->find($actingPersonId);

        if ($person === null) {
            throw new ReadRefused(__('A plugin writes only for the person who started this work.'));
        }

        return $this->queued->count($query, $person);
    }

    public function card(string $itemId): ItemCard
    {
        return $this->cards->of($itemId);
    }

    public function body(string $itemId): ItemBody
    {
        return ($this->bodies ?? app(ItemBodies::class))->of($itemId, $this->code);
    }

    /**
     * @since 4.9.1
     */
    public function media(string $itemId): array
    {
        return app(ItemMediaFiles::class)->of($itemId);
    }
}

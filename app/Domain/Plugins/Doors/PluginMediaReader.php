<?php

/**
 * A plugin's media.read door (issue 1411): the files the media library holds,
 * newest first, for the person its work acts for when they may open the
 * library. Never one in the trash.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Hooks\Payloads;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Queries\MediaLibraryRequest;
use App\Domain\Support\Queries\Cursor;
use App\Domain\Users\Actors;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Media\MediaItem;
use Teme\Contracts\Media\MediaPage;
use Teme\Contracts\Media\MediaQuery;
use Teme\Contracts\Media\MediaReader;

final readonly class PluginMediaReader implements MediaReader
{
    public const int MOST = 200;

    public const int MOST_SEARCH = 100;

    public function list(MediaQuery $query, string $actingPersonId): MediaPage
    {
        self::requireLibrary($actingPersonId);
        $search = trim((string) $query->search);
        $after = Cursor::moment($query->after, 2);

        if ($query->limit < 1 || $query->limit > self::MOST) {
            throw new InvalidArgumentException('A page lists 1 to '.self::MOST.' files.');
        }

        if ($query->kind !== null && ! in_array($query->kind, MediaLibraryRequest::TYPES, true)) {
            throw new InvalidArgumentException('A file’s kind is one of '.implode(', ', MediaLibraryRequest::TYPES).'.');
        }

        if (mb_strlen($search) > self::MOST_SEARCH) {
            throw new InvalidArgumentException('A search holds at most '.self::MOST_SEARCH.' characters.');
        }

        if ($query->after !== null && $after === null) {
            throw new InvalidArgumentException('That cursor wasn’t given by this list.');
        }

        $rows = Media::query()
            ->when($query->kind !== null, fn ($files) => $files->where('kind', $query->kind))
            // As the library searches, so the same index answers it.
            ->when($search !== '', fn ($files) => $files->whereRaw('media_search_text(media.original_filename, media.title, media.alt, media.caption) LIKE ?', ['%'.addcslashes(mb_strtolower($search), '%_\\').'%']))
            ->when($query->changedSince !== null, fn ($files) => $files->where('updated_at', '>=', CarbonImmutable::instance($query->changedSince)->utc()))
            ->when($after !== null, fn ($files) => $files->whereRaw('(media.created_at, media.id) < (?::timestamptz, ?)', $after ?? []))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit($query->limit + 1)
            ->get();
        $page = $rows->take($query->limit);
        $last = $page->last();

        return new MediaPage(
            array_values($page->map(self::item(...))->all()),
            $rows->count() > $query->limit && $last !== null ? Cursor::encode([(string) $last->getRawOriginal('created_at'), (string) $last->id]) : null,
        );
    }

    public function byId(array $ids, string $actingPersonId): array
    {
        self::requireLibrary($actingPersonId);

        if (count($ids) > self::MOST) {
            throw new InvalidArgumentException('At most '.self::MOST.' files are read at once.');
        }

        return Media::query()->whereKey($ids)->get()->mapWithKeys(fn (Media $file): array => [(string) $file->id => self::item($file)])->all();
    }

    private static function item(Media $file): MediaItem
    {
        return new MediaItem(
            Payloads::media($file),
            $file->alt,
            $file->caption,
            $file->credit,
            $file->licence,
            Payloads::date(CarbonImmutable::parse($file->created_at)),
            Payloads::date(CarbonImmutable::parse($file->updated_at)),
        );
    }

    /**
     * Refuses unless the work is this person's, and they may open the media library.
     *
     * @throws ReadRefused
     */
    private static function requireLibrary(string $personId): void
    {
        try {
            ActingPerson::require($personId);
        } catch (WriteRefused $refused) {
            throw new ReadRefused($refused->getMessage());
        }

        if (app(Actors::class)->find($personId)?->can('media.upload') !== true) {
            throw new ReadRefused(__('You can’t open the media library, so it can’t be read for you.'));
        }
    }
}

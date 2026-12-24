<?php

/**
 * What an import of chosen categories brings (issue 1325), as the choosing
 * step kept it: whether a post, person, term, picture or address of the old
 * site is part of it. Anything an earlier import brought always is.
 *
 * @package Teme
 * @since   2.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Queries;

use App\Domain\Import\Convert\Media\ImageTrace;
use App\Domain\Import\Phases\ImportContext;
use App\Domain\Import\Planning\LeftBehind;
use App\Domain\Types\CoreTypes;
use Illuminate\Support\Facades\DB;

/**
 * Answers for one job: each set is read once, the first time it is asked,
 * so the choosing step and the phases after it each see what was kept.
 */
final class ChosenPosts
{
    /** The categories ticked. */
    public const string CATEGORY = 'category';

    /** The people who wrote what comes. */
    public const string USER = 'user';

    /** The categories and tags on what comes, with their parents. */
    public const string TERM = 'term';

    /** The pictures the site's own settings use. */
    public const string MEDIA = 'media';

    /** The posts in no chosen category. */
    public const string LEFT = 'left';

    /** The posts and pages that come. */
    public const string COMES = 'comes';

    /** Every kind kept. */
    public const array KINDS = [self::CATEGORY, self::USER, self::TERM, self::MEDIA, self::LEFT, self::COMES];

    /** The endings that say a file is a picture, for an export file, which names no media types. */
    private const string PICTURE = '/\.(jpe?g|png|gif|webp|avif|heic|svg|bmp|tiff?)$/i';

    /** @var array<string, array<int, true>> by source and kind */
    private array $kept = [];

    /** @var array<string, array<int, true>> the old site's numbers with a row in the map, by source and object type */
    private array $mapped = [];

    /** @var array<string, array<string, true>> what posts' pictures wait for, by source */
    private array $waiting = [];

    /**
     * Whether a post comes: it is in a chosen category, or an earlier import brought it.
     *
     * @param  array<string, mixed>  $item
     */
    public function bringsPost(string $sourceId, array $item): bool
    {
        $terms = is_array($item['terms'] ?? null) ? $item['terms'] : [];

        foreach (is_array($terms[CoreTypes::CATEGORY] ?? null) ? $terms[CoreTypes::CATEGORY] : [] as $id) {
            if (is_numeric($id) && $this->has($sourceId, self::CATEGORY, (int) $id)) {
                return true;
            }
        }

        return $this->isMapped($sourceId, 'post', (int) ($item['id'] ?? 0));
    }

    /**
     * Whether a person comes: they wrote something that does.
     */
    public function bringsUser(string $sourceId, int $id): bool
    {
        return $this->has($sourceId, self::USER, $id) || $this->isMapped($sourceId, 'user', $id);
    }

    /**
     * Whether a category or tag comes: it is ticked, or on something that comes, or above one that is.
     */
    public function bringsTerm(string $sourceId, int $id): bool
    {
        return $this->has($sourceId, self::TERM, $id) || $this->isMapped($sourceId, 'term', $id);
    }

    /**
     * Whether a media file comes: a picture only when something that comes
     * shows it, or the site's settings use it; any other file always, since
     * a post may only link to it.
     *
     * @param  array<string, mixed>  $item
     */
    public function bringsMedia(string $sourceId, array $item): bool
    {
        $id = (int) ($item['id'] ?? 0);
        $file = is_string($item['file'] ?? null) ? $item['file'] : '';
        $mime = is_string($item['mime'] ?? null) ? $item['mime'] : '';
        $picture = $mime !== '' ? str_starts_with($mime, 'image/') : preg_match(self::PICTURE, $file !== '' ? $file : (string) parse_url((string) ($item['url'] ?? ''), PHP_URL_PATH)) === 1;

        return ! $picture
            || $this->has($sourceId, self::MEDIA, $id)
            || $this->waits($sourceId, 'a:'.$id)
            || ($file !== '' && $this->waits($sourceId, 'f:'.ImageTrace::original(strtolower($file))))
            || $this->isMapped($sourceId, 'attachment', $id);
    }

    /**
     * Whether an address the old site lists belongs to something these
     * choices left there, so nobody asks Teme for it.
     *
     * @param  array<string, mixed>  $choices
     * @param  array<string, mixed>  $item
     */
    public function leavesAddress(array $choices, string $sourceId, string $kind, array $item): bool
    {
        if (LeftBehind::of($choices)->categories() === null) {
            return false;
        }

        $id = (int) ($item['id'] ?? 0);

        return match ($kind) {
            CoreTypes::POST => $this->has($sourceId, self::LEFT, $id) && ! $this->isMapped($sourceId, 'post', $id),
            'term' => in_array($item['taxonomy'] ?? null, [CoreTypes::CATEGORY, 'post_tag'], true) && ! $this->bringsTerm($sourceId, $id),
            'author' => ! $this->bringsUser($sourceId, $id),
            'attachment_page', 'attachment_file' => ! $this->isMapped($sourceId, 'attachment', $id),
            default => false,
        };
    }

    /**
     * How many posts the choice left on the old site.
     */
    public function left(string $sourceId): int
    {
        return DB::table('import_chosen as c')->where('c.source_id', $sourceId)->where('c.kind', self::LEFT)
            ->whereNotExists(fn ($brought) => $brought->selectRaw('1')->from('import_map as m')
                ->where('m.source_id', $sourceId)->where('m.object_type', 'post')->whereNotNull('m.teme_id')
                ->whereRaw('m.object_id = c.object_id::text'))
            ->count();
    }

    /**
     * How many of a kind the choosing step kept.
     */
    public function count(string $sourceId, string $kind): int
    {
        return DB::table('import_chosen')->where('source_id', $sourceId)->where('kind', $kind)->count();
    }

    /**
     * Whether this run brings only the posts of chosen categories.
     */
    public static function activeIn(ImportContext $context): bool
    {
        return LeftBehind::of($context->choices)->categories() !== null;
    }

    private function has(string $sourceId, string $kind, int $id): bool
    {
        $this->kept[$sourceId.'|'.$kind] ??= array_fill_keys(
            DB::table('import_chosen')->where('source_id', $sourceId)->where('kind', $kind)->pluck('object_id')->map(fn (mixed $each): int => (int) $each)->all(),
            true,
        );

        return isset($this->kept[$sourceId.'|'.$kind][$id]);
    }

    private function isMapped(string $sourceId, string $type, int $id): bool
    {
        $this->mapped[$sourceId.'|'.$type] ??= array_fill_keys(
            DB::table('import_map')->where('source_id', $sourceId)->where('object_type', $type)->whereNotNull('teme_id')->pluck('object_id')->map(fn (mixed $each): int => (int) $each)->all(),
            true,
        );

        return isset($this->mapped[$sourceId.'|'.$type][$id]);
    }

    private function waits(string $sourceId, string $key): bool
    {
        $this->waiting[$sourceId] ??= array_fill_keys(array_map(fn (object $row): string => (string) $row->key, DB::select(
            "SELECT DISTINCT waiting.key FROM import_map AS m, jsonb_array_elements_text(m.facts -> 'waiting_media') AS waiting(key) WHERE m.source_id = ? AND jsonb_typeof(m.facts -> 'waiting_media') = 'array'",
            [$sourceId],
        )), true);

        return isset($this->waiting[$sourceId][$key]);
    }
}

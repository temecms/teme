<?php

/**
 * An item's working revision as the content reader gives it to a plugin
 * (docs/plans/plugin-sockets-3.md): its body, fields by handle, terms by
 * taxonomy, slug, the accounts it credits, its other language versions, and
 * its owner (id always; display name only when people.read was granted),
 * and the reading plugin's own values (issue 864), never another plugin's.
 * It reads only; the reader names who asks, and the other language
 * versions are then only those that person may see (issue 407).
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Queries;

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Visibility;
use App\Domain\Fields\FieldRegistry;
use App\Domain\Hooks\Payloads;
use App\Domain\Plugins\Seo\PluginSearchFields;
use App\Domain\SiteCode\RegionCode;
use App\Domain\Types\CoreTypes;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\ItemSnapshot;

final readonly class ItemSnapshots
{
    public function __construct(private FieldRegistry $fields) {}

    /**
     * Returns the item's working revision as plain values. The owner's
     * display name is filled only when $nameOwner is true (people.read),
     * and `own` holds the values of the plugin $ownCode names, when one does.
     * Given $viewer, the other language versions are the published public
     * ones and those $viewer may update, as the editor's list opens them.
     */
    public function of(Content $content, bool $nameOwner = false, ?string $ownCode = null, ?User $viewer = null): ItemSnapshot
    {
        /** @var ContentRevision $revision */
        $revision = ContentRevision::query()->findOrFail($content->working_revision_id);
        $ownerId = $content->author_id === null ? null : (string) $content->author_id;
        $ownerName = null;

        if ($nameOwner && $ownerId !== null) {
            $ownerName = DB::table('users')->where('id', $ownerId)->value('name');
            $ownerName = is_string($ownerName) ? $ownerName : null;
        }

        $fields = (array) $revision->fields;

        return new ItemSnapshot(
            Payloads::item($content),
            (string) $revision->id,
            (string) $content->slug,
            // A plugin never reads a region's Custom HTML code (docs/architecture/security.md).
            $content->type === CoreTypes::REGION ? RegionCode::redact((array) $revision->document) : (array) $revision->document,
            $this->byHandle((string) $content->type, $fields),
            self::terms(array_map(strval(...), (array) $revision->terms)),
            self::credits((string) $content->id),
            self::translations($content, $viewer),
            $content->scheduled_for === null ? null : Payloads::date(CarbonImmutable::parse($content->scheduled_for)),
            $ownerId,
            $ownerName,
            $ownCode === null ? [] : PluginSearchFields::valuesOf($ownCode, $fields),
            $content->visibility->value,
            $content->scheduled_for === null ? null : self::scheduledRevision((string) $content->id),
        );
    }

    /** The revision that waits to go live at its time (issue 1417); null when none does. */
    private static function scheduledRevision(string $contentId): ?string
    {
        $revision = DB::table('scheduled_publications')->where('content_id', $contentId)
            ->whereNull('completed_at')->whereNull('failed_at')->whereNull('cancelled_at')
            ->orderByDesc('created_at')->orderByDesc('id')->value('revision_id');

        return $revision === null ? null : (string) $revision;
    }

    /**
     * Stored field values keyed by their handles; a value whose field the
     * type no longer has is left out.
     *
     * @param  array<string, mixed>  $byKey
     *
     * @return array<string, mixed>
     */
    public function byHandle(string $type, array $byKey): array
    {
        $handles = [];

        foreach ($this->fields->forType($type) as $field) {
            if (array_key_exists($field->key, $byKey)) {
                $handles[$field->handle] = $byKey[$field->key];
            }
        }

        return $handles;
    }

    /**
     * The revision's terms as slugs by taxonomy, in the revision's order.
     *
     * @param  list<string>  $ids
     *
     * @return array<string, list<string>>
     */
    private static function terms(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('terms')->whereIn('id', $ids)->get(['id', 'taxonomy', 'slug'])->keyBy('id');
        $terms = [];

        foreach ($ids as $id) {
            $row = $rows->get($id);

            if ($row !== null) {
                $terms[(string) $row->taxonomy][] = (string) $row->slug;
            }
        }

        return $terms;
    }

    /**
     * The accounts the item credits, in order. A person with no account has
     * no account ID to give, so is left out (I-3366).
     *
     * @return list<string>
     */
    private static function credits(string $contentId): array
    {
        return DB::table('content_bylines as b')
            ->join('people as p', 'p.id', '=', 'b.person_id')
            ->where('b.content_id', $contentId)
            ->whereNotNull('p.user_id')
            ->orderBy('b.position')
            ->pluck('p.user_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->values()
            ->all();
    }

    /**
     * The item's other language versions, not in the trash; given $viewer,
     * only the published public ones and those $viewer may update.
     *
     * @return list<ItemRef>
     */
    private static function translations(Content $content, ?User $viewer): array
    {
        if ($content->translation_group === null) {
            return [];
        }

        return Content::query()
            ->where('translation_group', $content->translation_group)
            ->whereKeyNot($content->id)
            ->orderBy('id')
            ->get()
            ->filter(fn (Content $version): bool => $viewer === null
                || ($version->status === 'published' && $version->visibility === Visibility::Public)
                || Gate::forUser($viewer)->allows('update', $version))
            ->map(fn (Content $version): ItemRef => Payloads::item($version))
            ->values()
            ->all();
    }
}

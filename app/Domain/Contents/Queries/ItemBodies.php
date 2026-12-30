<?php

/**
 * A published public item's body as the content reader gives it to a plugin
 * (docs/guides/developers/plugins/content-read.md): the published revision's
 * document and fields, read the same way as a card is, and refused for a
 * body too large to read in one piece. Never a draft or a later working copy.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Queries;

use App\Domain\Addresses\Addresses;
use App\Domain\Api\Live;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Hooks\Payloads;
use App\Domain\People\Credits;
use App\Domain\Plugins\Seo\PluginSearchFields;
use App\Domain\SiteCode\RegionCode;
use App\Domain\Taxonomy\Models\Term;
use App\Domain\Types\CoreTypes;
use Teme\Contracts\Content\ItemBody;
use Teme\Contracts\Content\ItemCredit;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Taxonomy\TermRef;

final readonly class ItemBodies
{
    /** The largest body, as JSON, one read returns. */
    public const int MOST_BYTES = 1_000_000;

    public function __construct(private ItemSnapshots $snapshots, private Credits $credits) {}

    /**
     * Returns the published public item's body, or refuses when it isn't a
     * published public item or its body and fields together are too large.
     * `own` holds the published values of the plugin $ownCode names, when
     * one does (issue 1153).
     *
     * @throws ReadRefused
     */
    public function of(string $itemId, ?string $ownCode = null): ItemBody
    {
        $query = Content::query()->whereKey($itemId);
        Live::publicOnly(Live::apply($query->getQuery()));
        $content = $query->first();

        if ($content === null || $content->published_revision_id === null) {
            throw new ReadRefused(__('Only a published public item has a body to read.'));
        }

        $revision = ContentRevision::query()->whereKey($content->published_revision_id)->firstOrFail(['id', 'title', 'document', 'fields']);
        $document = (array) $revision->document;
        $fields = (array) $revision->fields;

        if (strlen((string) json_encode($document)) + strlen((string) json_encode($fields)) > self::MOST_BYTES) {
            throw new ReadRefused(__('That item is too large to read in one piece.'));
        }

        $item = Payloads::item($content);

        return new ItemBody(
            new ItemRef(
                $item->id,
                $item->type,
                (string) $revision->title,
                $item->status,
                $item->url,
                $item->language,
                $item->indexable,
                $item->submission,
                $item->publishedAt,
            ),
            (string) $revision->id,
            // A plugin never reads a region's Custom HTML code (docs/architecture/security.md).
            $content->type === CoreTypes::REGION ? RegionCode::redact($document) : $document,
            $this->snapshots->byHandle((string) $content->type, $fields),
            $ownCode === null ? [] : PluginSearchFields::valuesOf($ownCode, $fields),
            self::terms($itemId),
            array_map(fn (object $person): ItemCredit => new ItemCredit(
                $person->name,
                $person->path === null ? null : rtrim(url('/'), '/').Addresses::toUrl($person->path),
            ), $this->credits->shown([$itemId])[$itemId] ?? []),
        );
    }

    /**
     * What the item is filed under as readers see it, by taxonomy, in its own order (issue 1766).
     *
     * @return array<string, list<TermRef>>
     */
    private static function terms(string $itemId): array
    {
        $terms = [];

        foreach (Term::query()->join('content_terms', 'content_terms.term_id', '=', 'terms.id')->where('content_terms.content_id', $itemId)->where('content_terms.scope', 'published')
            ->orderBy('content_terms.position')->orderBy('terms.id')->get(['terms.*']) as $term) {
            $terms[(string) $term->taxonomy][] = Payloads::term($term);
        }

        return $terms;
    }
}

<?php

/**
 * How many published items a term's own page lists, and the site as a whole
 * (issue 1405), for a theme to show beside a section's name or in a search
 * field. Read only when a template asks, each once a request, and the page
 * that asked is drawn again when the number changes.
 *
 * @package Teme
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site;

use App\Domain\Addresses\ListingTypes;
use App\Domain\Cache\PageTags;
use App\Domain\Cache\RenderRecord;
use App\Domain\Languages\PageLanguage;
use App\Domain\Site\ViewModels\TermLink;
use Illuminate\Support\Facades\DB;

final class PublishedCounts
{
    /** @var array<string, int> */
    private array $terms = [];

    /** @var array<string, array<string, true>> the terms of each taxonomy to count together with the first of them asked for */
    private array $together = [];

    private ?int $site = null;

    public function __construct(private readonly ListingViews $listings, private readonly PageLanguage $language, private readonly RenderRecord $record) {}

    /**
     * A link to a term that can say how many items its page lists.
     *
     * @param  bool  $top  whether the term is known to have no parent
     */
    public static function link(string $id, string $name, string $url, string $taxonomy, bool $top = false): TermLink
    {
        // So the first question about what any of the page's terms is under answers for them all.
        app(TermAncestors::class)->linked($taxonomy, $id, $top);

        return new TermLink($name, $url, $taxonomy, fn (): int => app(self::class)->term($taxonomy, $id), $id);
    }

    /**
     * Notes a term shown beside others, as a menu's are: whoever asks for one's number asks for them all, so they are counted at once.
     *
     * @since 5.0.0
     */
    public function together(string $taxonomy, string $id): void
    {
        $this->together[$taxonomy][$id] = true;
    }

    /**
     * The same number the term's own page gives as its total.
     */
    public function term(string $taxonomy, string $id): int
    {
        $this->record->tag(PageTags::filedUnder($taxonomy, $id));

        if (! isset($this->terms[$id]) && isset($this->together[$taxonomy][$id])) {
            foreach ($this->listings->countFiledEach($taxonomy, array_map(strval(...), array_keys($this->together[$taxonomy]))) as $one => $count) {
                $this->terms[(string) $one] = $count;
            }

            unset($this->together[$taxonomy]);
        }

        return $this->terms[$id] ??= $this->listings->countFiled($taxonomy, $id);
    }

    /**
     * Every published item of the types that have an archive, in the page's language.
     */
    public function site(): int
    {
        $types = ListingTypes::withArchive();
        $this->record->tag(...array_map(PageTags::listOf(...), $types));

        return $this->site ??= DB::query()->fromSub(ListingViews::inLanguage(ListingViews::archive($types), $this->language->stored())->select('contents.id'), 'counted')->count();
    }
}

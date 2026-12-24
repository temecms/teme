<?php

/**
 * Finds, before anything is written, what an import of chosen categories
 * brings (issue 1325): the posts in them, who wrote those and the pages,
 * and the categories and tags on them. Skipped when every category comes.
 *
 * @package Teme
 * @since   2.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Phases\Content;

use App\Domain\Import\ImportRunKind;
use App\Domain\Import\Operations\Input\RecordChosenPostsInput;
use App\Domain\Import\Operations\RecordChosenPosts;
use App\Domain\Import\Phases\ImportContext;
use App\Domain\Import\Phases\StepPhase;
use App\Domain\Import\Phases\StepResult;
use App\Domain\Import\Planning\LeftBehind;
use App\Domain\Import\Queries\ChosenPosts;
use App\Domain\Import\Source\SourceReader;
use App\Domain\Types\CoreTypes;

/**
 * Reads the categories ticked, then every post and page the run would
 * read, then the categories above those used. A catch-up adds to what the
 * import before it kept; a full import starts again.
 */
final readonly class ChoosePostsStep implements StepPhase
{
    /** This step's key, which an import of every category skips. */
    public const string KEY = 'choose-posts';

    /** Seconds a job works before it hands on to the next. */
    private const int BUDGET = 25;

    /** Items a page: the content phase's own, so a slow site isn't asked for more at once. */
    private const int PAGE = ContentPhase::PAGE;

    /** The taxonomies the choice reaches, by WordPress's names. */
    private const array TAXONOMIES = [CoreTypes::CATEGORY, 'post_tag'];

    public function __construct(private ContentPhase $content) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function order(): int
    {
        // Before the address clash step, which passes over what is left.
        return 40;
    }

    public function label(): string
    {
        return 'Choosing the posts';
    }

    public function runsIn(ImportRunKind $kind): bool
    {
        return $kind !== ImportRunKind::MediaPass;
    }

    public function run(ImportContext $context, SourceReader $reader, ?string $cursor): StepResult
    {
        $slugs = LeftBehind::of($context->choices)->categories();

        if ($slugs === null) {
            return StepResult::done();
        }

        $after = 0;

        if ($cursor === null) {
            $this->start($slugs, $context, $reader);
        } else {
            $after = (int) $cursor;
        }

        $query = $this->content->lists($context)[0]->query;
        $started = microtime(true);

        do {
            $page = $reader->page('content', $query, $after, self::PAGE);
            $this->keep($page->items, $context);
            $after = $page->nextAfterId;

            if ($after !== null && $context->pauseMs > 0) {
                usleep(min($context->pauseMs, 5000) * 1000);
            }
        } while ($after !== null && microtime(true) - $started < self::BUDGET);

        if ($after !== null) {
            return StepResult::continueAt((string) $after);
        }

        $this->parents($context, $reader);

        return StepResult::done();
    }

    /**
     * The categories ticked, by the old site's numbers, and the pictures its settings use.
     *
     * @param  list<string>  $slugs
     */
    private function start(array $slugs, ImportContext $context, SourceReader $reader): void
    {
        $chosen = [];

        foreach ($this->terms($reader) as $term) {
            if ($term['taxonomy'] === CoreTypes::CATEGORY && in_array($term['slug'], $slugs, true)) {
                $chosen[] = $term['id'];
            }
        }

        $options = $context->readsFile() ? [] : (array) ($reader->whole('settings')['options'] ?? []);
        $pictures = array_filter(array_map(
            fn (string $key): int => is_numeric($options[$key] ?? null) ? (int) $options[$key] : 0,
            ['site_icon', 'custom_logo', 'og_default_image_id', 'open_graph_image_id'],
        ));

        $this->record($context, [ChosenPosts::CATEGORY => $chosen, ChosenPosts::TERM => $chosen, ChosenPosts::MEDIA => array_values($pictures)], $context->kind === ImportRunKind::Full);
    }

    /**
     * What a page of posts and pages brings and leaves.
     *
     * @param  array<int|string, mixed>  $items
     */
    private function keep(array $items, ImportContext $context): void
    {
        $ids = [ChosenPosts::USER => [], ChosenPosts::TERM => [], ChosenPosts::LEFT => [], ChosenPosts::COMES => []];

        foreach ($items as $item) {
            if (isset($item['error'])) {
                continue;
            }

            if ($this->content->leftBehind($item, $context)) {
                if (($item['type'] ?? null) === CoreTypes::POST) {
                    $ids[ChosenPosts::LEFT][] = (int) ($item['id'] ?? 0);
                }

                continue;
            }

            if ($this->content->becomesItem($item)) {
                $ids[ChosenPosts::COMES][] = (int) ($item['id'] ?? 0);
            }

            if (is_numeric($item['author'] ?? null) && (int) $item['author'] !== 0) {
                $ids[ChosenPosts::USER][] = (int) $item['author'];
            }

            foreach (self::TAXONOMIES as $taxonomy) {
                foreach (is_array($item['terms'][$taxonomy] ?? null) ? $item['terms'][$taxonomy] : [] as $id) {
                    if (is_numeric($id)) {
                        $ids[ChosenPosts::TERM][] = (int) $id;
                    }
                }
            }
        }

        $this->record($context, $ids, false);
    }

    /**
     * The categories above each one kept, so none is left without its parent.
     */
    private function parents(ImportContext $context, SourceReader $reader): void
    {
        $chosen = new ChosenPosts;
        $byTerm = [];

        foreach ($this->terms($reader) as $term) {
            $byTerm[$term['taxonomy'].'|'.$term['term_id']] = $term;
        }

        $above = [];

        foreach ($byTerm as $term) {
            if (! $chosen->bringsTerm($context->sourceId, $term['id'])) {
                continue;
            }

            $seen = [];

            while ($term['parent'] !== 0 && ! isset($seen[$term['parent']])) {
                $seen[$term['parent']] = true;
                $parent = $byTerm[$term['taxonomy'].'|'.$term['parent']] ?? null;

                if ($parent === null) {
                    break;
                }

                $above[] = $parent['id'];
                $term = $parent;
            }
        }

        $this->record($context, [ChosenPosts::TERM => $above], false);
    }

    /**
     * Every category and tag of the old site.
     *
     * @return list<array{id: int, term_id: int, taxonomy: string, slug: string, parent: int}>
     */
    private function terms(SourceReader $reader): array
    {
        $terms = [];
        $after = 0;

        do {
            $page = $reader->page('terms', [], $after, 500);

            foreach ($page->items as $item) {
                if (! isset($item['error']) && in_array($item['taxonomy'] ?? null, self::TAXONOMIES, true)) {
                    $terms[] = [
                        'id' => (int) ($item['id'] ?? 0),
                        // An aliased term of a file keeps its own number beside the map's, which its children name.
                        'term_id' => (int) ($item['term_id'] ?? 0),
                        'taxonomy' => (string) $item['taxonomy'],
                        'slug' => (string) ($item['slug'] ?? ''),
                        'parent' => (int) ($item['parent'] ?? 0),
                    ];
                }
            }

            $after = $page->nextAfterId;
        } while ($after !== null);

        return $terms;
    }

    /**
     * @param  array<string, list<int>>  $ids
     */
    private function record(ImportContext $context, array $ids, bool $fresh): void
    {
        app(RecordChosenPosts::class)->execute(new RecordChosenPostsInput($context->sourceId, $context->runId, $fresh, $ids, $context->actorId()));
    }
}

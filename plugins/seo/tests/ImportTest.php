<?php

declare(strict_types=1);

namespace Teme\Seo\Tests;

use App\Domain\Contents\Models\Content;
use App\Domain\Import\ImportRunState;
use App\Domain\Import\Models\ImportMapEntry;
use App\Domain\Import\PluginData\PluginDataPhase;
use App\Domain\Import\PluginData\PluginOptionsStep;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Import\ImportOutcome;
use Teme\Contracts\Import\ImportScope;
use Teme\Contracts\Import\WordPressRecord;
use Teme\Seo\Import\ImportKeywords;
use Teme\Seo\Tests\Support\SeoTestCase;

require_once __DIR__.'/Support/SeoTestCase.php';

/**
 * Target keywords brought from Yoast SEO and Rank Math.
 */
final class ImportTest extends SeoTestCase
{
    /**
     * @return array<string, array{array<string, list<mixed>>, list<string>}>
     */
    public static function metas(): array
    {
        return [
            'Yoast SEO' => [['_yoast_wpseo_focuskw' => ['Rose care']], ['Rose care']],
            'Yoast SEO Premium’s others' => [['_yoast_wpseo_focuskw' => ['rose care'], '_yoast_wpseo_focuskeywords' => ['[{"keyword":"feeding roses","score":"good"},{"keyword":"Rose Care"}]']], ['rose care', 'feeding roses']],
            'Rank Math' => [['rank_math_focus_keyword' => ['rose care, feeding roses,,rose care']], ['rose care', 'feeding roses']],
            'both, Yoast SEO first' => [['_yoast_wpseo_focuskw' => ['from yoast'], 'rank_math_focus_keyword' => ['from rank math']], ['from yoast']],
            'an empty Yoast SEO' => [['_yoast_wpseo_focuskw' => [''], 'rank_math_focus_keyword' => ['from rank math']], ['from rank math']],
            'HTML characters' => [['rank_math_focus_keyword' => ['salt &amp; pepper']], ['salt & pepper']],
            'nothing usable' => [['_yoast_wpseo_focuskw' => [null], '_yoast_wpseo_focuskeywords' => ['not json'], 'rank_math_focus_keyword' => [['x']]], []],
        ];
    }

    /**
     * @param  array<string, list<mixed>>  $meta
     * @param  list<string>  $keywords
     */
    #[DataProvider('metas')]
    #[TestDox('reads the keywords of $_dataName')]
    public function test_it_reads_the_keywords_of(array $meta, array $keywords): void
    {
        expect(ImportKeywords::keywords($meta))->toBe($keywords);
    }

    #[TestDox('fills in the first keyword, keeps the others unseen, and leaves the item to be read by the index')]
    public function test_it_fills_in_the_first_keyword_and_keeps_the_others_unseen(): void
    {
        $item = seoWrite($this->editor, 'Feeding roses');
        $scope = $this->scope($item);

        $outcome = (new ImportKeywords)->record($this->old(['rank_math_focus_keyword' => ['rose care,feeding roses']]), $scope);
        $row = DB::table('seo_items')->where('id', $item->id)->first();

        expect($outcome->status)->toBe(ImportOutcome::IMPORTED)
            ->and($scope->filled)->toBe([[42, ['keyword' => 'rose care']]])
            ->and(json_decode((string) $row?->other_keywords, true))->toBe(['feeding roses'])
            ->and((bool) $row?->stale)->toBeTrue();
    }

    #[TestDox('says why a post’s keyword didn’t come across')]
    public function test_it_says_why_a_posts_keyword_didnt_come_across(): void
    {
        $import = new ImportKeywords;
        $item = seoWrite($this->editor, 'Feeding roses');

        expect($import->record($this->old([]), $this->scope($item))->status)->toBe(ImportOutcome::SKIPPED)
            ->and($import->record($this->old(['_yoast_wpseo_focuskw' => ['roses']]), $this->scope(null))->status)->toBe(ImportOutcome::SKIPPED)
            ->and($import->record($this->old(['_yoast_wpseo_focuskw' => [str_repeat('rose ', 40)]]), $this->scope($item))->words)->toBe('Its keyword is longer than 100 characters.')
            ->and($import->record($this->old(['_yoast_wpseo_focuskw' => ['roses']]), $this->scope($item, 'No.'))->words)->toBe('No.');
    }

    #[TestDox('brings a published post’s keyword in a real import, leaving it with no unpublished changes')]
    public function test_it_brings_a_published_posts_keyword_in_a_real_import(): void
    {
        $item = seoWrite($this->editor, 'Feeding roses');
        app()->instance(Elevation::class, new OperatorElevation);
        $companion = importFake();
        $companion->items('probe', ['name' => 'teme-companion', 'version' => '0.4.0', 'api' => 2, 'application_passwords' => true]);
        $companion->wordpress(posts: [
            ['id' => 42, 'type' => 'post', 'title' => 'Feeding roses', 'meta' => ['_yoast_wpseo_focuskw' => ['rose care'], '_yoast_wpseo_metadesc' => ['Not asked for.']]],
            ['id' => 43, 'type' => 'post', 'title' => 'No keyword', 'meta' => []],
        ]);
        importPhaseAlone(app(PluginOptionsStep::class), app(PluginDataPhase::class));
        $source = importSource();
        ImportMapEntry::query()->create([
            'source_id' => $source->id, 'object_type' => 'post', 'object_id' => '42', 'teme_type' => 'content', 'teme_id' => $item->id,
            'status' => 'imported', 'outcome' => 'created', 'source_hash' => str_repeat('0', 64), 'facts' => [], 'imported_at' => now(),
        ]);

        $run = importRun($source);
        $content = Content::query()->findOrFail($item->id);
        $fields = json_decode((string) DB::table('content_revisions')->where('id', $content->published_revision_id)->value('fields'), true);

        expect($run->refresh()->state)->toBe(ImportRunState::Finished)
            ->and($fields['plugin_seo'] ?? null)->toBe(['keyword' => 'rose care'])
            ->and($content->working_revision_id)->toBe($content->published_revision_id)
            ->and(DB::table('content_revisions')->where('content_id', $item->id)->count())->toBe(1);

        // The next pass of the index puts it in the list's column.
        $this->seo->runJob('index-site');

        expect(DB::table('seo_items')->where('id', $item->id)->value('keyword'))->toBe('rose care');
    }

    /**
     * @param  array<string, list<mixed>>  $meta
     */
    private function old(array $meta): WordPressRecord
    {
        return new WordPressRecord(WordPressRecord::POST, 42, 'post', [], $meta);
    }

    /**
     * A run in which WordPress's post 42 became this item, keeping what is filled in.
     */
    private function scope(?ItemRef $item, ?string $refusal = null): SeoFakeScope
    {
        return new SeoFakeScope($item, $refusal);
    }
}

final class SeoFakeScope implements ImportScope
{
    /** @var list<array{int, array<string, mixed>}> */
    public array $filled = [];

    public function __construct(private readonly ?ItemRef $item, private readonly ?string $refusal) {}

    public function itemFor(int $sourcePostId): ?ItemRef
    {
        return $this->item;
    }

    public function personFor(int $sourceUserId): ?string
    {
        return null;
    }

    public function isCatchUp(): bool
    {
        return false;
    }

    public function personId(): string
    {
        return '1';
    }

    public function termFor(string $taxonomy, int $sourceTermId): ?string
    {
        return null;
    }

    public function fillOwn(int $sourcePostId, array $own): bool
    {
        if ($this->refusal !== null) {
            throw new WriteRefused($this->refusal);
        }

        $this->filled[] = [$sourcePostId, $own];

        return true;
    }
}

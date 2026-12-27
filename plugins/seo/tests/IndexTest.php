<?php

declare(strict_types=1);

namespace Teme\Seo\Tests;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestDox;
use Teme\Seo\Document\Article;
use Teme\Seo\Tests\Support\SeoTestCase;

require_once __DIR__.'/Support/SeoTestCase.php';

/**
 * The index-site job: what the hourly pass reads, and what reading every item again repairs.
 */
final class IndexTest extends SeoTestCase
{
    #[TestDox('reads only what changed on the hourly pass, and every item when asked')]
    public function test_it_reads_only_what_changed_on_the_hourly_pass_and_every_item_when_asked(): void
    {
        $roses = seoWrite($this->editor, 'Feeding roses in spring');
        $tulips = seoWrite($this->editor, 'Planting tulips');
        DB::table('seo_items')->update(['indexed_at' => '2026-01-01 00:00:00+00', 'updated_at' => '2026-01-01 00:00:00+00']);
        DB::table('seo_items')->where('id', $tulips->id)->update(['stale' => true]);

        expect($this->seo->runJob('index-site')->state)->toBe('finished');

        $touched = DB::table('seo_items')->where('updated_at', '>', '2026-01-01 00:00:00+00')->pluck('id')->all();

        expect($touched)->toBe([$tulips->id]);

        $this->seo->runJob('index-site', ['action' => 'read-links']);

        expect(DB::table('seo_items')->where('id', $roses->id)->value('indexed_at'))->not->toBe('2026-01-01 00:00:00+00');
    }

    #[TestDox('clears what changed while Teme SEO was off when every item is read again')]
    public function test_it_clears_what_changed_while_teme_seo_was_off_when_every_item_is_read_again(): void
    {
        $roses = seoWrite($this->editor, 'Feeding roses in spring');
        $tulips = seoWrite($this->editor, 'Planting tulips');
        $gone = '01kccccccccccccccccccccccc';

        // While Teme SEO was off, tulips went back to draft and another item was deleted for good.
        DB::table('seo_items')->insert(['id' => $gone, 'type' => 'post', 'title' => 'Deleted', 'status' => 'published', 'stale' => false]);
        DB::table('contents')->where('id', $tulips->id)->update(['published_revision_id' => null, 'status' => 'draft']);

        $this->seo->runJob('index-site', ['action' => 'read-links']);

        expect(DB::table('seo_items')->where('id', $gone)->exists())->toBeFalse()
            ->and(DB::table('seo_items')->where('id', $tulips->id)->value('status'))->not->toBe('published')
            ->and(DB::table('seo_items')->where('id', $roses->id)->value('status'))->toBe('published');
    }

    #[TestDox('keeps the cornerstone mark of an item in the trash when every item is read again')]
    public function test_it_keeps_the_cornerstone_mark_of_an_item_in_the_trash_when_every_item_is_read_again(): void
    {
        $guide = seoWrite($this->editor, 'A garden guide');
        DB::table('seo_items')->where('id', $guide->id)->update(['cornerstone' => true]);
        $this->trash($guide, $this->editor);

        $this->seo->runJob('index-site', ['action' => 'read-links']);

        expect(DB::table('seo_items')->where('id', $guide->id)->value('cornerstone'))->toBeTrue();
    }

    #[TestDox('counts words as a reader does beside links, bold, line breaks and blocks')]
    public function test_it_counts_words_as_a_reader_does_beside_links_bold_line_breaks_and_blocks(): void
    {
        $text = fn (string $words, string ...$marks): array => ['type' => 'text', 'text' => $words, 'marks' => array_map(fn (string $mark): array => ['type' => $mark], $marks)];
        $item = fn (string $words): array => ['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [$text($words)]]]];
        $article = Article::read(['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [$text('See ['), $text('roses', 'link'), $text('], then '), $text('feed', 'bold'), $text('ing.')]],
            ['type' => 'paragraph', 'content' => [$text('One'), ['type' => 'hardBreak'], $text('two')]],
            ['type' => 'bulletList', 'content' => [$item('three'), $item('four')]],
        ]]);

        expect($article->text)->toBe('See [roses], then feeding. One two three four')
            ->and($article->words)->toBe(8);
    }

    #[TestDox('says the same version in its package file, its manifest and its changelog')]
    public function test_it_says_the_same_version_everywhere(): void
    {
        $read = fn (string $file): string => (string) file_get_contents(dirname(__DIR__).'/'.$file);
        preg_match('/^## (\S+)$/m', $read('CHANGELOG.md'), $newest);

        expect(json_decode($read('composer.json'), true)['version'])->toBe(json_decode($read('teme-plugin.json'), true)['version'])
            ->and($newest[1])->toBe(json_decode($read('teme-plugin.json'), true)['version']);
    }
}

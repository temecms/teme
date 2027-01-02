<?php

declare(strict_types=1);

namespace Teme\Seo\Tests;

use App\Domain\Contents\Models\Content;
use PHPUnit\Framework\Attributes\TestDox;
use Teme\Contracts\Tools\ToolChange;
use Teme\Seo\Tests\Support\SeoTestCase;

require_once __DIR__.'/Support/SeoTestCase.php';

/**
 * What a connected app may ask of Teme SEO: an item's checks, and its target keyword set (issue 2163).
 */
final class ToolsTest extends SeoTestCase
{
    #[TestDox('tells an app what the editor’s checks say of an item’s latest draft')]
    public function test_it_tells_an_app_what_the_checks_say(): void
    {
        $item = seoWrite($this->editor, 'Feeding roses', [
            seoParagraph('Roses want food in spring.'),
            seoHeading('Rose care in summer'),
        ], ['keyword' => 'rose care', 'seo_title' => 'Rose care, month by month'], publish: false);

        $ran = $this->seo->tool('read-checks', ['item' => $item->id], $this->editor);

        expect($ran->refused)->toBeNull()
            ->and($ran->changes)->toBe([])
            ->and($ran->summary)->toBe('Target keyword: Used in 2 of 5 places.')
            ->and($ran->output['title'])->toBe('Feeding roses')
            ->and($ran->output['keyword'])->toBe('rose care')
            ->and($ran->output['good'])->toContain('SEO title: Uses the target keyword.', 'Subheadings: Uses the target keyword.', 'Times used: 1 in 9 words.')
            ->and($ran->output['improve'])->toContain('First paragraph: Doesn’t use the target keyword.', 'Description: Doesn’t use the target keyword.');
    }

    #[TestDox('says an item has no target keyword yet')]
    public function test_it_says_an_item_has_no_keyword_yet(): void
    {
        $ran = $this->seo->tool('read-checks', ['item' => $this->draft('Ferry guide')->id], $this->editor);

        expect($ran->summary)->toBe('Target keyword: None yet.')
            ->and($ran->output['keyword'])->toBe('')
            ->and($ran->output['good'])->toBe([])
            ->and($ran->output['improve'])->toBe(['Target keyword: None yet.']);
    }

    #[TestDox('sets a target keyword after saying what it changes, and which one it replaces')]
    public function test_it_sets_a_keyword_after_saying_what_it_changes(): void
    {
        $item = $this->draft('Ferry guide');
        $set = fn (string $keyword) => $this->seo->tool('set-keyword', ['item' => $item->id, 'keyword' => $keyword], $this->editor);

        $first = $set('  ferry   times ');

        expect($first->refused)->toBeNull()
            ->and($first->summary)->toBe('Saved.')
            ->and($first->output)->toBe(['keyword' => 'ferry times'])
            ->and($first->changes[0]->kind)->toBe(ToolChange::UPDATE)
            ->and($first->changes[0]->subjectId)->toBe($item->id)
            ->and($first->changes[0]->what)->toBe('Sets the target keyword of “Ferry guide” to “ferry times”.')
            ->and($this->keyword($item->id))->toBe('ferry times');

        $second = $set('boat fares');

        expect($second->changes[0]->what)->toBe('Changes the target keyword of “Ferry guide” from “ferry times” to “boat fares”.')
            ->and($this->keyword($item->id))->toBe('boat fares');

        $revision = Content::query()->findOrFail($item->id)->working_revision_id;
        $same = $set('boat fares');

        expect($same->refused)->toBeNull()
            ->and($same->changes)->toBe([])
            ->and($same->summary)->toBe('“Ferry guide” has that target keyword already.')
            ->and(Content::query()->findOrFail($item->id)->working_revision_id)->toBe($revision);
    }

    #[TestDox('leaves a published item as readers see it, and says to publish it')]
    public function test_it_leaves_a_published_item_as_readers_see_it(): void
    {
        $item = seoWrite($this->editor, 'Ferry guide', [seoParagraph('Words.')]);
        $live = Content::query()->findOrFail($item->id)->published_revision_id;

        $ran = $this->seo->tool('set-keyword', ['item' => $item->id, 'keyword' => 'ferry times'], $this->editor);
        $after = Content::query()->findOrFail($item->id);

        expect($ran->summary)->toBe('Saved as a draft. Publish the item to use it.')
            ->and($after->status)->toBe('published')
            ->and($after->published_revision_id)->toBe($live)
            ->and($after->working_revision_id)->not->toBe($live)
            ->and($this->keyword($item->id))->toBe('ferry times');
    }

    #[TestDox('quotes long titles and keywords within what a preview may hold')]
    public function test_it_quotes_long_titles_and_keywords_within_bounds(): void
    {
        $item = seoWrite($this->editor, str_repeat('Ferry ', 40), fields: ['keyword' => str_repeat('a', 100)], publish: false);

        $ran = $this->seo->tool('set-keyword', ['item' => $item->id, 'keyword' => str_repeat('b', 100)], $this->editor);

        expect($ran->refused)->toBeNull()
            ->and(mb_strlen($ran->changes[0]->what))->toBeLessThanOrEqual(ToolChange::MOST_WHAT)
            ->and($this->keyword($item->id))->toBe(str_repeat('b', 100));
    }

    #[TestDox('refuses an item the person may not edit, one that isn’t there, and words with no letter')]
    public function test_it_refuses_what_the_person_may_not_do(): void
    {
        $item = seoWrite($this->editor, 'Ferry guide', fields: ['keyword' => 'ferry times'], publish: false);
        $contributor = $this->person('contributor');

        expect($this->seo->tool('read-checks', ['item' => $item->id], $contributor)->refused)->not->toBeNull()
            ->and($this->seo->tool('set-keyword', ['item' => $item->id, 'keyword' => 'mine'], $contributor)->refused)->not->toBeNull()
            ->and($this->seo->tool('read-checks', ['item' => '01kbbbbbbbbbbbbbbbbbbbbbbb'], $this->editor)->refused)->not->toBeNull()
            ->and($this->seo->tool('set-keyword', ['item' => $item->id, 'keyword' => ' – '], $this->editor)->summary)->toBe('Give a keyword.')
            ->and($this->keyword($item->id))->toBe('ferry times');
    }

    private function keyword(string $itemId): mixed
    {
        return ((array) Content::query()->findOrFail($itemId)->workingRevision->fields['plugin_seo'])['keyword'];
    }
}

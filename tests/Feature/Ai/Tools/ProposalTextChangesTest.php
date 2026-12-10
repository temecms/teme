<?php

/**
 * What a proposed change's text shows beside what the item holds: blocks
 * aligned by their common run, notes for blocks with no words, and the
 * fallback past the cap on pairs (issue 1080).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Ai\Agent\PendingProposal;
use App\Domain\Ai\Agent\ToolCallRecord;
use App\Domain\Ai\AiOutcome;
use App\Domain\Ai\AiSubjectType;
use App\Domain\Ai\Proposals\Queries\AiProposalList;
use App\Domain\Contents\Models\ContentRevision;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

// The text a proposed change would make, set beside what the item holds (issue 1080).

uses(RefreshDatabase::class);

/** A paragraph of one run of text, in bold. */
function boldText(string $text): array
{
    return ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text, 'marks' => [['type' => 'bold']]]]];
}

/** An image block with no words. */
function pictureBlock(): array
{
    return ['type' => 'image', 'attrs' => ['mediaId' => 'm1', 'alt' => 'Harbour']];
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->author = User::factory()->create()->assignRole('author');

    // What the change would show for an item holding $held, if the change saved $saved.
    $this->shown = function (array $held, array $saved, ?AiProposalList $list = null): array {
        $item = aiDraft($this->author, 'First.');
        $base = ContentRevision::query()->findOrFail($item->working_revision_id);
        $base->forceFill(['document' => docWith(...$held)])->save();
        $id = strtolower((string) Str::ulid());

        actvRow($this->author, [
            'subjectType' => AiSubjectType::None, 'subjectId' => null, 'outcome' => AiOutcome::Answered, 'variant' => null, 'task' => 'assist',
            'plugin' => 'scribe', 'rounds' => 1, 'stop' => 'finished',
            'toolCalls' => [new ToolCallRecord(1, 1, 'content.propose_change', 'proposed', $item->id, null, null, $id)],
            'proposals' => [new PendingProposal($id, 'change', $item->type, $item->id, (string) $item->working_revision_id, ['title' => (string) $item->title, 'document' => docWith(...$saved), 'fields' => (array) $base->fields, 'terms' => (array) $base->terms], ['title' => (string) $item->title, 'parts' => ['text'], 'words' => 3])],
        ]);

        return ($list ?? app(AiProposalList::class))->for($this->author->id, 'scribe')['runs'][0]['proposals'][0]['view']['text'];
    };
});

it('shows only the paragraph added in the middle, not every one after it', function (): void {
    $text = ($this->shown)(
        [docText('One.'), docText('Two.'), docText('Three.')],
        [docText('One.'), docText('Inserted.'), docText('Two.'), docText('Three.')],
    );

    expect($text)->toBe([['before' => '', 'after' => 'Inserted.', 'note' => null]]);
});

it('shows a paragraph taken away, and one reworded, each on its own', function (): void {
    $text = ($this->shown)(
        [docText('One.'), docText('Two.'), docText('Three.')],
        [docText('One.'), docText('Three, reworded.')],
    );

    expect($text)->toBe([
        ['before' => 'Two.', 'after' => '', 'note' => null],
        ['before' => 'Three.', 'after' => 'Three, reworded.', 'note' => null],
    ]);
});

it('says so when an image is taken away or added, with no words to show', function (): void {
    expect(($this->shown)([docText('One.'), pictureBlock(), docText('Two.')], [docText('One.'), docText('Two.')]))
        ->toBe([['before' => '', 'after' => '', 'note' => 'An image is removed']])
        ->and(($this->shown)([docText('One.')], [docText('One.'), pictureBlock()]))
        ->toBe([['before' => '', 'after' => '', 'note' => 'An image is added']]);
});

it('says so when only the formatting of a paragraph changes', function (): void {
    $text = ($this->shown)([docText('One.'), docText('Two.')], [docText('One.'), boldText('Two.')]);

    expect($text)->toBe([['before' => '', 'after' => '', 'note' => 'Formatting changes']]);
});

it('keeps the items of a list and the lines of a paragraph apart', function (): void {
    $list = ['type' => 'bulletList', 'content' => [
        ['type' => 'listItem', 'content' => [docText('item one')]],
        ['type' => 'listItem', 'content' => [docText('item two')]],
    ]];
    $broken = ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'line one'], ['type' => 'hardBreak'], ['type' => 'text', 'text' => 'line two']]];

    expect(($this->shown)([docText('One.')], [docText('One.'), $list, $broken]))
        ->toBe([
            ['before' => '', 'after' => 'item one item two', 'note' => null],
            ['before' => '', 'after' => 'line one line two', 'note' => null],
        ]);
});

it('matches blocks by position past the cap, and shows nothing for the ones that did not change', function (): void {
    $text = ($this->shown)(
        [docText('One.'), docText('Two.'), docText('Three.')],
        [docText('One.'), docText('Two, changed.'), docText('Three.')],
        new AiProposalList(mostPairs: 1),
    );

    expect($text)->toBe([['before' => 'Two.', 'after' => 'Two, changed.', 'note' => null]]);
});

it('matches the blocks of one run by position when the run is past its cap', function (): void {
    $held = [docText('One.'), docText('Alpha beta.'), docText('Gamma delta.')];
    $saved = [docText('One.'), docText('Gamma delta, changed.'), docText('Alpha beta, changed.')];

    // Scored by shared words, the two changed blocks swap partners; by position they do not.
    expect(($this->shown)($held, $saved))->toBe([
        ['before' => 'Alpha beta.', 'after' => 'Alpha beta, changed.', 'note' => null],
        ['before' => 'Gamma delta.', 'after' => 'Gamma delta, changed.', 'note' => null],
    ])->and(($this->shown)($held, $saved, new AiProposalList(mostRunPairs: 1)))->toBe([
        ['before' => 'Alpha beta.', 'after' => 'Gamma delta, changed.', 'note' => null],
        ['before' => 'Gamma delta.', 'after' => 'Alpha beta, changed.', 'note' => null],
    ]);
});

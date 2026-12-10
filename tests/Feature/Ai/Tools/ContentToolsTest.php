<?php

declare(strict_types=1);

use App\Domain\Ai\Agent\RunSession;
use App\Domain\Ai\Agent\RunTools;
use App\Domain\Ai\AiSettings;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Types\CoreTypes;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// The five core tools a run may call (issue 976): each runs as the acting person, refuses in a sentence, and writes nothing.

uses(RefreshDatabase::class);

/**
 * A run's session for this person with every core tool on.
 */
function toolsSession(User $person, int $maxRounds = 8): RunSession
{
    $session = new RunSession('01k0000000000000000000000a', (string) $person->id, 'scribe', app(RunTools::class)->enabled(), $maxRounds, fn (int $rounds): ?string => null, CarbonImmutable::now()->addMinutes(10));
    $session->beginRound();

    return $session;
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->author = User::factory()->create()->assignRole('author');
    $this->other = User::factory()->create()->assignRole('author');
});

it('searches by title and by text as the lists would, 20 rows at most', function (): void {
    searchPublished($this->author, 'Harbour lights', 'A story about boats.');
    searchPublished($this->author, 'Weather', 'Lanterns in the harbour at night.');
    searchDraft($this->other, 'Harbour secrets', 'Not yours to edit.');
    $session = toolsSession($this->author);

    $answer = $session->call('content.search', ['query' => 'harbour']);

    expect($answer)->toContain('Harbour lights')->toContain('Weather')->toContain('Harbour secrets')
        ->and($session->calls()[0]->outcome)->toBe('answered')
        ->and($session->calls()[0]->count)->toBe(3);

    foreach (range(1, 25) as $n) {
        searchPublished($this->author, "Many {$n}", 'filler');
    }

    $session->call('content.search', ['query' => 'many']);

    expect($session->calls()[1]->count)->toBe(20);
});

it('narrows a search by type and status, and refuses a type the person may not open', function (): void {
    searchPublished($this->editor, 'Contact', 'Write to us.', 'page');
    searchPublished($this->editor, 'Contact news', 'Write to us.');
    searchDraft($this->editor, 'Contact draft', 'Soon.');

    $session = toolsSession($this->editor);
    $pages = $session->call('content.search', ['query' => 'contact', 'type' => 'page']);
    $drafts = $session->call('content.search', ['query' => 'contact', 'status' => 'draft']);

    expect($pages)->toContain('Contact |')->not->toContain('Contact news')
        ->and($drafts)->toContain('Contact draft')->not->toContain('Contact news');

    $author = toolsSession($this->author);

    // An author may not make pages, so the Pages list is not theirs.
    expect($author->call('content.search', ['query' => 'contact', 'type' => 'page']))->toContain('can not look')
        ->and($author->calls()[0]->outcome)->toBe('refused')
        ->and($author->calls()[0]->refusal)->toBe('not-allowed');
});

it('says so when a search finds nothing and refuses an empty one', function (): void {
    $session = toolsSession($this->author);

    $session->call('content.search', ['query' => 'zzzz']);
    $session->call('content.search', ['query' => '  ']);

    expect($session->calls()[0]->outcome)->toBe('answered')->and($session->calls()[0]->count)->toBe(0)
        ->and($session->calls()[1]->refusal)->toBe('invalid');
});

it('reads a published item as anyone and a draft only as someone who may edit it', function (): void {
    $published = searchPublished($this->other, 'Open post', 'Everyone may read this.');
    $draft = searchDraft($this->other, 'Closed draft', 'Work in progress.');

    $session = toolsSession($this->author);
    $open = $session->call('content.read', ['id' => $published->id]);
    $closed = $session->call('content.read', ['id' => $draft->id]);

    expect($open)->toContain('title: Open post')->toContain('Everyone may read this.')->toContain('revision: '.$published->working_revision_id)
        ->and($closed)->not->toContain('Work in progress.')
        ->and($session->calls()[0]->itemId)->toBe($published->id)
        ->and($session->calls()[1]->refusal)->toBe('not-allowed');

    // The editor may edit anyone's, so reads the working revision.
    $editor = toolsSession($this->editor);

    expect($editor->call('content.read', ['id' => $draft->id]))->toContain('Work in progress.');
});

it('reads the published text to someone who may not edit, though a newer draft exists', function (): void {
    $item = searchPublished($this->other, 'Moving', 'The published words.');
    docSave($item, $this->other, docWith(docText('The newer unpublished words.')));

    $session = toolsSession($this->author);
    $answer = $session->call('content.read', ['id' => $item->id]);

    expect($answer)->toContain('The published words.')->not->toContain('newer unpublished');
});

it('cuts a long text and says so, and gives the excerpt and the categories', function (): void {
    $category = taxonomyTerm('category', 'Boats');
    $item = typesDraft($this->author, 'post', 'Long one', [$category->id]);
    docSave($item, $this->author, docWith(docText(str_repeat('word ', 12_000))), ['01K5Z0F1ED00000000000000E3' => 'A summary.']);

    $answer = toolsSession($this->author)->call('content.read', ['id' => $item->id]);

    expect($answer)->toContain('Cut at 40,000 characters')->toContain('excerpt: A summary.')->toContain('category: '.$category->id.' | Boats');
});

it('refuses to read what is not there, a region and a bad id', function (): void {
    $session = toolsSession($this->admin);
    $region = Content::factory()->create(['type' => CoreTypes::REGION, 'status' => 'published']);

    $session->call('content.read', ['id' => strtolower((string) Str::ulid())]);
    $session->call('content.read', ['id' => $region->id]);
    $session->call('content.read', ['id' => 'nonsense']);

    expect(array_map(fn ($call) => $call->refusal, $session->calls()))->toBe(['not-found', 'not-found', 'invalid']);
});

it('lists the terms of a taxonomy a type uses, 300 at most', function (): void {
    taxonomyTerm('category', 'News');
    $child = taxonomyTerm('category', 'Local', taxonomyTerm('category', 'Places')->id);
    $session = toolsSession($this->author);

    $answer = $session->call('terms.list', ['taxonomy' => 'category']);

    expect($answer)->toContain('| News')->toContain($child->id.' | Local | inside '.$child->parent_id)
        ->and($session->calls()[0]->count)->toBe(3);

    foreach (range(1, 305) as $n) {
        taxonomyTerm('tag', "Tag {$n}");
    }

    $tags = $session->call('terms.list', ['taxonomy' => 'tag']);

    expect($session->calls()[1]->count)->toBe(300)->and($tags)->toContain('Cut at 300 terms.');

    $session->call('terms.list', ['taxonomy' => 'nothing']);

    expect($session->calls()[2]->refusal)->toBe('not-found');
});

it('proposes a draft as plain paragraphs, stored with the run and never written to the site', function (): void {
    $category = taxonomyTerm('category', 'Boats');
    $session = toolsSession($this->author);
    $before = Content::query()->count();

    $answer = $session->call('content.propose_draft', ['type' => 'post', 'title' => 'New idea', 'body' => "First para.\n\nSecond para.", 'excerpt' => 'Short.', 'terms' => [$category->id, 'not-a-term']]);
    $proposal = $session->proposals()[0];

    expect($answer)->toContain('proposed')
        ->and(Content::query()->count())->toBe($before)
        ->and($proposal->kind)->toBe('draft')
        ->and($proposal->contentId)->toBeNull()
        ->and($proposal->changes['document']['content'])->toHaveCount(2)
        ->and($proposal->changes['document']['content'][1]['content'][0]['text'])->toBe('Second para.')
        ->and($proposal->changes['terms'])->toBe([$category->id])
        ->and($proposal->summary)->toBe(['title' => 'New idea', 'parts' => ['text', 'excerpt', 'terms'], 'words' => 4])
        ->and($session->calls()[0]->outcome)->toBe('proposed')
        ->and($session->calls()[0]->proposalId)->toBe($proposal->id);
});

it('refuses a draft the person can not make, and records it refused', function (): void {
    $session = toolsSession($this->author);

    // An author may make posts, not pages.
    $session->call('content.propose_draft', ['type' => 'page', 'title' => 'A page', 'body' => 'Words.']);
    $session->call('content.propose_draft', ['type' => 'region', 'title' => 'A region', 'body' => 'Words.']);
    $session->call('content.propose_draft', ['type' => 'post', 'title' => '', 'body' => 'Words.']);

    expect($session->proposals())->toBe([])
        ->and(array_map(fn ($call) => [$call->outcome, $call->refusal], $session->calls()))->toBe([['refused', 'not-allowed'], ['refused', 'invalid'], ['refused', 'invalid']]);
});

it('allows three drafts a run, the fourth refused as over the limit', function (): void {
    $session = toolsSession($this->author);

    foreach (range(1, 4) as $n) {
        $session->call('content.propose_draft', ['type' => 'post', 'title' => "Idea {$n}", 'body' => 'Words.']);
    }

    expect($session->proposals())->toHaveCount(3)->and($session->calls()[3]->refusal)->toBe('limit');
});

it('proposes a change against the working revision, with what changed named', function (): void {
    $category = taxonomyTerm('category', 'Boats');
    $item = aiDraft($this->author, 'First.', 'Second.');
    $session = toolsSession($this->author);

    $session->call('content.propose_change', ['id' => $item->id, 'title' => 'A better title', 'excerpt' => 'Summary.', 'add_terms' => [$category->id]]);
    $proposal = $session->proposals()[0];

    expect($proposal->kind)->toBe('change')
        ->and($proposal->contentId)->toBe($item->id)
        ->and($proposal->baseRevisionId)->toBe($item->working_revision_id)
        ->and($proposal->summary['parts'])->toBe(['title', 'excerpt', 'terms'])
        ->and($proposal->changes['terms'])->toBe([$category->id])
        // Nothing saved: still the one revision.
        ->and(ContentRevision::query()->where('content_id', $item->id)->count())->toBe(2);
});

it('puts plain paragraphs in the paragraph blocks and leaves the other blocks where they stand', function (): void {
    $item = aiDraft($this->author, 'Old one.');
    docSave($item, $this->author, docWith(docText('Old one.'), ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'A heading']]], docText('Old two.')));
    $session = toolsSession($this->author);

    $session->call('content.propose_change', ['id' => $item->id, 'body' => "New one.\n\nNew two.\n\nNew three."]);
    $types = array_map(fn (array $block): string => $block['type'], $session->proposals()[0]->changes['document']['content']);
    $texts = array_map(fn (array $block): string => $block['content'][0]['text'], $session->proposals()[0]->changes['document']['content']);

    expect($types)->toBe(['paragraph', 'heading', 'paragraph', 'paragraph'])
        ->and($texts)->toBe(['New one.', 'A heading', 'New two.', 'New three.']);
});

it('leaves the paragraphs it sent nothing for as they are', function (): void {
    $item = aiDraft($this->author, 'Old one.');
    docSave($item, $this->author, docWith(docText('Old one.'), docText('Old two.'), docText('Old three.')));
    $session = toolsSession($this->author);

    $session->call('content.propose_change', ['id' => $item->id, 'body' => 'New one.']);
    $texts = array_map(fn (array $block): string => $block['content'][0]['text'], $session->proposals()[0]->changes['document']['content']);

    expect($texts)->toBe(['New one.', 'Old two.', 'Old three.']);
});

it('keeps the marks of a paragraph it sends with the words it already has', function (): void {
    $item = aiDraft($this->author, 'Old one.');
    $marked = ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Bold words', 'marks' => [['type' => 'bold']]], ['type' => 'text', 'text' => ' and plain.']]];
    docSave($item, $this->author, docWith($marked, docText('Old two.')));
    $session = toolsSession($this->author);

    $session->call('content.propose_change', ['id' => $item->id, 'body' => "Bold words and plain.\n\nNew two."]);
    $content = $session->proposals()[0]->changes['document']['content'];

    expect($content[0]['content'][0]['marks'])->toBe([['type' => 'bold']])
        ->and($content[1]['content'][0]['text'])->toBe('New two.');
});

it('refuses a change that sends a whole Teme document, leaving the item as it is', function (): void {
    $item = aiDraft($this->author, 'Mine.');
    $session = toolsSession($this->author);

    $session->call('content.propose_change', ['id' => $item->id, 'body' => json_encode(docWith(docText('Replaced.')))]);

    expect($session->proposals())->toBe([])
        ->and($session->calls()[0]->refusal)->toBe('invalid');
});

it('refuses a change to someone else’s post, a region and a change that changes nothing', function (): void {
    $theirs = aiDraft($this->other, 'Theirs.');
    $mine = aiDraft($this->author, 'Mine.');
    $region = Content::factory()->create(['type' => CoreTypes::REGION]);
    $session = toolsSession($this->author);

    $session->call('content.propose_change', ['id' => $theirs->id, 'title' => 'Hijack']);
    $session->call('content.propose_change', ['id' => $region->id, 'title' => 'Region']);
    $session->call('content.propose_change', ['id' => $mine->id]);
    $session->call('content.propose_change', ['id' => $mine->id, 'title' => 'Harbour news']);

    expect($session->proposals())->toBe([])
        ->and(array_map(fn ($call) => $call->refusal, $session->calls()))->toBe(['not-allowed', 'not-found', 'invalid', 'invalid']);

    // An editor may edit anyone's.
    $editor = toolsSession($this->editor);
    $editor->call('content.propose_change', ['id' => $theirs->id, 'title' => 'Better']);

    expect($editor->proposals())->toHaveCount(1);
});

it('allows five changes a run, the sixth refused as over the limit', function (): void {
    $item = aiDraft($this->author, 'Mine.');
    $session = toolsSession($this->author);

    foreach (range(1, 6) as $n) {
        $session->call('content.propose_change', ['id' => $item->id, 'title' => "Title {$n}"]);
    }

    expect($session->proposals())->toHaveCount(5)->and($session->calls()[5]->refusal)->toBe('limit');
});

it('lists the item\'s paragraphs, as the change counts them, leaving out empty ones', function (): void {
    $item = aiDraft($this->author, 'Old one.');
    docSave($item, $this->author, docWith(docText('First  one.'), ['type' => 'paragraph'], ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'A heading']]], docText('Second.')));
    $session = toolsSession($this->author);

    expect($session->call('content.read', ['id' => $item->id]))->toContain('paragraphs: ["First one.","Second."]');

    // The second slot is "Second.", not the empty paragraph before it.
    $session->call('content.propose_change', ['id' => $item->id, 'body' => "First one.\n\nChanged."]);
    $blocks = $session->proposals()[0]->changes['document']['content'];

    expect($blocks[0]['content'][0]['text'])->toBe('First  one.')
        ->and($blocks[3]['content'][0]['text'])->toBe('Changed.');
});

it('keeps a paragraph with a line break or a double space exactly as it was when its words are resent', function (): void {
    $item = aiDraft($this->author, 'Old one.');
    $broken = ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Line one', 'marks' => [['type' => 'italic']]], ['type' => 'hardBreak'], ['type' => 'text', 'text' => 'line  two', 'marks' => [['type' => 'bold']]]]];
    docSave($item, $this->author, docWith($broken, docText('Old two.')));
    $session = toolsSession($this->author);

    $session->call('content.propose_change', ['id' => $item->id, 'body' => "Line one line two\n\nNew two."]);
    $blocks = $session->proposals()[0]->changes['document']['content'];

    expect($blocks[0])->toEqual($broken)
        ->and($blocks[1]['content'][0]['text'])->toBe('New two.');
});

it('keeps a long item\'s paragraphs and text within one answer, each saying when it is cut', function (): void {
    $categories = array_map(fn (int $n): string => taxonomyTerm('category', str_repeat('Long name ', 18)." {$n}")->id, range(1, 50));
    $item = typesDraft($this->author, 'post', 'Long one', $categories);
    docSave($item, $this->author, docWith(...array_map(fn (int $n): array => docText(str_repeat('word ', 20)." {$n}"), range(1, 900))));

    $answer = toolsSession($this->author)->call('content.read', ['id' => $item->id]);

    expect(mb_strlen($answer))->toBeLessThan(RunSession::MOST_ANSWER)
        ->and($answer)->toContain('more paragraphs not listed')->toContain('(Cut at ')
        ->and($answer)->toContain('more fields and categories not listed')->toContain('paragraphs: ["word word');
});

it('refuses a plain-text change that a save would refuse', function (): void {
    $item = aiDraft($this->author, 'Mine.');
    $session = toolsSession($this->author);

    $session->call('content.propose_change', ['id' => $item->id, 'body' => str_repeat("a\n\n", 10_001)]);

    expect($session->proposals())->toBe([])
        ->and($session->calls()[0]->refusal)->toBe('invalid');
});

it('refuses a change that a save would refuse', function (): void {
    $item = aiDraft($this->author, 'Mine.');
    $session = toolsSession($this->author);

    $session->call('content.propose_change', ['id' => $item->id, 'excerpt' => str_repeat('x', 1500)]);
    $session->call('content.propose_change', ['id' => $item->id, 'body' => '{"type":"doc","content":[{"type":"nonsense"}]}']);

    expect($session->proposals())->toBe([])
        ->and($session->calls()[0]->refusal)->toBe('invalid')
        ->and($session->calls()[1]->refusal)->toBe('invalid');
});

it('offers a tool to the model only while its switch is on', function (): void {
    cmSettings(['tool_content_search' => false, 'tool_content_propose_draft' => false], AiSettings::KEY);

    expect(array_keys(app(RunTools::class)->enabled()))->toBe(['content.read', 'terms.list', 'content.propose_change']);

    $session = toolsSession($this->author);

    expect($session->call('content.search', ['query' => 'x']))->toContain('not available')->and($session->calls())->toBe([]);
});

it('stores nothing in the database for a proposal until the run is recorded', function (): void {
    $session = toolsSession($this->author);
    $session->call('content.propose_draft', ['type' => 'post', 'title' => 'Idea', 'body' => 'Words.']);

    expect(DB::table('ai_proposals')->count())->toBe(0);
});

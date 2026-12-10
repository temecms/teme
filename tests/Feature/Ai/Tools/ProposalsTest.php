<?php

declare(strict_types=1);

use App\Domain\Ai\Agent\PendingProposal;
use App\Domain\Ai\Agent\ToolCallRecord;
use App\Domain\Ai\AiOutcome;
use App\Domain\Ai\AiSubjectType;
use App\Domain\Ai\Privacy\AiActivityHolder;
use App\Domain\Ai\Proposals\Exceptions\ProposalAlreadySettled;
use App\Domain\Ai\Proposals\Models\AiProposal;
use App\Domain\Ai\Proposals\Operations\DiscardAiProposal;
use App\Domain\Ai\Proposals\Operations\ExpireAiProposals;
use App\Domain\Ai\Proposals\Operations\Input\DiscardAiProposalInput;
use App\Domain\Ai\Proposals\Operations\Input\ExpireAiProposalsInput;
use App\Domain\Ai\Proposals\Operations\Input\UndoAiProposalInput;
use App\Domain\Ai\Proposals\Operations\Input\UseAiProposalInput;
use App\Domain\Ai\Proposals\Operations\UndoAiProposal;
use App\Domain\Ai\Proposals\Operations\UseAiProposal;
use App\Domain\Ai\Proposals\ProposalState;
use App\Domain\Contents\Exceptions\StaleRevisionException;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentAutosave;
use App\Domain\Contents\Models\ContentRevision;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Privacy\PersonalDataSubject;

// What a run proposed, and the three Operations that settle it (issue 976).

uses(RefreshDatabase::class);

/**
 * A run for this person with one proposal, recorded as a run records it. Returns the proposal's ID.
 *
 * @param  array<string, mixed>  $changes
 */
function proposalFor(User $person, string $kind, ?Content $item, array $changes, array $summary = ['title' => 'Proposed', 'parts' => ['title'], 'words' => 2]): string
{
    $id = strtolower((string) Str::ulid());
    $revision = $item === null ? null : (string) $item->working_revision_id;

    actvRow($person, [
        'subjectType' => AiSubjectType::None, 'subjectId' => null, 'outcome' => AiOutcome::Answered, 'variant' => null, 'task' => 'assist',
        'plugin' => 'scribe', 'rounds' => 2, 'stop' => 'finished',
        'toolCalls' => [new ToolCallRecord(1, 1, 'content.propose_change', 'proposed', $item?->id, null, null, $id)],
        'proposals' => [new PendingProposal($id, $kind, $item->type ?? 'post', $item?->id, $revision, $changes, $summary)],
    ]);

    return $id;
}

/**
 * The changes a proposal to this item carries: a new title and the same everything else.
 *
 * @return array<string, mixed>
 */
function proposedTitle(Content $item, string $title): array
{
    $base = ContentRevision::query()->findOrFail($item->working_revision_id);

    return ['title' => $title, 'document' => (array) $base->document, 'fields' => (array) $base->fields, 'terms' => (array) $base->terms];
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->author = User::factory()->create()->assignRole('author');
    $this->other = User::factory()->create()->assignRole('author');
    $this->item = aiDraft($this->author, 'First.');
    $this->use = fn (string $id, ?User $as = null): mixed => app(UseAiProposal::class)->execute(new UseAiProposalInput($id, (string) ($as ?? $this->author)->id));
});

it('is stored with its run, waiting seven days, and every call names the proposal it made', function (): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    $row = AiProposal::query()->sole();

    expect($row->id)->toBe($id)
        ->and($row->state)->toBe(ProposalState::Waiting)
        ->and($row->user_id)->toBe($this->author->id)
        ->and($row->plugin)->toBe('scribe')
        ->and($row->content_id)->toBe($this->item->id)
        ->and($row->base_revision_id)->toBe($this->item->working_revision_id)
        ->and($row->changes['title'])->toBe('Better')
        ->and((int) $row->created_at->diffInDays($row->expires_at))->toBe(7)
        ->and(DB::table('ai_tool_calls')->value('proposal_id'))->toBe($id);
});

it('uses a change as one new revision, the assistant’s, attributed to the person, and drops its text', function (): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));

    $used = ($this->use)($id);
    $row = AiProposal::query()->sole();
    $revision = ContentRevision::query()->findOrFail($used->revisionId);

    expect($used->state)->toBe(ProposalState::Used)
        ->and(ContentRevision::query()->where('content_id', $this->item->id)->count())->toBe(3)
        ->and($revision->origin)->toBe('ai')
        ->and($revision->kind)->toBe('ai')
        ->and((string) $revision->author_id)->toBe((string) $this->author->id)
        ->and($revision->title)->toBe('Better')
        ->and($this->item->refresh()->working_revision_id)->toBe($revision->id)
        ->and($row->state)->toBe(ProposalState::Used)
        ->and($row->revision_id)->toBe($revision->id)
        ->and($row->changes)->toBeNull()
        ->and($row->settled_at)->not->toBeNull()
        ->and($row->summary['title'])->toBe('Proposed');
});

it('uses a new draft through CreateDraft, its first revision the assistant’s', function (): void {
    $id = proposalFor($this->author, 'draft', null, ['title' => 'Fresh idea', 'document' => ['type' => 'doc', 'content' => [docText('New words.')]], 'fields' => [], 'terms' => []]);

    $used = ($this->use)($id);
    $made = Content::query()->findOrFail($used->contentId);
    $first = ContentRevision::query()->where('content_id', $made->id)->sole();

    expect($used->state)->toBe(ProposalState::Used)
        ->and($made->status)->toBe('draft')
        ->and($made->title)->toBe('Fresh idea')
        ->and((string) $made->author_id)->toBe((string) $this->author->id)
        ->and($first->origin)->toBe('ai')
        ->and(AiProposal::query()->sole()->only(['state', 'content_id', 'revision_id']))->toEqual(['state' => ProposalState::Used, 'content_id' => $made->id, 'revision_id' => $first->id]);
});

it('settles out of date, changing nothing, when the item was saved since it was proposed', function (): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    docSave($this->item, $this->author, docWith(docText('Written meanwhile.')));
    $count = ContentRevision::query()->count();

    $used = ($this->use)($id);

    expect($used->state)->toBe(ProposalState::Stale)
        ->and(ContentRevision::query()->count())->toBe($count)
        ->and(AiProposal::query()->sole()->changes)->toBeNull()
        ->and(AiProposal::query()->sole()->state)->toBe(ProposalState::Stale);
});

it('settles as not permitted when the person may no longer make the change', function (): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    // Someone else's now: an author may not edit it.
    Content::query()->whereKey($this->item->id)->update(['author_id' => $this->other->id]);
    $count = ContentRevision::query()->count();

    expect(($this->use)($id)->state)->toBe(ProposalState::Denied)
        ->and(ContentRevision::query()->count())->toBe($count)
        ->and(AiProposal::query()->sole()->changes)->toBeNull();
});

it('settles a draft as not permitted when the person may no longer create that type', function (): void {
    $id = proposalFor($this->author, 'draft', null, ['title' => 'A page', 'document' => ['type' => 'doc', 'content' => [docText('Words.')]], 'fields' => [], 'terms' => []]);
    AiProposal::query()->whereKey($id)->update(['content_type' => 'page']);
    $count = Content::query()->count();

    expect(($this->use)($id)->state)->toBe(ProposalState::Denied)->and(Content::query()->count())->toBe($count);
});

it('is used once: a second use is refused as settled and writes nothing', function (): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    ($this->use)($id);
    $count = ContentRevision::query()->count();

    expect(fn () => ($this->use)($id))->toThrow(ProposalAlreadySettled::class)
        ->and(ContentRevision::query()->count())->toBe($count);
});

it('puts a proposal aside, dropping its text', function (): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));

    app(DiscardAiProposal::class)->execute(new DiscardAiProposalInput($id, (string) $this->author->id));

    expect(AiProposal::query()->sole()->only(['state', 'changes']))->toEqual(['state' => ProposalState::Discarded, 'changes' => null])
        ->and(AiProposal::query()->sole()->settled_at)->not->toBeNull()
        ->and(fn () => app(DiscardAiProposal::class)->execute(new DiscardAiProposalInput($id, (string) $this->author->id)))->toThrow(ProposalAlreadySettled::class);
});

it('refuses another person, someone without ai.use and nobody, writing nothing', function (string $who, string $operation): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    $contributor = User::factory()->create()->assignRole('contributor');
    $actor = match ($who) {
        'another person' => (string) $this->other->id,
        'without ai.use' => (string) $contributor->id,
        'nobody' => null,
    };
    $count = ContentRevision::query()->count();
    $input = $operation === 'use' ? new UseAiProposalInput($id, $actor) : new DiscardAiProposalInput($id, $actor);

    expect(fn () => app($operation === 'use' ? UseAiProposal::class : DiscardAiProposal::class)->execute($input))->toThrow(AuthorizationException::class)
        ->and(AiProposal::query()->sole()->state)->toBe(ProposalState::Waiting)
        ->and(AiProposal::query()->sole()->changes)->not->toBeNull()
        ->and(ContentRevision::query()->count())->toBe($count);
})->with([
    'use by another person' => ['another person', 'use'],
    'use without ai.use' => ['without ai.use', 'use'],
    'use by nobody' => ['nobody', 'use'],
    'discard by another person' => ['another person', 'discard'],
    'discard without ai.use' => ['without ai.use', 'discard'],
    'discard by nobody' => ['nobody', 'discard'],
]);

it('lapses after seven days, by the operator’s daily run alone', function (): void {
    $old = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Old'));
    $new = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'New'));
    AiProposal::query()->whereKey($old)->update(['expires_at' => now()->subMinute()]);

    expect(fn () => app(ExpireAiProposals::class)->execute(new ExpireAiProposalsInput(CarbonImmutable::now())))->toThrow(AuthorizationException::class)
        ->and(AiProposal::query()->whereKey($old)->value('state'))->toBe(ProposalState::Waiting);

    $this->artisan('teme:ai-proposals:expire')->expectsOutputToContain('Expired 1 AI proposal.')->assertSuccessful();

    expect(AiProposal::query()->findOrFail($old)->only(['state', 'changes']))->toEqual(['state' => ProposalState::Expired, 'changes' => null])
        ->and(AiProposal::query()->findOrFail($new)->state)->toBe(ProposalState::Waiting)
        ->and(AiProposal::query()->findOrFail($new)->changes)->not->toBeNull();

    $this->artisan('schedule:list')->expectsOutputToContain('teme:ai-proposals:expire')->assertSuccessful();
});

it('settles a proposal that lapsed before the daily run reached it as expired when it is used', function (): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Late'));
    AiProposal::query()->whereKey($id)->update(['expires_at' => now()->subMinute()]);
    $count = ContentRevision::query()->count();

    expect(($this->use)($id)->state)->toBe(ProposalState::Expired)->and(ContentRevision::query()->count())->toBe($count);
});

it('goes with its run when the activity record is pruned, and with the person when they are deleted', function (): void {
    proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Gone'));
    DB::table('ai_activity')->update(['created_at' => now()->subMonths(13)]);

    $this->artisan('teme:ai-activity:prune')->assertSuccessful();

    expect(AiProposal::query()->count())->toBe(0)->and(DB::table('ai_tool_calls')->count())->toBe(0);

    // A person with no content of their own (an author's items keep them from being deleted).
    $editor = User::factory()->create()->assignRole('editor');
    proposalFor($editor, 'draft', null, ['title' => 'Gone too', 'document' => [], 'fields' => [], 'terms' => []]);

    expect(AiProposal::query()->count())->toBe(1);

    $editor->delete();

    expect(AiProposal::query()->count())->toBe(0);
});

it('lists a person’s own proposals by run, with what each would change set beside what the item holds', function (): void {
    $category = taxonomyTerm('category', 'Boats');
    $changes = [...proposedTitle($this->item, 'Better'), 'terms' => [$category->id], 'fields' => ['01K5Z0F1ED00000000000000E3' => 'A summary.']];
    $id = proposalFor($this->author, 'change', $this->item, $changes, ['title' => 'Better', 'parts' => ['title', 'excerpt', 'terms'], 'words' => 1]);
    proposalFor($this->other, 'change', aiDraft($this->other, 'Theirs.'), ['title' => 'x', 'document' => [], 'fields' => [], 'terms' => []]);

    $json = $this->actingAs($this->author)->getJson(route('ai.proposals.index', ['plugin' => 'scribe']))->assertOk()->json();
    $proposal = $json['runs'][0]['proposals'][0];

    expect($json['waiting'])->toBe(1)
        ->and($json['runs'])->toHaveCount(1)
        ->and($json['runs'][0]['rounds'])->toBe(2)
        ->and($json['runs'][0]['calls'][0]['tool'])->toBe('content.propose_change')
        ->and($proposal['id'])->toBe($id)
        ->and($proposal['state'])->toBe('waiting')
        ->and($proposal['view']['title'])->toBe(['before' => 'Harbour news', 'after' => 'Better'])
        ->and($proposal['view']['fields']['excerpt'])->toBe(['before' => '', 'after' => 'A summary.'])
        ->and($proposal['view']['terms']['added'])->toBe([['id' => $category->id, 'name' => 'Boats']]);

    $this->actingAs($this->author)->getJson(route('ai.proposals.index', ['plugin' => 'another']))->assertOk()->assertJson(['waiting' => 0, 'runs' => []]);
});

it('names the proposal’s type in lower case for its link, and none when the type is gone', function (): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    $list = fn (): array => $this->actingAs($this->author)->getJson(route('ai.proposals.index', ['plugin' => 'scribe']))->json('runs.0.proposals.0');

    expect($list()['contentLabel'])->toBe('post');

    AiProposal::query()->whereKey($id)->update(['content_type' => 'page']);

    expect($list()['contentLabel'])->toBe('page');

    AiProposal::query()->whereKey($id)->update(['content_type' => 'gone_type']);

    expect($list()['contentLabel'])->toBeNull();
});

it('keeps a settled proposal on the list for seven days, without its text', function (): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    ($this->use)($id);

    $proposal = $this->actingAs($this->author)->getJson(route('ai.proposals.index', ['plugin' => 'scribe']))->json('runs.0.proposals.0');

    expect($proposal['state'])->toBe('used')->and($proposal['view'])->toBeNull()->and($proposal['revisionId'])->not->toBeNull();

    AiProposal::query()->update(['settled_at' => now()->subDays(8)]);

    expect($this->actingAs($this->author)->getJson(route('ai.proposals.index', ['plugin' => 'scribe']))->json('runs'))->toBe([]);
});

it('names who saved the item since, on a proposal that is out of date', function (): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    docSave($this->item, $this->author, docWith(docText('Meanwhile.')));
    ($this->use)($id);

    $newer = $this->actingAs($this->author)->getJson(route('ai.proposals.index', ['plugin' => 'scribe']))->json('runs.0.proposals.0.newer');

    expect($newer['name'])->toBe($this->author->name)->and($newer['at'])->toBeString();
});

it('uses and puts aside over HTTP, as the person only', function (): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    $gone = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Other'));

    // Someone else's is as good as none; nothing changes.
    $this->actingAs($this->other)->postJson(route('ai.proposals.use', $id))->assertNotFound();
    $this->actingAs($this->other)->deleteJson(route('ai.proposals.destroy', $id))->assertNotFound();
    expect(AiProposal::query()->where('state', 'waiting')->count())->toBe(2);

    $this->actingAs($this->author)->deleteJson(route('ai.proposals.destroy', $gone))->assertNoContent();
    $this->actingAs($this->author)->deleteJson(route('ai.proposals.destroy', $gone))->assertStatus(409);

    $response = $this->actingAs($this->author)->postJson(route('ai.proposals.use', $id))->assertOk()->assertJson(['state' => 'used']);

    expect($response->json('revisionId'))->toBe($this->item->refresh()->working_revision_id);
    $this->actingAs($this->author)->postJson(route('ai.proposals.use', $id))->assertStatus(409);
});

it('undoes a used change by restoring the base revision as a new one, keeping the person’s later autosaves', function (): void {
    $base = (string) $this->item->working_revision_id;
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    $used = ($this->use)($id);

    ContentAutosave::create([
        'content_id' => $this->item->id, 'user_id' => $this->author->id, 'title' => 'Typing on',
        'document' => docWith(docText('Later')), 'fields' => [], 'terms' => [],
        'based_on_revision_id' => $used->revisionId, 'word_count' => 1, 'saved_at' => now(),
    ]);

    $undone = app(UndoAiProposal::class)->execute(new UndoAiProposalInput($id, (string) $this->author->id));
    $item = $this->item->refresh();
    $revision = ContentRevision::query()->findOrFail($item->working_revision_id);

    expect($undone->id)->toBe($item->id)
        ->and($revision->id)->not->toBe($used->revisionId)
        ->and($revision->kind)->toBe('restore')
        ->and($revision->restored_from_id)->toBe($base)
        ->and($revision->title)->toBe(ContentRevision::query()->findOrFail($base)->title)
        ->and(ContentAutosave::query()->where('content_id', $item->id)->count())->toBe(1);
});

it('refuses to undo after another save, changing nothing', function (): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    ($this->use)($id);
    docSave($this->item, $this->author, docWith(docText('Meanwhile.')));
    $working = $this->item->refresh()->working_revision_id;
    $count = ContentRevision::query()->where('content_id', $this->item->id)->count();

    expect(fn () => app(UndoAiProposal::class)->execute(new UndoAiProposalInput($id, (string) $this->author->id)))
        ->toThrow(StaleRevisionException::class)
        ->and($this->item->refresh()->working_revision_id)->toBe($working)
        ->and(ContentRevision::query()->where('content_id', $this->item->id)->count())->toBe($count);
});

it('undoes over HTTP as the person only, and answers 409 once the item was saved again', function (): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    ($this->use)($id);

    $this->actingAs($this->other)->postJson(route('ai.proposals.undo', $id))->assertNotFound();
    $this->actingAs($this->author)->postJson(route('ai.proposals.undo', $id))->assertOk()->assertJson(['contentId' => $this->item->id]);

    $again = proposalFor($this->author, 'change', $this->item->refresh(), proposedTitle($this->item, 'Again'));
    ($this->use)($again);
    docSave($this->item, $this->author, docWith(docText('Meanwhile.')));

    $this->actingAs($this->author)->postJson(route('ai.proposals.undo', $again))->assertStatus(409);
});

it('keeps the proposals routes to those who may use AI, and signed-in people', function (): void {
    $contributor = User::factory()->create()->assignRole('contributor');
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));

    $this->actingAs($contributor)->getJson(route('ai.proposals.index', ['plugin' => 'scribe']))->assertForbidden();
    $this->actingAs($contributor)->postJson(route('ai.proposals.use', $id))->assertForbidden();
    auth()->logout();
    $this->getJson(route('ai.proposals.index', ['plugin' => 'scribe']))->assertUnauthorized();
});

it('is exported with the person’s figures and never its words', function (): void {
    proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'A private idea'));

    $holder = app(AiActivityHolder::class);
    $subject = new PersonalDataSubject((string) $this->author->email, (string) $this->author->id);
    $groups = [];

    foreach ([1, 2] as $page) {
        $export = $holder->export($subject, $page);
        $groups = [...$groups, ...$export->groups];

        if ($export->done) {
            break;
        }
    }

    $proposal = collect($groups)->first(fn ($group) => $group->title === 'AI proposal');
    $encoded = json_encode($groups, JSON_THROW_ON_ERROR);

    expect($proposal)->not->toBeNull()->and($proposal->values['Plugin'])->toBe('scribe')->and($encoded)->not->toContain('A private idea');
});

it('deletes every proposal of the person, with its text and title, when their data is erased', function (): void {
    $phrase = 'A private idea about Zanzibar';
    $summary = ['title' => $phrase, 'parts' => ['title'], 'words' => 2];
    $waiting = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, $phrase), $summary);
    $settled = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, $phrase), $summary);
    DB::table('ai_proposals')->where('id', $settled)->update(['state' => 'used', 'changes' => null, 'settled_at' => now()]);
    $other = proposalFor($this->other, 'draft', null, ['title' => 'Someone else’s']);

    $page = app(AiActivityHolder::class)->erase(new PersonalDataSubject((string) $this->author->email, (string) $this->author->id), 1);

    expect($page->removed)->toBe(2)
        ->and(json_encode(DB::table('ai_proposals')->get()))->not->toContain('Zanzibar')
        ->and(DB::table('ai_proposals')->where('user_id', $this->author->id)->exists())->toBeFalse()
        ->and(AiProposal::query()->findOrFail($other)->changes)->not->toBeNull();
});

it('marks a waiting change out of date as soon as the item is saved, before it is used', function (): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));

    $before = $this->actingAs($this->author)->getJson(route('ai.proposals.index', ['plugin' => 'scribe']))->json('runs.0.proposals.0');
    docSave($this->item, $this->author, docWith(docText('Meanwhile.')));
    $after = $this->actingAs($this->author)->getJson(route('ai.proposals.index', ['plugin' => 'scribe']))->json('runs.0.proposals.0');

    expect($before['outOfDate'])->toBeFalse()->and($before['baseRevisionId'])->toBe($this->item->working_revision_id)
        ->and($after['outOfDate'])->toBeTrue()
        ->and($after['state'])->toBe('waiting')
        ->and($after['newer']['name'])->toBe($this->author->name)
        ->and($after['id'])->toBe($id);
});

it('lists a run as one row with its rounds, tools, items and a line for its proposal, and narrows to runs with tools', function (): void {
    $admin = User::factory()->create()->assignRole('administrator');
    $second = aiDraft($this->author, 'Second.');
    proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'), ['title' => 'Better', 'parts' => ['title'], 'words' => 2]);
    actvRow($this->author);

    $all = $this->actingAs($admin)->get(route('tools.ai-activity.index'))->assertOk()->original->getData()['page']['props']['rows'];
    $only = $this->actingAs($admin)->get(route('tools.ai-activity.index', ['runs' => 1]))->assertOk()->original->getData()['page']['props'];

    $run = collect($all)->firstWhere('run', '!=', null);

    expect($all)->toHaveCount(2)
        ->and($run['run']['rounds'])->toBe(2)
        ->and($run['run']['stop'])->toBe('finished')
        ->and($run['run']['tools'])->toBe(1)
        ->and($run['run']['items'][0]['id'])->toBe($this->item->id)
        ->and($run['run']['lines'])->toBe([['state' => 'waiting', 'title' => 'Better']])
        ->and($run['run'])->not->toHaveKey('calls')
        ->and($only['rows'])->toHaveCount(1)
        ->and($only['filters']['runs'])->toBeTrue()
        ->and($second->id)->not->toBe($this->item->id);
});

it('opens a run with every call in order, a refused call\'s reason, and only figures', function (): void {
    $admin = User::factory()->create()->assignRole('administrator');
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    $activity = (string) DB::table('ai_proposals')->where('id', $id)->value('activity_id');
    DB::table('ai_tool_calls')->insert(['activity_id' => $activity, 'position' => 2, 'round' => 2, 'tool' => 'content.read', 'item_id' => strtolower((string) Str::ulid()), 'outcome' => 'refused', 'refusal' => 'not-allowed']);

    $page = $this->actingAs($admin)->get(route('tools.ai-activity.index', ['row' => $activity]))->assertOk()->original->getData()['page']['props'];
    $calls = $page['details']['run']['calls'];

    expect($calls)->toHaveCount(2)
        ->and($calls[0]['tool'])->toBe('content.propose_change')
        ->and($calls[0]['kind'])->toBe('proposes')
        ->and($calls[0]['proposal']['id'])->toBe($id)
        ->and($calls[0]['proposal']['state'])->toBe('waiting')
        ->and($calls[1]['outcome'])->toBe('refused')
        ->and($calls[1]['refusal'])->toBe('not-allowed')
        ->and($calls[1]['kind'])->toBe('reads')
        ->and(array_keys($calls[1]))->not->toContain('arguments', 'result')
        ->and($page['details']['run']['max'])->toBeInt();
});

it('refuses its own owner once they no longer hold ai.use, writing nothing', function (string $operation): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    $this->author->syncPermissions([]);
    $this->author->removeRole('author');
    $this->author->assignRole('contributor');
    $input = $operation === 'use' ? new UseAiProposalInput($id, (string) $this->author->id) : new DiscardAiProposalInput($id, (string) $this->author->id);

    expect(fn () => app($operation === 'use' ? UseAiProposal::class : DiscardAiProposal::class)->execute($input))->toThrow(AuthorizationException::class)
        ->and(AiProposal::query()->sole()->state)->toBe(ProposalState::Waiting);
})->with(['use', 'discard']);

it('keeps the title of an item the person was refused out of the proposals list', function (): void {
    $private = aiDraft($this->other, 'Private.');
    proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    DB::table('ai_tool_calls')->insert(['activity_id' => (string) DB::table('ai_activity')->value('id'), 'position' => 2, 'round' => 2, 'tool' => 'content.read', 'item_id' => $private->id, 'outcome' => 'refused', 'refusal' => 'not-allowed']);

    $steps = $this->actingAs($this->author)->getJson(route('ai.proposals.index', ['plugin' => 'scribe']))->json('runs.0.calls');

    expect(collect($steps)->firstWhere('outcome', 'refused')['itemTitle'])->toBeNull();
});

/** Undoes a used proposal, as this person. */
function undoAs(string $id, User $person): mixed
{
    return app(UndoAiProposal::class)->execute(new UndoAiProposalInput($id, (string) $person->id));
}

it('refuses to undo for someone who lost ai.use or the right to update the item, writing nothing', function (string $loss): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    ($this->use)($id);

    if ($loss === 'ai.use') {
        $this->author->syncPermissions([]);
        $this->author->removeRole('author');
        $this->author->assignRole('contributor');
    } else {
        Content::query()->whereKey($this->item->id)->update(['author_id' => $this->other->id]);
    }

    $working = $this->item->refresh()->working_revision_id;
    $count = ContentRevision::query()->where('content_id', $this->item->id)->count();

    expect(fn () => undoAs($id, $this->author))->toThrow(AuthorizationException::class)
        ->and($this->item->refresh()->working_revision_id)->toBe($working)
        ->and(ContentRevision::query()->where('content_id', $this->item->id)->count())->toBe($count)
        ->and(AiProposal::query()->sole()->undone_at)->toBeNull();
})->with(['ai.use', 'the item']);

it('refuses to undo a draft, a waiting proposal and a discarded one, writing nothing', function (string $case): void {
    if ($case === 'draft') {
        $id = proposalFor($this->author, 'draft', null, proposedTitle($this->item, 'New'));
        ($this->use)($id);
    } else {
        $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
        if ($case === 'discarded') {
            app(DiscardAiProposal::class)->execute(new DiscardAiProposalInput($id, (string) $this->author->id));
        }
    }

    $count = ContentRevision::query()->where('content_id', $this->item->id)->count();

    expect(fn () => undoAs($id, $this->author))->toThrow(ValidationException::class)
        ->and(ContentRevision::query()->where('content_id', $this->item->id)->count())->toBe($count);

    $this->actingAs($this->author)->postJson(route('ai.proposals.undo', $id))->assertStatus(422);
})->with(['draft', 'waiting', 'discarded']);

it('refuses a second undo as already undone, and a use after the undo', function (): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    ($this->use)($id);
    undoAs($id, $this->author);
    $working = $this->item->refresh()->working_revision_id;

    expect(AiProposal::query()->sole()->undone_at)->not->toBeNull()
        ->and(fn () => undoAs($id, $this->author))->toThrow(ValidationException::class, 'already undone')
        ->and(fn () => ($this->use)($id))->toThrow(ProposalAlreadySettled::class)
        ->and($this->item->refresh()->working_revision_id)->toBe($working);

    $this->actingAs($this->author)->postJson(route('ai.proposals.undo', $id))->assertStatus(422);
    $listed = $this->actingAs($this->author)->getJson(route('ai.proposals.index', ['plugin' => 'scribe']))->json('runs.0.proposals.0');
    expect($listed['undoneAt'])->not->toBeNull();
});

it('exports when a used change was undone', function (): void {
    $id = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    ($this->use)($id);
    undoAs($id, $this->author);

    $groups = [];

    foreach ([1, 2] as $page) {
        $export = app(AiActivityHolder::class)->export(new PersonalDataSubject((string) $this->author->email, (string) $this->author->id), $page);
        $groups = [...$groups, ...$export->groups];

        if ($export->done) {
            break;
        }
    }

    $proposal = collect($groups)->first(fn ($group) => $group->title === 'AI proposal');

    expect($proposal->values['Undone'])->toBe(AiProposal::query()->sole()->undone_at->toIso8601String());
});

it('keeps an undone time to a used change, refusing it on a waiting proposal or a used draft in the database', function (): void {
    $waiting = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Better'));
    $draft = proposalFor($this->author, 'draft', null, proposedTitle($this->item, 'New'));
    $used = proposalFor($this->author, 'change', $this->item, proposedTitle($this->item, 'Again'));
    ($this->use)($draft);
    ($this->use)($used);
    $set = fn (string $id) => fn () => DB::transaction(fn () => DB::table('ai_proposals')->where('id', $id)->update(['undone_at' => now()]));

    expect($set($waiting))->toThrow(QueryException::class, 'ai_proposals_undone_check')
        ->and($set($draft))->toThrow(QueryException::class, 'ai_proposals_undone_check')
        ->and($set($used)())->toBe(1);
});

<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\Input\ReindexSearchInput;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Contents\Operations\ReindexSearch;
use App\Domain\Meaning\Jobs\EmbedContent;
use App\Domain\Meaning\Jobs\EmbedDueContent;
use App\Domain\Meaning\Jobs\EmbedMissingContent;
use App\Domain\Meaning\MeaningProgress;
use App\Domain\Meaning\Operations\Input\StartMeaningInput;
use App\Domain\Meaning\Operations\StartMeaning;
use App\Domain\Meaning\Plugins\PluginSiteMeaning;
use App\Domain\Meaning\ReadableByAnyone;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Teme\Contracts\Meaning\MeaningRefused;
use Teme\Contracts\Meaning\NearRequest;
use Tests\Fixtures\Meaning\MeaningFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    [$this->store, $this->texts] = MeaningFixtures::fakes();
});

/**
 * Every text sent so far, in one list.
 *
 * @return list<string>
 */
function meaningTextsSent(mixed $texts): array
{
    return array_merge(...array_map(fn (array $request): array => $request['texts'], $texts->sent ?: [['texts' => []]]));
}

it('never stores or sends a private item or one protected by a password (issue 948)', function (): void {
    MeaningFixtures::switchOn();

    $private = MeaningFixtures::draft($this->admin, 'Private diary', 'Only editors read this.');
    MeaningFixtures::visibility($private, $this->admin, 'private');
    $protected = MeaningFixtures::draft($this->admin, 'Members page', 'Only members with the password read this.');
    MeaningFixtures::visibility($protected, $this->admin, 'protected', 'a long enough password');
    app(PublishRevision::class)->execute(new PublishRevisionInput($private->id, $private->working_revision_id, (string) $this->admin->id));
    app(PublishRevision::class)->execute(new PublishRevisionInput($protected->id, $protected->working_revision_id, (string) $this->admin->id));
    $space = $this->store->activeSpace();

    expect($this->store->rows[$space->id])->not->toHaveKey($private->id)
        ->and($this->store->rows[$space->id])->not->toHaveKey($protected->id)
        ->and(implode("\n", meaningTextsSent($this->texts)))->not->toContain('Only editors read this.')
        ->and(implode("\n", meaningTextsSent($this->texts)))->not->toContain('Only members with the password read this.');
});

it('removes a public item’s vector when it becomes private or protected, and learns it again when public (issue 948)', function (string $visibility, ?string $password): void {
    MeaningFixtures::switchOn();
    $item = MeaningFixtures::publish($this->admin, 'Tomatoes', 'Growing tomatoes in pots.');
    $space = $this->store->activeSpace();

    expect($this->store->rows[$space->id])->toHaveKey($item->id);

    MeaningFixtures::visibility($item->refresh(), $this->admin, $visibility, $password);

    expect($this->store->rows[$space->id])->not->toHaveKey($item->id);

    $sent = count($this->texts->sent);
    MeaningFixtures::visibility($item->refresh(), $this->admin, 'public');

    expect($this->store->rows[$space->id])->toHaveKey($item->id)
        ->and($this->texts->sent)->toHaveCount($sent + 1);
})->with([
    'private' => ['private', null],
    'protected' => ['protected', 'a long enough password'],
]);

it('counts only items anyone can read, so the first run reaches its total and its space becomes active (issue 948)', function (): void {
    MeaningFixtures::publish($this->admin, 'Tomatoes', 'Growing tomatoes in pots.');
    MeaningFixtures::publish($this->admin, 'Roses', 'Pruning roses.');
    $private = MeaningFixtures::publish($this->admin, 'Diary', 'Private words.');
    MeaningFixtures::visibility($private, $this->admin, 'private');
    MeaningFixtures::operator();
    MeaningFixtures::holdBuilds();

    app(StartMeaning::class)->execute(new StartMeaningInput('openai:text-embedding-3-small', null));
    $space = $this->store->buildingSpace();
    MeaningFixtures::runBuilds();

    expect($this->store->activeSpace()?->id)->toBe($space->id)
        ->and($this->store->space($space->id)->itemsWanted)->toBe(2)
        ->and($this->store->space($space->id)->itemsDone)->toBe(2)
        ->and(MeaningProgress::figures())->toBeNull();
});

it('refuses a private item, or one protected by a password, as the item to start from (issue 948)', function (string $visibility, ?string $password): void {
    MeaningFixtures::switchOn();
    $item = MeaningFixtures::publish($this->admin, 'Tomatoes', 'Growing tomatoes in pots.');
    $other = MeaningFixtures::publish($this->admin, 'Peppers', 'Growing peppers in pots.');
    MeaningFixtures::visibility($item, $this->admin, $visibility, $password);
    $door = new PluginSiteMeaning('nearby', null);

    expect(fn () => $door->nearItem($item->id, new NearRequest))->toThrow(MeaningRefused::class, 'That item is private or protected by a password, so Teme keeps no meaning for it.')
        ->and(fn () => $door->scoreItems($item->id, [$other->id]))->toThrow(MeaningRefused::class, 'That item is private or protected by a password, so Teme keeps no meaning for it.');
})->with([
    'private' => ['private', null],
    'protected' => ['protected', 'a long enough password'],
]);

it('queues nothing when a published item’s draft is saved, or search is rebuilt, while its text is unchanged (issue 948)', function (): void {
    MeaningFixtures::switchOn();
    $item = MeaningFixtures::publish($this->admin, 'Tomatoes', 'Growing tomatoes in pots.');
    Queue::fake();

    docSave($item->refresh(), $this->admin, docWith(docText('A new paragraph in the draft.')), title: 'A draft title');
    app(ReindexSearch::class)->execute(new ReindexSearchInput((string) $this->admin->id));

    Queue::assertNotPushed(EmbedContent::class);
});

it('says the same in PHP and in SQL on a table of cases (issue 948)', function (): void {
    $cases = [
        'readable' => [],
        'a draft' => ['status' => 'draft'],
        'trashed' => ['deleted_at' => now()],
        'private' => ['visibility' => 'private'],
        'no published revision' => ['published_revision_id' => null],
        'dated in the future' => ['published_at' => now()->addHour()],
        'dated now' => ['published_at' => now()],
    ];
    $item = MeaningFixtures::publish($this->admin, 'Base', 'Words.');
    $row = (array) DB::table('contents')->where('id', $item->id)->first();
    $ids = [];

    foreach ($cases as $name => $change) {
        $id = strtolower((string) Str::ulid());
        DB::table('contents')->insert([...$row, 'id' => $id, 'slug' => Str::slug($name), 'guid' => null, ...$change]);
        $ids[$name] = $id;
    }

    $at = now();
    $bySql = ReadableByAnyone::narrow(DB::table('contents'), at: $at)->whereIn('id', $ids)->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();

    foreach ($ids as $name => $id) {
        $content = Content::withTrashed()->findOrFail($id);

        expect(ReadableByAnyone::item($content, $at))->toBe(in_array($id, $bySql, true), $name);
    }

    expect(array_keys(array_filter($ids, fn (string $id): bool => in_array($id, $bySql, true))))->toBe(['readable', 'dated now']);
});

it('sends nothing for a published item dated in the future, and learns it when its date arrives (issue 948)', function (): void {
    MeaningFixtures::switchOn();
    $item = MeaningFixtures::publish($this->admin, 'Tomorrow', 'Words for tomorrow.');
    $space = $this->store->activeSpace();
    cacheDateAhead($item, $this->admin, 3_600);
    $sent = count($this->texts->sent);

    expect($this->store->rows[$space->id])->not->toHaveKey($item->id);

    app()->call([new EmbedDueContent, 'handle']);

    expect($this->store->rows[$space->id])->not->toHaveKey($item->id)
        ->and($this->texts->sent)->toHaveCount($sent);

    $this->travel(2)->hours();
    app()->call([new EmbedDueContent, 'handle']);

    expect($this->store->rows[$space->id])->toHaveKey($item->id)
        ->and($this->texts->sent)->toHaveCount($sent + 1);

    // A second pass finds nothing new to send.
    app()->call([new EmbedDueContent, 'handle']);
    expect($this->texts->sent)->toHaveCount($sent + 1);
});

it('learns again, within a day, a published item whose learning was lost, and asks nothing for the rest (issue 1711)', function (): void {
    MeaningFixtures::switchOn();
    $lost = MeaningFixtures::publish($this->admin, 'Tomatoes', 'Growing tomatoes in pots.');
    MeaningFixtures::publish($this->admin, 'Roses', 'Pruning roses.');
    $space = $this->store->activeSpace();
    $this->store->forget((string) $lost->id);
    $sent = count($this->texts->sent);

    app()->call([new EmbedMissingContent, 'handle']);

    expect($this->store->rows[$space->id])->toHaveKey($lost->id)
        ->and($this->texts->sent)->toHaveCount($sent + 1);

    // The walk is over for the day: one lost now waits for the next.
    $this->store->forget((string) $lost->id);
    app()->call([new EmbedMissingContent, 'handle']);
    expect($this->store->rows[$space->id])->not->toHaveKey($lost->id);

    $this->travel(25)->hours();
    app()->call([new EmbedMissingContent, 'handle']);
    expect($this->store->rows[$space->id])->toHaveKey($lost->id);
});

it('removes a readable item’s row when its date moves into the future, and learns it again when it moves back (issue 948)', function (): void {
    MeaningFixtures::switchOn();
    $item = MeaningFixtures::publish($this->admin, 'Tomatoes', 'Growing tomatoes in pots.');
    $space = $this->store->activeSpace();

    cacheDateAhead($item, $this->admin, 86_400);
    expect($this->store->rows[$space->id])->not->toHaveKey($item->id);

    cacheDateAhead($item, $this->admin, -60);
    expect($this->store->rows[$space->id])->toHaveKey($item->id);
});

it('reaches its total with an item dated in the future present (issue 948)', function (): void {
    MeaningFixtures::publish($this->admin, 'Tomatoes', 'Growing tomatoes in pots.');
    MeaningFixtures::publish($this->admin, 'Roses', 'Pruning roses.');
    cacheDateAhead(MeaningFixtures::publish($this->admin, 'Later', 'Words for later.'), $this->admin, 86_400);
    MeaningFixtures::operator();
    MeaningFixtures::holdBuilds();

    app(StartMeaning::class)->execute(new StartMeaningInput('openai:text-embedding-3-small', null));
    $space = $this->store->buildingSpace();
    MeaningFixtures::runBuilds();

    expect($this->store->activeSpace()?->id)->toBe($space->id)
        ->and($this->store->space($space->id)->itemsWanted)->toBe(2)
        ->and($this->store->space($space->id)->itemsDone)->toBe(2);
});

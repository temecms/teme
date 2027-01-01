<?php

declare(strict_types=1);

use App\Domain\Contents\Operations\Input\ContentActionInput;
use App\Domain\Contents\Operations\TrashContent;
use App\Domain\Hooks\Payloads;
use App\Domain\Plugins\Doors\CurrentJobActor;
use App\Domain\Plugins\Doors\PluginDoors;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\JobActor;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\QueueCounter;
use Teme\Contracts\Content\QueuedItem;
use Teme\Contracts\Content\QueueQuery;
use Teme\Contracts\Content\ReadRefused;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    PluginFixtures::use('librarian');

    $this->reader = fn (): ContentReader => app(PluginDoors::class)
        ->for('tests/librarian', 'librarian', ['content.read'], [])[ContentReader::class];
    $this->counter = fn (): QueueCounter => app(PluginDoors::class)
        ->for('tests/librarian', 'librarian', ['content.read'], [])[QueueCounter::class];
});

afterEach(function (): void {
    PluginFixtures::forget();
    app(CurrentJobActor::class)->clear();
});

/**
 * Every title the queue lists for this query and person, page after page.
 *
 * @return array{titles: list<string>, pages: int}
 */
function cqAll(ContentReader $reader, QueueQuery $query, string $personId): array
{
    $titles = [];
    $pages = 0;
    $after = null;

    do {
        $page = $reader->queue(new QueueQuery($query->statuses, $query->types, $after, $query->limit, $query->scheduledFrom, $query->scheduledTo, $query->search, $query->sort), $personId);
        $titles = [...$titles, ...array_map(fn (QueuedItem $queued): string => $queued->item->title, $page->items)];
        $after = $page->next;
        $pages++;
    } while ($after !== null && $pages < 20);

    return ['titles' => $titles, 'pages' => $pages];
}

it('gives a draft’s status and when it is scheduled for', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $item = lifecycleDraft($editor, 'Harbour');
    $when = CarbonImmutable::now()->addDays(2)->startOfMinute();
    schedFor($item, $editor, $when->toIso8601String());
    app(CurrentJobActor::class)->set(JobActor::person($editor->id));

    $draft = ($this->reader)()->draft($item->id, (string) $editor->id);

    expect($draft->item->status)->toBe('scheduled')
        ->and($draft->scheduledFor?->format(DATE_ATOM))->toBe($when->utc()->format(DATE_ATOM))
        ->and($draft->scheduledFor?->getTimezone()->getName())->toBe('UTC');
});

it('lists the unpublished items a person may edit, by status, in pages whose cursors chain to the end', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $author = User::factory()->create()->assignRole('author');
    $when = CarbonImmutable::now()->addDays(3)->startOfMinute();

    lifecycleDraft($author, 'Author draft');
    schedSubmit(lifecycleDraft($author, 'Author review'), $author);
    lifecycleDraft($editor, 'Editor draft');
    schedFor(lifecycleDraft($editor, 'Editor scheduled'), $editor, $when->toIso8601String());
    addrPublished($editor, 'Editor published');
    app(TrashContent::class)->execute(new ContentActionInput(lifecycleDraft($editor, 'Editor trashed')->id, (string) $editor->id));

    app(CurrentJobActor::class)->set(JobActor::person($editor->id));
    $all = cqAll(($this->reader)(), new QueueQuery(limit: 2), (string) $editor->id);
    $scheduled = ($this->reader)()->queue(new QueueQuery(['scheduled']), (string) $editor->id);

    app(CurrentJobActor::class)->set(JobActor::person($author->id));
    $own = cqAll(($this->reader)(), new QueueQuery, (string) $author->id);
    $review = cqAll(($this->reader)(), new QueueQuery(['review']), (string) $author->id);

    expect($all)->toBe(['titles' => ['Author draft', 'Author review', 'Editor draft', 'Editor scheduled'], 'pages' => 2])
        ->and(array_map(fn (QueuedItem $queued): array => [$queued->item->title, $queued->item->status, $queued->scheduledFor?->format(DATE_ATOM)], $scheduled->items))
        ->toBe([['Editor scheduled', 'scheduled', $when->utc()->format(DATE_ATOM)]])
        ->and($scheduled->next)->toBeNull()
        ->and($own['titles'])->toBe(['Author draft', 'Author review'])
        ->and($review['titles'])->toBe(['Author review']);
});

it('refuses the queue for another person or the operator', function (Closure $actor): void {
    $editor = User::factory()->create()->assignRole('editor');
    $author = User::factory()->create()->assignRole('author');
    app(CurrentJobActor::class)->set($actor($editor));

    expect(fn () => ($this->reader)()->queue(new QueueQuery, (string) $author->id))
        ->toThrow(ReadRefused::class, 'A plugin writes only for the person who started this work.');
})->with([
    'another person' => [fn (User $editor): JobActor => JobActor::person($editor->id)],
    'the operator' => [function (): JobActor {
        app()->instance(Elevation::class, new OperatorElevation);
        $actor = JobActor::operator();
        app()->forgetInstance(Elevation::class);

        return $actor;
    }],
]);

it('refuses a status, cursor or limit outside the queue’s bounds', function (QueueQuery $query): void {
    $editor = User::factory()->create()->assignRole('editor');
    app(CurrentJobActor::class)->set(JobActor::person($editor->id));

    expect(fn () => ($this->reader)()->queue($query, (string) $editor->id))->toThrow(InvalidArgumentException::class);
})->with([
    'a status there isn’t' => [new QueueQuery(['trashed'])],
    'a visibility there isn’t' => [new QueueQuery(visibility: ['secret'])],
    'no status' => [new QueueQuery([])],
    'a cursor it didn’t give' => [new QueueQuery(after: 'bm90LWEtY3Vyc29y')],
    'a limit of 0' => [new QueueQuery(limit: 0)],
    'a limit of 201' => [new QueueQuery(limit: 201)],
    'eleven types' => [new QueueQuery(types: array_fill(0, 11, 'post'))],
]);

it('narrows the queue to items scheduled between two dates, inclusive', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    app(CurrentJobActor::class)->set(JobActor::person($editor->id));
    $start = CarbonImmutable::now()->addDays(2)->startOfMinute();

    foreach ([1, 3, 5] as $days) {
        schedFor(lifecycleDraft($editor, "Ferry day {$days}"), $editor, CarbonImmutable::now()->addDays($days)->toIso8601String());
    }

    $page = ($this->reader)()->queue(new QueueQuery(
        scheduledFrom: $start,
        scheduledTo: $start->addDays(2),
    ), (string) $editor->id);

    expect(array_map(fn (QueuedItem $queued): string => $queued->item->title, $page->items))->toBe(['Ferry day 3']);
});

it('narrows the queue to items whose titles hold every word given, in any case', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    app(CurrentJobActor::class)->set(JobActor::person($editor->id));
    lifecycleDraft($editor, 'Harbour at dawn');
    lifecycleDraft($editor, 'Harbour at night');
    lifecycleDraft($editor, 'Mountain at dawn');

    $page = ($this->reader)()->queue(new QueueQuery(search: 'HARBOUR dawn'), (string) $editor->id);

    expect(array_map(fn (QueuedItem $queued): string => $queued->item->title, $page->items))->toBe(['Harbour at dawn']);
});

it('sorts scheduled items by when they are scheduled for, in pages whose cursors chain to the end', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    app(CurrentJobActor::class)->set(JobActor::person($editor->id));

    foreach ([4, 1, 3, 2] as $days) {
        schedFor(lifecycleDraft($editor, "Scheduled {$days}"), $editor, CarbonImmutable::now()->addDays($days)->toIso8601String());
    }
    lifecycleDraft($editor, 'Unscheduled');

    $titles = [];
    $after = null;

    do {
        $page = ($this->reader)()->queue(new QueueQuery(['scheduled', 'draft'], after: $after, limit: 2, sort: 'scheduledFor'), (string) $editor->id);
        $titles = [...$titles, ...array_map(fn (QueuedItem $queued): string => $queued->item->title, $page->items)];
        $after = $page->next;
    } while ($after !== null);

    expect($titles)->toBe(['Scheduled 1', 'Scheduled 2', 'Scheduled 3', 'Scheduled 4']);
});

it('counts the queue the same as walking every page of it', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    app(CurrentJobActor::class)->set(JobActor::person($editor->id));
    lifecycleDraft($editor, 'Harbour one');
    lifecycleDraft($editor, 'Harbour two');
    lifecycleDraft($editor, 'Mountain one');
    $query = new QueueQuery(search: 'harbour');

    $walked = cqAll(($this->reader)(), new QueueQuery(search: 'harbour', limit: 1), (string) $editor->id);
    $counted = ($this->counter)()->count($query, (string) $editor->id);

    expect($counted)->toBe(count($walked['titles']))->toBe(2);
});

it('refuses a sort, search or date range outside the queue’s bounds', function (QueueQuery $query): void {
    $editor = User::factory()->create()->assignRole('editor');
    app(CurrentJobActor::class)->set(JobActor::person($editor->id));

    expect(fn () => ($this->reader)()->queue($query, (string) $editor->id))->toThrow(InvalidArgumentException::class);
})->with([
    'an unknown sort' => [new QueueQuery(sort: 'title')],
    'a search of 101 characters' => [new QueueQuery(search: str_repeat('a', 101))],
    'more than five words' => [new QueueQuery(search: 'one two three four five six')],
    'a range that ends before it starts' => [new QueueQuery(scheduledFrom: CarbonImmutable::now()->addDays(2), scheduledTo: CarbonImmutable::now())],
]);

it('answers a large queue within budget, in a query count bounded by its page', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    app(CurrentJobActor::class)->set(JobActor::person($editor->id));

    for ($number = 1; $number <= 200; $number++) {
        $item = lifecycleDraft($editor, "Bulk harbour {$number}");

        if ($number % 2 === 0) {
            schedFor($item, $editor, CarbonImmutable::now()->addDays($number % 30 + 1)->toIso8601String());
        }
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $started = microtime(true);
    $page = ($this->reader)()->queue(new QueueQuery(['scheduled', 'draft'], limit: 50, search: 'bulk harbour', sort: 'scheduledFor'), (string) $editor->id);
    $counted = ($this->counter)()->count(new QueueQuery(search: 'bulk harbour'), (string) $editor->id);
    $elapsed = microtime(true) - $started;
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect(count($page->items))->toBe(50)
        ->and($page->next)->not->toBeNull()
        ->and($counted)->toBe(200)
        ->and($queries)->toBeLessThanOrEqual(2 * 50 + 10)
        ->and($elapsed)->toBeLessThan(2.0);
});

it('counts the scheduled sort the same as its list when an unscheduled item is present', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    app(CurrentJobActor::class)->set(JobActor::person($editor->id));

    foreach ([1, 2] as $days) {
        schedFor(lifecycleDraft($editor, "Dated {$days}"), $editor, CarbonImmutable::now()->addDays($days)->toIso8601String());
    }
    lifecycleDraft($editor, 'Undated');

    $walked = cqAll(($this->reader)(), new QueueQuery(['scheduled', 'draft'], limit: 1, sort: 'scheduledFor'), (string) $editor->id);
    $counted = ($this->counter)()->count(new QueueQuery(['scheduled', 'draft'], sort: 'scheduledFor'), (string) $editor->id);

    expect($walked['titles'])->toBe(['Dated 1', 'Dated 2'])
        ->and($counted)->toBe(count($walked['titles']));
});

it('filters a schedule range built in another time zone by the same instants', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    app(CurrentJobActor::class)->set(JobActor::person($editor->id));
    $noon = CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC');

    schedFor(lifecycleDraft($editor, 'Early'), $editor, $noon->addHours(1)->toIso8601String());
    schedFor(lifecycleDraft($editor, 'Late'), $editor, $noon->addHours(5)->toIso8601String());

    // 20:00 to 23:00 in Tokyo is 11:00 to 14:00 UTC: only 'Early' (13:00 UTC) is inside it.
    $from = CarbonImmutable::parse('2027-03-10 20:00:00', 'Asia/Tokyo');
    $to = CarbonImmutable::parse('2027-03-10 23:00:00', 'Asia/Tokyo');

    $page = ($this->reader)()->queue(new QueueQuery(scheduledFrom: $from, scheduledTo: $to), (string) $editor->id);
    $counted = ($this->counter)()->count(new QueueQuery(scheduledFrom: $from, scheduledTo: $to), (string) $editor->id);

    expect(array_map(fn (QueuedItem $queued): string => $queued->item->title, $page->items))->toBe(['Early'])
        ->and($counted)->toBe(1);
});

it('refuses the count for another person or the operator', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $author = User::factory()->create()->assignRole('author');
    app(CurrentJobActor::class)->set(JobActor::person($editor->id));

    expect(fn () => ($this->counter)()->count(new QueueQuery, (string) $author->id))
        ->toThrow(ReadRefused::class, 'A plugin writes only for the person who started this work.');
});

it('makes no more queries for a longer page (issue 1308)', function (): void {
    $editor = User::factory()->create()->assignRole('editor');

    foreach (range(1, 12) as $n) {
        schedFor(lifecycleDraft($editor, "Item {$n}"), $editor, now()->addDays($n)->toIso8601String());
    }

    app(CurrentJobActor::class)->set(JobActor::person($editor->id));
    $queries = function (int $limit) use ($editor): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $page = ($this->reader)()->queue(new QueueQuery(['scheduled'], limit: $limit), (string) $editor->id);
        DB::disableQueryLog();

        expect($page->items)->toHaveCount($limit);

        return count(DB::getQueryLog());
    };
    $queries(1);

    expect($queries(12))->toBe($queries(2));
});

it('lists each item with the address and facts a single read gives', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $item = lifecycleDraft($editor, 'Harbour');
    schedFor($item, $editor, now()->addDay()->toIso8601String());
    app(CurrentJobActor::class)->set(JobActor::person($editor->id));

    expect(($this->reader)()->queue(new QueueQuery(['scheduled']), (string) $editor->id)->items[0]->item)->toEqual(Payloads::item($item->fresh()));
});

it('lists the furthest scheduled first, page after page, and never reads the other way’s cursor (issue 1309)', function (): void {
    $editor = User::factory()->create()->assignRole('editor');

    foreach ([1 => 'Soon', 2 => 'Later', 3 => 'Last'] as $days => $title) {
        schedFor(lifecycleDraft($editor, $title), $editor, now()->addDays($days)->toIso8601String());
    }

    app(CurrentJobActor::class)->set(JobActor::person($editor->id));
    $list = fn (?string $after = null, bool $descending = true, string $sort = 'scheduledFor') => ($this->reader)()->queue(new QueueQuery(['scheduled'], after: $after, limit: 1, sort: $sort, descending: $descending), (string) $editor->id);
    $first = $list();

    expect($first->items[0]->item->title)->toBe('Last')
        ->and($list($first->next)->items[0]->item->title)->toBe('Later')
        ->and($list(sort: 'id')->items[0]->item->title)->toBe('Last')
        ->and(fn () => $list($first->next, descending: false))->toThrow(InvalidArgumentException::class);
});

it('lists published items when a query names them, and only for the readers it names (issue 1419)', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $author = User::factory()->create()->assignRole('author');
    lifecycleDraft($editor, 'A draft');
    addrPublished($editor, 'For everyone');
    $private = addrPublished($editor, 'For members');
    DB::table('contents')->where('id', $private->id)->update(['visibility' => 'private']);
    $titles = fn (User $person, QueueQuery $query): array => cqAll(($this->reader)(), $query, (string) $person->id)['titles'];

    app(CurrentJobActor::class)->set(JobActor::person($editor->id));
    $hidden = new QueueQuery(['published'], visibility: ['private', 'protected']);

    expect($titles($editor, new QueueQuery))->toBe(['A draft'])
        ->and($titles($editor, new QueueQuery(['published'])))->toBe(['For everyone', 'For members'])
        ->and(array_map(fn (QueuedItem $queued): string => $queued->item->title, ($this->reader)()->queue($hidden, (string) $editor->id)->items))->toBe(['For members'])
        ->and(($this->counter)()->count($hidden, (string) $editor->id))->toBe(1);

    // An author may not edit the editor's, so they aren't named to them.
    app(CurrentJobActor::class)->set(JobActor::person($author->id));
    expect($titles($author, new QueueQuery(['published'])))->toBe([]);
});

it('tells a draft’s scheduled revision, and that other edits wait beside it (issue 1417)', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $item = lifecycleDraft($editor, 'Harbour');
    app(CurrentJobActor::class)->set(JobActor::person($editor->id));
    $read = fn () => ($this->reader)()->draft($item->id, (string) $editor->id);

    expect($read()->scheduledRevisionId)->toBeNull();

    schedFor($item, $editor, CarbonImmutable::now()->addDays(2)->toIso8601String());
    expect($read()->scheduledRevisionId)->toBe($read()->revisionId);

    $scheduled = $read()->revisionId;
    docSave($item->refresh(), $editor, docWith(docText('Something later.')));

    expect($read()->revisionId)->not->toBe($scheduled)
        ->and($read()->scheduledRevisionId)->toBe($scheduled);
});

it('leaves out what visitors sent, or lists only that, in the list and its count alike (issue 1310)', function (?bool $submissions, array $titles): void {
    $editor = User::factory()->create()->assignRole('editor');
    lifecycleDraft($editor, 'Ours');
    $sent = lifecycleDraft($editor, 'A visitor’s');
    DB::table('contents')->where('id', $sent->id)->update(['submitted_via' => 'forms']);
    app(CurrentJobActor::class)->set(JobActor::person($editor->id));
    $query = new QueueQuery(['draft'], submissions: $submissions);

    expect(array_map(fn (QueuedItem $queued): string => $queued->item->title, ($this->reader)()->queue($query, (string) $editor->id)->items))->toBe($titles)
        ->and(($this->counter)()->count($query, (string) $editor->id))->toBe(count($titles));
})->with(['both' => [null, ['Ours', 'A visitor’s']], 'left out' => [false, ['Ours']], 'only them' => [true, ['A visitor’s']]]);

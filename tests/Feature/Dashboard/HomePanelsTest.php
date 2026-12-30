<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Dashboard\DashboardPanel;
use App\Domain\Dashboard\DashboardPanelData;
use App\Domain\Dashboard\DashboardRegistry;
use App\Domain\Dashboard\HomeViewer;
use App\Domain\Dashboard\Queries\Dashboard;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/*
 * What fills the panels Home starts with (issue 1900): each for the person
 * who looks, and never more than its few rows.
 */
beforeEach(function (): void {
    $this->freezeSecond();
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create(['name' => 'Rowan Hale'])->assignRole('administrator');
    $this->editor = User::factory()->create(['name' => 'Tomas Lind'])->assignRole('editor');
    $this->author = User::factory()->create(['name' => 'Amara Obi'])->assignRole('author');
    $this->contributor = User::factory()->create(['name' => 'Ines Falk'])->assignRole('contributor');
    $this->data = fn (User $viewer, string $key): ?array => dashPanel($viewer, $key)['data'] ?? null;
    $this->publishedAt = function (User $author, string $title, DateTimeInterface $at): Content {
        $item = addrPublished($author, $title);
        DB::table('contents')->where('id', $item->id)->update(['published_at' => $at]);

        return $item;
    };
});

it('gathers what waits: reviews for whoever decides, and a post sent back for its writer', function (): void {
    foreach (['One', 'Two', 'Three', 'Four'] as $title) {
        schedSubmit(lifecycleDraft($this->contributor, $title), $this->contributor);
        $this->travel(1)->hours();
    }
    $back = lifecycleDraft($this->contributor, 'The clock that runs late');
    schedReturn(schedSubmit($back, $this->contributor), $this->editor, 'Can you check the year?');

    $editors = ($this->data)($this->editor, 'needs_you');
    $writers = ($this->data)($this->contributor, 'needs_you');

    expect($editors['reviews']['count'])->toBe(4)
        ->and(array_column($editors['reviews']['first'], 'title'))->toBe(['One', 'Two', 'Three'])
        ->and($editors['reviews']['first'][0]['by'])->toBe('Ines Falk')
        ->and($editors['reviews']['oldest'])->toBe($editors['reviews']['first'][0]['at'])
        ->and($editors['returned'])->toBe([])
        ->and($writers['reviews'])->toBeNull()
        ->and(array_column($writers['returned'], 'id'))->toBe([$back->id])
        ->and($writers['returned'][0]['subtitle'])->toContain('Can you check the year?')
        // An author may publish their own, but decides on nobody else's.
        ->and(($this->data)($this->author, 'needs_you')['reviews'])->toBeNull();
});

it('counts the comments that wait on what each person looks after', function (): void {
    cmComment(addrPublished($this->author, 'Hers'), 'pending');
    cmComment(addrPublished($this->editor, 'His'), 'pending');
    cmComment(addrPublished($this->editor, 'Answered'), 'approved');

    expect(($this->data)($this->editor, 'needs_you')['comments'])->toMatchArray(['count' => 2, 'everyones' => true])
        ->and(($this->data)($this->author, 'needs_you')['comments'])->toMatchArray(['count' => 1, 'everyones' => false])
        ->and(($this->data)($this->contributor, 'needs_you')['comments'])->toBeNull();
});

it('tells of new plugin versions only to someone who may install them', function (): void {
    DB::table('extension_updates')->insert(['package' => 'acme/hello', 'kind' => 'plugin', 'installed' => '1.3.0', 'latest' => '1.4.0', 'core' => 'x', 'found_at' => now()]);

    // Found for a version this site doesn't run, so nothing waits.
    expect(($this->data)($this->admin, 'needs_you')['updates'])->toBeNull()
        ->and(($this->data)($this->editor, 'needs_you')['updates'])->toBeNull();
});

it('lists the posts published last, with their comments and, while something counts them, their views', function (): void {
    $old = ($this->publishedAt)($this->author, 'Old', now()->subDays(3));
    $new = ($this->publishedAt)($this->editor, 'New', now()->subDay());
    ($this->publishedAt)($this->editor, 'Not until tomorrow', now()->addDay());
    addrPublished($this->editor, 'A page', 'page');
    lifecycleDraft($this->author, 'A draft');
    cmComment($old, 'approved');
    cmComment($old, 'pending');

    $everyones = ($this->data)($this->editor, 'latest_posts');
    $own = ($this->data)($this->author, 'latest_posts');

    expect(array_column($everyones['items'], 'id'))->toBe([$new->id, $old->id])
        ->and($everyones['items'][1])->toMatchArray(['by' => 'Amara Obi', 'comments' => 1, 'views' => null])
        ->and([$everyones['everyones'], $everyones['counting']])->toBe([true, false])
        ->and(array_column($own['items'], 'id'))->toBe([$old->id])
        ->and($own['items'][0]['by'])->toBeNull()
        ->and($own['everyones'])->toBeFalse()
        ->and($own['seeAll'])->toContain('author='.$this->author->id);
});

it('says where each of the person’s last items stands, each once', function (): void {
    $draft = lifecycleDraft($this->contributor, 'A draft');
    $this->travel(1)->minutes();
    $review = lifecycleDraft($this->contributor, 'In review');
    schedSubmit($review, $this->contributor);
    $this->travel(1)->minutes();
    $live = lifecycleDraft($this->contributor, 'Live');
    listsPublish($live, $this->editor);
    $this->travel(1)->minutes();
    $changed = lifecycleDraft($this->contributor, 'Live, then changed');
    listsPublish($changed, $this->editor);
    $this->travel(1)->minutes();
    docSave($changed->refresh(), $this->contributor, docWith(docText('A correction.')));
    $this->travel(1)->minutes();
    $back = lifecycleDraft($this->contributor, 'Sent back');
    schedReturn(schedSubmit($back, $this->contributor), $this->editor);
    lifecycleDraft($this->editor, 'Not theirs');

    $states = fn (): array => array_column(($this->data)($this->contributor, 'recent_work')['mine'], 'state', 'id');

    expect($states())->toBe([$back->id => 'returned', $changed->id => 'changed', $live->id => 'published', $review->id => 'review', $draft->id => 'draft'])
        ->and(($this->data)($this->contributor, 'recent_work')['everyones'])->toBeNull();

    // Worked on again, it is a draft like any other.
    $this->travel(1)->minutes();
    docSave($back->refresh(), $this->contributor, docWith(docText('Checked.')));
    expect($states()[$back->id])->toBe('draft');
});

it('says what happened last across the site, each item once, and leaves out what an import wrote', function (): void {
    addrPublished($this->author, 'What the storm did to the pier');
    $this->travel(1)->minutes();
    schedSubmit(lifecycleDraft($this->contributor, 'Boats for hire'), $this->contributor);
    $this->travel(1)->minutes();
    lifecycleDraft($this->editor, 'Tide times');
    $imported = lifecycleDraft($this->editor, 'From WordPress');
    DB::table('content_revisions')->where('content_id', $imported->id)->update(['kind' => 'import']);

    $events = ($this->data)($this->editor, 'recent_work')['everyones'];

    expect(array_map(fn (array $event): array => [$event['did'], $event['by'], $event['title']], $events))->toBe([
        ['changed', 'Tomas Lind', 'Tide times'],
        ['submitted', 'Ines Falk', 'Boats for hire'],
        ['published', 'Amara Obi', 'What the storm did to the pier'],
    ]);
});

it('counts what was published in each of eight weeks, Monday to Sunday on the site’s clock', function (): void {
    lscrTimezone('Pacific/Auckland');
    // Wednesday afternoon in Auckland; Monday began there on Sunday at 11:00 UTC.
    $this->travelTo('2026-12-30 02:00:00');
    ($this->publishedAt)($this->author, 'This week', now());
    ($this->publishedAt)($this->author, 'Just this week', new DateTimeImmutable('2026-12-27 11:00:00 UTC'));
    ($this->publishedAt)($this->author, 'Just last week', new DateTimeImmutable('2026-12-27 10:59:59 UTC'));
    ($this->publishedAt)($this->author, 'Too long ago', now()->subWeeks(9));
    ($this->publishedAt)($this->author, 'Not yet', now()->addHour());

    expect(($this->data)($this->editor, 'publishing')['weeks'])->toBe([0, 0, 0, 0, 0, 0, 1, 2]);
});

it('gives the three newest comments that wait, with nothing about who wrote them but their name', function (): void {
    $item = addrPublished($this->author, 'The pier');
    foreach (['One', 'Two', 'Three', 'Four'] as $name) {
        cmComment($item, 'pending', null, ['author_name' => $name, 'body' => cmBody($name === 'Four' ? str_repeat('word ', 80) : 'Lovely.')]);
    }

    $data = ($this->data)($this->editor, 'new_comments');

    expect(array_column($data['comments'], 'by'))->toBe(['Four', 'Three', 'Two'])
        ->and($data['comments'][0]['on'])->toBe('The pier')
        ->and(mb_strlen($data['comments'][0]['text']))->toBeLessThanOrEqual(161)
        ->and(json_encode($data))->not->toContain('example.com');
});

it('names the checks a person may act on, each thing once', function (): void {
    $checks = ($this->data)($this->admin, 'site_status')['checks'];
    $labels = array_column($checks, 'label');

    expect($labels)->toContain('Backups', 'Plugins')
        ->and(array_unique($labels))->toHaveCount(count($labels))
        ->and(collect($checks)->firstWhere('label', 'Backups')['keys'])->toBe(['backups']);
});

it('sends a panel that can’t be read as failed, and the rest of Home', function (): void {
    app(DashboardRegistry::class)->register(new DashboardPanel('broken_data', 'Broken', 900, null, kind: 'publishing', data: HomePanelsBroken::class));
    lscrPrefer($this->editor, ['dashboard.order' => ['broken_data'], 'dashboard.columns' => true]);

    expect(dashPanel($this->editor, 'broken_data'))->toMatchArray(['failed' => true, 'data' => null])
        ->and(dashPanel($this->editor, 'latest_posts')['failed'])->toBeFalse();
});

it('makes the same number of queries whatever the site holds', function (User $viewer): void {
    $dashboard = fn (): array => app(Dashboard::class)->forUser($viewer);
    cmComment(addrPublished($this->author, 'First'), 'pending');
    schedSubmit(lifecycleDraft($this->contributor, 'First sent'), $this->contributor);
    $dashboard();
    $few = count(dashQueries($dashboard));

    foreach (range(1, 6) as $n) {
        cmComment(addrPublished($this->author, "Live {$n}"), 'pending');
        schedSubmit(lifecycleDraft($this->contributor, "Sent {$n}"), $this->contributor);
        lifecycleDraft($this->editor, "Draft {$n}");
    }

    // One more only once more reviews wait than are named: they are counted then.
    expect(count(dashQueries($dashboard)))->toBeLessThanOrEqual($few + 1);
})->with(['an editor' => fn () => $this->editor, 'an author' => fn () => $this->author]);

it('reads 28 days of readers only when asked', function (): void {
    $this->actingAs($this->editor)->get('/admin')
        ->assertInertia(fn (Assert $page) => $page
            ->missing('month')
            ->reloadOnly('month', fn (Assert $month) => $month->where('month.span', 28)->where('month.state', 'off')->missing('panels')));
});

it('goes back to Home after a comment answered there, and to Comments after one answered there', function (): void {
    $comment = cmComment(addrPublished($this->author, 'The pier'), 'pending');
    $answer = fn (string $from, string $to) => $this->actingAs($this->editor)->from($from)->post(route('comments.moderate'), ['moves' => [['id' => $comment->id, 'to' => $to]]]);

    $answer(route('dashboard'), 'approved')->assertRedirect(route('dashboard'));
    $answer(route('comments.index', ['view' => 'approved']), 'pending')->assertRedirect(route('comments.index', ['view' => 'approved']));
});

/**
 * A panel whose data can't be read, so Home can prove the rest stands.
 */
final class HomePanelsBroken implements DashboardPanelData
{
    public function isFor(HomeViewer $viewer): bool
    {
        return true;
    }

    public function data(HomeViewer $viewer): array
    {
        throw new RuntimeException('It broke on purpose.');
    }
}

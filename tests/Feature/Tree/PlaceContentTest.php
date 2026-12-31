<?php

/**
 * Tests putting a page in its place in the tree (issue 57): its order among
 * the pages beside it, a new parent with the addresses that follow, the
 * tree's own route with its Undo, and Under in the editor and Quick edit.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\Input\PlaceContentInput;
use App\Domain\Contents\Operations\PlaceContent;
use App\Domain\Contents\PlacedContent;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Tree\PageTree;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->tree = PageTree::build();
    // About's live children: team 0, history 1, plans 2, secret 3 (archived is in the trash).
    $this->place = fn (Content $item, ?Content $parent, string $after, ?User $actor = null): PlacedContent => app(PlaceContent::class)->execute(new PlaceContentInput($item->id, $parent?->id, $after, (string) ($actor ?? $this->tree->editor)->id));
    $this->positions = fn (Content ...$items): array => array_map(fn (Content $item): int => (int) DB::table('contents')->where('id', $item->id)->value('position'), $items);
    // Each request starts with no moves counted, as on a real server.
    Event::listen(RequestHandled::class, fn () => app()->forgetScopedInstances());
    app()->forgetScopedInstances();
    $this->rows = fn (): array => DB::table('contents')->orderBy('id')->get(['id', 'parent_id', 'position', 'updated_at'])->all();
});

it('puts a page right after another and numbers them 0, 1, 2, saying which way it went', function (): void {
    $placed = ($this->place)($this->tree->plans, $this->tree->about, $this->tree->team->id);

    expect(($this->positions)($this->tree->team, $this->tree->plans, $this->tree->history, $this->tree->secret))->toBe([0, 1, 2, 3])
        ->and($placed->step)->toBe(-1)
        ->and($placed->parentChanged)->toBeFalse()
        ->and($placed->wasUnder)->toBe($this->tree->about->id)
        ->and($placed->wasAfter)->toBe($this->tree->history->id);

    // And back, by what it answered.
    ($this->place)($this->tree->plans, $this->tree->about, $placed->wasAfter);
    expect(($this->positions)($this->tree->team, $this->tree->history, $this->tree->plans, $this->tree->secret))->toBe([0, 1, 2, 3]);
});

it('puts a page first or last', function (): void {
    expect(($this->place)($this->tree->team, $this->tree->about, PlaceContentInput::LAST)->step)->toBe(3)
        ->and(($this->positions)($this->tree->history, $this->tree->plans, $this->tree->secret, $this->tree->team))->toBe([0, 1, 2, 3]);

    $placed = ($this->place)($this->tree->plans, $this->tree->about, PlaceContentInput::FIRST);
    expect($placed->step)->toBe(-1)
        ->and(($this->positions)($this->tree->plans, $this->tree->history, $this->tree->secret, $this->tree->team))->toBe([0, 1, 2, 3])
        ->and(($this->place)($this->tree->plans, $this->tree->about, PlaceContentInput::FIRST)->wasAfter)->toBe(PlaceContentInput::FIRST);
});

it('puts a page out of another, right where it is dropped', function (): void {
    $placed = ($this->place)($this->tree->history, null, PlaceContentInput::FIRST);

    expect($placed->parentChanged)->toBeTrue()
        ->and([$placed->addressBefore, $placed->addressAfter, $placed->step])->toBe(['/about/history/', '/history/', 0])
        ->and($this->tree->history->refresh()->parent_id)->toBeNull()
        ->and(($this->positions)($this->tree->history))->toBe([0])
        ->and(array_sum(($this->positions)($this->tree->about, $this->tree->services)))->toBe(3);
});

it('takes the pages under it along, and an Undo puts each back at its first address', function (): void {
    $placed = ($this->place)($this->tree->team, $this->tree->history, PlaceContentInput::LAST);

    expect([$placed->addressBefore, $placed->addressAfter])->toBe(['/about/team/', '/about/history/team/'])
        ->and(addrCurrent('content', $this->tree->people->id))->toBe('about/history/team/people')
        ->and(addrLocation(addrGet('/about/team/people/')->assertStatus(301)))->toBe('/about/history/team/people/');

    ($this->place)($this->tree->team, $this->tree->about, $placed->wasAfter);

    expect(addrCurrent('content', $this->tree->team->id))->toBe('about/team')
        ->and(addrCurrent('content', $this->tree->people->id))->toBe('about/team/people')
        ->and(($this->positions)($this->tree->team, $this->tree->history, $this->tree->plans, $this->tree->secret))->toBe([0, 1, 2, 3])
        ->and(addrLocation(addrGet('/about/history/team/')->assertStatus(301)))->toBe('/about/team/');
});

it('refuses what the tree can’t hold, writing nothing', function (Closure $move, string $words): void {
    $before = ($this->rows)();

    expect(fn () => $move->call($this))->toThrow(fn (ValidationException $refused) => expect(collect($refused->errors())->flatten()->first())->toBe($words));
    expect(($this->rows)())->toEqual($before);
})->with([
    'under itself' => [fn () => ($this->place)($this->tree->team, $this->tree->team, PlaceContentInput::LAST), "A page can't sit under itself or under a page beneath it."],
    'under one beneath it' => [fn () => ($this->place)($this->tree->about, $this->tree->people, PlaceContentInput::LAST), "A page can't sit under itself or under a page beneath it."],
    'at another item’s address' => [fn () => ($this->place)($this->tree->team, null, PlaceContentInput::LAST), 'The address /team/ is used by the post "Team".'],
    'after a page that is no longer there' => [fn () => ($this->place)($this->tree->history, $this->tree->about, $this->tree->people->id), 'The pages here changed since you opened this. Look again, then move it.'],
    'a post' => [fn () => ($this->place)($this->tree->teamPost, null, PlaceContentInput::FIRST), 'Posts cannot have a parent.'],
    'one in the trash' => [fn () => ($this->place)($this->tree->archived, null, PlaceContentInput::FIRST), 'Restore it from the trash first.'],
]);

it('reorders the top level', function (): void {
    // At the top: about and services, both at 0, ordered by ID.
    [$first, $second] = collect([$this->tree->about, $this->tree->services])->sortBy('id')->values()->all();

    ($this->place)($second, null, PlaceContentInput::FIRST);

    expect(($this->positions)($second, $first))->toBe([0, 1]);
});

it('leaves the order of pages in the trash alone, and touches no updated_at', function (): void {
    $before = DB::table('contents')->orderBy('id')->pluck('updated_at', 'id')->all();

    ($this->place)($this->tree->plans, $this->tree->about, PlaceContentInput::FIRST);

    expect(($this->positions)($this->tree->archived))->toBe([4])
        ->and(DB::table('contents')->orderBy('id')->pluck('updated_at', 'id')->all())->toBe($before);
});

it('refuses to put more than 1,000 in order, and still puts one last there', function (): void {
    $template = (array) DB::table('contents')->where('id', $this->tree->plans->id)->first();
    $rows = [];

    foreach (range(1, 1001) as $n) {
        $rows[] = ['id' => strtolower((string) Str::ulid()), 'slug' => "many-{$n}", 'position' => $n, 'working_revision_id' => null, 'published_revision_id' => null] + $template;
    }

    foreach (array_chunk($rows, 200) as $chunk) {
        DB::table('contents')->insert($chunk);
    }

    expect(fn () => ($this->place)($this->tree->plans, $this->tree->about, PlaceContentInput::FIRST))
        ->toThrow(fn (ValidationException $refused) => expect($refused->errors()['after'])->toBe(['There are more than 1,000 pages here, too many to put in order. Move some under another page first.']));

    ($this->place)($this->tree->web, $this->tree->about, PlaceContentInput::LAST);
    expect(($this->positions)($this->tree->web))->toBe([1002]);
});

it('refuses an author and a contributor and writes nothing', function (string $role): void {
    $before = ($this->rows)();

    expect(fn () => ($this->place)($this->tree->plans, $this->tree->about, PlaceContentInput::FIRST, User::factory()->create()->assignRole($role)))->toThrow(AuthorizationException::class);
    expect(($this->rows)())->toEqual($before);
})->with(['author', 'contributor']);

it('sets aside the parent\'s page', function (): void {
    $folder = cacheOn();
    cacheShown(['/about/' => ['children:'.$this->tree->about->id], '/elsewhere/' => ['content:unrelated']]);

    ($this->place)($this->tree->plans, $this->tree->about, PlaceContentInput::FIRST);

    expect(cacheKept('/about/', '/elsewhere/'))->toBe(['/elsewhere/'])
        ->and(cacheSetAside('/about/'))->not->toBeNull();

    cacheOff($folder);
});

it('moves no address for an order alone', function (): void {
    $before = DB::table('paths')->orderBy('path')->get()->all();

    ($this->place)($this->tree->team, $this->tree->about, PlaceContentInput::LAST);

    expect(DB::table('paths')->orderBy('path')->get()->all())->toEqual($before);
});

it('answers a move in the tree with where it is now and an Undo, and a refusal in a toast', function (): void {
    $place = fn (Content $item, array $to) => $this->actingAs($this->tree->editor)->from('/admin/pages/tree')->post(route('content.place', ['type' => 'pages', 'content' => $item->id]), $to)->assertRedirect('/admin/pages/tree');
    $href = route('content.place', ['type' => 'pages', 'content' => $this->tree->team->id], false);

    $place($this->tree->team, ['parent' => $this->tree->history->id])->assertInertiaFlash('toast', [
        'type' => 'success',
        'message' => '“Team” is now at /about/history/team/. The old address leads there. The page under it moved too.',
        'undo' => ['href' => $href, 'data' => ['parent' => $this->tree->about->id, 'after' => 'first', 'undo' => true]],
    ]);
    $place($this->tree->team, ['parent' => $this->tree->about->id, 'after' => 'first', 'undo' => true])->assertInertiaFlash('toast', [
        'type' => 'success',
        'message' => '“Team” is now at /about/team/. The old address leads there. The page under it moved too.',
    ]);
    $place($this->tree->plans, ['parent' => $this->tree->about->id, 'after' => 'first'])->assertInertiaFlash('toast.message', '“Plans” moved up.');
    $place($this->tree->team, ['parent' => $this->tree->people->id])->assertInertiaFlash('toast', ['type' => 'error', 'message' => "A page can't sit under itself or under a page beneath it."]);

    // Through its own type only, and by whoever may edit everyone's.
    $this->post(route('content.place', ['type' => 'posts', 'content' => $this->tree->team->id]), ['after' => 'first'])->assertNotFound();
    $this->get('/admin/pages/tree')->assertInertia(fn ($page) => $page->where('canMove', true));
});

it('offers the pages one may be put under, found by the words in their titles', function (): void {
    $ask = fn (string $words = '', ?Content $of = null) => $this->actingAs($this->tree->editor)->getJson(route('content.parents', ['content' => ($of ?? $this->tree->team)->id, 'q' => $words]));

    $ask()->assertOk()->assertJsonPath('more', false)
        ->assertJsonPath('choices.*.title', ['About', 'Archived child', 'History', 'Plans', 'Secret', 'Secret child', 'Services', 'Web'])
        ->assertJsonPath('choices.0.address', '/about/')
        ->assertJsonPath('choices.3.address', null);
    $ask('child sec')->assertJsonPath('choices.*.title', ['Secret child']);
    $ask('%')->assertJsonPath('choices', []);
    $ask('', $this->tree->teamPost)->assertNotFound();
    $this->actingAs($this->tree->author)->getJson(route('content.parents', ['content' => $this->tree->team->id]))->assertForbidden();
});

it('changes Under from the editor, answering the address it has now', function (): void {
    $this->actingAs($this->tree->editor)->get(route('content.edit', $this->tree->history->id))
        ->assertInertia(fn ($page) => $page->where('place', ['parent' => ['id' => $this->tree->about->id, 'title' => 'About'], 'canMove' => true]));
    $this->get(route('content.edit', $this->tree->teamPost->id))->assertInertia(fn ($page) => $page->where('place', null));

    $this->postJson(route('content.parent', $this->tree->history->id), ['parent' => $this->tree->team->id])->assertOk()
        ->assertJsonPath('message', '“History” is now at /about/team/history/. The old address leads there.')
        ->assertJsonPath('addressPattern', '/about/team/{slug}/');
    $this->postJson(route('content.parent', $this->tree->history->id), ['parent' => ''])->assertOk()->assertJsonPath('addressPattern', '/{slug}/');
    $this->postJson(route('content.parent', $this->tree->history->id), ['parent' => $this->tree->history->id])->assertUnprocessable()
        ->assertJsonPath('message', "A page can't sit under itself or under a page beneath it.");
    $this->actingAs($this->tree->author)->postJson(route('content.parent', $this->tree->history->id), ['parent' => ''])->assertForbidden();
});

it('changes Under from Quick edit with the rest, saying the pages under it moved, and leaves it when it isn’t sent', function (): void {
    $save = fn (array $values) => $this->actingAs($this->tree->editor)->from('/admin/pages')->patch(route('content.details', ['type' => 'pages', 'content' => $this->tree->team->id]), [
        'expected_revision_id' => $this->tree->team->refresh()->working_revision_id, ...$values,
    ]);

    $save(['title' => 'Team', 'parent_id' => $this->tree->history->id])->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Saved and published. The page under it moved too.');
    $save(['slug' => 'crew'])->assertSessionHasNoErrors();
    expect(addrCurrent('content', $this->tree->people->id))->toBe('about/history/crew/people');

    $save(['parent_id' => ''])->assertSessionHasNoErrors();
    expect($this->tree->team->refresh()->parent_id)->toBeNull()->and(addrCurrent('content', $this->tree->people->id))->toBe('crew/people');
    $save(['parent_id' => $this->tree->people->id])->assertSessionHasErrors(['parent' => "A page can't sit under itself or under a page beneath it."]);
});

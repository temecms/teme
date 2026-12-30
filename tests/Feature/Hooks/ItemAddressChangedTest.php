<?php

declare(strict_types=1);

use App\Domain\Addresses\Operations\Input\RebuildPathsInput;
use App\Domain\Addresses\Operations\RebuildPaths;
use App\Domain\Contents\Models\Content;
use App\Domain\Import\Operations\Input\PlaceImportedPageInput;
use App\Domain\Import\Operations\PlaceImportedPage;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Teme\Contracts\Content\ContentPublished;
use Teme\Contracts\Content\ItemAddressChanged;
use Tests\Fixtures\Tree\ImportedPages;

uses(RefreshDatabase::class);

/*
 * One hook for every way a live item's address changes (issues 98 and 364).
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['app.url' => 'http://localhost']);
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->told = fn (ArrayObject $heard): array => array_map(fn (ItemAddressChanged $change): array => [$change->item->title, $change->formerUrl, $change->item->url], $heard->getArrayCopy());
});

/** Puts the page under another, as it would be after a move. */
function addressUnder(Content $page, Content $parent): void
{
    DB::table('contents')->where('id', $page->id)->update(['parent_id' => $parent->id]);
    DB::table('paths')->where('target_id', $page->id)->update(['path' => addrCurrent('content', $parent->id).'/'.$page->slug]);
}

it('tells once, after commit, that a live item’s slug changed, with both addresses', function (): void {
    $item = addrPublished($this->editor, 'Ferry fares');
    $heard = hkHear(ItemAddressChanged::class);

    addrRename($item, 'ferry-fares-2026', $this->editor);
    addrRename($item, 'ferry-fares-2026', $this->editor);

    expect(($this->told)($heard))->toBe([['Ferry fares', 'http://localhost/ferry-fares/', 'http://localhost/ferry-fares-2026/']]);
});

it('tells of each page under a renamed page', function (): void {
    $about = addrPublished($this->editor, 'About', 'page');
    $team = addrPublished($this->editor, 'Team', 'page');
    addressUnder($team, $about);
    $heard = hkHear(ItemAddressChanged::class);

    addrRename($about, 'about-us', $this->editor);

    expect(($this->told)($heard))->toEqualCanonicalizing([
        ['About', 'http://localhost/about/', 'http://localhost/about-us/'],
        ['Team', 'http://localhost/about/team/', 'http://localhost/about-us/team/'],
    ]);
});

it('tells of each item a new address pattern moves', function (): void {
    addrPublished($this->editor, 'Ferry fares');
    $heard = hkHear(ItemAddressChanged::class);

    addrChange($this->admin, ['patterns' => ['post' => '/news/{slug}/']]);

    expect(($this->told)($heard))->toBe([['Ferry fares', 'http://localhost/ferry-fares/', 'http://localhost/news/ferry-fares/']]);
});

it('says nothing of an item readers can’t open, or of a first publish', function (): void {
    $heard = hkHear(ItemAddressChanged::class);
    $draft = lifecycleDraft($this->editor, 'Not yet');
    $private = addrPublished($this->editor, 'Members only');
    DB::table('contents')->where('id', $private->id)->update(['visibility' => 'private']);

    addrRename($draft, 'not-now', $this->editor);
    addrRename($private, 'members', $this->editor);

    expect($heard)->toHaveCount(0);
});

it('says nothing when a recompute is asked not to, as an import’s is', function (): void {
    $item = addrPublished($this->editor, 'Ferry fares');
    $heard = hkHear(ItemAddressChanged::class);
    $rebuild = function (string $slug, bool $announce) use ($item): void {
        DB::table('contents')->where('id', $item->id)->update(['slug' => $slug]);
        app(RebuildPaths::class)->execute(new RebuildPathsInput('content', [(string) $item->id], (string) $this->admin->id, announce: $announce));
    };

    $rebuild('quiet', false);
    expect(addrCurrent('content', $item->id))->toBe('quiet')->and($heard)->toHaveCount(0);

    $rebuild('loud', true);
    expect($heard)->toHaveCount(1);
});

it('says nothing while an import puts its pages in their places', function (): void {
    Storage::fake('media');
    Storage::fake('media-originals');
    importFake();
    $source = importSource();
    $heard = hkHear(ItemAddressChanged::class);
    $pages = ImportedPages::import($source, $this->editor, [10 => ['About', 'about', 0, 0], 11 => ['Team', 'team', 10, 0]]);

    foreach ([10, 11] as $id) {
        scElevated(fn () => app(PlaceImportedPage::class)->execute(new PlaceImportedPageInput($source->id, (string) $id, 0, null)));
    }

    expect(addrCurrent('content', $pages[11]->id))->toBe('about/team')->and($heard)->toHaveCount(0);
});

it('tells plugins that a quick edit changed a live item, as an update and not a first publish (issue 1765)', function (): void {
    $item = addrPublished($this->editor, 'Ferry fares');
    $draft = lifecycleDraft($this->editor, 'Not yet');
    $heard = hkHear(ContentPublished::class);

    addrRename($item, 'ferry-fares-2026', $this->editor);
    addrRename($item, 'ferry-fares-2026', $this->editor);
    addrRename($draft, 'not-now', $this->editor);

    expect($heard)->toHaveCount(1)
        ->and([$heard[0]->item->id, $heard[0]->first, $heard[0]->revisionId])->toBe([(string) $item->id, false, (string) $item->refresh()->published_revision_id])
        ->and($heard[0]->item->url)->toBe('http://localhost/ferry-fares-2026/')
        ->and($heard[0]->actorId)->toBe((string) $this->editor->id);
});

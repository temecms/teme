<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\Input\ContentActionInput;
use App\Domain\Contents\Operations\TrashContent;
use App\Domain\Hooks\HookDispatcher;
use App\Domain\Media\Models\Media;
use App\Domain\Menus\PluginMenuItems;
use App\Domain\Users\Operations\ChangeUserRole;
use App\Domain\Users\Operations\DeleteUser;
use App\Domain\Users\Operations\Input\ChangeUserRoleInput;
use App\Domain\Users\Operations\Input\DeleteUserInput;
use App\Domain\Users\Operations\Input\SuspendUserInput;
use App\Domain\Users\Operations\SuspendUser;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\BeforeTrash;
use Teme\Contracts\Hooks\Veto;
use Teme\Contracts\Media\BeforeUpload;
use Teme\Contracts\Media\MediaDetails;
use Teme\Contracts\Media\NewMediaDetails;
use Teme\Contracts\Menus\MenuItem;
use Teme\Contracts\Menus\MenuItems;
use Teme\Contracts\People\PersonDeleted;
use Teme\Contracts\People\PersonRoleChanged;
use Teme\Contracts\People\PersonSuspended;
use Teme\Contracts\Search\SearchOrder;
use Teme\Contracts\Search\SearchRequest;
use Teme\Contracts\Search\SearchWords;
use Teme\Contracts\Search\SiteSearch;

uses(RefreshDatabase::class);

/*
 * The hooks that let a plugin step in (issue 1362): it may refuse a trash or
 * an upload, fill in a new file's words, change a menu's links and a
 * search's words and order. One that fails or breaks a rule changes nothing.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->on = fn (string $hook, Closure $listener): mixed => app(HookDispatcher::class)->subscriber('core')->on($hook, $listener);
});

it('lets a plugin stop an item going to the trash, and says why', function (): void {
    $item = lifecycleDraft($this->admin, 'Harbour news');
    $trash = fn (): mixed => app(TrashContent::class)->execute(new ContentActionInput($item->id, (string) $this->admin->id));
    ($this->on)(BeforeTrash::class, fn (BeforeTrash $hook): ?Veto => $hook->item->title === 'Harbour news' ? new Veto('It is on the front page.') : null);

    expect($trash)->toThrow(ValidationException::class, 'It is on the front page.')
        ->and(Content::query()->find($item->id))->not->toBeNull();
});

it('lets the trash go ahead when the plugin asked fails', function (): void {
    $item = lifecycleDraft($this->admin, 'Harbour news');
    ($this->on)(BeforeTrash::class, fn (): never => throw new RuntimeException('Broken.'));

    app(TrashContent::class)->execute(new ContentActionInput($item->id, (string) $this->admin->id));

    expect(Content::query()->find($item->id))->toBeNull();
});

it('lets a plugin refuse an upload by what the file is, and keeps nothing of it', function (): void {
    ($this->on)(BeforeUpload::class, fn (BeforeUpload $hook): ?Veto => $hook->width < 1200 ? new Veto('Pictures must be at least 1,200 pixels wide.') : null);

    expect(fn () => mediaUpload($this->admin, mediaJpeg(900, 600), 'small.jpg'))->toThrow(ValidationException::class, 'at least 1,200')
        ->and(Media::query()->count())->toBe(0)
        ->and(mediaUpload($this->admin, mediaJpeg(1400, 900), 'large.jpg')->exists)->toBeTrue();
});

it('lets a plugin fill in a new file’s words, cut to their length', function (): void {
    ($this->on)(NewMediaDetails::class, fn (MediaDetails $details, NewMediaDetails $hook): MediaDetails => new MediaDetails(ucfirst(str_replace('-', ' ', $details->title)), caption: str_repeat('y', 2100), credit: str_repeat('x', 300)));

    $file = mediaUpload($this->admin, mediaJpeg(900, 600), 'ferry-at-dusk.jpg');

    // A caption as long as the file's own page takes (issue 1609).
    expect($file->title)->toBe('Ferry at dusk')->and(mb_strlen((string) $file->credit))->toBe(255)->and(mb_strlen((string) $file->caption))->toBe(2000)->and($file->alt)->toBeNull();
});

it('draws the menu a plugin leaves, held to a menu’s own rules', function (): void {
    $item = fn (string $label, string $url): array => ['label' => $label, 'url' => $url, 'current' => false, 'opensNewTab' => false, 'heading' => false, 'network' => null, 'children' => []];
    $tree = [$item('Home', '/'), $item('News', '/news')];
    $drawn = fn (): array => array_column(app(PluginMenuItems::class)->for('main', $tree, '/tips'), 'current', 'label');

    expect($drawn())->toBe(['Home' => false, 'News' => false]);

    ($this->on)(MenuItems::class, fn (array $items, MenuItems $hook): array => [
        $items[1],
        new MenuItem('Tips', '/tips'),
        new MenuItem('Script', 'javascript:alert(1)'),
        new MenuItem('Elsewhere', '//elsewhere.example'),
        new MenuItem('Empty heading', null),
        new MenuItem('', '/nothing'),
        'not an item',
        new MenuItem('Shop', 'https://shop.example/a'),
    ]);

    expect($drawn())->toBe(['News' => false, 'Tips' => true, 'Shop' => false]);
});

it('searches for the words a plugin gives, and shows the order it gives, never an item that wasn’t found', function (): void {
    $first = listsPublish(lifecycleDraft($this->admin, 'Ferry fares rise'), $this->admin);
    $second = listsPublish(lifecycleDraft($this->admin, 'Ferry timetable'), $this->admin);
    $hidden = lifecycleDraft($this->admin, 'Ferry draft');
    $ids = fn (string $words): array => array_column(app(SiteSearch::class)->search(new SearchRequest($words, 1, 10))->hits, 'contentId');

    expect($ids('fery'))->toBe([]);
    $found = $ids('ferry');
    expect($found)->toHaveCount(2);

    ($this->on)(SearchWords::class, fn (string $words): string => str_replace('fery', 'ferry', $words));
    expect($ids('fery'))->toBe($found);

    ($this->on)(SearchOrder::class, fn (array $given): array => [$hidden->id, ...array_reverse($given), $given[0]]);
    expect($ids('ferry'))->toBe(array_reverse($found));
});

it('says when a person’s role changes, when they are suspended, and when they are deleted, without a role or email', function (): void {
    $this->withElevation();
    $heard = [];

    foreach ([PersonRoleChanged::class, PersonSuspended::class, PersonDeleted::class] as $hook) {
        ($this->on)($hook, function (object $said) use (&$heard): void {
            $heard[] = $said;
        });
    }

    $ada = User::factory()->create(['name' => 'Ada Harbour', 'email' => 'ada@harbour.example'])->assignRole('author');
    $by = (string) $this->admin->id;
    app(ChangeUserRole::class)->execute(new ChangeUserRoleInput((string) $ada->id, 'editor', $by));
    app(SuspendUser::class)->execute(new SuspendUserInput((string) $ada->id, true, $by));
    app(DeleteUser::class)->execute(new DeleteUserInput((string) $ada->id, $by, $by));

    expect(array_map(fn (object $said): string => $said::class, $heard))->toBe([PersonRoleChanged::class, PersonSuspended::class, PersonDeleted::class])
        ->and($heard[1]->suspended)->toBeTrue()
        ->and($heard[2]->reassignedTo)->toBe($by)
        ->and(json_encode($heard))->not->toContain('ada@harbour.example')->not->toContain('editor');
});

it('keeps email and phone links a plugin hands back (issue 1518)', function (): void {
    $item = fn (string $label, string $url): array => ['label' => $label, 'url' => $url, 'current' => false, 'opensNewTab' => false, 'heading' => false, 'network' => null, 'children' => []];
    ($this->on)(MenuItems::class, fn (array $items): array => [...$items, new MenuItem('Ring', 'tel:+441632960000')]);

    expect(array_column(app(PluginMenuItems::class)->for('main', [$item('Home', '/'), $item('Write', 'mailto:desk@example.org')], '/'), 'url'))->toBe(['/', 'mailto:desk@example.org', 'tel:+441632960000']);
});

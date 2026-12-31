<?php

/**
 * Tests changing what readers see of someone else, from People, in a browser (issue 1903):
 * the view of writers with no account, a picture from Media, Discard and Save, and the
 * invitation that gives a writer an account.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Addresses\PathProjection;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\People\Credited;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    // The test server answers on its own host and port, not APP_URL's: a picture is asked for from wherever the page is.
    config(['filesystems.disks.media.url' => '/storage/media']);
    Storage::forgetDisk('media');

    if (! file_exists(public_path('storage'))) {
        File::link(storage_path('app/public'), public_path('storage'));
    }

    $this->admin = User::factory()->create(['name' => 'Rowan Hale', 'email' => 'rowan@example.com'])->assignRole('administrator');
    $this->mara = User::factory()->create(['name' => 'Mara Lind', 'email' => 'mara@example.com'])->assignRole('editor');
    app(PathProjection::class)->syncUser($this->mara);
    $this->hanne = Credited::guest('Hanne Brandt', 'hanne-brandt', 'Hanne, 58, lives in Leeds and writes about bread.');
    $this->picture = pageImage($this->admin, 400, 400);
    $article = addrPublished($this->mara, 'Rye bread');
    DB::table('content_bylines')->insert(['content_id' => $article->id, 'person_id' => $this->hanne, 'position' => 0]);

    $this->seen = fn (mixed $page, string $text): mixed => cmWaitUntil($page, 'document.body.innerText.includes('.json_encode($text, JSON_THROW_ON_ERROR).')');
    $this->actingAs($this->admin)->get(route('users.index'))->assertOk();
});

it('gives a writer with no account a picture and a biography, putting back what Discard drops', function (): void {
    $page = cmNavigate(cmSignIn($this->admin), '/admin/users?view=writers');
    ($this->seen)($page, 'they left, or came with an import');
    $page->assertScript("document.querySelector('table tbody').innerText.includes('No picture')", true)
        ->click('[aria-label="Actions for Hanne Brandt"] >> text="Edit profile"');
    ($this->seen)($page, 'A writer credited on 1 article.');

    $page->assertScript("document.querySelector('[data-test=\"save-bar\"]').hidden", true)
        ->click('[data-test="picture-choose"]');
    cmWaitUntil($page, "document.querySelector('[role=\"dialog\"] [role=\"option\"]') !== null");
    $page->click('[role="dialog"] [role="option"]')
        ->click('[data-test="media-modal-use"]');
    cmWaitUntil($page, "document.querySelector('[role=\"group\"][aria-labelledby=\"picture-label\"] img') !== null");
    $page->type('#bio', 'Hanne writes about bread.');

    // Discard puts the picture and the words back.
    $page->click('[data-test="save-bar-discard"]');
    cmWaitUntil($page, "document.querySelector('[role=\"group\"][aria-labelledby=\"picture-label\"] img') === null && document.getElementById('bio').value.startsWith('Hanne, 58')");
    expect(DB::table('people')->where('id', $this->hanne)->value('picture_media_id'))->toBeNull();

    $page->click('[data-test="picture-choose"]');
    cmWaitUntil($page, "document.querySelector('[role=\"dialog\"] [role=\"option\"]') !== null");
    $page->click('[role="dialog"] [role="option"]')
        ->click('[data-test="media-modal-use"]');
    cmWaitUntil($page, "document.querySelector('[role=\"group\"][aria-labelledby=\"picture-label\"] img') !== null");
    $page->type('#bio', 'Hanne writes about bread.')
        ->type('#public-role', 'Food writer')
        ->click('[data-test="save-person-profile"]');
    ($this->seen)($page, 'Saved the profile of Hanne Brandt.');
    cmWaitUntil($page, "document.querySelector('[data-test=\"save-bar\"]').hidden");

    expect((array) DB::table('people')->where('id', $this->hanne)->first(['bio', 'picture_media_id']))->toBe(['bio' => 'Hanne writes about bread.', 'picture_media_id' => $this->picture->id]);
});

it('invites a writer, who keeps their articles', function (): void {
    $page = cmSignIn($this->admin)
        ->navigate(route('password.confirm', [], false))
        ->type('#password', 'password')
        ->click('[data-test="confirm-password-button"]')
        ->assertPathIs('/admin');
    cmNavigate($page, "/admin/users/profile/person:{$this->hanne}");
    ($this->seen)($page, 'They can’t sign in.');
    $page->click('[data-test="invite-writer"]');
    shellSettled($page, '[data-test="invite-dialog"]')
        ->assertScript("document.querySelector('[data-test=\"invite-dialog\"] [name=\"name\"]').value", 'Hanne Brandt')
        ->type('[data-test="invite-dialog"] [name="email"]', 'hanne@example.com')
        ->click('[data-test="invite-dialog"] button[type="submit"]');
    ($this->seen)($page, 'Invitation sent to hanne@example.com.');

    $user = User::query()->where('email', 'hanne@example.com')->sole();
    expect(DB::table('people')->where('id', $this->hanne)->value('user_id'))->toBe($user->id)->and($user->slug)->toBe('hanne-brandt');
});

it('fits a computer and a phone, passing axe with every target 24 pixels or more', function (int $width, int $height, string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    $page = cmSignIn($this->admin)->resize($width, $height);

    // PHP's parse_url(), which the plugin reads an address with, takes ":2" at the end for a port.
    foreach (['/admin/users?view=writers' => 'they left, or came with an import', "/admin/users/profile/person:{$this->hanne}" => 'What readers see', "/admin/users/profile/user%3A{$this->mara->id}" => 'Only they can change it.'] as $address => $words) {
        cmNavigate($page, $address);
        ($this->seen)($page, $words);
        // The page hides what is wider than it, so what it holds is measured too.
        $page->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')
            ->assertScript('[...document.querySelectorAll("main input:not([type=hidden]), main button, main [data-slot=panel]")].filter((element) => element.closest("nav") === null && element.getBoundingClientRect().right > innerWidth).length', 0);
        cmNoAccessibilityIssues($page, 3);
        expect(cmSmallTargets($page)['small'])->toBe([]);
    }
})->with([
    'a computer, light' => [1440, 900, 'light'],
    'a computer, dark' => [1440, 900, 'dark'],
    'a phone, light' => [375, 812, 'light'],
    'a phone, dark' => [375, 812, 'dark'],
]);

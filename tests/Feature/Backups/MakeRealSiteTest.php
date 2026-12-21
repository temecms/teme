<?php

declare(strict_types=1);

use App\Domain\Backups\SiteMoves;
use App\Domain\Site\SiteCopy;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// "Make this the real site" on a copy brought from a backup (issue 1224):
// an administrator, with their password asked again, starts a second move
// from the old site's newest backup, which replaces the copy.

beforeEach(function (): void {
    Storage::fake('local');
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create(['password' => 'correct horse battery'])->assignRole('administrator');
    $this->editor = User::factory()->create()->assignRole('editor');
});

it('isn’t there unless the site is a copy', function (): void {
    $this->actingAs($this->admin)->get(route('site-promotion.show'))->assertNotFound();

    cmSettings([SiteCopy::KEY => true], SiteCopy::GROUP);

    $this->actingAs($this->admin)->get(route('site-promotion.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('tools/backups/make-real'));
});

it('is only for people who manage backups', function (): void {
    cmSettings([SiteCopy::KEY => true], SiteCopy::GROUP);

    $this->actingAs($this->editor)->get(route('site-promotion.show'))->assertForbidden();
    $this->actingAs($this->editor)->post(route('site-promotion.start'), ['current_password' => 'password'])->assertForbidden();
});

it('asks for the password again, and opens no move when it is wrong', function (): void {
    cmSettings([SiteCopy::KEY => true], SiteCopy::GROUP);

    $this->actingAs($this->admin)->post(route('site-promotion.start'), ['current_password' => 'wrong'])
        ->assertSessionHasErrors(['current_password' => 'That password isn’t right.'])
        ->assertCookieMissing(SiteMoves::COOKIE);

    expect(Storage::disk('local')->files('moves'))->not->toContain(fn (string $file): bool => str_ends_with($file, '.json') && $file !== 'moves/expiry.json');
});

it('opens a move for the real site with the right password, and offers only the newest backup', function (): void {
    cmSettings([SiteCopy::KEY => true], SiteCopy::GROUP);

    $response = $this->actingAs($this->admin)->post(route('site-promotion.start'), ['current_password' => 'correct horse battery']);
    $response->assertRedirect(route('first-run.bring.show'))->assertCookie(SiteMoves::COOKIE);

    $moves = app(SiteMoves::class);
    $id = (string) $moves->authorizedId($response->getCookie(SiteMoves::COOKIE)->getValue());
    $moves->saveDiscovery($id, ['endpoint' => 'https://s3.example.org', 'bucket' => 'old', 'access_key_id' => 'id', 'secret_access_key' => 'secret', 'recovery_key' => 'key'], [
        ['id' => 'newest', 'problems' => []],
        ['id' => 'older', 'problems' => []],
    ]);

    $this->withCookie(SiteMoves::COOKIE, $response->getCookie(SiteMoves::COOKIE)->getValue())
        ->actingAs($this->admin)
        ->get(route('first-run.bring.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/check-backup')->where('promotion', true)->has('backups', 1)->where('backups.0.id', 'newest'));

    expect(fn () => $moves->queue($id, 'older', true))->toThrow(ValidationException::class);

    $moves->queue($id, 'newest', true);

    // Always the real site, whatever was asked.
    expect($moves->read($id)['copy'])->toBeFalse();
});

// "Use this copy as the real site" (issue 1251): the copy becomes the real
// site as it is, with no second move, when nothing was written on the old
// site since.

it('uses the copy as the real site in place, with the password asked again', function (): void {
    cmSettings([SiteCopy::KEY => true], SiteCopy::GROUP);

    $this->actingAs($this->admin)->post(route('site-promotion.use-copy'), ['current_password' => 'correct horse battery'])
        ->assertRedirect(route('tools.backups.index'));

    expect(SiteCopy::active())->toBeFalse()
        ->and(DB::table('security_events')->where('type', 'site.made_real')->where('user_id', $this->admin->id)->count())->toBe(1)
        ->and(Storage::disk('local')->files('moves'))->toBe([]);

    // Only once: the site isn't a copy any more.
    $this->actingAs($this->admin)->post(route('site-promotion.use-copy'), ['current_password' => 'correct horse battery'])->assertForbidden();
});

it('keeps the copy when the password is wrong', function (): void {
    cmSettings([SiteCopy::KEY => true], SiteCopy::GROUP);

    $this->actingAs($this->admin)->post(route('site-promotion.use-copy'), ['current_password' => 'wrong'])
        ->assertSessionHasErrors(['current_password' => 'That password isn’t right.']);

    expect(SiteCopy::active())->toBeTrue()
        ->and(DB::table('security_events')->where('type', 'site.made_real')->count())->toBe(0);
});

it('keeps the copy for someone who doesn’t manage backups', function (): void {
    cmSettings([SiteCopy::KEY => true], SiteCopy::GROUP);

    $this->actingAs($this->editor)->post(route('site-promotion.use-copy'), ['current_password' => 'password'])->assertForbidden();

    expect(SiteCopy::active())->toBeTrue()
        ->and(DB::table('security_events')->where('type', 'site.made_real')->count())->toBe(0);
});

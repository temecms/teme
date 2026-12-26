<?php

/**
 * People's pictures on the public site: an uploaded picture wins; with
 * Gravatar chosen in Settings › Sign-in, Teme's own server fetches it once,
 * keeps it, and serves it from the site, so no page links to Gravatar and no
 * reader's browser contacts it. The setting changes only for someone who may.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Addresses\Addresses;
use App\Domain\People\Pictures\GravatarPictures;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Domain\Users\Operations\Input\SetPictureInput;
use App\Domain\Users\Operations\SetPicture;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** A one-pixel PNG, what Gravatar would send. */
function gravatarPng(): string
{
    return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
}

beforeEach(function (): void {
    Storage::fake('local');
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/data')]]);
    themeActivate('data');
    $this->author = ctAdmin();
    $this->hash = GravatarPictures::hashOf($this->author->email);
    $this->article = pageArticle($this->author, 'A signed story');
});

/** The address on the page's byline, or "none". */
function bylinePicture(): string
{
    $html = addrGet(Addresses::toUrl((string) addrCurrent('content', test()->article->id)))->getContent();
    preg_match('/data-picture="([^"]*)"/', (string) $html, $found);

    return html_entity_decode($found[1] ?? 'missing');
}

it('draws no picture by default: a theme draws the person\'s initials', function (): void {
    Http::fake();

    expect(bylinePicture())->toBe('none');
    Http::assertNothingSent();
});

it('prefers the picture the person uploaded, with their name as its alt text', function (): void {
    $media = pageImage($this->author, 200, 200);
    app(SetPicture::class)->execute(new SetPictureInput((string) $this->author->id, $media->id, (string) $this->author->id));

    $address = bylinePicture();

    expect($address)->toContain('/storage/')->and($address)->not->toContain('gravatar');
});

it('fetches a Gravatar once, keeps it, and serves it from the site without linking to Gravatar', function (): void {
    cmSettings(['pictures' => 'gravatar'], 'profiles');
    Http::fake(['www.gravatar.com/*' => Http::response(gravatarPng(), 200, ['Content-Type' => 'image/png'])]);

    $address = bylinePicture();

    expect($address)->toBe(rtrim(url('/'), '/').'/_teme/picture/'.$this->hash);
    // Drawing the page asks Gravatar for nothing.
    Http::assertNothingSent();

    $first = $this->get('/_teme/picture/'.$this->hash);
    $second = $this->get('/_teme/picture/'.$this->hash);

    $first->assertOk()->assertHeader('Content-Type', 'image/png');
    expect($second->getContent())->toBe($first->getContent());
    Http::assertSentCount(1);
    Http::assertSent(fn ($request): bool => str_starts_with($request->url(), 'https://www.gravatar.com/avatar/'.$this->hash) && ! str_contains($request->url(), $this->author->email));
});

it('asks Gravatar again once its copy is seven days old', function (): void {
    cmSettings(['pictures' => 'gravatar'], 'profiles');
    Http::fake(['www.gravatar.com/*' => Http::response(gravatarPng(), 200, ['Content-Type' => 'image/png'])]);

    $this->get('/_teme/picture/'.$this->hash)->assertOk();
    $this->travel(8)->days();
    $this->get('/_teme/picture/'.$this->hash)->assertOk();

    Http::assertSentCount(2);
});

it('falls back to initials once Gravatar has no picture for the address', function (): void {
    cmSettings(['pictures' => 'gravatar'], 'profiles');
    Http::fake(['www.gravatar.com/*' => Http::response('', 404)]);

    expect(bylinePicture())->toContain('/_teme/picture/');
    $this->get('/_teme/picture/'.$this->hash)->assertNotFound();
    expect(bylinePicture())->toBe('none');
    // Not asked again while the answer is fresh.
    $this->get('/_teme/picture/'.$this->hash)->assertNotFound();
    Http::assertSentCount(1);
});

it('fetches nothing for a hash no account has, or while initials are chosen', function (): void {
    Http::fake();

    $this->get('/_teme/picture/'.$this->hash)->assertNotFound();

    cmSettings(['pictures' => 'gravatar'], 'profiles');
    $this->get('/_teme/picture/'.str_repeat('a', 64))->assertNotFound();

    Http::assertNothingSent();
});

it('lets someone who may manage People change the default, and writes nothing for someone who may not', function (): void {
    app(UpdateSettings::class)->execute(new UpdateSettingsInput('profiles', ['pictures' => 'gravatar'], [], [], 0, (string) $this->author->id));
    expect(DB::table('settings')->where('group_key', 'profiles')->value('overrides'))->toContain('gravatar');

    $this->seed(RoleSeeder::class);
    $editor = User::factory()->create()->assignRole('editor');
    DB::table('settings')->where('group_key', 'profiles')->delete();

    expect(fn () => app(UpdateSettings::class)->execute(new UpdateSettingsInput('profiles', ['pictures' => 'gravatar'], [], [], 0, (string) $editor->id)))
        ->toThrow(AuthorizationException::class);
    expect(DB::table('settings')->where('group_key', 'profiles')->count())->toBe(0);
});

it('refuses a default that is neither initials nor Gravatar', function (): void {
    expect(fn () => app(UpdateSettings::class)->execute(new UpdateSettingsInput('profiles', ['pictures' => 'robohash'], [], [], 0, (string) $this->author->id)))
        ->toThrow(ValidationException::class);
});

it('saves People\'s pictures with the People page, in one go with the sign-in rules', function (): void {
    $this->actingAs($this->author)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->put('/admin/settings/security', [
            'values' => ['password_min_length' => 16],
            'expected_version' => 0,
            'pictures' => 'gravatar',
            'pictures_version' => 0,
        ])
        ->assertRedirect(route('settings.show', ['group' => 'people']));

    expect(DB::table('settings')->where('group_key', 'profiles')->value('overrides'))->toContain('gravatar');
});

it('keeps the picture it has while Gravatar is in trouble (issue 1586)', function (int $status): void {
    cmSettings(['pictures' => 'gravatar'], 'profiles');
    Http::fake(['www.gravatar.com/*' => Http::sequence()->push(gravatarPng(), 200, ['Content-Type' => 'image/png'])->push('Later.', $status)]);

    $this->get('/_teme/picture/'.$this->hash)->assertOk();
    $this->travel(8)->days();

    expect($this->get('/_teme/picture/'.$this->hash)->assertOk()->getContent())->toBe(gravatarPng());
})->with([429, 500]);

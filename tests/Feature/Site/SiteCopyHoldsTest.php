<?php

declare(strict_types=1);

use App\Domain\Backups\BackupSite;
use App\Domain\Backups\BackupTrigger;
use App\Domain\Contents\Operations\ClaimDuePublications;
use App\Domain\Contents\Operations\Input\ClaimDuePublicationsInput;
use App\Domain\Plugins\Doors\PluginHttp;
use App\Domain\Seo\SearchAndSocial;
use App\Domain\Seo\WholeSite;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Site\SiteCopy;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Teme\Contracts\Http\RequestFailed;
use Tests\Fixtures\Plugins\Lists\FakeResolver;

uses(RefreshDatabase::class);

// A copy of a site, brought from a backup to be checked first, holds back
// everything that would act as the real site (issue 1224, decision 1).

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->copy = fn (bool $on = true) => cmSettings([SiteCopy::KEY => $on], SiteCopy::GROUP);
});

it('sends no email from a copy, and sends again once it is the real site', function (): void {
    config(['mail.default' => 'array']);
    ($this->copy)();

    Mail::raw('A comment waits for approval.', fn ($message) => $message->to('editor@example.org')->subject('Held'));
    $held = app('mailer')->getSymfonyTransport()->messages()->count();

    ($this->copy)(false);
    Mail::raw('A comment waits for approval.', fn ($message) => $message->to('editor@example.org')->subject('Sent'));

    expect($held)->toBe(0)
        ->and(app('mailer')->getSymfonyTransport()->messages()->count())->toBe(1);
});

it('publishes nothing on a schedule from a copy, and the due item stays scheduled', function (): void {
    $author = User::factory()->create()->assignRole('author');
    $editor = User::factory()->create()->assignRole('editor');
    $due = lifecycleDraft($author, 'Harbour festival');
    docSave($due, $author, docWith(docText('Due now.')));
    schedDue($due, $editor);
    ($this->copy)();
    app()->instance(Elevation::class, new OperatorElevation);

    $claimed = app(ClaimDuePublications::class)->execute(new ClaimDuePublicationsInput(50));
    $this->artisan('teme:content:run-due-publications')->assertSuccessful();

    expect($claimed)->toBe([])
        ->and($due->refresh()->status)->toBe('scheduled')
        ->and(schedRow($due)->claimed_at)->toBeNull();
});

it('lets no plugin call out from a copy, telling it why, and connects to nothing', function (): void {
    Http::fake();
    ($this->copy)();
    $door = new PluginHttp(['api.example.com'], FakeResolver::answering(['api.example.com' => ['93.184.215.14']]));

    expect(fn () => $door->get('https://api.example.com/sync'))
        ->toThrow(RequestFailed::class, 'This site is a copy, so it makes no outside calls.');

    Http::assertNothingSent();
});

it('keeps a copy out of search engines without changing the saved setting', function (): void {
    ($this->copy)();

    expect(WholeSite::discouraged())->toBeTrue()
        ->and(app(SettingsRepository::class)->bool(SearchAndSocial::KEY, WholeSite::DISCOURAGE))->toBeFalse();

    ($this->copy)(false);

    expect(WholeSite::discouraged())->toBeFalse();
});

it('takes no backup on a copy', function (): void {
    ($this->copy)();

    $result = app(BackupSite::class)->run(BackupTrigger::Command);

    expect($result->succeeded)->toBeFalse()
        ->and($result->sentence)->toBe('This site is a copy, so it takes no backups.');
});

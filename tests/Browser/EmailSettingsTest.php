<?php

declare(strict_types=1);

use App\Domain\Mail\SiteEmail;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Mail\MailServerProcess;

uses(RefreshDatabase::class);

// Settings › Email in a real browser (issue 646).

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    config(['mail.default' => SiteEmail::MAILER]);
    cmSettings(['site_title' => 'Northwind Journal'], 'general');
    $this->admin = User::factory()->create(['name' => 'Ada Admin', 'email' => 'ada@example.org'])->assignRole('administrator');
    $this->seen = fn (mixed $page, string $text): mixed => cmWaitUntil($page, 'document.body.innerText.includes('.json_encode($text, JSON_THROW_ON_ERROR).')');
    $this->server = null;

    // Warm the screen before the browser's first visit (I-638).
    $this->actingAs($this->admin)->get('/admin/settings/email')->assertOk();
});

afterEach(function (): void {
    $this->server?->stop();
});

it('passes axe with a service chosen and a test that failed, every target 24 pixels or more, wide and on a phone', function (string $scheme, int $width): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);

    $page = cmNavigate(cmSignIn($this->admin)->resize($width, 900), '/admin/settings/email');
    ($this->seen)($page, 'This site can’t send email yet');
    $page->click('#email-service')->click('[role="option"] >> text="Zoho Mail"');
    ($this->seen)($page, 'Fine for a small site.');
    $page->click('[data-test="email-server"]')->click('[data-test="email-test"]');
    ($this->seen)($page, 'Something is missing');
    $page->assertSee('Fill this in.')->assertSee('Give a whole email address');
    // The answer stands clear of the save bar, which floats over the page's foot.
    cmWaitUntil($page, '(() => { const said = document.querySelector(\'[data-test="email-result"]\').getBoundingClientRect(); return said.top >= 0 && said.bottom <= document.querySelector(\'[data-test="save-bar"]\').getBoundingClientRect().top; })()');
    cmNoAccessibilityIssues($page, 3);

    $targets = cmSmallTargets($page);
    expect($targets['small'])->toBe([])
        ->and($page->script('() => Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth)'))->toBe(0);
})->with([['light', 1280], ['dark', 375]]);

it('opens the list of services where its box starts, not out to the left of it (issue 2111)', function (): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/settings/email');
    ($this->seen)($page, 'This site can’t send email yet');
    $page->click('#email-service');
    cmWaitUntil($page, '(() => { const list = document.querySelector(\'[data-slot="select-content"]\'); return list !== null && list.getAnimations().length === 0; })()');
    $page->screenshot(false, 'email-services');

    expect(abs((float) $page->script('() => document.querySelector(\'[data-slot="select-content"]\').getBoundingClientRect().left - document.querySelector(\'#email-service\').getBoundingClientRect().left')))->toBeLessThan(1.0);
});

it('fills in a service’s server, tries what is typed, saves it, and never shows the password again', function (): void {
    $this->server = MailServerProcess::that('takes');

    $page = cmSignIn($this->admin)->navigate('/admin/settings/email');
    ($this->seen)($page, 'This site can’t send email yet');
    $page->click('#email-service')->click('[role="option"] >> text="Brevo"')
        ->assertScript('document.querySelector(\'[name="values[host]"]\').value', 'smtp-relay.brevo.com')
        ->assertSee('SMTP key')
        ->click('#email-service')->click('[role="option"] >> text="SendGrid"')
        ->assertValue('#email-username', 'apikey')
        ->click('#email-service')->click('[role="option"] >> text="Another service"')
        ->fill('#email-host', 'localhost')->fill('#email-port', (string) $this->server->port)
        ->fill('#email-username', 'teme')->fill('#email-password', 'a-key-of-theirs')
        ->fill('#email-from-address', 'hello@elsewhere.example');
    ($this->seen)($page, 'Your service must have confirmed elsewhere.example as yours');
    $page->assertSeeIn('[data-test="email-inbox"]', 'Northwind Journal')
        ->click('[data-test="email-test"]');
    ($this->seen)($page, 'The mail server took it');
    $page->assertSee('Look for “A test from Northwind Journal” at ada@example.org.');
    expect($this->server->told())->toContain('Subject: A test from Northwind Journal');

    $page->click('[data-test="settings-save"]');
    cmWaitUntil($page, 'document.querySelector(\'[role="dialog"] input[type="password"]\') !== null || document.querySelector(\'[data-test="email-replace"]\') !== null');

    if ($page->script('() => document.querySelector(\'[role="dialog"] input[type="password"]\') !== null')) {
        $page->fill('[role="dialog"] input[type="password"]', 'password')->click('Confirm and save');
    }

    ($this->seen)($page, 'This site sends email through localhost');
    $page->assertSee('The last test worked')
        ->assertPresent('[data-test="email-replace"]')
        ->assertNotPresent('#email-password')
        ->navigate('/admin/settings')
        ->assertSeeIn('[data-test="settings-card-email"]', 'Set up');
});

it('shows what the server says, with nothing to type', function (): void {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.net', 'mail.mailers.smtp.port' => 465, 'mail.mailers.smtp.username' => 'teme@example.net']);

    $page = cmSignIn($this->admin)->navigate('/admin/settings/email');
    ($this->seen)($page, 'Your server’s own settings (MAIL_…) come first.');
    $page->assertValue('#email-host', 'smtp.example.net')
        ->assertScript('[...document.querySelectorAll("main input")].every((input) => input.readOnly)', true)
        ->assertPresent('[data-test="email-test"]');
    cmNoAccessibilityIssues($page, 3);
});

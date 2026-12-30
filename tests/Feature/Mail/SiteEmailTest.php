<?php

declare(strict_types=1);

use App\Domain\Deployment\Health\Checks\Mailer;
use App\Domain\Deployment\Health\Finding;
use App\Domain\Deployment\Health\Severity;
use App\Domain\Mail\EmailServices;
use App\Domain\Mail\MailServer;
use App\Domain\Mail\Operations\Input\EmailSettingsInput;
use App\Domain\Mail\Operations\SaveEmailSettings;
use App\Domain\Mail\SiteEmail;
use App\Domain\Mail\SiteTransport;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Settings\SecretStore;
use App\Domain\Site\SiteCopy;
use App\Domain\Status\Checks\EmailSetUp;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Mail\MailServerProcess;

uses(RefreshDatabase::class);

// How the site sends email, set up in Settings › Email (issue 646).

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create(['email' => 'ada@example.org'])->assignRole('administrator');
    $this->confirmed = ['auth.password_confirmed_at' => now()->getTimestamp()];
    config(['mail.default' => SiteEmail::MAILER, 'app.url' => 'https://www.northwind.example', 'mail.from' => ['address' => 'hello@example.com', 'name' => null]]);
    SettingsGroupRecord::query()->updateOrCreate(['group_key' => 'general'], ['overrides' => ['site_title' => 'Northwind Journal'], 'version' => 1]);
    $this->server = null;

    $this->values = fn (array $over = []): array => ['service' => 'other', 'host' => 'localhost', 'port' => $this->server->port ?? 587, 'username' => 'teme', 'from_name' => '', 'from_address' => 'hello@northwind.example', ...$over];
    $this->save = fn (array $over = [], ?string $password = 'a-key-of-theirs', int $version = 0) => $this->actingAs($this->admin)->withSession($this->confirmed)
        ->from('/admin/settings/email')->put('/admin/settings/email', ['values' => ($this->values)($over), 'secrets' => ['password' => $password], 'expected_version' => $version]);
    $this->try = fn (array $over = [], ?string $password = 'a-key-of-theirs') => $this->actingAs($this->admin)
        ->postJson('/admin/settings/email/test', ['values' => ($this->values)($over), 'secrets' => ['password' => $password]]);
});

afterEach(function (): void {
    $this->server?->stop();
});

it('sends every email through the server set up, encrypted, from the site’s own name and address', function (): void {
    $this->server = MailServerProcess::that('takes');
    ($this->save)()->assertSessionHasNoErrors()->assertRedirect('/admin/settings/email');

    Mail::raw('Reset it here.', fn ($message) => $message->to('ben@example.org')->subject('Reset your password'));
    app('mail.manager')->purge(SiteEmail::MAILER);

    expect($this->server->told())
        ->toContain('+AUTH PLAIN '.base64_encode("teme\0teme\0a-key-of-theirs"))
        ->toContain('+MAIL FROM:<hello@northwind.example>')
        ->toContain('+RCPT TO:<ben@example.org>')
        ->toContain('From: Northwind Journal <hello@northwind.example>')
        ->not->toContain('-AUTH');
});

it('keeps a sender an email names itself, and the name given in Settings', function (): void {
    ($this->save)(['from_name' => 'The Northwind desk'])->assertSessionHasNoErrors();
    config(['mail.default' => 'array']);
    // The server says how it is sent, and not who from: the site's name stands beside its address.
    Mail::raw('A', fn ($message) => $message->to('ben@example.org'));
    config(['mail.default' => SiteEmail::MAILER, 'mail.mailers.site' => ['transport' => 'array']]);
    app('mail.manager')->purge(SiteEmail::MAILER);
    Mail::raw('B', fn ($message) => $message->to('ben@example.org'));
    Mail::raw('C', fn ($message) => $message->to('ben@example.org')->from('shop@example.net', 'The shop'));

    $from = fn (string $mailer, int $at): string => Mail::mailer($mailer)->getSymfonyTransport()->messages()[$at]->getOriginalMessage()->getFrom()[0]->toString();
    expect($from('array', 0))->toBe('"Northwind Journal" <hello@example.com>')
        ->and($from('site', 0))->toBe('"The Northwind desk" <hello@northwind.example>')
        ->and($from('site', 1))->toBe('"The shop" <shop@example.net>');
});

it('writes to the log until it is set up, and a running worker sends the new way from its next email', function (): void {
    $transport = new SiteTransport;
    app('mail.manager')->extend(SiteEmail::MAILER, fn (): SiteTransport => $transport);
    Log::shouldReceive('channel')->andReturnSelf()->shouldReceive('debug')->once();
    Mail::raw('First', fn ($message) => $message->to('ben@example.org'));

    $this->server = MailServerProcess::that('takes');
    ($this->save)()->assertSessionHasNoErrors();
    Mail::raw('Second', fn ($message) => $message->to('ben@example.org'));

    expect($this->server->told())->toContain('Second')->not->toContain('First');
});

it('has the doctor say what email goes through, or that nothing sends it', function (): void {
    $finds = fn (): Finding => app(Mailer::class)->examine()[0];
    expect($finds())->severity->toBe(Severity::Ok)->message->toBe('Email isn’t set up, so it goes to the log.');

    app()->instance('env', 'production');
    expect($finds())->severity->toBe(Severity::Warning)->message->toContain('are never sent');
    app()->instance('env', 'testing');

    ($this->save)(['service' => 'brevo', 'host' => 'smtp-relay.brevo.com'])->assertSessionHasNoErrors();
    app()->instance('env', 'production');
    expect($finds())->severity->toBe(Severity::Ok)->message->toBe('Email goes through Brevo, set up in Settings › Email.');
});

it('says how a test went, in plain words, with the server’s answer', function (string $how, bool $ok, string $title, ?string $answer): void {
    $this->server = MailServerProcess::that($how);

    $said = ($this->try)()->assertOk()->assertJson(['ok' => $ok, 'title' => $title, 'answer' => $answer])->json();

    expect(json_encode($said))->not->toContain('a-key-of-theirs')
        ->and(app(SiteEmail::class)->sends())->toBeFalse();
})->with([
    'taken' => ['takes', true, 'The mail server took it', null],
    'a wrong password' => ['sign-in', false, 'The mail server didn’t accept the sign-in', '535 5.7.8 Authentication credentials invalid'],
    'a sender it doesn’t know' => ['sender', false, 'The mail server won’t send from hello@northwind.example', '550 5.7.1 Sender address rejected: domain not verified'],
    'no encryption' => ['open', false, 'The mail server didn’t offer an encrypted connection', 'TLS required but neither TLS or STARTTLS are in use.'],
]);

it('says so when nothing answers, and never signs in to a server that offers no encryption', function (): void {
    ($this->try)(['port' => 1])->assertOk()->assertJson(['ok' => false, 'title' => 'The mail server couldn’t be reached']);

    $this->server = MailServerProcess::that('open');
    ($this->try)();
    expect($this->server->told())->not->toContain('AUTH');
});

it('keeps how the last test of what is saved went, and forgets it when the settings change', function (): void {
    $this->server = MailServerProcess::that('takes');
    ($this->try)()->assertJson(['ok' => true]);
    expect(app(SiteEmail::class)->lastTest())->toBeNull();

    ($this->save)()->assertSessionHasNoErrors();
    expect(app(SiteEmail::class)->lastTest())->toMatchArray(['worked' => true, 'to' => 'ada@example.org']);

    ($this->save)(['username' => 'someone-else'], null, 1)->assertSessionHasNoErrors();
    expect(app(SiteEmail::class)->lastTest())->toBeNull();
});

it('keeps the password encrypted, never shows it, and leaves it as it is when none is typed', function (): void {
    ($this->save)()->assertSessionHasNoErrors();
    ($this->save)(['from_address' => 'post@northwind.example'], null, 1)->assertSessionHasNoErrors();

    expect(app(SecretStore::class)->secret(SiteEmail::GROUP, 'password'))->toBe('a-key-of-theirs')
        ->and((string) DB::table('settings')->where('group_key', 'email')->value('secrets'))->not->toContain('a-key-of-theirs')
        ->and((string) json_encode(DB::table('settings_changes')->get()))->not->toContain('a-key-of-theirs');

    $page = $this->actingAs($this->admin)->get('/admin/settings/email')->assertOk()->assertInertia(fn (Assert $page) => $page->component('settings/email')
        ->where('held', true)->where('sends', true)->where('values.from_address', 'post@northwind.example')->where('domain', 'northwind.example')->where('siteName', 'Northwind Journal')->where('server', null));
    expect((string) $page->getContent())->not->toContain('a-key-of-theirs');
});

it('never gives the kept password to another server', function (): void {
    ($this->save)()->assertSessionHasNoErrors();

    ($this->try)(['host' => 'mail.elsewhere.example'], null)->assertUnprocessable()->assertJsonValidationErrors(['secrets.password' => 'The mail server changed, so type its password too.']);
    ($this->save)(['host' => 'mail.elsewhere.example'], null, 1)->assertSessionHasErrors(['secrets.password']);

    expect(app(SiteEmail::class)->server()?->host)->toBe('localhost');
});

it('says what is missing, under each box', function (): void {
    ($this->try)(['host' => 'not a host', 'port' => 'x', 'username' => ' ', 'from_address' => 'hello'], '')->assertUnprocessable()
        ->assertJsonValidationErrors(['values.host', 'values.port', 'values.username', 'secrets.password' => 'Fill this in.', 'values.from_address' => 'Give a whole email address, such as hello@northwind.example.']);
    ($this->try)(['service' => ''])->assertUnprocessable()->assertJsonValidationErrors(['values.service' => 'Choose your email service first.']);
    ($this->save)(['username' => ''])->assertSessionHasErrors(['values.username']);

    // What was typed goes back to the page, never the password.
    expect(json_encode(session()->all()))->not->toContain('a-key-of-theirs');
});

it('forgets it all when no service is chosen', function (): void {
    ($this->save)()->assertSessionHasNoErrors();
    ($this->save)(['service' => ''], null, 1)->assertSessionHasNoErrors();

    expect(app(SiteEmail::class)->sends())->toBeFalse()
        ->and(app(SecretStore::class)->secret(SiteEmail::GROUP, 'password'))->toBeNull();
});

it('is for whoever may set it up, after their password', function (): void {
    $editor = User::factory()->create()->assignRole('editor')->givePermissionTo('settings.general.manage');

    foreach ([['get', '/admin/settings/email'], ['put', '/admin/settings/email'], ['postJson', '/admin/settings/email/test']] as [$verb, $address]) {
        $this->actingAs($editor)->withSession($this->confirmed)->{$verb}($address)->assertForbidden();
    }

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->actingAs($this->admin)->withHeader('X-Teme-Ask-In-Place', '1')->put('/admin/settings/email', ['values' => ($this->values)(), 'secrets' => ['password' => 'x']])->assertStatus(423);
    expect(app(SiteEmail::class)->sends())->toBeFalse();
});

it('shows what the server’s own settings say, changes nothing there, and never the password', function (): void {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp' => ['transport' => 'smtp', 'url' => 'smtps://teme%40northwind.example:hidden-one@smtp.example.net:465'], 'mail.from' => ['address' => 'post@northwind.example', 'name' => null]]);

    $page = $this->actingAs($this->admin)->get('/admin/settings/email')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('server', ['mailer' => 'smtp', 'host' => 'smtp.example.net', 'port' => '465', 'username' => 'teme@northwind.example', 'name' => 'Northwind Journal', 'address' => 'post@northwind.example']));
    expect((string) $page->getContent())->not->toContain('hidden-one');

    ($this->save)()->assertSessionHasErrors(['values.service']);
    expect(fn () => app(SaveEmailSettings::class)->execute(new EmailSettingsInput([], null, 0, null)))->toThrow(Exception::class);
});

it('sends no test from a copy of the site', function (): void {
    SettingsGroupRecord::query()->updateOrCreate(['group_key' => SiteCopy::GROUP], ['overrides' => [SiteCopy::KEY => true], 'version' => 1]);

    ($this->try)()->assertOk()->assertJson(['ok' => false, 'title' => 'This is a copy of the site, so it sends no email']);
});

it('has the site’s status and Settings say when a live site can’t send email', function (): void {
    $card = fn (): ?array => collect($this->actingAs($this->admin)->get('/admin/settings')->viewData('page')['props']['cards'])->firstWhere('key', 'email')['state'];
    expect(app(EmailSetUp::class)->banner())->toBeNull()->and($card())->toBe(['tone' => 'danger', 'words' => 'Not set up']);

    app()->instance('env', 'production');
    expect(app(EmailSetUp::class)->banner())->level->toBe('error')->actionUrl->toBe(route('settings.email'));
    app()->instance('env', 'testing');

    ($this->save)()->assertSessionHasNoErrors();
    app()->instance('env', 'production');
    expect(app(EmailSetUp::class)->banner())->toBeNull();
    app()->instance('env', 'testing');
    expect($card())->toBe(['tone' => 'ok', 'words' => 'Set up']);
});

it('encrypts from the start on port 465, and asks for encryption on every other', function (): void {
    $secure = (new MailServer('smtp.example.net', 465, 'a', 'b'))->transport();
    $later = (new MailServer('smtp.example.net', 587, 'a', 'b'))->transport();

    expect($secure->getStream()->isTLS())->toBeTrue()
        ->and($later->getStream()->isTLS())->toBeFalse()
        ->and($later->isTlsRequired())->toBeTrue()
        ->and(collect(EmailServices::offered())->every(fn (array $service): bool => $service['usernameLabel'] !== '' && $service['passwordLabel'] !== ''))->toBeTrue();
});

<?php

declare(strict_types=1);

use App\Domain\Fediverse\Sockets\PluginSender;
use App\Domain\Plugins\Doors\PluginContentWriter;
use App\Domain\Plugins\Doors\PluginGateRules;
use App\Domain\Plugins\Doors\PluginRedirects;
use App\Domain\Plugins\Doors\PluginSecretStoreWrites;
use App\Domain\Plugins\Doors\PluginSecurityLines;
use App\Domain\Plugins\Doors\PluginSettingsWrites;
use App\Domain\Plugins\Doors\PluginSubmissions;
use App\Domain\Plugins\Doors\PluginTermWriter;
use App\Domain\Plugins\Doors\ReadingWindow;
use App\Domain\Security\SecurityLog;
use App\Domain\Site\Insertions\Scripts\PluginInlineScripts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Content\NewItem;
use Teme\Contracts\Content\Submission;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Security\GateRuleSet;

uses(RefreshDatabase::class);

it('refuses every write door while Teme is only reading a plugin, writing nothing', function (Closure $write): void {
    $before = DB::table('security_events')->count() + DB::table('redirects')->count() + DB::table('contents')->count();

    expect(fn () => app(ReadingWindow::class)->during($write))->toThrow(WriteRefused::class, 'only reading');
    expect(DB::table('security_events')->count() + DB::table('redirects')->count() + DB::table('contents')->count())->toBe($before)
        ->and(app(ReadingWindow::class)->isOpen())->toBeFalse();
})->with([
    'content' => [fn () => (new PluginContentWriter('sharely'))->create(new NewItem('post', 'A title', []), '1')],
    'a submission' => [fn () => (new PluginSubmissions('sharely'))->submit(new Submission('post', 'A title', []))],
    'redirects' => [fn () => (new PluginRedirects('sharely'))->add('/old', '/new')],
    'terms' => [fn () => (new PluginTermWriter('tests/sharely', 'sharely'))->create('category', 'News')],
    'settings' => [fn () => (new PluginSettingsWrites('sharely'))->write(['mode' => 'on'], '1')],
    'secrets' => [fn () => (new PluginSecretStoreWrites('sharely'))->put('token', 'secret', '1')],
    'the security log' => [fn () => (new PluginSecurityLines('sharely', ['probe' => 'Probe'], app(SecurityLog::class)))->write('probe', 'A probe')],
    'gate rules' => [fn () => (new PluginGateRules('sharely'))->publish(new GateRuleSet(deny: ['203.0.113.7']))],
    'inline scripts' => [fn () => (new PluginInlineScripts('sharely'))->request('hello', 'console.log(1)')],
    'the fediverse' => [fn () => (new PluginSender('tests/sharely'))->send('Note', ['content' => 'Hi'])],
]);

it('lets the doors write again once the read ends, however it ends', function (): void {
    $window = app(ReadingWindow::class);

    expect(fn () => $window->during(fn () => throw new RuntimeException('the plugin failed')))->toThrow(RuntimeException::class);
    expect($window->isOpen())->toBeFalse();

    $window->during(fn () => $window->during(fn () => null));
    expect($window->isOpen())->toBeFalse();
});

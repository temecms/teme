<?php

declare(strict_types=1);

use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Site\Insertions\Operations\AllowPluginWebsite;
use App\Domain\Site\Insertions\Operations\ApprovePluginScript;
use App\Domain\Site\Insertions\Operations\Input\AllowPluginWebsiteInput;
use App\Domain\Site\Insertions\Operations\Input\ApprovePluginScriptInput;
use App\Domain\Site\Insertions\Operations\Input\RequestPluginScriptInput;
use App\Domain\Site\Insertions\Operations\RequestPluginScript;
use App\Domain\Site\Insertions\Scripts\PluginScript;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Pest\Browser\Playwright\Playwright;
use Teme\Contracts\Insertions\PageInsertion;
use Teme\Contracts\Insertions\PagePosition;
use Tests\Fixtures\Plugins\Billboard\Billboard;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; a real browser needs core's built styles.
    $this->withVite();
    $this->seed(RoleSeeder::class);
    PluginFixtures::use('billboard');
    config(['teme.theme_paths' => [], 'teme.public_csp' => 'enforce']);
    themeActivate('default');
    app()->instance(Elevation::class, new OperatorElevation);

    // Each request starts afresh, as on a real server (CommentsScriptTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $manifest = app(PluginRegistry::class)->all()['tests/billboard']->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/billboard', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
    app(PluginLoader::class)->load();
    Billboard::reset();

    // An ad whose approved script draws a frame at run time from a website its markup never names. The
    // host is reserved never to resolve (RFC 6761), so no request leaves the machine.
    $script = "var f = document.createElement('iframe'); f.src = 'https://' + 'show.adnet.invalid/f'; document.body.append(f);";
    Billboard::$gives = [new PageInsertion('billboard.bottom', PagePosition::bodyEnd(), "<div data-test=\"ad\"><script>{$script}</script></div>")];
    $this->admin = User::factory()->create()->assignRole('administrator');
    app(RequestPluginScript::class)->execute(new RequestPluginScriptInput('billboard', 'Ad: Code', $script, (string) $this->admin->id));
    app(ApprovePluginScript::class)->execute(new ApprovePluginScriptInput((string) PluginScript::query()->value('id'), (string) $this->admin->id));

    // The browser's own record of what the enforced policy blocked, once the page is parsed: until
    // $expected reports are in, or the plugin's timeout, then a short settle for any more.
    $this->blocked = function (mixed $page, int $expected): array {
        $timeout = Playwright::timeout();
        cmWaitUntil($page, "document.readyState !== 'loading'");

        return $page->script(<<<JS
            async () => {
                const seen = [];
                const observer = new ReportingObserver((reports) => seen.push(...reports), { types: ['csp-violation'], buffered: true });
                observer.observe();
                const until = Date.now() + {$timeout};
                while (seen.length < {$expected} && Date.now() < until) {
                    await new Promise((resolve) => setTimeout(resolve, 50));
                }
                await new Promise((resolve) => setTimeout(resolve, 300));
                seen.push(...observer.takeRecords());
                observer.disconnect();
                return seen.map((report) => report.body.effectiveDirective + ' ' + report.body.blockedURL);
            }
            JS);
    };
});

afterEach(function (): void {
    Billboard::reset();
    PluginFixtures::forget();
});

it('blocks a frame an ad draws at run time from a website nobody allowed, and lets it load once the site owner allows it', function (): void {
    $page = visit('/');

    expect(($this->blocked)($page, 1))->toBe(['frame-src https://show.adnet.invalid']);

    // The page's request forgot the scoped elevation; the operator's own stands in again.
    app()->instance(Elevation::class, new OperatorElevation);
    app(AllowPluginWebsite::class)->execute(new AllowPluginWebsiteInput('billboard', 'frame', 'show.adnet.invalid', (string) $this->admin->id));
    $page = visit('/');

    expect(($this->blocked)($page, 0))->toBe([]);
});

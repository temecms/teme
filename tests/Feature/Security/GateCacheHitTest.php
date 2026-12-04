<?php

declare(strict_types=1);

use App\Domain\Security\Gates\GateFile;
use App\Domain\Security\Gates\GateRuleSets;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Teme\Contracts\Security\GateRuleSet;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->freezeSecond();
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    $this->author = User::factory()->create(['name' => 'Jane Doe'])->assignRole('author');
    $this->folder = cacheOn();
    $this->gates = sys_get_temp_dir().'/teme-gates-'.getmypid().'-'.uniqid();
    // The database store is no fast counter: a rate rule is then not counted, rather than costing a query a request.
    config(['teme.gates.path' => $this->gates, 'teme.gates.enabled' => true, 'cache.default' => 'database', 'teme.gates.rate_store' => null, 'teme.gates.apcu' => false]);

    $this->from = function (string $address, string $uri): TestResponse {
        $request = Request::create($uri, 'GET', server: ['REMOTE_ADDR' => $address]);

        return TestResponse::fromBaseResponse(app(HttpKernel::class)->handle($request), $request);
    };
});

afterEach(function (): void {
    cacheOff($this->folder);
    File::deleteDirectory($this->gates);
});

it('answers a stored page with no query while rules are checked, and refuses a denied visitor before the page cache', function (): void {
    GateFile::write(['gatekeeper' => GateRuleSets::compile(GateRuleSets::read(new GateRuleSet(
        deny: ['203.0.113.0/24'],
        countries: ['XX'],
        agents: ['badbot'],
        paths: ['/xmlrpc.php'],
        perMinute: 600,
    )), null)]);

    pageArticle($this->author, 'Big story');
    ($this->from)('198.51.100.23', '/big-story/')->assertHeader('X-Teme-Cache', 'MISS');

    DB::enableQueryLog();
    ($this->from)('198.51.100.23', '/big-story/')->assertHeader('X-Teme-Cache', 'HIT');

    expect(DB::getQueryLog())->toBe([]);

    DB::disableQueryLog();
    ($this->from)('203.0.113.7', '/big-story/')->assertStatus(403)->assertHeaderMissing('X-Teme-Cache');
});

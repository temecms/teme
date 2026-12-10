<?php

/**
 * The approval block core draws for a plugin's AI proposals when a plugin's own
 * area holds a block of type `proposals`, in a real browser (issue 1087): the
 * person's proposals show there, and Use and Discard work.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Ai\Agent\PendingProposal;
use App\Domain\Ai\Agent\ToolCallRecord;
use App\Domain\Ai\AiOutcome;
use App\Domain\Ai\AiSubjectType;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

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

    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PlacardArea::reset();

    // The fixture's overview page gains a block of type `proposals`.
    $manifest = PluginFixtures::manifest('placard');
    $contributes = $manifest['contributes'];
    $contributes['area']['pages'][0]['blocks'][] = ['type' => 'proposals', 'id' => 'approvals'];
    $folder = PluginFixtures::copy('placard', ['contributes' => $contributes]);
    PluginFixtures::use($folder);

    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();

    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    $this->actingAs($this->admin)->get('/admin/plugin/placard')->assertOk();
    $this->item = aiDraft($this->admin, 'The harbour opens at nine.');

    // A run of the plugin that proposed a new title for the item; returns the proposal's ID.
    $this->propose = function (string $title = 'Harbour opening times'): string {
        $id = strtolower((string) Str::ulid());
        $base = ContentRevision::query()->findOrFail($this->item->working_revision_id);

        actvRow($this->admin, [
            'subjectType' => AiSubjectType::None, 'subjectId' => null, 'outcome' => AiOutcome::Answered, 'variant' => null, 'task' => 'assist',
            'plugin' => 'placard', 'rounds' => 2, 'stop' => 'finished',
            'toolCalls' => [new ToolCallRecord(1, 1, 'content.propose_change', 'proposed', $this->item->id, null, null, $id)],
            'proposals' => [new PendingProposal($id, 'change', $this->item->type, $this->item->id, (string) $this->item->working_revision_id, ['title' => $title, 'document' => (array) $base->document, 'fields' => (array) $base->fields, 'terms' => (array) $base->terms], ['title' => $title, 'parts' => ['title'], 'words' => 3])],
        ]);

        return $id;
    };
    $this->state = fn (string $id): string => (string) DB::table('ai_proposals')->where('id', $id)->value('state');
    $this->open = function (): mixed {
        $page = cmNavigate(cmSignIn($this->admin)->resize(1440, 900), '/admin/plugin/placard');
        cmWaitUntil($page, 'document.querySelector(\'[data-test="proposals-block"]\') !== null && document.querySelector(\'[data-test="proposals-skeleton"]\') === null');

        return $page;
    };
});

afterEach(function (): void {
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('shows a person\'s proposals in an area block of type proposals', function (): void {
    ($this->propose)();

    $page = ($this->open)();

    $page->assertSee('Proposals')
        ->assertSee('1 waiting')
        ->assertSee('Waiting for you')
        ->assertSee('Harbour opening times')
        ->assertSee('Written by AI, through Placard, for you');
});

it('saves a change as a new revision when it is used in the area block', function (): void {
    $id = ($this->propose)();

    $page = ($this->open)();
    cmClick($page, '[data-test="proposal-use"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="proposal-state"]\')?.innerText.includes("Used")');

    expect(($this->state)($id))->toBe('used')
        ->and(Content::query()->findOrFail($this->item->id)->title)->toBe('Harbour opening times');
});

it('puts a proposal aside in the area block, and Undo keeps it waiting', function (): void {
    $id = ($this->propose)();
    $page = ($this->open)();

    cmClick($page, '[data-test="proposal-discard"]');
    cmWaitUntil($page, 'document.body.innerText.includes("Proposal discarded.")');
    cmClick($page, 'text="Undo"');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="proposal"]\') !== null');

    expect(($this->state)($id))->toBe('waiting');

    cmClick($page, '[data-test="proposal-discard"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="proposal-state"]\')?.innerText.includes("Discarded")');

    expect(($this->state)($id))->toBe('discarded')
        ->and(Content::query()->findOrFail($this->item->id)->title)->toBe($this->item->title);
});

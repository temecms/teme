<?php

declare(strict_types=1);

use App\Domain\Ai\Models\AiActivity;
use App\Domain\Plugins\Doors\CurrentJobActor;
use App\Domain\Plugins\Seams\PluginServices;
use App\Domain\Support\Security\JobActor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\AssertionFailedError;
use Teme\Contracts\Ai\AiAsk;
use Teme\Contracts\Ai\AiRefused;
use Teme\Contracts\Ai\SiteAi;
use Teme\Testing\InteractsWithTeme;
use Teme\Testing\JobRun;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Scribe\AskHandler;

uses(RefreshDatabase::class, InteractsWithTeme::class);

beforeEach(fn () => config(['teme.version' => PluginFixtures::TEME]));

afterEach(fn () => PluginFixtures::forget());

/** The AI door the scribe plugin is given. */
function kitAi(): SiteAi
{
    return app(PluginServices::class)->for('tests/scribe', 'scribe', ['ai', 'jobs'], [])[SiteAi::class];
}

it('answers a job that asks the AI, whether the plugin is enabled before or after, and records what was asked', function (bool $first): void {
    $scribe = $this->plugin(PluginFixtures::path('scribe'));
    $admin = $this->person('administrator');

    if ($first) {
        $scribe->enable($admin);
    }

    $ai = $this->ai()->answer('article', 'An article about ferries.');

    if (! $first) {
        $scribe->enable($admin);
    }

    AskHandler::$last = null;
    $run = $scribe->runJob('write', ['person' => (string) $admin->id, 'brief' => 'Ferries < "boats" & more']);

    expect($run->state)->toBe(JobRun::FINISHED, (string) $run->message)
        ->and(AskHandler::$last?->text)->toBe('An article about ferries.')
        ->and($ai->asked('titles'))->toBe([])
        ->and($ai->asked('article'))->toHaveCount(1)
        ->and($ai->asked()[0])->toMatchObject([
            'task' => 'article', 'plugin' => 'scribe', 'instructions' => 'Write about the brief.',
            'inputs' => ['brief' => 'Ferries < "boats" & more'], 'personId' => (string) $admin->id, 'itemId' => null,
        ])
        ->and(AiActivity::query()->where('plugin', 'scribe')->count())->toBe(1);
})->with([true, false]);

it('answers data for a schema, and fails with the reason a service gives', function (): void {
    $admin = $this->person('administrator');
    $this->plugin(PluginFixtures::path('scribe'))->enable($admin);
    app(CurrentJobActor::class)->set(JobActor::person((string) $admin->id));
    $item = $this->publish('Harbour news');
    $ai = $this->ai()->answer('titles', data: ['titles' => ['One', 'Two']]);
    $ask = new AiAsk('titles', 'Suggest.', ['draft' => 'Words'], ['type' => 'object'], 500, itemId: $item->id);

    expect(kitAi()->ask($ask, (string) $admin->id)->data)->toBe(['titles' => ['One', 'Two']])
        ->and($ai->asked()[0]->itemId)->toBe($item->id)
        ->and($ai->asked()[0]->schema)->toBe(['type' => 'object']);

    $ai->refuse('titles', 'rate-limited');

    try {
        kitAi()->ask($ask, (string) $admin->id);
        $this->fail('It wasn’t refused.');
    } catch (AiRefused $refused) {
        expect($refused->reason)->toBe('rate-limited');
    }

    expect($ai->asked('titles'))->toHaveCount(2);
});

it('leaves the door’s own checks in place: a task with no answer has no model, and one it doesn’t declare is refused', function (): void {
    $admin = $this->person('administrator');
    $this->plugin(PluginFixtures::path('scribe'))->enable($admin);
    app(CurrentJobActor::class)->set(JobActor::person((string) $admin->id));
    $ai = $this->ai()->answer('article', 'Words')->answer('poem', 'Words');

    expect(kitAi()->standing('article')->available)->toBeTrue()
        ->and(kitAi()->standing('titles')->reason)->toBe('no-model')
        ->and(kitAi()->standing('poem')->reason)->toBe('no-task')
        ->and(fn () => kitAi()->ask(new AiAsk('article', 'Write.', ['brief' => 'x']), (string) $this->person('author')->id))->toThrow(AiRefused::class);

    $ai->assertNothingAsked();
});

it('says which reasons are the service’s to give', function (): void {
    expect(fn () => $this->ai()->refuse('article', 'no-permission'))->toThrow(AssertionFailedError::class, 'isn\'t a reason the AI service gives');
});

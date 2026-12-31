<?php

/**
 * The Stackstead driver against Stackstead's deploy API answered in memory: what it sends, what it remembers, and how
 * it reads each answer into Teme's own words.
 *
 * @package Teme
 * @since   1.13.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Teme\Contracts\Updates\DeploymentState;
use Teme\Contracts\Updates\PlatformRefused;
use Teme\Contracts\Updates\PlatformUnreadable;
use Teme\Contracts\Updates\Start;
use Teme\UpdaterStackstead\DeploymentMemory;
use Teme\UpdaterStackstead\Tests\Support\FakeStacksteadService;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->stackstead = ssStackstead();
    /** @var list<array{undo: ?string, calls: int}> each began(), with how many deploys had been asked for by then */
    $this->began = [];
});

afterEach(function (): void {
    ssServerToken(null);
});

/**
 * A first ask for a release, or a repeat ask, that notes in the test when the driver says it began.
 */
function ssStart(object $test, string $version = '1.13.0', bool $again = false): Start
{
    return new Start($version, "Teme {$version}", '1.12.0', $again, onBegan: function (?string $undo) use ($test): void {
        $test->began[] = ['undo' => $undo, 'calls' => count($test->stackstead->calls)];
    });
}

it('is the driver TEME_UPDATER_PLATFORM=stackstead picks, named for people, with the deploy token as its one setting', function (): void {
    $settings = ssDriver()->settings();

    expect(ssDriver()->name())->toBe('Stackstead')
        ->and(array_map(fn ($setting): string => $setting->key, $settings))->toBe(['stackstead_token'])
        ->and($settings[0]->label)->toBe('Stackstead deploy token')
        ->and($settings[0]->env)->toBe('TEME_STACKSTEAD_TOKEN');
});

it('says it began, then posts the tag without waiting, with the title, and remembers the deployment before it returns', function (): void {
    ssDriver()->start(ssStart($this));

    $posts = Http::recorded(fn (Request $request): bool => $request->method() === 'POST');

    expect($this->began)->toBe([['undo' => null, 'calls' => 0]])
        ->and($this->stackstead->calls)->toBe(['deploy 1.13.0 (Teme 1.13.0)'])
        ->and($posts)->toHaveCount(1)
        ->and($posts[0][0]->url())->toBe(FakeStacksteadService::URL.'/api/v1/deploy?wait=false')
        ->and($posts[0][0]->data())->toBe(['tag' => '1.13.0'])
        ->and($posts[0][0]->header('Authorization'))->toBe(['Bearer '.FakeStacksteadService::TOKEN])
        ->and($posts[0][0]->header('X-Stackstead-CI-Run'))->toBe(['Teme 1.13.0'])
        ->and(DB::table(DeploymentMemory::TABLE)->pluck('deployment_id')->all())->toBe(['dep_1'])
        ->and(DB::table(DeploymentMemory::TABLE)->value('tag'))->toBe('1.13.0');
});

it('switches back by posting the old tag, without saying it began again, and then reads that deployment', function (): void {
    ssDriver()->start(ssStart($this));
    ssDriver()->start(new Start('1.12.0', 'Teme 1.12.0, switched back', '1.13.0', again: true));

    expect($this->stackstead->calls)->toBe(['deploy 1.13.0 (Teme 1.13.0)', 'deploy 1.12.0 (Teme 1.12.0, switched back)'])
        ->and(Http::recorded(fn (Request $request): bool => $request->method() === 'POST')[1][0]->data())->toBe(['tag' => '1.12.0'])
        ->and($this->began)->toHaveCount(1)
        ->and(ssDriver()->deployment()?->id)->toBe('dep_2');
});

it('reads the deployment it remembered, and none before it started one', function (): void {
    expect(ssDriver()->deployment())->toBeNull();
    Http::assertNothingSent();

    ssDriver()->start(ssStart($this));
    $deployment = ssDriver()->deployment();

    expect($deployment)->not->toBeNull()
        ->and($deployment?->id)->toBe('dep_1')
        ->and($deployment?->state)->toBe(DeploymentState::Succeeded)
        ->and($deployment?->reason)->toBeNull()
        ->and($deployment?->startedAt->format(DATE_ATOM))->toBe('2026-12-04T10:00:00+00:00')
        ->and($deployment?->finishedAt?->format(DATE_ATOM))->toBe('2026-12-04T10:02:00+00:00');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->url() === FakeStacksteadService::URL.'/api/v1/deploy/dep_1');
});

it('maps every status Stackstead gives onto Teme’s states', function (string $status, DeploymentState $state): void {
    ssDriver()->start(ssStart($this));
    $this->stackstead->settle($status);

    expect(ssDriver()->deployment()?->state)->toBe($state);
})->with([
    'queued' => ['queued', DeploymentState::Queued],
    'running' => ['running', DeploymentState::Running],
    'waiting' => ['waiting', DeploymentState::Waiting],
    'succeeded' => ['succeeded', DeploymentState::Succeeded],
    'failed' => ['failed', DeploymentState::Failed],
    'cancelled' => ['cancelled', DeploymentState::Cancelled],
]);

it('gives a failure Teme’s own reason, with neither the token nor Stackstead’s words', function (): void {
    ssDriver()->start(ssStart($this));
    $this->stackstead->settle('failed');
    $reason = ssDriver()->deployment()?->reason;

    expect($reason)->toBe('Stackstead’s deployment of this release failed. Its log is on the deploy group in Stackstead.');
    ssAssertClean($reason);
});

it('can’t read the deployment when Stackstead refuses the token, has lost it, fails, or doesn’t answer in time', function (Closure $break, string $sentence): void {
    ssDriver()->start(ssStart($this));
    $break($this->stackstead);

    try {
        ssDriver()->deployment();
        test()->fail('The deployment was read.');
    } catch (PlatformUnreadable $unreadable) {
        expect($unreadable->getMessage())->toBe($sentence);
        ssAssertClean($unreadable->getMessage());
    }
})->with([
    'a refused token' => [function (FakeStacksteadService $stackstead): void {
        $stackstead->readStatus = 401;
    }, 'Stackstead refused the deploy token while Teme read the deployment.'],
    'a lost deployment' => [function (FakeStacksteadService $stackstead): void {
        $stackstead->readStatus = 404;
    }, 'Stackstead no longer has the deployment Teme started.'],
    'a server error' => [function (FakeStacksteadService $stackstead): void {
        $stackstead->readStatus = 502;
    }, 'Stackstead answered 502 when Teme read the deployment.'],
]);

it('can’t read the deployment when Stackstead doesn’t answer in time, repeating nothing the transport wrote', function (): void {
    ssDriver()->start(ssStart($this));
    $this->stackstead->unreachable = true;

    try {
        ssDriver()->deployment();
        test()->fail('The deployment was read.');
    } catch (PlatformUnreadable $unreadable) {
        ssAssertClean($unreadable->getMessage());
    }
});

it('refuses plainly, from the status and the error code alone, when Stackstead refuses the deploy', function (int $status, string $code, string $sentence): void {
    $this->stackstead->refuseDeploy = [$status, $code];

    try {
        ssDriver()->start(ssStart($this));
        test()->fail('The deploy was not refused.');
    } catch (PlatformRefused $refused) {
        expect($refused->asked)->toBeFalse()
            ->and($refused->getMessage())->toBe($sentence);
        ssAssertClean($refused->getMessage());
    }

    expect(DB::table(DeploymentMemory::TABLE)->count())->toBe(0);
})->with([
    'a refused token' => [401, 'unauthorized', 'Stackstead refused the deploy token: the token is wrong or was removed. Paste a new one in Settings › Updates.'],
    'a part built from Git' => [409, 'builds_from_git', 'A part of this site builds from Git on Stackstead, so the update can’t change it.'],
    'a missing image' => [409, 'image_missing', 'Stackstead can’t find Teme 1.13.0’s image, so nothing was changed.'],
    'a refused tag, or a deploy already running' => [422, 'invalid', 'Stackstead refused to deploy Teme 1.13.0. Another deploy of the group may still be running: wait for it to end, then update again.'],
    'a missing group' => [404, 'not_found', 'Stackstead can’t find the deploy group this token was made for.'],
    'a token that may not deploy' => [403, 'forbidden', 'Stackstead says this token may not deploy. Paste a deploy token made for the deploy group in Settings › Updates.'],
    'a deploy already running' => [409, 'deploy_running', 'Stackstead is already running a deploy of this site. Wait for it to end, then update again.'],
    'a deploy that needs approval' => [409, 'needs_approval', 'Stackstead needs someone to approve deploys of this group in its dashboard, so nothing was changed.'],
    'a conflict Teme doesn’t know' => [409, 'locked', 'Stackstead refused to deploy Teme 1.13.0; it answered 409.'],
]);

it('asks once more when nothing answers, and follows the deploy the first ask had started (issue 904)', function (): void {
    $this->stackstead->dropDeploy = true;

    ssDriver()->start(ssStart($this));

    expect($this->stackstead->calls)->toHaveCount(2)
        ->and($this->stackstead->deployments)->toHaveCount(1)
        ->and(ssDriver()->deployment()?->id)->toBe('dep_1');
});

it('says the update may still go live when a deploy still running refuses the switch back (issue 904)', function (): void {
    $this->stackstead->running = 'dep_9';

    expect(fn () => ssDriver()->start(ssStart($this, again: true)))
        ->toThrow(PlatformRefused::class, 'Stackstead is still running another deploy, so Teme 1.13.0 wasn’t put back. The update may still go live: check Deployments in Stackstead.');
});

it('refuses after asking when Stackstead fails, or gives no answer, once the deploy was asked for', function (Closure $break, string $sentence): void {
    $break($this->stackstead);

    try {
        ssDriver()->start(ssStart($this));
        test()->fail('The deploy was not refused.');
    } catch (PlatformRefused $refused) {
        expect($refused->asked)->toBeTrue()
            ->and($refused->getMessage())->toBe($sentence)
            ->and($this->began)->toHaveCount(1);
        ssAssertClean($refused->getMessage());
    }
})->with([
    'a server error' => [function (FakeStacksteadService $stackstead): void {
        $stackstead->refuseDeploy = [503, 'unavailable'];
    }, 'Stackstead answered 503 to the ask to deploy Teme 1.13.0, so it may have started it.'],
    'another server error' => [function (FakeStacksteadService $stackstead): void {
        $stackstead->refuseDeploy = [500, 'internal'];
    }, 'Stackstead answered 500 to the ask to deploy Teme 1.13.0, so it may have started it.'],
    'no answer at all' => [function (FakeStacksteadService $stackstead): void {
        $stackstead->down = true;
    }, 'Stackstead didn’t answer the ask to deploy Teme 1.13.0, so it may have started it.'],
]);

it('refuses before it began, asking nothing, without an address or a token', function (Closure $unset, string $sentence): void {
    $unset();

    try {
        ssDriver()->start(ssStart($this));
        test()->fail('The deploy was not refused.');
    } catch (PlatformRefused $refused) {
        expect($refused->asked)->toBeFalse()
            ->and($refused->getMessage())->toBe($sentence);
    }

    expect($this->began)->toBe([])
        ->and(ssDriver()->check())->toBe($sentence);
    Http::assertNothingSent();
})->with([
    'no address' => [function (): void {
        config(['teme.updater.stackstead.url' => null]);
    }, 'TEME_STACKSTEAD_URL must be set to your Stackstead’s address, starting with https://, or http:// to a name without a dot on Docker’s own network.'],
    'a plain address on the internet' => [function (): void {
        config(['teme.updater.stackstead.url' => 'http://stackstead.example.org']);
    }, 'TEME_STACKSTEAD_URL must be set to your Stackstead’s address, starting with https://, or http:// to a name without a dot on Docker’s own network.'],
    'no token' => [function (): void {
        ssServerToken(null);
    }, 'Teme has no Stackstead deploy token. Paste one in Settings › Updates.'],
]);

it('checks the address and the token without deploying anything', function (?array $whoami, bool $down, ?string $sentence): void {
    if ($whoami !== null) {
        $this->stackstead->whoami = $whoami;
    }

    $this->stackstead->down = $down;
    $answer = ssDriver()->check();

    expect($answer)->toBe($sentence)
        ->and($this->stackstead->calls)->toBe([]);
    ssAssertClean($answer);

    if (! $down) {
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->url() === FakeStacksteadService::URL.'/api/v1/whoami');
    }
})->with([
    'a deploy token for a group' => [null, false, null],
    'a token that is wrong or was removed' => [[401, FakeStacksteadService::body('unauthorized', 'bad token '.FakeStacksteadService::TOKEN)], false, 'Stackstead refused the deploy token: the token is wrong or was removed. Paste a new one in Settings › Updates.'],
    'a token of another scope' => [[200, ['scope' => 'read', 'targetId' => 'grp_teme']], false, 'This token can’t deploy. Paste a deploy token made for the deploy group in Settings › Updates.'],
    'a deploy token with no group' => [[200, ['scope' => 'deploy', 'targetId' => null]], false, 'This token can’t deploy. Paste a deploy token made for the deploy group in Settings › Updates.'],
    'an address where Stackstead can’t be reached' => [null, true, 'Teme can’t reach Stackstead at that address. Check TEME_STACKSTEAD_URL.'],
]);

it('reads the token from Settings › Updates, and from the server’s environment, which wins, and never keeps it in configuration', function (): void {
    ssServerToken(null);
    ssStoredToken(FakeStacksteadService::TOKEN);

    expect(ssDriver()->check())->toBeNull();

    ssStoredToken('ssd_an_old_token');

    expect(ssDriver()->check())->toBe('Stackstead refused the deploy token: the token is wrong or was removed. Paste a new one in Settings › Updates.');

    ssServerToken(FakeStacksteadService::TOKEN);

    expect(ssDriver()->check())->toBeNull()
        ->and((string) json_encode(config('teme.updater')))->not->toContain(FakeStacksteadService::TOKEN);
});

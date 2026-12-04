<?php

/**
 * The Stackstead driver against Stackstead's deploy API answered in memory: what it sends, what it remembers, and how
 * it reads each answer into Teme's own words.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\UpdaterStackstead\Tests;

use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Teme\Contracts\Updates\DeploymentState;
use Teme\Contracts\Updates\PlatformRefused;
use Teme\Contracts\Updates\PlatformUnreadable;
use Teme\Contracts\Updates\Start;
use Teme\UpdaterStackstead\DeploymentMemory;
use Teme\UpdaterStackstead\Tests\Support\FakeStacksteadService;
use Teme\UpdaterStackstead\Tests\Support\StacksteadTestCase;

require_once __DIR__.'/Support/StacksteadTestCase.php';

final class StacksteadDriverTest extends StacksteadTestCase
{
    /** @var list<array{undo: ?string, calls: int}> each began(), with how many deploys had been asked for by then */
    private array $began = [];

    /**
     * A first ask for a release, or a repeat ask, that notes when the driver says it began.
     */
    private function start(string $version = '1.13.0', bool $again = false): Start
    {
        return new Start($version, "Teme {$version}", '1.12.0', $again, onBegan: function (?string $undo): void {
            $this->began[] = ['undo' => $undo, 'calls' => count($this->stackstead->calls)];
        });
    }

    #[TestDox('is the driver TEME_UPDATER_PLATFORM=stackstead picks, named for people, with the deploy token as its one setting')]
    public function test_it_is_the_driver_stackstead_picks_with_the_deploy_token_as_its_one_setting(): void
    {
        $settings = $this->driver()->settings();

        $this->assertSame('Stackstead', $this->driver()->name());
        $this->assertSame(['stackstead_token'], array_map(fn ($setting): string => $setting->key, $settings));
        $this->assertSame('Stackstead deploy token', $settings[0]->label);
        $this->assertSame('TEME_STACKSTEAD_TOKEN', $settings[0]->env);
    }

    #[TestDox('says it began, then posts the tag without waiting, with the title, and remembers the deployment before it returns')]
    public function test_it_says_it_began_then_posts_the_tag_without_waiting_and_remembers_the_deployment(): void
    {
        $this->driver()->start($this->start());

        $posts = Http::recorded(fn (Request $request): bool => $request->method() === 'POST');

        $this->assertSame([['undo' => null, 'calls' => 0]], $this->began);
        $this->assertSame(['deploy 1.13.0 (Teme 1.13.0)'], $this->stackstead->calls);
        $this->assertCount(1, $posts);
        $this->assertSame(FakeStacksteadService::URL.'/api/v1/deploy?wait=false', $posts[0][0]->url());
        $this->assertSame(['tag' => '1.13.0'], $posts[0][0]->data());
        $this->assertSame(['Bearer '.FakeStacksteadService::TOKEN], $posts[0][0]->header('Authorization'));
        $this->assertSame(['Teme 1.13.0'], $posts[0][0]->header('X-Stackstead-CI-Run'));
        $this->assertSame(['dep_1'], DB::table(DeploymentMemory::TABLE)->pluck('deployment_id')->all());
        $this->assertSame('1.13.0', DB::table(DeploymentMemory::TABLE)->value('tag'));
    }

    #[TestDox('switches back by posting the old tag, without saying it began again, and then reads that deployment')]
    public function test_it_switches_back_by_posting_the_old_tag(): void
    {
        $this->driver()->start($this->start());
        $this->driver()->start(new Start('1.12.0', 'Teme 1.12.0, switched back', '1.13.0', again: true));

        $this->assertSame(['deploy 1.13.0 (Teme 1.13.0)', 'deploy 1.12.0 (Teme 1.12.0, switched back)'], $this->stackstead->calls);
        $this->assertSame(['tag' => '1.12.0'], Http::recorded(fn (Request $request): bool => $request->method() === 'POST')[1][0]->data());
        $this->assertCount(1, $this->began);
        $this->assertSame('dep_2', $this->driver()->deployment()?->id);
    }

    #[TestDox('reads the deployment it remembered, and none before it started one')]
    public function test_it_reads_the_deployment_it_remembered_and_none_before(): void
    {
        $this->assertNull($this->driver()->deployment());
        Http::assertNothingSent();

        $this->driver()->start($this->start());
        $deployment = $this->driver()->deployment();

        $this->assertNotNull($deployment);
        $this->assertSame('dep_1', $deployment->id);
        $this->assertSame(DeploymentState::Succeeded, $deployment->state);
        $this->assertNull($deployment->reason);
        $this->assertSame('2026-12-04T10:00:00+00:00', $deployment->startedAt->format(DATE_ATOM));
        $this->assertSame('2026-12-04T10:02:00+00:00', $deployment->finishedAt?->format(DATE_ATOM));
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->url() === FakeStacksteadService::URL.'/api/v1/deploy/dep_1');
    }

    /**
     * @return array<string, array{0: string, 1: DeploymentState}>
     */
    public static function statuses(): array
    {
        return [
            'queued' => ['queued', DeploymentState::Queued],
            'running' => ['running', DeploymentState::Running],
            'waiting' => ['waiting', DeploymentState::Waiting],
            'succeeded' => ['succeeded', DeploymentState::Succeeded],
            'failed' => ['failed', DeploymentState::Failed],
            'cancelled' => ['cancelled', DeploymentState::Cancelled],
        ];
    }

    #[TestDox('maps every status Stackstead gives onto Teme’s states')]
    #[DataProvider('statuses')]
    public function test_it_maps_every_status_onto_teme_states(string $status, DeploymentState $state): void
    {
        $this->driver()->start($this->start());
        $this->stackstead->settle($status);

        $this->assertSame($state, $this->driver()->deployment()?->state);
    }

    #[TestDox('gives a failure Teme’s own reason, with neither the token nor Stackstead’s words')]
    public function test_it_gives_a_failure_teme_own_reason(): void
    {
        $this->driver()->start($this->start());
        $this->stackstead->settle('failed');
        $reason = $this->driver()->deployment()?->reason;

        $this->assertSame('Stackstead’s deployment of this release failed. Its log is on the deploy group in Stackstead.', $reason);
        $this->assertClean($reason);
    }

    /**
     * @return array<string, array{0: Closure(FakeStacksteadService): void, 1: string|null}>
     */
    public static function unreadableReads(): array
    {
        return [
            'a refused token' => [function (FakeStacksteadService $stackstead): void {
                $stackstead->readStatus = 401;
            }, 'Stackstead refused the deploy token while Teme read the deployment.'],
            'a lost deployment' => [function (FakeStacksteadService $stackstead): void {
                $stackstead->readStatus = 404;
            }, 'Stackstead no longer has the deployment Teme started.'],
            'a server error' => [function (FakeStacksteadService $stackstead): void {
                $stackstead->readStatus = 502;
            }, 'Stackstead answered 502 when Teme read the deployment.'],
            'no answer in time' => [function (FakeStacksteadService $stackstead): void {
                $stackstead->unreachable = true;
            }, null],
        ];
    }

    /**
     * @param  Closure(FakeStacksteadService): void  $break
     */
    #[TestDox('can’t read the deployment when Stackstead refuses the token, has lost it, or doesn’t answer in time')]
    #[DataProvider('unreadableReads')]
    public function test_it_cant_read_the_deployment_when_stackstead_refuses_loses_or_doesnt_answer(Closure $break, ?string $sentence): void
    {
        $this->driver()->start($this->start());
        $break($this->stackstead);

        try {
            $this->driver()->deployment();
            $this->fail('The deployment was read.');
        } catch (PlatformUnreadable $unreadable) {
            if ($sentence !== null) {
                $this->assertSame($sentence, $unreadable->getMessage());
            }

            $this->assertClean($unreadable->getMessage());
        }
    }

    /**
     * @return array<string, array{0: int, 1: string, 2: string}>
     */
    public static function plainRefusals(): array
    {
        return [
            'a refused token' => [401, 'unauthorized', 'Stackstead refused the deploy token: the token is wrong or was removed. Paste a new one in Settings › Updates.'],
            'a part built from Git' => [409, 'builds_from_git', 'A part of this site builds from Git on Stackstead, so the update can’t change it.'],
            'a missing image' => [409, 'image_missing', 'Stackstead can’t find Teme 1.13.0’s image, so nothing was changed.'],
            'a refused tag, or a deploy already running' => [422, 'invalid', 'Stackstead refused to deploy Teme 1.13.0. Another deploy of the group may still be running: wait for it to end, then update again.'],
            'a missing group' => [404, 'not_found', 'Stackstead can’t find the deploy group this token was made for.'],
            'a token that may not deploy' => [403, 'forbidden', 'Stackstead says this token may not deploy. Paste a deploy token made for the deploy group in Settings › Updates.'],
            'a deploy that needs approval' => [409, 'needs_approval', 'Stackstead needs someone to approve deploys of this group in its dashboard, so nothing was changed.'],
            'a conflict Teme doesn’t know' => [409, 'locked', 'Stackstead refused to deploy Teme 1.13.0; it answered 409.'],
        ];
    }

    #[TestDox('refuses plainly, from the status and the error code alone, when Stackstead refuses the deploy')]
    #[DataProvider('plainRefusals')]
    public function test_it_refuses_plainly_from_the_status_and_code_alone(int $status, string $code, string $sentence): void
    {
        $this->stackstead->refuseDeploy = [$status, $code];

        try {
            $this->driver()->start($this->start());
            $this->fail('The deploy was not refused.');
        } catch (PlatformRefused $refused) {
            $this->assertFalse($refused->asked);
            $this->assertSame($sentence, $refused->getMessage());
            $this->assertClean($refused->getMessage());
        }

        $this->assertSame(0, DB::table(DeploymentMemory::TABLE)->count());
    }

    /**
     * @return array<string, array{0: Closure(FakeStacksteadService): void, 1: string}>
     */
    public static function refusalsAfterAsking(): array
    {
        return [
            'a server error' => [function (FakeStacksteadService $stackstead): void {
                $stackstead->refuseDeploy = [503, 'unavailable'];
            }, 'Stackstead answered 503 to the ask to deploy Teme 1.13.0, so it may have started it.'],
            'another server error' => [function (FakeStacksteadService $stackstead): void {
                $stackstead->refuseDeploy = [500, 'internal'];
            }, 'Stackstead answered 500 to the ask to deploy Teme 1.13.0, so it may have started it.'],
            'a timeout after Stackstead queued the deploy' => [function (FakeStacksteadService $stackstead): void {
                $stackstead->dropDeploy = true;
            }, 'Stackstead didn’t answer the ask to deploy Teme 1.13.0, so it may have started it.'],
            'no answer at all' => [function (FakeStacksteadService $stackstead): void {
                $stackstead->down = true;
            }, 'Stackstead didn’t answer the ask to deploy Teme 1.13.0, so it may have started it.'],
        ];
    }

    /**
     * @param  Closure(FakeStacksteadService): void  $break
     */
    #[TestDox('refuses after asking when Stackstead fails, or gives no answer, once the deploy was asked for')]
    #[DataProvider('refusalsAfterAsking')]
    public function test_it_refuses_after_asking_when_stackstead_fails_or_gives_no_answer(Closure $break, string $sentence): void
    {
        $break($this->stackstead);

        try {
            $this->driver()->start($this->start());
            $this->fail('The deploy was not refused.');
        } catch (PlatformRefused $refused) {
            $this->assertTrue($refused->asked);
            $this->assertSame($sentence, $refused->getMessage());
            $this->assertCount(1, $this->began);
            $this->assertClean($refused->getMessage());
        }
    }

    /**
     * @return array<string, array{0: Closure(self): void, 1: string}>
     */
    public static function unready(): array
    {
        $address = 'TEME_STACKSTEAD_URL must be set to your Stackstead’s address, starting with https://, or http:// to a name without a dot on Docker’s own network.';

        return [
            'no address' => [function (): void {
                config(['teme.updater.stackstead.url' => null]);
            }, $address],
            'a plain address on the internet' => [function (): void {
                config(['teme.updater.stackstead.url' => 'http://stackstead.example.org']);
            }, $address],
            'no token' => [function (self $test): void {
                $test->serverToken(null);
            }, 'Teme has no Stackstead deploy token. Paste one in Settings › Updates.'],
        ];
    }

    /**
     * @param  Closure(self): void  $unset
     */
    #[TestDox('refuses before it began, asking nothing, without an address or a token')]
    #[DataProvider('unready')]
    public function test_it_refuses_before_it_began_without_an_address_or_a_token(Closure $unset, string $sentence): void
    {
        $unset($this);

        try {
            $this->driver()->start($this->start());
            $this->fail('The deploy was not refused.');
        } catch (PlatformRefused $refused) {
            $this->assertFalse($refused->asked);
            $this->assertSame($sentence, $refused->getMessage());
        }

        $this->assertSame([], $this->began);
        $this->assertSame($sentence, $this->driver()->check());
        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{0: array{0: int, 1: array<string, mixed>}|null, 1: bool, 2: string|null}>
     */
    public static function checks(): array
    {
        $refused = 'Stackstead refused the deploy token: the token is wrong or was removed. Paste a new one in Settings › Updates.';
        $scope = 'This token can’t deploy. Paste a deploy token made for the deploy group in Settings › Updates.';

        return [
            'a deploy token for a group' => [null, false, null],
            'a token that is wrong or was removed' => [[401, FakeStacksteadService::body('unauthorized', 'bad token '.FakeStacksteadService::TOKEN)], false, $refused],
            'a token of another scope' => [[200, ['scope' => 'read', 'targetId' => 'grp_teme']], false, $scope],
            'a deploy token with no group' => [[200, ['scope' => 'deploy', 'targetId' => null]], false, $scope],
            'an address where Stackstead can’t be reached' => [null, true, 'Teme can’t reach Stackstead at that address. Check TEME_STACKSTEAD_URL.'],
        ];
    }

    /**
     * @param  array{0: int, 1: array<string, mixed>}|null  $whoami
     */
    #[TestDox('checks the address and the token without deploying anything')]
    #[DataProvider('checks')]
    public function test_it_checks_the_address_and_the_token_without_deploying_anything(?array $whoami, bool $down, ?string $sentence): void
    {
        if ($whoami !== null) {
            $this->stackstead->whoami = $whoami;
        }

        $this->stackstead->down = $down;
        $answer = $this->driver()->check();

        $this->assertSame($sentence, $answer);
        $this->assertSame([], $this->stackstead->calls);
        $this->assertClean($answer);

        if (! $down) {
            Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->url() === FakeStacksteadService::URL.'/api/v1/whoami');
        }
    }

    #[TestDox('reads the token from Settings › Updates, and from the server’s environment, which wins, and never keeps it in configuration')]
    public function test_it_reads_the_token_from_the_setting_and_from_the_environment_which_wins(): void
    {
        $this->serverToken(null);
        $this->storedToken(FakeStacksteadService::TOKEN);

        $this->assertNull($this->driver()->check());

        $this->storedToken('ssd_an_old_token');

        $this->assertSame('Stackstead refused the deploy token: the token is wrong or was removed. Paste a new one in Settings › Updates.', $this->driver()->check());

        $this->serverToken(FakeStacksteadService::TOKEN);

        $this->assertNull($this->driver()->check());
        $this->assertStringNotContainsString(FakeStacksteadService::TOKEN, (string) json_encode(config('teme.updater')));
    }
}

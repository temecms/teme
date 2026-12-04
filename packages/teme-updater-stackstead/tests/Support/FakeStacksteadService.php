<?php

/**
 * Stackstead's deploy API in memory, for the Stackstead driver's tests.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\UpdaterStackstead\Tests\Support;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * One Stackstead deploy group behind `Http::fake`, answering every request to its address from memory: who the token
 * is for, every deploy asked for in order, each deployment's status, and the answers a test plants. Every answer it
 * plants as Stackstead's own words carries the token, so a test can show the driver never repeats them.
 */
final class FakeStacksteadService
{
    public const string URL = 'https://stackstead.example.org';

    /** The deploy token the group accepts. */
    public const string TOKEN = 'ssd_deploy_9c41e7a2b6f0';

    /** @var list<string> "deploy 1.13.0 (Teme 1.13.0)", in order */
    public array $calls = [];

    /** @var array<string, string> each deployment's status, by its id */
    public array $deployments = [];

    /** The status a new deployment has when it is first read. */
    public string $outcome = 'succeeded';

    /** @var array{0: int, 1: array<string, mixed>} what whoami answers */
    public array $whoami = [200, ['scope' => 'deploy', 'targetId' => 'grp_teme', 'message' => 'hello '.self::TOKEN]];

    /** @var array{0: int, 1: array<string, mixed>}|null what the next deploy answers instead of 202, once */
    public ?array $refuseDeploy = null;

    /** Whether the next deploy gets no answer, once, after Stackstead queued it. */
    public bool $dropDeploy = false;

    /** Whether reading a deployment gets no answer. */
    public bool $unreachable = false;

    /** What reading a deployment answers instead of its status, such as 401 or 404. */
    public ?int $readStatus = null;

    /** Whether Stackstead can’t be reached at all. */
    public bool $down = false;

    public function __construct()
    {
        Http::fake([self::URL.'/*' => fn (Request $request): PromiseInterface => $this->answer($request)]);
    }

    private function answer(Request $request): PromiseInterface
    {
        if ($this->down) {
            throw new ConnectionException('cURL error 7: Failed to connect, Authorization: Bearer '.self::TOKEN);
        }

        if ($request->header('Authorization') !== ['Bearer '.self::TOKEN]) {
            return Http::response(['code' => 'unauthorized', 'message' => 'bad token '.self::TOKEN], 401);
        }

        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        return match (true) {
            $request->method() === 'GET' && $path === '/api/v1/whoami' => Http::response($this->whoami[1], $this->whoami[0]),
            $request->method() === 'POST' && $path === '/api/v1/deploy' => $this->deploy($request),
            $request->method() === 'GET' && str_starts_with($path, '/api/v1/deploy/') => $this->read(rawurldecode(substr($path, strlen('/api/v1/deploy/')))),
            default => Http::response(['code' => 'not_found'], 404),
        };
    }

    private function deploy(Request $request): PromiseInterface
    {
        $tag = (string) ($request->data()['tag'] ?? '');
        $this->calls[] = "deploy {$tag} (".implode('', $request->header('X-Stackstead-CI-Run')).')';

        if ($this->refuseDeploy !== null) {
            [$status, $body] = $this->refuseDeploy;
            $this->refuseDeploy = null;

            return Http::response($body + ['message' => 'refused for '.self::TOKEN], $status);
        }

        $id = 'dep_'.(count($this->deployments) + 1);
        $this->deployments[$id] = $this->outcome;

        if ($this->dropDeploy) {
            $this->dropDeploy = false;

            throw new ConnectionException('cURL error 28: Operation timed out, Authorization: Bearer '.self::TOKEN);
        }

        return Http::response(['deploymentId' => $id, 'status' => 'queued', 'url' => self::URL.'/deploys/'.$id], 202);
    }

    private function read(string $id): PromiseInterface
    {
        if ($this->unreachable) {
            throw new ConnectionException('cURL error 28: Operation timed out');
        }

        if ($this->readStatus !== null) {
            return Http::response(['code' => 'nope', 'message' => 'refused '.self::TOKEN], $this->readStatus);
        }

        if (! isset($this->deployments[$id])) {
            return Http::response(['code' => 'not_found'], 404);
        }

        return Http::response([
            'deploymentId' => $id,
            'status' => $this->deployments[$id],
            'startedAt' => '2026-12-04T10:00:00Z',
            'finishedAt' => in_array($this->deployments[$id], ['succeeded', 'failed', 'cancelled'], true) ? '2026-12-04T10:02:00Z' : null,
            'message' => 'the build log says '.self::TOKEN,
        ]);
    }

    /**
     * Sets every deployment's status, as Stackstead moves them on.
     */
    public function settle(string $status): void
    {
        foreach (array_keys($this->deployments) as $id) {
            $this->deployments[$id] = $status;
        }
    }
}

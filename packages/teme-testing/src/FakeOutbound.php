<?php

/**
 * Answers the requests plugins send through their outbound door, below the
 * door, so every check the door makes still runs: what each host answers,
 * or one path of it, 200 with an empty body unless told otherwise, and every
 * request sent.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Testing;

use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Assert;

final class FakeOutbound
{
    /** @var array<string, Closure(SentRequest): array{status: int, body: string, headers: array<string, string>}> what each host, or host and path, answers once its turns are used */
    private array $answers = [];

    /** @var array<string, list<array{status: int, body: string, headers: array<string, string>}>> what each host, or host and path, answers next, in turn */
    private array $turns = [];

    /** @var list<SentRequest> */
    private array $sent = [];

    /**
     * Starts answering every request the site sends.
     */
    public function __construct()
    {
        Http::fake(fn (Request $request): PromiseInterface => $this->reply($request));
    }

    /**
     * Makes this host answer every request with this status, body (an array
     * is sent as JSON) and headers; with $path, only a request for that path,
     * such as `/v1/posts`, whatever its query. A path's answer goes before its
     * host's.
     *
     * @param  string|array<array-key, mixed>  $body
     * @param  array<string, string>  $headers
     */
    public function answer(string $host, int $status = 200, string|array $body = '', array $headers = [], ?string $path = null): self
    {
        $answer = self::written(['status' => $status, 'body' => $body, 'headers' => $headers]);
        $this->answers[self::place($host, $path)] = fn (): array => $answer;

        return $this;
    }

    /**
     * Makes this host, or one path of it, answer each request with what
     * $answer returns for it: any of `status` (200), `body` (an array is sent
     * as JSON) and `headers`. For an answer that depends on the request, such
     * as a `Range` header answered with its bytes.
     *
     * @param  Closure(SentRequest): array{status?: int, body?: string|array<array-key, mixed>, headers?: array<string, string>}  $answer
     *
     * @since 2.9.0
     */
    public function answerWith(string $host, Closure $answer, ?string $path = null): self
    {
        $this->answers[self::place($host, $path)] = fn (SentRequest $request): array => self::written($answer($request));

        return $this;
    }

    /**
     * Makes this host, or one path of it, answer its next requests with these,
     * one each, and then as answer() said, or 200. Each is a status, or any of
     * `status`, `body` and `headers`.
     *
     * @param  list<int|array{status?: int, body?: string|array<array-key, mixed>, headers?: array<string, string>}>  $answers
     */
    public function answerInTurn(string $host, array $answers, ?string $path = null): self
    {
        $this->turns[self::place($host, $path)] = array_map(fn (int|array $answer): array => self::written(is_int($answer) ? ['status' => $answer] : $answer), $answers);

        return $this;
    }

    /**
     * Returns every request sent, oldest first, or only those to this host.
     *
     * @return list<SentRequest>
     */
    public function sent(?string $host = null): array
    {
        return $host === null
            ? $this->sent
            : array_values(array_filter($this->sent, fn (SentRequest $request): bool => $request->host === strtolower($host)));
    }

    /**
     * Fails the test unless exactly $times requests sent match.
     *
     * @param  Closure(SentRequest): bool  $match
     */
    public function assertSent(Closure $match, int $times = 1): void
    {
        $matched = count(array_filter($this->sent, $match));

        Assert::assertSame($times, $matched, "Expected {$times} matching request(s) sent; {$matched} were.");
    }

    /**
     * Fails the test if any request was sent.
     */
    public function assertNothingSent(): void
    {
        Assert::assertSame([], array_map(fn (SentRequest $request): string => $request->method.' '.$request->url, $this->sent), 'Expected no request sent.');
    }

    private function reply(Request $request): PromiseInterface
    {
        $host = strtolower((string) parse_url($request->url(), PHP_URL_HOST));
        $headers = [];

        foreach ($request->headers() as $name => $values) {
            $headers[(string) $name] = array_map(strval(...), (array) $values);
        }

        $sent = new SentRequest($request->method(), $request->url(), $host, $headers, $request->body());
        $this->sent[] = $sent;
        $answer = $this->answerTo($sent, self::place($host, (string) parse_url($request->url(), PHP_URL_PATH)))
            ?? $this->answerTo($sent, $host)
            ?? ['status' => 200, 'body' => '', 'headers' => []];

        return Http::response($answer['body'], $answer['status'], $answer['headers']);
    }

    /**
     * What this place answers now: its next turn, else its answer; null when neither was set.
     *
     * @return array{status: int, body: string, headers: array<string, string>}|null
     */
    private function answerTo(SentRequest $request, string $place): ?array
    {
        if (($this->turns[$place] ?? []) !== []) {
            return array_shift($this->turns[$place]);
        }

        return isset($this->answers[$place]) ? ($this->answers[$place])($request) : null;
    }

    /**
     * The key a host's answers are kept under, or one of its paths'.
     */
    private static function place(string $host, ?string $path): string
    {
        return strtolower($host).($path === null ? '' : '/'.ltrim($path, '/'));
    }

    /**
     * An answer with everything it left out, its body as sent.
     *
     * @param  array{status?: int, body?: string|array<array-key, mixed>, headers?: array<string, string>}  $answer
     *
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    private static function written(array $answer): array
    {
        $body = $answer['body'] ?? '';
        $headers = $answer['headers'] ?? [];

        if (is_array($body)) {
            $headers = ['Content-Type' => 'application/json', ...$headers];
            $body = (string) json_encode($body, JSON_THROW_ON_ERROR);
        }

        return ['status' => $answer['status'] ?? 200, 'body' => $body, 'headers' => $headers];
    }
}

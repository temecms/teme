<?php

/**
 * One tool of the site's MCP server (issue 1880): a management API address
 * under the name an app calls it by. It hands what the app sent to that
 * address's own controller, so a tool can do no more, checks no less and
 * answers no differently than a script with the same abilities.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Mcp;

use App\Domain\ManageApi\ApiAbility;
use App\Domain\ManageApi\ApiCaller;
use App\Domain\ManageApi\ManageApiProblem;
use App\Http\Api\Manage\ManageRequest;
use Closure;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Pipeline\Pipeline;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

final class SiteTool extends Tool
{
    /** It changes nothing. */
    public const string READS = 'reads';

    /** What it does can be put back, or adds without taking anything away. */
    public const string CHANGES = 'changes';

    /** It takes something away, or changes what readers see: an app may ask its person first. */
    public const string TAKES_AWAY = 'takes-away';

    /**
     * @param  string  $method  the address's HTTP method
     * @param  string  $path  the address under /api/manage/v1, its parts to fill in braces
     * @param  array{0: class-string, 1: string}  $action  the controller and method that answer it
     * @param  list<ApiAbility>  $needs  every ability it can't do without
     * @param  list<ApiAbility>  $oneOf  abilities of which one is enough
     * @param  array<string, array<string, mixed>>  $takes  argument => its JSON Schema
     * @param  list<string>  $required
     * @param  self::READS|self::CHANGES|self::TAKES_AWAY  $effect
     */
    public function __construct(
        protected string $name,
        protected string $title,
        protected string $description,
        private readonly string $method,
        private readonly string $path,
        private readonly array $action,
        private readonly array $needs = [],
        private readonly array $oneOf = [],
        private readonly array $takes = [],
        private readonly array $required = [],
        private readonly string $effect = self::READS,
    ) {}

    /** Whether the caller was given what the tool needs, so it is worth offering. */
    public function offeredTo(ApiCaller $caller): bool
    {
        return array_all($this->needs, $caller->may(...)) && ($this->oneOf === [] || array_any($this->oneOf, $caller->may(...)));
    }

    public function handle(Request $request): Response
    {
        try {
            $caller = ManageRequest::caller(request());
            $caller->need(...$this->needs);

            return Response::text((string) $this->answer($caller, $request->all())->getContent());
        } catch (ManageApiProblem $problem) {
            return Response::error((string) json_encode(array_diff_key($problem->body(''), ['type' => 1, 'instance' => 1]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'title' => $this->title,
            'description' => $this->description,
            'inputSchema' => [
                'type' => 'object',
                'properties' => $this->takes === [] ? (object) [] : $this->takes,
                ...($this->required === [] ? [] : ['required' => $this->required]),
                'additionalProperties' => false,
            ],
            'annotations' => [
                'title' => $this->title,
                'readOnlyHint' => $this->effect === self::READS,
                'destructiveHint' => $this->effect === self::TAKES_AWAY,
                'openWorldHint' => false,
            ],
        ];
    }

    /**
     * What the address answers to these arguments.
     *
     * @param  array<array-key, mixed>  $given
     */
    private function answer(ApiCaller $caller, array $given): JsonResponse
    {
        $this->refuseUnknown($given);
        [$path, $parts] = $this->fillIn($given);
        $rest = array_diff_key($given, $parts);
        $asked = $this->method === 'GET'
            ? HttpRequest::create($path, 'GET', array_map(self::asQuery(...), $rest))
            // An empty object, never an empty list.
            : HttpRequest::create($path, $this->method, server: ['CONTENT_TYPE' => 'application/json'], content: (string) json_encode((object) $rest, JSON_THROW_ON_ERROR));
        $asked->attributes->set(ManageRequest::CALLER, $caller);
        $asked->setUserResolver(fn () => $caller->person());

        // The two that tidy every request's text, so a tool's words are stored as an address's are.
        return app(Pipeline::class)->send($asked)->through([TrimStrings::class, ConvertEmptyStringsToNull::class])
            ->then(fn (HttpRequest $asked): JsonResponse => app()->call(Closure::fromCallable([app($this->action[0]), $this->action[1]]), ['request' => $asked, ...$parts]));
    }

    /**
     * Nothing sent is passed over in silence: a wrong name is refused, with the right ones.
     *
     * @param  array<array-key, mixed>  $given
     */
    private function refuseUnknown(array $given): void
    {
        $unknown = array_diff(array_map(strval(...), array_keys($given)), array_keys($this->takes));

        if ($unknown !== []) {
            throw ManageApiProblem::invalid(array_fill_keys($unknown, $this->takes === []
                ? __('This tool takes nothing.')
                : __('This tool doesn’t take it. What it takes: :names.', ['names' => implode(', ', array_keys($this->takes))])));
        }
    }

    /**
     * The path with its parts filled in, and those parts by name.
     *
     * @param  array<array-key, mixed>  $given
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private function fillIn(array $given): array
    {
        preg_match_all('/\{(\w+)\}/', $this->path, $names);
        $parts = [];
        $path = '/api/manage/v1/'.$this->path;

        foreach ($names[1] as $name) {
            $value = $given[$name] ?? null;

            // What an ID, a key or a handle can hold; the addresses take no more.
            if (! is_string($value) || preg_match('/^[0-9A-Za-z][0-9A-Za-z_-]*$/D', $value) !== 1) {
                throw ManageApiProblem::invalid([$name => __(':name must be the ID or the key of one that exists.', ['name' => $name])]);
            }

            $parts[$name] = $value;
            $path = str_replace('{'.$name.'}', $value, $path);
        }

        return [$path, $parts];
    }

    /** A value as an address's query carries it, where a number and a yes are text. */
    private static function asQuery(mixed $value): mixed
    {
        return match (true) {
            is_bool($value) => $value ? '1' : '0',
            is_int($value) => (string) $value,
            default => $value,
        };
    }
}

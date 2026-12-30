<?php

/**
 * The management API's plugin tools (issue 785): GET tools lists those the
 * key and its person may call; POST tools/{plugin}/{tool}/preview says what
 * a run would change and gives a one-use token; POST .../run runs it.
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Api\Manage;

use App\Domain\ManageApi\ApiAbility;
use App\Domain\ManageApi\Changes\ChangeKind;
use App\Domain\ManageApi\Changes\ChangeLog;
use App\Domain\ManageApi\ManageApiProblem;
use App\Domain\Plugins\Operations\Input\PluginToolInput;
use App\Domain\Plugins\Operations\PreviewPluginTool;
use App\Domain\Plugins\Operations\RunPluginTool;
use App\Domain\Plugins\Queries\CallableTools;
use App\Domain\Plugins\Tools\PreviewedTool;
use App\Domain\Plugins\Tools\RanTool;
use App\Domain\Plugins\Tools\ToolRefusal;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Teme\Contracts\Tools\ToolChange;

/**
 * Checks each request's shape here and leaves who may call, the input's
 * check, the preview, the token and the run to the two Operations, which
 * log every run and refusal. tools.run is checked by the Operations, not a
 * route's middleware, so a key without it is logged too.
 */
final class ToolsController
{
    public function index(Request $request, CallableTools $tools): JsonResponse
    {
        return ManageAnswer::data($tools->for(ManageRequest::caller($request)));
    }

    public function preview(Request $request, string $plugin, string $tool, PreviewPluginTool $preview): JsonResponse
    {
        $answer = $this->call(fn () => $preview->execute($this->input($request, $plugin, $tool)));

        if (! $answer instanceof PreviewedTool) {
            throw ManageApiProblem::fromToolRefusal($answer instanceof ToolRefusal ? $answer : new ToolRefusal(ToolRefusal::FAILED, ''));
        }

        return ManageAnswer::data([
            'plugin' => $answer->tool->code,
            'tool' => $answer->tool->tool->id,
            'effect' => $answer->tool->tool->effect,
            'summary' => $answer->preview->summary,
            'changes' => $this->changes($answer->preview->changes),
            'token' => $answer->token,
            'expires_at' => $answer->expiresAt->format(DATE_ATOM),
        ]);
    }

    public function run(Request $request, string $plugin, string $tool, RunPluginTool $run, ChangeLog $changes): JsonResponse
    {
        // Only a tool that changes something takes a preview's token.
        if ($request->input('token') !== null) {
            $changes->ready(ManageRequest::caller($request));
        }

        $answer = $this->call(fn () => $run->execute($this->input($request, $plugin, $tool)));

        if (! $answer instanceof RanTool) {
            throw ManageApiProblem::fromToolRefusal($answer instanceof ToolRefusal ? $answer : new ToolRefusal(ToolRefusal::FAILED, ''));
        }

        if ($answer->changes > 0) {
            $changes->made(ManageRequest::caller($request), ChangeKind::ToolRan, $answer->tool->code.'/'.$answer->tool->tool->id, $answer->tool->tool->label);
        }

        return ManageAnswer::data([
            'plugin' => $answer->tool->code,
            'tool' => $answer->tool->tool->id,
            'summary' => $answer->result->summary,
            'output' => (object) $answer->result->output,
            'changes' => $answer->changes,
        ]);
    }

    /**
     * The Operation's answer, its refusal before the transaction as the API
     * answers it.
     *
     * @param  Closure(): mixed  $call
     */
    private function call(Closure $call): mixed
    {
        try {
            return $call();
        } catch (ToolRefusal $refusal) {
            throw ManageApiProblem::fromToolRefusal($refusal);
        }
    }

    /**
     * The request as the Operations take it, its shape refused here: input
     * an object, reason and token text.
     */
    private function input(Request $request, string $plugin, string $tool): PluginToolInput
    {
        $values = $request->input('input', []);
        $reason = $request->input('reason');
        $token = $request->input('token');
        $refused = [];

        if (! is_array($values) || ($values !== [] && array_is_list($values))) {
            $refused['input'] = __('input must be an object of the tool’s fields.');
        }

        if ($reason !== null && ! is_string($reason)) {
            $refused['reason'] = __('reason must be text.');
        }

        if ($token !== null && ! is_string($token)) {
            $refused['token'] = __('token must be the token the preview gave.');
        }

        if ($refused !== []) {
            throw ManageApiProblem::invalid($refused);
        }

        $caller = ManageRequest::caller($request);

        /** @var array<string, mixed> $values */
        return new PluginToolInput(
            code: $plugin,
            tool: $tool,
            input: $values,
            reason: is_string($reason) ? $reason : null,
            keyId: $caller->keyId,
            keyName: $caller->keyName,
            keyRunsTools: $caller->may(ApiAbility::ToolsRun),
            personId: $caller->personId,
            token: is_string($token) ? $token : null,
        );
    }

    /**
     * The changes a preview lists, as the answer gives them.
     *
     * @param  list<ToolChange>  $changes
     *
     * @return list<array{kind: string, what: string, subject_id: string|null}>
     */
    private function changes(array $changes): array
    {
        $given = [];

        foreach ($changes as $change) {
            $given[] = ['kind' => $change->kind, 'what' => $change->what, 'subject_id' => $change->subjectId];
        }

        return $given;
    }
}

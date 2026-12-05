<?php

/**
 * What previewing and running a plugin's tool share (issue 785): who may
 * call, the input's check, the preview that writes nothing, the budgets, the
 * faults and the security log's line.
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Concerns;

use App\Domain\Hooks\ListenerFaults;
use App\Domain\ManageApi\ApiAbility;
use App\Domain\ManageApi\ManageApiWords;
use App\Domain\Plugins\Columns\ColumnClock;
use App\Domain\Plugins\Doors\CurrentJobActor;
use App\Domain\Plugins\Operations\Input\PluginToolInput;
use App\Domain\Plugins\Tools\PluginTools;
use App\Domain\Plugins\Tools\ToolFault;
use App\Domain\Plugins\Tools\ToolPlugin;
use App\Domain\Plugins\Tools\ToolPreviewing;
use App\Domain\Plugins\Tools\ToolRefusal;
use App\Domain\Plugins\Tools\ToolSchema;
use App\Domain\Plugins\Tools\ToolTokens;
use App\Domain\Security\SecurityEventType;
use App\Domain\Security\SecurityLog;
use App\Domain\Support\Security\JobActor;
use App\Domain\Users\Actors;
use Closure;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Tools\PreviewsChanges;
use Teme\Contracts\Tools\ToolCall;
use Teme\Contracts\Tools\ToolHandler;
use Teme\Contracts\Tools\ToolPreview;
use Teme\Contracts\Tools\ToolRefused;
use Throwable;

trait CallsPluginTools
{
    /** The longest a tool's preview may take, in milliseconds. */
    public const int PREVIEW_BUDGET_MS = 2_000;

    /** The longest a tool's run may take, in milliseconds. */
    public const int RUN_BUDGET_MS = 10_000;

    /** The most characters a caller's reason may hold. */
    public const int MOST_REASON = 200;

    /**
     * The tool, once all four hold: the key was given tools.run, an enabled
     * plugin granted tools declares the tool, and the key's person holds its
     * permission, or is an administrator when it names none. A refusal is
     * logged, then thrown, before anything is written or the plugin asked;
     * one for permission says what one for a missing tool says.
     *
     * @throws ToolRefusal
     */
    protected function allowed(PluginToolInput $input, string $step): ToolPlugin
    {
        if (! $input->keyRunsTools) {
            throw $this->refused($input, new ToolRefusal(ToolRefusal::ABILITY, ManageApiWords::missingAbility(ApiAbility::ToolsRun)), $step);
        }

        // A tool the person may not run is answered as one that isn't there, so a key learns nothing of what exists (issue 785); the log still says which.
        $missing = __('No enabled plugin offers the tool :plugin/:tool.', ['plugin' => $input->code, 'tool' => $input->tool]);
        $tool = app(PluginTools::class)->find($input->code, $input->tool)
            ?? throw $this->refused($input, new ToolRefusal(ToolRefusal::NOT_FOUND, $missing), $step);

        $person = app(Actors::class)->find($input->personId);

        if ($person === null || ! PluginTools::mayRun($person, $tool)) {
            throw $this->refused($input, new ToolRefusal(ToolRefusal::PERMISSION, $missing), $step);
        }

        return $tool;
    }

    /**
     * Refuses, logged, an input its schema refuses, or a reason over 200
     * characters, naming each field.
     *
     * @throws ToolRefusal
     */
    protected function checkInput(PluginToolInput $input, ToolPlugin $tool, string $step): void
    {
        $errors = ToolSchema::check($tool->tool->input, $input->input, 'input');

        if ($input->reason !== null && mb_strlen($input->reason) > self::MOST_REASON) {
            $errors['reason'] = __('reason may be at most :count characters.', ['count' => self::MOST_REASON]);
        }

        if ($errors !== []) {
            throw $this->refused($input, new ToolRefusal(ToolRefusal::INVALID, __('The tool’s input was refused.'), $errors), $step);
        }
    }

    /**
     * The call the plugin receives.
     */
    protected function toolCall(PluginToolInput $input): ToolCall
    {
        /** @var array<string, mixed> $values */
        $values = $input->input;

        return new ToolCall($input->tool, $values, $input->personId, 'api:'.$input->keyName, $input->reason);
    }

    /**
     * What the tool says it would change, from inside a transaction that is
     * always rolled back, while every write door refuses, within 2 seconds;
     * a read tool that offers no preview changes nothing. A refusal, a
     * throw, a try to write or a preview over its budget comes back as a
     * refusal, the last three recorded as faults.
     */
    protected function previewed(ToolPlugin $tool, ToolCall $call): ToolPreview|ToolRefusal
    {
        $handler = $tool->handler;

        if (! $handler instanceof ToolHandler) {
            return $this->failed($tool, $tool->failure ?? ToolFault::noHandler($tool->tool->id));
        }

        if (! $handler instanceof PreviewsChanges) {
            return $tool->tool->writes()
                ? $this->failed($tool, $tool->failure ?? ToolFault::noHandler($tool->tool->id))
                : ToolPreview::nothing(__('This tool only reads, so running it changes nothing.'));
        }

        $previewing = app(ToolPreviewing::class);
        $clock = app(ColumnClock::class);
        $started = $clock->nanoseconds();
        $refusal = null;
        $preview = null;
        $tried = false;

        DB::beginTransaction();

        try {
            [$preview, $tried] = $previewing->during(fn (): ToolPreview => $this->asPerson($call->personId, fn (): ToolPreview => $handler->preview($call)));
        } catch (ToolRefused $refused) {
            $refusal = $previewing->triedLast()
                ? $this->failed($tool, ToolFault::triedToWrite($tool->tool->id))
                : new ToolRefusal(ToolRefusal::REFUSED, $refused->getMessage() !== '' ? $refused->getMessage() : $this->failure($tool));
        } catch (Throwable $failure) {
            $refusal = $this->failed($tool, $previewing->triedLast() || $failure instanceof WriteRefused ? ToolFault::triedToWrite($tool->tool->id) : $failure);
        } finally {
            DB::rollBack();
        }

        if ($refusal !== null) {
            return $refusal;
        }

        if ($tried || $preview === null) {
            return $this->failed($tool, ToolFault::triedToWrite($tool->tool->id));
        }

        $took = intdiv($clock->nanoseconds() - $started, 1_000_000);

        if ($took > self::PREVIEW_BUDGET_MS) {
            return $this->failed($tool, ToolFault::tooSlow($tool->tool->id, 'preview', $took, self::PREVIEW_BUDGET_MS));
        }

        return $preview;
    }

    /**
     * Runs the work as the key's person, so the plugin's doors write for them
     * and its jobs queue as them, and puts back who was there before.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     *
     * @return T
     */
    protected function asPerson(string $personId, Closure $work): mixed
    {
        $current = app(CurrentJobActor::class);
        $before = $current->get();
        $notify = $current->notifyOnFinish();
        $current->set(JobActor::person($personId));

        try {
            return $work();
        } finally {
            $before === null ? $current->clear() : $current->set($before, $notify);
        }
    }

    /**
     * Records the fault under `plugin:{code}`, and returns the refusal the
     * caller reads, which says nothing of what failed.
     */
    protected function failed(ToolPlugin $tool, Throwable $failure): ToolRefusal
    {
        try {
            app(ListenerFaults::class)->record('plugin:'.$tool->code, $tool->code.'#tool-'.$tool->tool->id, ToolHandler::class, $failure);
        } catch (Throwable) {
            // A fault that can't be recorded never hides the refusal.
        }

        return new ToolRefusal(ToolRefusal::FAILED, $this->failure($tool));
    }

    /**
     * The sentence for a tool that failed.
     */
    protected function failure(ToolPlugin $tool): string
    {
        return __(':plugin couldn’t do this. Nothing was changed.', ['plugin' => $tool->plugin]);
    }

    /**
     * Writes the refusal's line in the security log, and returns it.
     */
    protected function refused(PluginToolInput $input, ToolRefusal $refusal, string $step, int $changes = 0): ToolRefusal
    {
        $this->logLine(SecurityEventType::PluginToolRefused, $input, $refusal->kind, $step, $changes);

        return $refusal;
    }

    /**
     * One line in the security log, as the key's person: the plugin, the
     * tool, the key's name, the input's hash, the outcome, the step and the
     * change count; never the input itself.
     */
    protected function logLine(SecurityEventType $type, PluginToolInput $input, string $outcome, string $step, int $changes): void
    {
        app(SecurityLog::class)->record($type, $input->personId, context: [
            'plugin' => $input->code,
            'tool' => $input->tool,
            'key' => $input->keyName,
            'input' => ToolTokens::inputHash($input->input),
            'outcome' => $outcome,
            'step' => $step,
            'changes' => $changes,
        ]);
    }
}

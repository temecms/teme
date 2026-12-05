<?php

/**
 * Runs a plugin's tool for a caller of the management API (issue 785), in
 * one transaction. A tool that changes things needs its preview's one-use
 * token, and is previewed again first: a preview that differs from the one
 * the token was for is refused, writing nothing. The doors' Operations nest
 * inside, so their purges and notifications wait for the commit. A refusal,
 * a fault, an output its schema refuses or a run over 10 seconds undoes
 * everything the plugin wrote; the security log keeps one line per run and
 * per refusal.
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\ManageApi\ManageApiWords;
use App\Domain\Plugins\Columns\ColumnClock;
use App\Domain\Plugins\Operations\Concerns\CallsPluginTools;
use App\Domain\Plugins\Operations\Input\PluginToolInput;
use App\Domain\Plugins\Tools\PluginTools;
use App\Domain\Plugins\Tools\RanTool;
use App\Domain\Plugins\Tools\ToolFault;
use App\Domain\Plugins\Tools\ToolPlugin;
use App\Domain\Plugins\Tools\ToolPreviewing;
use App\Domain\Plugins\Tools\ToolRefusal;
use App\Domain\Plugins\Tools\ToolSchema;
use App\Domain\Plugins\Tools\ToolTokens;
use App\Domain\Security\SecurityEventType;
use App\Domain\Support\Operations\BaseOperation;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Tools\ToolCall;
use Teme\Contracts\Tools\ToolHandler;
use Teme\Contracts\Tools\ToolRefused;
use Teme\Contracts\Tools\ToolResult;
use Throwable;

/**
 * Runs a plugin's tool, as the key's person. A tool that only reads runs
 * without a token. Returns what it did, or the refusal, whose line in the
 * security log is kept while the plugin's writes are undone.
 */
final class RunPluginTool extends BaseOperation
{
    use CallsPluginTools;

    private const string STEP = 'run';

    /**
     * The token's binding, taken in validate(), for perform() to compare
     * the preview made again against.
     *
     * @var array{key: string, person: string, plugin: string, tool: string, input: string, preview: string}|null
     */
    private ?array $binding = null;

    protected function authorize(OperationInput $input): void
    {
        /** @var PluginToolInput $input */
        $this->allowed($input, self::STEP);
    }

    protected function validate(OperationInput $input): void
    {
        /** @var PluginToolInput $input */
        $tool = $this->tool($input);
        $this->checkInput($input, $tool, self::STEP);
        $this->binding = null;

        if (! $tool->tool->writes()) {
            return;
        }

        if ($input->token === null || $input->token === '') {
            throw $this->refused($input, new ToolRefusal(ToolRefusal::TOKEN, __('This tool changes things. Preview it first, then run it with the token the preview gave.')), self::STEP);
        }

        // Taken now, whatever follows: a token is good for one try.
        try {
            $taken = ToolTokens::take($input->token);
        } catch (LockTimeoutException) {
            throw $this->refused($input, new ToolRefusal(ToolRefusal::TOKEN, __('Another run is checking that preview token. Try again.')), self::STEP);
        }

        $binding = $taken
            ?? throw $this->refused($input, new ToolRefusal(ToolRefusal::TOKEN, __('That preview token was used already, or has expired. Preview the tool again.')), self::STEP);

        $same = $binding['key'] === $input->keyId
            && $binding['person'] === $input->personId
            && $binding['plugin'] === $input->code
            && $binding['tool'] === $input->tool
            && hash_equals($binding['input'], ToolTokens::inputHash($input->input));

        if (! $same) {
            throw $this->refused($input, new ToolRefusal(ToolRefusal::TOKEN, __('That preview token was for another call. Preview this one, then run it.')), self::STEP);
        }

        $this->binding = $binding;
    }

    protected function perform(OperationInput $input): RanTool|ToolRefusal
    {
        /** @var PluginToolInput $input */
        $tool = $this->tool($input);
        $call = $this->toolCall($input);
        $changes = 0;

        if ($tool->tool->writes()) {
            $preview = $this->previewed($tool, $call);

            if ($preview instanceof ToolRefusal) {
                return $this->refused($input, $preview, self::STEP);
            }

            $changes = count($preview->changes);

            if ($this->binding === null || ! hash_equals($this->binding['preview'], ToolTokens::previewHash($preview))) {
                return $this->refused($input, new ToolRefusal(ToolRefusal::CHANGED, __('What this tool would change has changed since you previewed it. Nothing was changed. Preview it again.')), self::STEP, $changes);
            }
        }

        $handler = $tool->handler;

        if (! $handler instanceof ToolHandler) {
            return $this->refused($input, $this->failed($tool, $tool->failure ?? ToolFault::noHandler($tool->tool->id)), self::STEP, $changes);
        }

        $ran = $this->ran($tool, $handler, $input, $call);

        if ($ran instanceof ToolRefusal) {
            return $this->refused($input, $ran, self::STEP, $changes);
        }

        $this->logLine(SecurityEventType::PluginToolRun, $input, 'ran', self::STEP, $changes);

        return new RanTool($tool, $ran, $changes);
    }

    /**
     * The run, in a transaction of its own inside this one, as the key's
     * person, within 10 seconds and with an output its schema accepts;
     * otherwise everything it wrote is undone and the refusal comes back.
     */
    private function ran(ToolPlugin $tool, ToolHandler $handler, PluginToolInput $input, ToolCall $call): ToolResult|ToolRefusal
    {
        $clock = app(ColumnClock::class);
        $started = $clock->nanoseconds();

        try {
            return DB::transaction(fn (): ToolResult => $this->asPerson($input->personId, function () use ($tool, $handler, $call, $clock, $started): ToolResult {
                $result = $tool->tool->writes() ? $handler->run($call) : $this->onlyReading($tool, fn (): ToolResult => $handler->run($call));
                $took = intdiv($clock->nanoseconds() - $started, 1_000_000);

                if ($took > self::RUN_BUDGET_MS) {
                    throw ToolFault::tooSlow($tool->tool->id, 'run', $took, self::RUN_BUDGET_MS);
                }

                $errors = ToolSchema::check($tool->tool->output, $result->output, 'output');

                if ($errors !== []) {
                    throw ToolFault::wrongOutput($tool->tool->id, $errors);
                }

                return $result;
            }));
        } catch (ToolRefused|WriteRefused $refused) {
            return new ToolRefusal(ToolRefusal::REFUSED, $refused->getMessage() !== '' ? $refused->getMessage() : $this->failure($tool));
        } catch (AuthorizationException) {
            return new ToolRefusal(ToolRefusal::REFUSED, ManageApiWords::notPermitted());
        } catch (ValidationException $refused) {
            return new ToolRefusal(ToolRefusal::REFUSED, (string) (array_values($refused->errors())[0][0] ?? $this->failure($tool)));
        } catch (Throwable $failure) {
            return $this->failed($tool, $failure);
        }
    }

    /**
     * A read tool's run, with every write door shut as for a preview; a try
     * to write, caught or not, is the plugin's fault.
     *
     * @param  Closure(): ToolResult  $run
     *
     * @throws ToolFault
     */
    private function onlyReading(ToolPlugin $tool, Closure $run): ToolResult
    {
        $reading = app(ToolPreviewing::class);

        try {
            [$result, $tried] = $reading->during($run, __('A tool that only reads changes nothing.'));
        } catch (Throwable $failure) {
            throw $reading->triedLast() ? ToolFault::readerTriedToWrite($tool->tool->id) : $failure;
        }

        if ($tried) {
            throw ToolFault::readerTriedToWrite($tool->tool->id);
        }

        return $result;
    }

    /**
     * The tool named, which authorize() found.
     */
    private function tool(PluginToolInput $input): ToolPlugin
    {
        return app(PluginTools::class)->find($input->code, $input->tool) ?? $this->allowed($input, self::STEP);
    }
}

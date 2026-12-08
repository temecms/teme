<?php

/**
 * Runs one plugin's request that another plugin act, at once: it checks
 * every door in turn (the asker's agreement, the receiver, the action, the
 * person's permission, the payload), calls the receiver within two seconds,
 * and answers accepted or refused with a sentence. It never throws for a
 * refusal and never calls the receiver before every check passed.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Actions;

use App\Domain\Hooks\ListenerFaults;
use App\Domain\Plugins\Area\PluginPermissions;
use App\Domain\Plugins\Columns\ColumnClock;
use App\Domain\Plugins\Dependencies;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Users\Actors;
use App\Domain\Users\Roles;
use App\Models\User;
use Teme\Contracts\Plugins\ActionAnswer;
use Teme\Contracts\Plugins\ActionRequest;
use Teme\Contracts\Plugins\Capability;
use Teme\Contracts\Plugins\HandlesActions;
use Throwable;

final readonly class ActionRunner
{
    /** The longest a receiver may take, in milliseconds. */
    public const int BUDGET_MS = 2_000;

    public function __construct(
        private PluginRecords $records,
        private PluginRegistry $registry,
        private LoadedPlugins $loaded,
        private Actors $actors,
        private ColumnClock $clock,
        private ListenerFaults $faults,
    ) {}

    /**
     * Asks the plugin with this code to act, for the asking plugin.
     *
     * @param  array<string, mixed>  $payload
     */
    public function run(string $callerName, string $callerCode, string $plugin, string $action, array $payload, string $personId): ActionAnswer
    {
        $enabled = collect($this->records->enabled());
        $caller = $enabled->first(fn ($row): bool => $row->name === $callerName);
        $callerManifest = $this->registry->find($callerName)?->manifest;

        if ($caller === null || $callerManifest === null || ! in_array(Capability::PluginsAsk->value, (array) ($caller->consent['capabilities'] ?? []), true)) {
            return ActionAnswer::refused(__('It isn’t allowed to ask other plugins to act.'));
        }

        if ($plugin === $callerCode) {
            return ActionAnswer::refused(__('A plugin can’t ask itself to act.'));
        }

        $line = "{$plugin}:{$action}";

        if (! in_array($line, DeclaredActions::consentLines($callerManifest), true) || ! in_array($line, (array) ($caller->consent['asks'] ?? []), true)) {
            return ActionAnswer::refused(__('It hasn’t been agreed that it asks :plugin to :action.', ['plugin' => $plugin, 'action' => $action]));
        }

        $receiver = $enabled->first(fn ($row): bool => $row->code === $plugin);
        $manifest = $receiver === null ? null : $this->registry->find($receiver->name)?->manifest;

        if ($receiver === null || $manifest === null) {
            return ActionAnswer::refused(__(':plugin isn’t installed or is turned off.', ['plugin' => $plugin]));
        }

        if (! array_key_exists($receiver->name, Dependencies::required($callerManifest))) {
            return ActionAnswer::refused(__('It doesn’t list :plugin under requires.plugins.', ['plugin' => $receiver->name]));
        }

        $declared = DeclaredActions::find($manifest, $action);

        if ($declared === null) {
            return ActionAnswer::refused(__(':plugin doesn’t offer :action.', ['plugin' => $plugin, 'action' => $action]));
        }

        $person = ctype_digit($personId) ? $this->actors->find($personId) : null;

        if ($person === null) {
            return ActionAnswer::refused(__('It needs a person to act for.'));
        }

        if (! $this->mayDo($person, $plugin, $manifest, $declared['permission'])) {
            return ActionAnswer::refused(__('That person isn’t allowed to do this.'));
        }

        $problem = DeclaredActions::payloadProblem($declared['payload'], $payload);

        if ($problem !== null) {
            return ActionAnswer::refused($problem);
        }

        $running = $this->loaded->running()[$receiver->name] ?? null;

        if (! $running instanceof HandlesActions) {
            return ActionAnswer::refused(__(':plugin isn’t running, or doesn’t answer requests.', ['plugin' => $plugin]));
        }

        return $this->call($receiver->name, $running, new ActionRequest($callerCode, $action, $payload, (string) $person->getKey()));
    }

    /**
     * Whether the person may do the action: they hold its permission, or,
     * for an action that names none, they are an administrator.
     */
    private function mayDo(User $person, string $code, Manifest $manifest, ?string $permission): bool
    {
        if ($permission === null) {
            return $person->hasRole(Roles::ADMINISTRATOR);
        }

        $own = in_array($permission, array_column(PluginPermissions::declared($manifest), 'id'), true);

        return $person->can($own ? PluginPermissions::name($code, $permission) : $permission);
    }

    /**
     * Calls the receiver under the budget; a throw, a slow answer or a wrong
     * one is recorded against the receiver and answered as refused.
     */
    private function call(string $name, HandlesActions $receiver, ActionRequest $request): ActionAnswer
    {
        $started = $this->clock->nanoseconds();

        try {
            $answer = $receiver->handle($request);
        } catch (Throwable $failure) {
            $this->fault($name, $request->action, $failure);

            return ActionAnswer::refused(__('It couldn’t be done just now.'));
        }

        $took = intdiv($this->clock->nanoseconds() - $started, 1_000_000);

        if ($took > self::BUDGET_MS) {
            $this->fault($name, $request->action, ActionFailed::tookTooLong($request->action, $took));

            return ActionAnswer::refused(__('It took too long.'));
        }

        if (! $answer instanceof ActionAnswer) {
            $this->fault($name, $request->action, ActionFailed::badAnswer($request->action, 'not an ActionAnswer'));

            return ActionAnswer::refused(__('It answered in a way Teme couldn’t read.'));
        }

        $json = json_encode($answer->data);

        if ($json === false || strlen($json) > ActionAnswer::MOST_DATA_BYTES) {
            $this->fault($name, $request->action, ActionFailed::badAnswer($request->action, 'its data is not JSON or is over 4 KB'));

            return ActionAnswer::refused(__('Its answer was too large.'));
        }

        return $answer;
    }

    private function fault(string $name, string $action, Throwable $failure): void
    {
        try {
            $this->faults->record($name, "{$name}#action:{$action}", HandlesActions::class, $failure);
        } catch (Throwable) {
            // A fault that can't be recorded never stops the asker.
        }
    }
}

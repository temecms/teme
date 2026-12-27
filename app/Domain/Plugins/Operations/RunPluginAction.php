<?php

/**
 * Runs an action from a plugin's settings page or an area table row
 * (docs/plans/plugin-sockets-1.md): queues the job it names as the
 * person who clicked, with the action in its payload, once while one waits
 * for that action and row. Returns the tracked job's ID and the action's
 * label.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Jobs\Operations\StartJob;
use App\Domain\Plugins\Area\AreaContexts;
use App\Domain\Plugins\Area\AreaPlugin;
use App\Domain\Plugins\Area\AreaReads;
use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\Jobs\PluginJobs;
use App\Domain\Plugins\Lists\PluginActions;
use App\Domain\Plugins\Operations\Input\RunPluginActionInput;
use App\Domain\Plugins\PluginAccess;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\JobActor;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Admin\HasRowById;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Admin\TableQuery;
use Teme\Contracts\Jobs\QueueOptions;
use Teme\Contracts\Operations\OperationInput;

final class RunPluginAction extends BaseOperation
{
    /** The longest unique key a queued job may carry. */
    private const int KEY_LENGTH = 64;

    public function __construct(
        private readonly Actors $actors,
        private readonly PluginActions $actions,
        private readonly StartJob $start,
        private readonly PluginRegistry $registry,
        private readonly PluginAreas $areas,
        private readonly AreaReads $reads,
    ) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var RunPluginActionInput $input */
        $person = $this->actors->find($input->actorId);

        $allowed = $person !== null && ($person->can(PluginAccess::MANAGE) || ($this->areaPermission($input) && $person->can((string) $input->permission)));

        if (! $allowed || $this->actions->find($input->code, $input->action) === null) {
            throw new AuthorizationException(__('Not permitted.'));
        }
    }

    /** The longest record id a row action may name. */
    private const int MOST_RECORD = 120;

    /** The longest value a choice may have. @since 4.4.0 */
    public const int MOST_CHOICE = 64;

    protected function validate(OperationInput $input): void
    {
        /** @var RunPluginActionInput $input */
        $action = $this->actions->find($input->code, $input->action)
            ?? throw new AuthorizationException(__('Not permitted.'));

        $hasRecord = $input->recordId !== null && $input->recordId !== '';

        if ($action['row'] === true && ! $hasRecord) {
            throw ValidationException::withMessages(['record' => __('This action needs a row.')]);
        }

        if ($action['row'] !== true && $hasRecord) {
            throw ValidationException::withMessages(['record' => __('This action doesn’t run on a row.')]);
        }

        if ($action['row'] !== true && $action['confirm'] !== null && ! $input->confirmed) {
            throw ValidationException::withMessages(['confirmed' => __('Confirm that you want to run “:action”.', ['action' => $action['label']])]);
        }

        if ($hasRecord && mb_strlen((string) $input->recordId) > self::MOST_RECORD) {
            throw ValidationException::withMessages(['record' => __('That record id is too long.')]);
        }

        if ($hasRecord) {
            $this->refuseUnavailable($input);
        }
    }

    /**
     * Re-reads what the row offers the same way the table does, and refuses
     * when this action is listed as unavailable, when it was sent without one
     * of the choices the row gives it, or when the rows can't be read.
     * The job may still check; core refuses first so a stale menu or a
     * crafted post cannot queue work the UI hid.
     *
     * @since 1.9.0
     */
    private function refuseUnavailable(RunPluginActionInput $input): void
    {
        $plugin = $this->areas->find($input->code);
        $table = $plugin === null ? null : $this->tableFor($input, $plugin);

        if ($plugin === null || $table === null || $input->recordId === null || $input->recordId === '') {
            $this->refuseChoice($input, []);

            return;
        }

        $offers = $this->offersOf($plugin, $table, $input->recordId, $input->actorId);

        if ($offers === false) {
            throw ValidationException::withMessages([
                'action' => __('That row couldn’t be checked just now. Try again.'),
            ]);
        }

        if ($offers !== null && in_array($input->action, $offers['unavailable'], true)) {
            throw ValidationException::withMessages([
                'action' => __('That action isn’t available for this row.'),
            ]);
        }

        $this->refuseChoice($input, $offers['choices'] ?? []);
    }

    /**
     * Refuses a choice the row doesn't give the action now, and none where it gives some.
     *
     * @param  array<string, list<array{value: string, label: string}>>  $choices  by action
     */
    private function refuseChoice(RunPluginActionInput $input, array $choices): void
    {
        $given = array_key_exists($input->action, $choices) ? array_column($choices[$input->action], 'value') : [null];

        if (! in_array($input->choice, $given, true)) {
            throw ValidationException::withMessages([
                'action' => __('That action isn’t available for this row.'),
            ]);
        }
    }

    /**
     * The table this row action came from: one of the posted kind's tables
     * that offers the action, else the first table of any declared record
     * that does. A record whose own page offers it counts too, by the first
     * table that lists it. A posted kind is a hint, never trusted on its own.
     *
     * @return array<string, mixed>|null
     *
     * @since 1.9.0
     */
    private function tableFor(RunPluginActionInput $input, AreaPlugin $plugin): ?array
    {
        $posted = $input->recordKind !== null && $input->recordKind !== '' ? $input->recordKind : null;
        $found = null;

        foreach ($plugin->area->records as $record) {
            $onPage = in_array($input->action, $record['actions'], true);

            foreach ($plugin->area->tables($record['id']) as $table) {
                $actions = $onPage ? $record['actions'] : (is_array($table['rowActions'] ?? null) ? $table['rowActions'] : []);

                if (! in_array($input->action, $actions, true)) {
                    continue;
                }

                if ($record['id'] === $posted) {
                    return $table;
                }

                $found ??= $table;
            }
        }

        return $found;
    }

    /**
     * What the row says of its actions now, read under the area's
     * budgets; false when a read failed or ran over, and null when the row
     * isn't on the pages read (up to 1,000 rows). A plugin that reads one row
     * by id (HasRowById) is asked for that row instead, so no page limit applies.
     *
     * @param  array<string, mixed>  $table
     *
     * @return array{unavailable: list<string>, choices: array<string, list<array{value: string, label: string}>>}|false|null
     *
     * @since 1.9.0
     */
    private function offersOf(AreaPlugin $plugin, array $table, string $recordId, string $actorId): array|false|null
    {
        if (! $plugin->data instanceof PluginArea) {
            return false;
        }

        $context = AreaContexts::for($plugin->code, $actorId);

        if ($plugin->data instanceof HasRowById) {
            return $this->reads->rowById($plugin, is_string($table['record'] ?? null) ? $table['record'] : '', $recordId, $context);
        }

        for ($page = 1; $page <= 10; $page++) {
            $given = $this->reads->rows($plugin, $table, new TableQuery($page, 100, '', [], null, 'asc'), $context);

            if ($given['failed'] !== null) {
                return false;
            }

            foreach ($given['rows'] as $row) {
                if ($row['id'] === $recordId) {
                    return ['unavailable' => $row['unavailable'], 'choices' => $row['choices']];
                }
            }

            if (count($given['rows']) < 100) {
                break;
            }
        }

        return null;
    }

    /**
     * Whether the permission passed is this plugin's area's own, for an
     * action its pages offer: from a plugin's own area, that permission
     * answers too (docs/plans/plugin-sockets-2.md, A6); no other does.
     */
    private function areaPermission(RunPluginActionInput $input): bool
    {
        $area = $input->permission === null ? null : $this->areas->find($input->code);

        return $area !== null && $input->permission === $area->ability() && in_array($input->action, $area->area->offeredActions(), true);
    }

    /**
     * @return array{job: string, label: string}
     */
    protected function perform(OperationInput $input): array
    {
        /** @var RunPluginActionInput $input */
        $action = $this->actions->find($input->code, $input->action)
            ?? throw new AuthorizationException(__('Not permitted.'));

        $payload = ['action' => $action['id']];

        if ($input->recordId !== null && $input->recordId !== '') {
            $payload['record'] = $input->recordId;
        }

        if ($input->choice !== null) {
            $payload['choice'] = $input->choice;
        }

        $jobs = new PluginJobs($action['name'], $input->code, $this->start, $this->registry, JobActor::person($input->actorId), notifyOnFinish: true);
        $id = $jobs->queue(
            $action['job'],
            $payload,
            $action['label'],
            new QueueOptions(uniqueKey: self::uniqueKey($action['id'], $input->recordId, $input->choice)),
        );

        return ['job' => $id, 'label' => $action['label']];
    }

    /**
     * The key that keeps a second click from queuing the same work while
     * one waits: the action alone on a settings button, or the action and
     * the row, with the choice when there was one, when the click came from a
     * table. The record id keeps its case;
     * a key over 64 characters is hashed.
     *
     * @since 1.9.0
     */
    public static function uniqueKey(string $action, ?string $recordId = null, ?string $choice = null): string
    {
        if ($recordId === null || $recordId === '') {
            return 'action:'.$action;
        }

        $about = $choice === null ? $recordId : "{$recordId}:{$choice}";
        $key = "action:{$action}:{$about}";

        if (strlen($key) <= self::KEY_LENGTH) {
            return $key;
        }

        return 'action:'.substr(sha1($action.':'.$about), 0, self::KEY_LENGTH - strlen('action:'));
    }
}

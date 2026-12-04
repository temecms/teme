<?php

/**
 * After a restore, asks the installer for the plugins and themes the backup
 * listed, each at the version it had (issue 643): one install request apiece,
 * asked for through the usual request one at a time, as only one may be open,
 * so the web process still writes no code. A package the usual rules refuse,
 * a private source without its key or one this server doesn't allow, is
 * recorded as failed saying why, which Status lists. The operator only.
 * Returns what was listed to ask for, what was refused at once and how many
 * the server already had.
 *
 * @package Teme
 * @since   1.12.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations;

use App\Domain\Extensions\ExtensionAction;
use App\Domain\Extensions\ExtensionKind;
use App\Domain\Extensions\Operations\Input\AskForRestoredExtensionsInput;
use App\Domain\Extensions\Operations\Input\RequestExtensionChangeInput;
use App\Domain\Extensions\Queries\ExtensionsScreen;
use App\Domain\Extensions\RequestStatus;
use App\Domain\Extensions\RestoredExtensionQueue;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\Operator;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Teme\Contracts\Operations\OperationInput;

final class AskForRestoredExtensions extends BaseOperation
{
    public function __construct(
        private readonly RequestExtensionChange $requests,
        private readonly ExtensionsScreen $extensions,
        private readonly RestoredExtensionQueue $queue,
    ) {}

    protected function authorize(OperationInput $input): void
    {
        if ($input->actorId() !== null || ! Operator::isPresent()) {
            throw new AuthorizationException('Only the operator at the server restores a site.');
        }
    }

    protected function validate(OperationInput $input): void {}

    /**
     * @return array{asked: list<string>, refused: array<string, string>, kept: int}
     */
    protected function perform(OperationInput $input): array
    {
        /** @var AskForRestoredExtensionsInput $input */
        // The same advisory lock every request takes, so none is recorded between two of these.
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [RequestExtensionChange::LOCK]);

        // Rows of an earlier restore come back inside the restored database: this backup's list replaces them, what still waited and what failed alike.
        DB::table('restored_extensions')->delete();
        $installed = $this->extensions->folderPackages();
        [$asked, $refused, $kept] = [[], [], 0];

        foreach ($this->wanted($input) as $package => $wanted) {
            $here = $installed[$package] ?? null;

            if ($here !== null && $here['version'] === $wanted['version']) {
                $kept++;

                continue;
            }

            $from = $this->installedFrom($package);
            // The source the installer wrote into composer.json first, but this server's own install record beats a "packagist" an older Teme wrote there for a package it never asked Packagist for. Never Packagist by default.
            $kind = $wanted['source'] ?? ($from->source_kind ?? null);

            if ($kind === 'packagist' && $from !== null && $from->source_kind !== null && $from->source_kind !== 'packagist') {
                $kind = $from->source_kind;
            }

            $same = $from !== null && $from->source_kind === $kind;
            $request = new RequestExtensionChangeInput(
                $here !== null && $here['requested'] ? ExtensionAction::Update : ExtensionAction::Install,
                $wanted['kind'],
                $package,
                $wanted['version'],
                $kind,
                $same ? $from->source_id : null,
                $same ? $from->upload_id : null,
            );
            // Refused now, for what never changes (a package name, a source kind), or when its turn comes.
            $reason = $kind === null
                ? __('Teme doesn’t know which source :name came from. Install it again from its source.', ['name' => $package])
                : $this->requests->refusal($request, behindOpen: true);
            $now = CarbonImmutable::now();
            $requestId = null;

            if ($reason !== null) {
                // A package that couldn't come back shows on Install requests as a failed request saying why.
                $requestId = strtolower((string) Str::ulid());
                DB::table('extension_requests')->insert([
                    ...$this->requests->row($request, $requestId),
                    'source_kind' => $kind,
                    'status' => RequestStatus::Failed->value,
                    'error' => $reason,
                    'finished_at' => $now,
                ]);
            }

            DB::table('restored_extensions')->insert([
                'id' => strtolower((string) Str::ulid()),
                'request_id' => $requestId,
                'run_id' => $input->runId,
                'package' => $package,
                'kind' => $wanted['kind']->value,
                'action' => $request->action->value,
                'constraint' => $wanted['version'],
                'source_kind' => $request->sourceKind,
                'source_id' => $request->sourceId,
                'upload_id' => $request->uploadId,
                'state' => $reason === null ? RestoredExtensionQueue::PENDING : RestoredExtensionQueue::FAILED,
                'error' => $reason,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($reason === null) {
                $asked[] = $package;
            } else {
                $refused[$package] = $reason;
            }
        }

        // The first now, if nothing is open; the installer's passes ask for the rest as each request ends.
        $this->queue->askNext();

        return ['asked' => $asked, 'refused' => $refused, 'kept' => $kept];
    }

    /**
     * The packages the backup's folder asked for by name that are plugins or
     * themes, each at the version its lock file fixed.
     *
     * @return array<string, array{version: string, kind: ExtensionKind, source: ?string}>
     */
    private function wanted(AskForRestoredExtensionsInput $input): array
    {
        return $this->listed($input->project, $input->lock);
    }

    /**
     * The packages a backup's composer.json asked for by name that are plugins
     * or themes, each at the version its lock fixed: what a restore will ask for.
     *
     * @param  array<string, mixed>  $project
     * @param  array<string, mixed>  $lock
     *
     * @return array<string, array{version: string, kind: ExtensionKind, source: ?string}>
     */
    public function listed(array $project, array $lock): array
    {
        $required = is_array($project['require'] ?? null) ? $project['require'] : [];
        $sources = is_array($project['extra']['teme']['sources'] ?? null) ? $project['extra']['teme']['sources'] : [];
        $locked = [];

        foreach (is_array($lock['packages'] ?? null) ? $lock['packages'] : [] as $package) {
            if (is_array($package) && is_string($package['name'] ?? null)) {
                $locked[$package['name']] = $package;
            }
        }

        $wanted = [];

        foreach (array_keys($required) as $name) {
            $package = $locked[$name] ?? null;
            $type = is_array($package) ? ($package['type'] ?? null) : null;
            $version = is_array($package) ? ($package['version'] ?? null) : null;
            $kind = $type === ExtensionKind::Plugin->packageType() ? ExtensionKind::Plugin : ($type === ExtensionKind::Theme->packageType() ? ExtensionKind::Theme : null);

            if ($kind === null || ! is_string($version) || $version === '' || $this->extensions->imageHas((string) $name)) {
                continue;
            }

            $wanted[(string) $name] = ['version' => $version, 'kind' => $kind, 'source' => is_string($sources[$name] ?? null) ? $sources[$name] : null];
        }

        return $wanted;
    }

    /**
     * The last finished install of the package here, which holds the saved
     * source or upload it came from; null when no request here made it. Never
     * an update, which an older Teme may have recorded as Packagist.
     */
    private function installedFrom(string $package): ?object
    {
        return DB::table('extension_requests')
            ->where('package', $package)
            ->where('action', ExtensionAction::Install->value)
            ->where('status', RequestStatus::Done->value)
            ->orderByDesc('requested_at')
            ->first(['source_kind', 'source_id', 'upload_id']);
    }
}

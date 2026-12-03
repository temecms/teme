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
 * @since   next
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

        // Restoring the same backup again starts its list over.
        DB::table('restored_extensions')->where('run_id', $input->runId)->delete();
        $installed = $this->extensions->folderPackages();
        [$asked, $refused, $kept] = [[], [], 0];

        foreach ($this->wanted($input) as $package => $wanted) {
            $here = $installed[$package] ?? null;

            if ($here !== null && $here['version'] === $wanted['version']) {
                $kept++;

                continue;
            }

            $from = $this->installedFrom($package);
            $request = new RequestExtensionChangeInput(
                $here !== null && $here['requested'] ? ExtensionAction::Update : ExtensionAction::Install,
                $wanted['kind'],
                $package,
                $wanted['version'],
                $from->source_kind ?? $wanted['source'],
                $from->source_id ?? null,
                $from->upload_id ?? null,
            );
            // Refused now, for what never changes (a package name, a source kind), or when its turn comes.
            $reason = $this->requests->refusal($request, behindOpen: true);
            $now = CarbonImmutable::now();
            DB::table('restored_extensions')->insert([
                'id' => strtolower((string) Str::ulid()),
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
        $required = is_array($input->project['require'] ?? null) ? $input->project['require'] : [];
        $sources = is_array($input->project['extra']['teme']['sources'] ?? null) ? $input->project['extra']['teme']['sources'] : [];
        $locked = [];

        foreach (is_array($input->lock['packages'] ?? null) ? $input->lock['packages'] : [] as $package) {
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
     * The last finished install or update of the package here, which holds the
     * saved source or upload it came from; null when no request here made it.
     */
    private function installedFrom(string $package): ?object
    {
        return DB::table('extension_requests')
            ->where('package', $package)
            ->whereIn('action', [ExtensionAction::Install->value, ExtensionAction::Update->value])
            ->where('status', RequestStatus::Done->value)
            ->orderByDesc('requested_at')
            ->first(['source_kind', 'source_id', 'upload_id']);
    }
}

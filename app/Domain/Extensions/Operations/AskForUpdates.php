<?php

/**
 * Asks to update several installed plugins or themes (issue 1373). Only one
 * request runs at a time, so they wait their turn in the queue a restored
 * backup uses, and the installer asks for each as the one before it ends,
 * whether or not a page is open. Someone who may install, with a fresh
 * password. Refused whole when one of them can't be asked for, saying why.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations;

use App\Domain\Extensions\ExtensionAction;
use App\Domain\Extensions\Operations\Concerns\AuthorizesExtensionChanges;
use App\Domain\Extensions\Operations\Input\AskForUpdatesInput;
use App\Domain\Extensions\Operations\Input\RequestExtensionChangeInput;
use App\Domain\Extensions\RestoredExtensionQueue;
use App\Domain\Support\Operations\BaseOperation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;

final class AskForUpdates extends BaseOperation implements RequiresElevation
{
    use AuthorizesExtensionChanges;

    public function __construct(
        private readonly RequestExtensionChange $requests,
        private readonly RestoredExtensionQueue $queue,
    ) {}

    public function requiresElevation(OperationInput $input): bool
    {
        return true;
    }

    protected function validate(OperationInput $input): void
    {
        /** @var AskForUpdatesInput $input */
        if ($input->versions === []) {
            throw ValidationException::withMessages(['request' => [__('Choose at least one to update.')]]);
        }

        foreach ($input->versions as $package => $version) {
            $refusal = $this->requests->refusal($this->request($input, $package, $version), behindOpen: true);

            if ($refusal !== null) {
                throw ValidationException::withMessages(['request' => [$refusal]]);
            }
        }
    }

    /**
     * How many were put in line; one already waiting isn't asked for twice.
     */
    protected function perform(OperationInput $input): int
    {
        /** @var AskForUpdatesInput $input */
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [RequestExtensionChange::LOCK]);
        $run = RestoredExtensionQueue::UPDATES.strtolower((string) Str::ulid());
        $busy = [
            ...DB::table('restored_extensions')->where('state', RestoredExtensionQueue::PENDING)->pluck('package'),
            ...DB::table('extension_requests')->whereIn('status', RequestExtensionChange::OPEN)->whereNotNull('package')->pluck('package'),
        ];
        $asked = 0;

        foreach ($input->versions as $package => $version) {
            if (in_array($package, $busy, true)) {
                continue;
            }

            $now = CarbonImmutable::now();
            $row = $this->requests->row($this->request($input, $package, $version), '');
            DB::table('restored_extensions')->insert([
                'id' => strtolower((string) Str::ulid()),
                'run_id' => $run,
                'package' => $package,
                'kind' => $input->kind->value,
                'action' => ExtensionAction::Update->value,
                'constraint' => $version,
                'source_kind' => $row['source_kind'],
                'source_id' => $row['source_id'],
                'state' => RestoredExtensionQueue::PENDING,
                'requested_by' => $input->actorId() === null ? null : (int) $input->actorId(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $asked++;
        }

        $this->queue->askNext();

        return $asked;
    }

    private function request(AskForUpdatesInput $input, string $package, string $version): RequestExtensionChangeInput
    {
        return new RequestExtensionChangeInput(ExtensionAction::Update, $input->kind, $package, $version, actorId: $input->actorId());
    }
}

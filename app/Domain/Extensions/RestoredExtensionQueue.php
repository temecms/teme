<?php

/**
 * The plugins and themes a restored backup listed, asked for one at a time
 * (issue 643): only one extension request may be open, so each waits as a row
 * of its own until the one before has ended, and is then asked for through
 * the usual request, with the usual refusals. A package that is refused
 * stays as a failed row saying why, which Status lists.
 *
 * @package Teme
 * @since   1.12.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions;

use App\Domain\Extensions\Operations\Input\RequestExtensionChangeInput;
use App\Domain\Extensions\Operations\RequestExtensionChange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final readonly class RestoredExtensionQueue
{
    /** What a run of updates asked for from the Plugins screen is called, before its own ID; every other run is a restore's. */
    public const string UPDATES = 'updates:';

    public const string PENDING = 'pending';

    public const string ASKED = 'asked';

    public const string FAILED = 'failed';

    public function __construct(private RequestExtensionChange $requests) {}

    /**
     * Whether a package waits to be asked for.
     */
    public static function hasPending(): bool
    {
        return Schema::hasTable('restored_extensions') && DB::table('restored_extensions')->where('state', self::PENDING)->exists();
    }

    /** Returns whether the installer can still finish a restored extension. */
    public static function installing(): bool
    {
        if (! Schema::hasTable('restored_extensions') || DB::table('extension_requests')->where('status', RequestStatus::Waiting->value)->exists()) {
            return false;
        }

        $restored = DB::table('restored_extensions')->where('run_id', 'not like', self::UPDATES.'%');

        return (clone $restored)->where('state', self::PENDING)->exists() || $restored
            ->join('extension_requests', 'extension_requests.id', '=', 'restored_extensions.request_id')
            ->whereIn('extension_requests.status', [RequestStatus::Requested->value, RequestStatus::Running->value])->exists();
    }

    /**
     * Asks for the oldest package waiting, when no request is open, and
     * returns the request's ID; a package the rules refuse is marked failed
     * and the next is tried. Returns null when nothing was asked.
     */
    public function askNext(): ?string
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [RequestExtensionChange::LOCK]);

        while (! DB::table('extension_requests')->whereIn('status', RequestExtensionChange::OPEN)->exists()) {
            $wait = DB::table('restored_extensions')->where('state', self::PENDING)->orderBy('created_at')->orderBy('id')->lockForUpdate()->first();

            if ($wait === null) {
                return null;
            }

            $input = new RequestExtensionChangeInput(
                ExtensionAction::from((string) $wait->action),
                ExtensionKind::from((string) $wait->kind),
                (string) $wait->package,
                (string) $wait->constraint,
                $wait->source_kind === null ? null : (string) $wait->source_kind,
                $wait->source_id === null ? null : (string) $wait->source_id,
                $wait->upload_id === null ? null : (string) $wait->upload_id,
                $wait->requested_by === null ? null : (string) $wait->requested_by,
            );
            $reason = $this->requests->refusal($input);

            if ($reason !== null) {
                DB::table('restored_extensions')->where('id', $wait->id)->update(['state' => self::FAILED, 'error' => $reason, 'updated_at' => CarbonImmutable::now()]);

                continue;
            }

            $id = strtolower((string) Str::ulid());
            DB::table('extension_requests')->insert($this->requests->row($input, $id));
            DB::table('restored_extensions')->where('id', $wait->id)->update(['state' => self::ASKED, 'request_id' => $id, 'updated_at' => CarbonImmutable::now()]);

            return $id;
        }

        return null;
    }
}

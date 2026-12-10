<?php

/**
 * Renews the keys of connected accounts that are about to run out, as the
 * operator, once an hour. An account whose service refuses the renewal is
 * marked as needing its person to sign in again.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Accounts\Models\ConnectedAccount;
use App\Domain\Accounts\Operations\Input\RenewAccountTokensInput;
use App\Domain\Accounts\Operations\RenewAccountTokens;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Console\Command;

final class RenewConnectedAccounts extends Command
{
    /** @var string */
    protected $signature = 'teme:accounts:renew';

    /** @var string */
    protected $description = 'Renew the keys of connected accounts before they expire';

    /** An account is renewed when its key runs out within this many minutes: more than the hour between runs. */
    private const int WITHIN_MINUTES = 90;

    public function handle(RenewAccountTokens $renew): int
    {
        // The operator, as the other scheduled commands are (docs/architecture/operations.md).
        $this->laravel->instance(Elevation::class, new OperatorElevation);

        $renewed = 0;
        $reconnect = 0;

        $due = ConnectedAccount::query()
            ->where('state', ConnectedAccount::CONNECTED)
            ->whereNotNull('refresh_token')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now()->addMinutes(self::WITHIN_MINUTES))
            ->orderBy('expires_at')
            ->limit(500)
            ->pluck('id');

        foreach ($due as $id) {
            $outcome = $renew->execute(new RenewAccountTokensInput((string) $id));
            $renewed += $outcome === RenewAccountTokens::RENEWED ? 1 : 0;
            $reconnect += $outcome === RenewAccountTokens::RECONNECT ? 1 : 0;
        }

        $this->info(__('Renewed :renewed, :reconnect need to sign in again.', ['renewed' => $renewed, 'reconnect' => $reconnect]));

        return self::SUCCESS;
    }
}

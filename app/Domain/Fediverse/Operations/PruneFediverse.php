<?php

/**
 * Removes the remote accounts the site no longer needs: unseen for 30
 * days, following none of its actors and the author of no reply; and the
 * activities it sent over 90 days ago, but for each account's newest 20.
 * For whoever holds settings.fediverse.manage, or the operator; returns
 * how many accounts it removed.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Fediverse\Operations;

use App\Domain\Fediverse\Models\FediverseObject;
use App\Domain\Fediverse\Models\Follower;
use App\Domain\Fediverse\Models\RemoteActor;
use App\Domain\Fediverse\Operations\Concerns\AuthorizesFediverseWork;
use App\Domain\Fediverse\Operations\Input\PruneFediverseInput;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Operations\OperationInput;

final class PruneFediverse extends BaseOperation
{
    use AuthorizesFediverseWork;

    /** How long an account goes unseen before it may be pruned. */
    public const int UNSEEN_DAYS = 30;

    /** How long a sent activity is kept, with its deliveries. */
    public const int SENT_DAYS = 90;

    /** How many of an account's newest activities are kept, however old: its outbox shows them. */
    public const int KEPT_ACTIVITIES = 20;

    protected function authorize(OperationInput $input): void
    {
        $this->authorizeFediverseWork($input, 'Not permitted to prune fediverse accounts.');
    }

    protected function validate(OperationInput $input): void
    {
        //
    }

    protected function perform(OperationInput $input): int
    {
        /** @var PruneFediverseInput $input */
        // Each activity's deliveries go with it (issue 1610); one still to be delivered stays.
        DB::delete(<<<'SQL'
            DELETE FROM fediverse_activities a
            USING (SELECT id, row_number() OVER (PARTITION BY local_actor_id ORDER BY created_at DESC, id DESC) AS place FROM fediverse_activities) AS ranked
            WHERE ranked.id = a.id AND ranked.place > ? AND a.created_at < ?
              AND NOT EXISTS (SELECT 1 FROM fediverse_deliveries d WHERE d.activity_id = a.id AND d.state = 'queued')
            SQL, [self::KEPT_ACTIVITIES, now()->subDays(self::SENT_DAYS)]);

        return RemoteActor::query()
            ->where('fetched_at', '<', now()->subDays(self::UNSEEN_DAYS))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from((new Follower)->getTable())->whereColumn('remote_actor_id', 'fediverse_remote_actors.id'))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from((new FediverseObject)->getTable())->whereColumn('remote_actor_id', 'fediverse_remote_actors.id')->where('kind', FediverseObject::REPLY))
            ->delete();
    }
}

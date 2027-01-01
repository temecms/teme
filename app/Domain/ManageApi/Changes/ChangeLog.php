<?php

/**
 * What each token and each connected app changed (issue 1880), and the limit
 * on how much one may change in an hour: a brake for an assistant that runs
 * away with itself. An undo goes through the same actions and leaves no line
 * of its own: it marks the one it undid.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Changes;

use App\Domain\ManageApi\ApiCaller;
use App\Domain\ManageApi\ManageApiProblem;
use App\Domain\ManageApi\ManageApiSettings;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Teme\Contracts\Notices\NoticeMessage;
use Teme\Contracts\Notices\Notices;

final readonly class ChangeLog
{
    /** The notice that a connection reached its limit. */
    public const string NOTICE = 'apps.limit_reached';

    /** The days a line is kept. */
    public const int DAYS = 180;

    public function __construct(private Notices $notices, private Repository $cache) {}

    /**
     * Asked before a change is made: refuses one more than the hour allows,
     * and tells administrators once an hour that it came to that.
     *
     * @throws ManageApiProblem
     */
    public function ready(ApiCaller $caller): void
    {
        if ($caller->isPerson()) {
            return;
        }

        $limit = ManageApiSettings::changesPerHour();
        $hour = Date::now()->subHour();
        $made = DB::table('api_changes')->where('key_id', $caller->keyId)->where('created_at', '>', $hour)->orderByDesc('created_at')->limit($limit)->pluck('created_at');

        if ($made->count() < $limit) {
            return;
        }

        if ($this->cache->add('teme.api-changes-limit.'.$caller->keyId, true, 3600)) {
            $this->notices->sendToAudience(self::NOTICE, new NoticeMessage(
                subject: __(':app reached its limit of changes', ['app' => $caller->keyName]),
                lines: [
                    __(':app made :count changes in an hour, the most it may. It is asked to wait.', ['app' => $caller->keyName, 'count' => $limit]),
                    __('If you didn’t expect that, stop it, or undo what it did.'),
                ],
                actionLabel: __('See what it did'),
                actionRoute: 'settings.management-api',
            ));
        }

        // The oldest of them leaves the hour first, and makes room for one.
        throw ManageApiProblem::tooManyChanges($limit, max(1, (int) ceil(Date::now()->diffInSeconds(Date::parse((string) $made->last())->addHour()))));
    }

    /**
     * Notes a change that was made.
     *
     * @param  array<string, mixed>|null  $undo  what UndoChange needs to put it back, or null when it can't be undone
     * @param  list<string>  $parts
     */
    public function made(ApiCaller $caller, ChangeKind $kind, string $subjectId, string $name, ?array $undo = null, array $parts = []): void
    {
        if ($caller->isPerson()) {
            return;
        }

        DB::table('api_changes')->insert([
            'id' => strtolower((string) Str::ulid()),
            'key_id' => $caller->keyId,
            'kind' => $kind->value,
            'subject_id' => $subjectId,
            'subject_name' => $name,
            'parts' => json_encode($parts, JSON_THROW_ON_ERROR),
            'undo' => $undo === null ? null : json_encode((object) $undo, JSON_THROW_ON_ERROR),
            'created_at' => Date::now(),
        ]);
    }

    /**
     * Keeps an item's changes undoable once Teme itself replaced revisions
     * with the same words in new ones, as it does when the pictures of an
     * article are copied into the library (issue 587).
     *
     * @param  array<string, string>  $moved  the new revision by the one it replaced
     */
    public function follow(string $itemId, array $moved): void
    {
        foreach ($moved as $from => $to) {
            foreach (['revision', 'was'] as $name) {
                DB::table('api_changes')->where('subject_id', $itemId)->whereNull('undone_at')->where('undo->'.$name, (string) $from)->update(['undo->'.$name => $to]);
            }
        }
    }

    /** Forgets lines past their days. */
    public function prune(): int
    {
        return DB::table('api_changes')->where('created_at', '<', Date::now()->subDays(self::DAYS))->delete();
    }
}

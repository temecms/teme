<?php

/**
 * Tells the people who may update that a release of Teme is available (issue 1002): one Inbox entry for each
 * person and release, sent from the hourly release check when the release first appears. A security release
 * says it fixes a security problem. Sent as each person, so no Operation of the check's own is involved.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates;

use App\Domain\Notices\NoticeMail;
use App\Domain\Notices\SendOnce;
use App\Domain\Updates\Queries\UpdateAdministrators;
use Teme\Contracts\Notices\NoticeMessage;
use Throwable;

final readonly class AnnounceNewReleases
{
    public const string KIND = 'updates.available';

    public function __construct(private SendOnce $once, private UpdateAdministrators $administrators) {}

    /**
     * Sends the notice for each of $releases, newest last, to everyone who may update, unless they already got it.
     *
     * One person's notice that can't be sent is reported and stops no one else's.
     *
     * @param  list<array{version: string, security: bool}>  $releases
     *
     * @return list<string> the versions someone's notice couldn't be sent for
     */
    public function send(array $releases): array
    {
        $unsent = [];

        foreach ($releases as $release) {
            $notice = new NoticeMail(self::KIND, new NoticeMessage(
                subject: __('Teme :version is available', ['version' => $release['version']]),
                lines: [$release['security'] ? __('It fixes a security problem. Update soon.') : __('Open Tools › Updates to see what is new and to update.')],
                actionLabel: __('See the update'),
                actionRoute: 'tools.updates.index',
            ));

            foreach ($this->administrators->all() as $person) {
                // The key is the whole once-only rule: a person has the notice for a version one time.
                try {
                    $this->once->to(null, $person, $notice, self::KIND.':'.$release['version']);
                } catch (Throwable $failure) {
                    report($failure);
                    $unsent[] = $release['version'];
                }
            }
        }

        return array_values(array_unique($unsent));
    }
}

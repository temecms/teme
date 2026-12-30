<?php

/**
 * The kinds of notice core sends (I-3375), in the order the account's
 * notifications screen lists the ones a person may turn off. The backup and
 * update emails stay required, as I-2409 and I-3326 decided.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Notices;

use App\Domain\Comments\CommentEmails;
use App\Domain\Comments\CommentModeration;
use App\Domain\ManageApi\Changes\ChangeLog;
use App\Domain\ManageApi\ManageApiAccess;
use App\Domain\Plugins\Area\CodeScripts;
use App\Domain\Plugins\PluginAccess;
use App\Domain\Plugins\RecordHosts;
use App\Domain\Settings\Modules;
use App\Domain\SiteCode\SiteCode;
use App\Models\User;
use Teme\Contracts\Notices\NoticeKind;

final class BuiltInNotices
{
    public static function register(NoticeRegistry $registry): void
    {
        $registry->register(new NoticeKind(
            CommentEmails::WAITING,
            'Email me when a comment waits for approval',
            audience: CommentModeration::LOOK_AFTER,
            reason: 'You get this email because you look after comments on :site.',
        ));
        $registry->rules(CommentEmails::WAITING, new NoticeRules(
            offered: fn (): bool => Modules::on(Modules::COMMENTS),
            sends: fn (): bool => CommentEmails::sends(CommentEmails::WAITING),
            switchedOff: 'Settings › Comments has turned this email off for everyone.',
            labelFor: fn (User $user): string => $user->can(CommentModeration::EVERY_ITEM)
                ? __('Email me when a comment waits for approval')
                : __('Email me when a comment on my posts and pages waits for approval'),
        ));

        $registry->register(new NoticeKind(
            CommentEmails::APPROVED,
            'Email me when a comment on my posts and pages is approved',
            audience: 'content.create',
            reason: 'You get this email because you wrote this :word.',
        ));
        $registry->rules(CommentEmails::APPROVED, new NoticeRules(
            offered: fn (): bool => Modules::on(Modules::COMMENTS),
            sends: fn (): bool => CommentEmails::sends(CommentEmails::APPROVED),
            switchedOff: 'Settings › Comments has turned this email off for everyone.',
        ));

        $registry->register(new NoticeKind(
            CodeScripts::NOTICE,
            'Email me when a plugin’s script waits for approval',
            audience: SiteCode::ABILITY,
            reason: 'You get this email because you may change the code of :site.',
        ));
        $registry->rules(CodeScripts::NOTICE, new NoticeRules(
            offered: fn (): bool => ! SiteCode::disallowed(),
        ));

        // Only a plugin whose records name hosts ever sends it (issue 469).
        $registry->register(new NoticeKind(
            RecordHosts::NOTICE,
            'Email me when a plugin asks to reach a new host',
            audience: PluginAccess::MANAGE,
            reason: 'You get this email because you may manage the plugins of :site.',
        ));

        // Once an hour at most for each app or token (issue 1880).
        $registry->register(new NoticeKind(
            ChangeLog::NOTICE,
            'Tell me when an app or an AI assistant reaches its limit of changes',
            audience: ManageApiAccess::ABILITY,
            channels: [NoticeKind::INBOX, NoticeKind::MAIL],
            defaults: [NoticeKind::INBOX, NoticeKind::MAIL],
            reason: 'You get this email because you may connect apps to :site.',
        ));

        $registry->register(new NoticeKind('backups.alert', 'Backup alerts', audience: 'backups.manage', required: true, reason: 'Every administrator of :site gets this email.'));
        $registry->register(new NoticeKind('updates.update', 'Updates of Teme', audience: 'updates.manage', required: true, reason: 'Every administrator of :site gets this email.'));
        // One Inbox entry for each release, to those who may update (issue 1002); no email unless a person turns it on.
        $registry->register(new NoticeKind(
            'updates.available',
            'Tell me when a new release of Teme is available',
            audience: 'updates.manage',
            channels: [NoticeKind::INBOX, NoticeKind::MAIL],
            defaults: [NoticeKind::INBOX],
        ));
        $registry->register(new NoticeKind('users.invitation', 'Invitations', required: true));
        $registry->register(new NoticeKind('users.password_changed', 'Password changed', required: true));
        $registry->register(new NoticeKind('users.password_reset', 'Password reset links', required: true));
        $registry->register(new NoticeKind('privacy.exported', 'Personal data exports', required: true, reason: 'You get this email because you asked this site for your personal data.'));
        $registry->register(new NoticeKind('privacy.erased', 'Personal data erasures', required: true, reason: 'You get this email because you asked this site to erase your personal data.'));
    }
}

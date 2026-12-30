<?php

/**
 * Every hook the contracts package publishes, in the order the reference
 * lists them (I-3353). A plugin's manifest names hooks by their short
 * names, which are unique across the package.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Hooks\Reference;

use Teme\Contracts\People\PersonChanged;
use Teme\Contracts\People\PersonRoleChanged;
use Teme\Contracts\People\PersonSuspended;
use Teme\Contracts\People\PersonDeleted;
use Teme\Contracts\Menus\MenuChanged;
use Teme\Contracts\Menus\MenuItems;
use Teme\Contracts\Content\BeforeTrash;
use Teme\Contracts\Media\BeforeUpload;
use Teme\Contracts\Media\NewMediaDetails;
use Teme\Contracts\Search\SearchWords;
use Teme\Contracts\Search\SearchOrder;
use Teme\Contracts\Cache\PagesPurged;
use Teme\Contracts\Comments\CommentStatusChanged;
use Teme\Contracts\Cards\CardsSaved;
use Teme\Contracts\Content\ArticleLinks;
use Teme\Contracts\Content\BeforeSave;
use Teme\Contracts\Content\BeforeSaveChange;
use Teme\Contracts\Content\ContentDeleted;
use Teme\Contracts\Content\ContentPublished;
use Teme\Contracts\Content\ContentRestored;
use Teme\Contracts\Content\ContentReviewChanged;
use Teme\Contracts\Content\ContentSaved;
use Teme\Contracts\Content\ContentScheduled;
use Teme\Contracts\Content\ContentStageChanged;
use Teme\Contracts\Content\ContentTrashed;
use Teme\Contracts\Content\ContentUnpublished;
use Teme\Contracts\Content\ContentVisibilityChanged;
use Teme\Contracts\Content\ItemAddressChanged;
use Teme\Contracts\Fediverse\ActivityReceived;
use Teme\Contracts\Fediverse\ActivitySent;
use Teme\Contracts\Fediverse\ActorDocumentBuilt;
use Teme\Contracts\Fediverse\CollectActivityHandlers;
use Teme\Contracts\Fediverse\CollectObjectBuilders;
use Teme\Contracts\Fediverse\ObjectBuilt;
use Teme\Contracts\Feeds\FeedsChanged;
use Teme\Contracts\Hooks\Hook;
use Teme\Contracts\Hooks\PluginHookEvent;
use Teme\Contracts\Media\MediaDeleted;
use Teme\Contracts\Media\MediaRestored;
use Teme\Contracts\Media\MediaStored;
use Teme\Contracts\Media\MediaTrashed;
use Teme\Contracts\Media\MediaUpdated;
use Teme\Contracts\People\PersonInvited;
use Teme\Contracts\People\PersonJoined;
use Teme\Contracts\People\PersonSignedIn;
use Teme\Contracts\People\PersonSignedOut;
use Teme\Contracts\Accounts\AccountReconnectNeeded;
use Teme\Contracts\Accounts\AccountRemoved;
use Teme\Contracts\People\SignInFailed;
use Teme\Contracts\Privacy\CollectPersonalDataHolders;
use Teme\Contracts\Settings\SettingsChanged;
use Teme\Contracts\Taxonomy\TermAssigned;
use Teme\Contracts\Taxonomy\TermCreated;
use Teme\Contracts\Taxonomy\TermDeleted;
use Teme\Contracts\Taxonomy\TermUpdated;

final class HookCatalogue
{
    /** @var list<class-string<Hook>> */
    public const array HOOKS = [
        ContentSaved::class,
        ContentPublished::class,
        ContentUnpublished::class,
        ItemAddressChanged::class,
        ContentScheduled::class,
        ContentTrashed::class,
        ContentRestored::class,
        ContentVisibilityChanged::class,
        ContentStageChanged::class,
        ContentReviewChanged::class,
        ContentDeleted::class,
        MediaStored::class,
        MediaUpdated::class,
        MediaTrashed::class,
        MediaRestored::class,
        MediaDeleted::class,
        TermCreated::class,
        TermUpdated::class,
        TermDeleted::class,
        TermAssigned::class,
        PagesPurged::class,
        CommentStatusChanged::class,
        SettingsChanged::class,
        CollectPersonalDataHolders::class,
        ActivityReceived::class,
        ActivitySent::class,
        CollectActivityHandlers::class,
        CollectObjectBuilders::class,
        ObjectBuilt::class,
        ActorDocumentBuilt::class,
        FeedsChanged::class,
        CardsSaved::class,
        ArticleLinks::class,
        BeforeSave::class,
        BeforeSaveChange::class,
        PersonInvited::class,
        PersonJoined::class,
        PersonSignedIn::class,
        SignInFailed::class,
        PersonSignedOut::class,
        PersonChanged::class,
        PersonRoleChanged::class,
        PersonSuspended::class,
        PersonDeleted::class,
        MenuChanged::class,
        MenuItems::class,
        BeforeTrash::class,
        BeforeUpload::class,
        NewMediaDetails::class,
        SearchWords::class,
        SearchOrder::class,
        // Connected accounts (lane A).
        AccountReconnectNeeded::class,
        AccountRemoved::class,
        PluginHookEvent::class,
    ];
}

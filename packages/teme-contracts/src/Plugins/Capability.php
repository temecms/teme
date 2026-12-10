<?php

/**
 * What a plugin can ask an administrator to let it do in the first release.
 *
 * @package Teme
 * @since   0.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Plugins;

/**
 * What a plugin can ask an administrator to let it do in the first release.
 * ContentRead unlocks the content-reading hooks, ContentWrite the content
 * door, MediaRead the media-reading hooks, MediaWrite the media door,
 * ContentInsert the article insertion points, Http the outbound door to the
 * hosts the plugin names, Jobs the door that queues the plugin's declared
 * background work, RoutesPublic the door that answers the plugin's declared
 * public addresses, and ImportWordPress hands an import the data the plugin
 * declares under its manifest's `imports`, read from the WordPress site Teme
 * imports. FediverseRead unlocks the fediverse hooks and who follows the
 * site's accounts, and FediverseSend the door that sends activities to those
 * followers. FeedsLinks lets the plugin add the links its manifest
 * declares under `contributes.feedLinks`, such as a WebSub hub, to every
 * feed (`@since 1.0.0`). PagesInsert unlocks the places to add content on every public
 * page: the head, the top and bottom of the body, between the items of a
 * list, beside a theme's regions, and fixed to the screen's edge. Ai opens
 * SiteAi, the site's own AI connection, for the tasks the plugin declares
 * (1.0.0). PeopleRead opens the door that names the site's people: who
 * writes, who is invited, who joins; never an email or a role. NoticesSend
 * opens the Notices door, for the kinds of notice the
 * plugin declares, and ContentLinks the hook that sets attributes on the
 * links an article draws. PagesHead lets the plugin add `<meta>` tags and
 * structured data to public pages' heads, and Sitemaps its own sitemaps to
 * the site's sitemap index, those its manifest declares (1.1.0).
 * DirectoryRead opens VerifiedDirectory, Teme's plugin and theme directory as
 * Teme verified it, and ContentSubmissions the Submissions door, which keeps
 * what a visitor sends from a public form as an item waiting for review (1.3.0).
 * SecurityLog opens the SecurityLines door, which writes lines of the kinds the
 * plugin declares under `contributes.securityLog` into core's security log (1.9.0).
 * Redirects opens the RedirectWriter door, to add, list and remove the plugin's own redirects.
 * TermsWrite opens the TermWriter door, to create, update, list and remove terms of the taxonomies the plugin owns.
 * SiteScripts lets the plugin's built scripts, those its manifest declares under contributes.scripts,
 * run in visitors' browsers on the public pages that draw its output (@since 1.9.0).
 * RequestsGate opens GateRules, to publish the rules Teme refuses visitors with:
 * by address, country, browser, path and rate (@since 1.11.0).
 * Tools lets the plugin offer the tools its manifest declares under
 * contributes.tools, run from the management API with a preview first (@since 1.17.0).
 * MeaningRead opens SiteMeaning, to find which published items are closest in
 * meaning to one of them, or to a text it sends (@since 1.19.0).
 * PluginsAsk opens PluginActions, to ask another plugin to act, for the actions its
 * manifest lists under `asks`, and HooksListenPlugins lets it hear the notifications
 * every plugin declares, with PluginHookEvent (@since 1.20.0).
 * CardsAttributes lets the plugin add the settings its manifest declares under
 * contributes.cardAttributes to the image, gallery, video and embed cards, and
 * ContentStatuses the editorial stages its manifest declares under
 * contributes.statuses, kinds of draft (@since 1.20.0).
 *
 * @since 0.5.0
 */
enum Capability: string
{
    /** @since 0.5.0 */
    case ContentRead = 'content.read';

    /** @since 1.0.0 */
    case ContentWrite = 'content.write';

    /** @since 0.5.0 */
    case MediaRead = 'media.read';

    /** @since 1.0.0 */
    case MediaWrite = 'media.write';

    /** @since 1.0.0 */
    case ContentInsert = 'content.insert';

    /** @since 0.5.0 */
    case Http = 'http';

    /** @since 1.0.0 */
    case Jobs = 'jobs';

    /** @since 1.0.0 */
    case RoutesPublic = 'routes.public';

    /** @since 1.0.0 */
    case ImportWordPress = 'import.wordpress';

    /** @since 1.0.0 */
    case FediverseRead = 'fediverse.read';

    /** @since 1.0.0 */
    case FediverseSend = 'fediverse.send';

    /** @since 1.0.0 */
    case FeedsLinks = 'feeds.links';

    /** @since 1.0.0 */
    case PagesInsert = 'pages.insert';

    /** @since 1.0.0 */
    case Ai = 'ai';

    /** @since 1.0.0 */
    case PeopleRead = 'people.read';

    /** @since 1.0.0 */
    case NoticesSend = 'notices.send';

    /** @since 1.0.0 */
    case ContentLinks = 'content.links';

    /** @since 1.1.0 */
    case PagesHead = 'pages.head';

    /** @since 1.1.0 */
    case Sitemaps = 'sitemaps';

    /** @since 1.3.0 */
    case DirectoryRead = 'directory.read';

    /** @since 1.3.0 */
    case ContentSubmissions = 'content.submissions';

    /** @since 1.7.0 */
    case Redirects = 'redirects';

    /** @since 1.8.0 */
    case CommentsCheck = 'comments.check';

    /** @since 1.8.0 */
    case SearchRead = 'search.read';

    /** @since 1.8.0 */
    case ImportRead = 'import.read';

    /** @since 1.9.0 */
    case SecurityLog = 'security.log';

    /** @since 1.9.0 */
    case TermsWrite = 'terms.write';

    /** @since 1.9.0 */
    case SiteScripts = 'site.scripts';

    /** @since 1.11.0 */
    case RequestsGate = 'requests.gate';

    /** @since 1.17.0 */
    case Tools = 'tools';

    /** @since 1.19.0 */
    case MeaningRead = 'meaning.read';

    /** @since 1.20.0 */
    case PluginsAsk = 'plugins.ask';

    /** @since 1.20.0 */
    case HooksListenPlugins = 'hooks.listen-plugins';

    /** @since 1.20.0 */
    case MediaSources = 'media.sources';

    /** @since 1.20.0 */
    case CardsAttributes = 'cards.attributes';

    /** @since 1.20.0 */
    case ContentStatuses = 'content.statuses';

    /**
     * Draw its own screens in the admin, with its own React code, inside Teme's frame (issue 821).
     *
     * @since 1.21.0
     */
    case AdminCode = 'admin.code';

    /**
     * Hear when people sign in, fail to sign in and sign out.
     *
     * @since 1.22.0
     */
    case PeopleSignins = 'people.signins';

    /**
     * Read back its own lines in the security log and what its own rules did.
     *
     * @since 1.22.0
     */
    case SecurityRead = 'security.read';

    /**
     * Add the security headers its manifest declares under contributes.pageHeaders to every public page.
     *
     * @since 1.22.0
     */
    case PagesHeaders = 'pages.headers';

    /**
     * Be the site's consent provider, declared under contributes.consent: the plugin
     * whose banner decides which marked scripts may run before a reader agrees.
     *
     * @since 1.22.0
     */
    case SiteConsent = 'site.consent';

    /** @since 1.23.0 */
    case FiguresProvide = 'figures.provide';

    /**
     * Use the site's connected accounts on the providers it declares, without ever seeing a key.
     *
     * @since 1.23.0
     */
    case AccountsUse = 'accounts.use';
}

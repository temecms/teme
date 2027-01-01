<?php

/**
 * The words the Plugins page and its consent dialog use for what a plugin
 * asks to do and what it listens for (I-3353): a person never reads a
 * capability name or a hook's class name.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins;

use App\Domain\Ai\Plugins\DeclaredAiTask;
use Closure;
use Teme\Contracts\Plugins\Capability;

final readonly class PluginWords
{
    /** What each hook means, by its short name, in the order the reference lists them. */
    private const array HOOKS = [
        'ContentSaved' => 'an item saved',
        'ContentPublished' => 'an item published',
        'ContentUnpublished' => 'an item unpublished',
        'ItemAddressChanged' => 'an item’s address changed',
        'ContentScheduled' => 'an item scheduled',
        'ContentTrashed' => 'an item moved to the trash',
        'ContentRestored' => 'an item taken out of the trash',
        'ContentVisibilityChanged' => 'an item made private or public',
        'ContentStageChanged' => 'a draft moved to another stage',
        'ContentReviewChanged' => 'an item sent for review, approved or returned',
        'ContentDeleted' => 'an item deleted for good',
        'MediaStored' => 'a file uploaded or replaced',
        'MediaUpdated' => 'a file’s details changed',
        'MediaTrashed' => 'a file moved to the trash',
        'MediaRestored' => 'a file taken out of the trash',
        'MediaDeleted' => 'a file deleted for good',
        'TermCreated' => 'a category or tag created',
        'TermUpdated' => 'a category or tag changed',
        'TermDeleted' => 'a category or tag deleted',
        'TermAssigned' => 'an item’s categories or tags changed',
        'PagesPurged' => 'the public pages a change purged',
        'CommentStatusChanged' => 'a comment’s status changed',
        'SettingsChanged' => 'a setting changed',
        'CardsSaved' => 'its own cards placed, changed or removed',
        'ArticleLinks' => 'an article’s links drawn',
        'PersonChanged' => 'a person’s name or public profile changed',
        'PersonRoleChanged' => 'what a person may do changed',
        'PersonSuspended' => 'a person suspended or let back in',
        'PersonDeleted' => 'a person’s account deleted',
        'MenuChanged' => 'a menu saved or deleted',
        'MenuItems' => 'a menu drawn, whose links it may change',
        'BeforeTrash' => 'an item about to go to the trash, which it may stop',
        'BeforeUpload' => 'a file about to be uploaded, which it may stop',
        'NewMediaDetails' => 'a file uploaded, whose title and credit it may fill in',
        'SearchWords' => 'a reader’s search, whose words it may change',
        'SearchOrder' => 'a search’s results, whose order it may change',
    ];

    /**
     * The sentence for one capability a plugin asks for; the outbound door
     * names its hosts, import.wordpress what it reads, and ai its tasks.
     *
     * @param  list<string>  $hosts
     * @param  array{options?: list<string>, postTypes?: array<string, list<string>>, userMeta?: list<string>, termMeta?: list<string>}  $imports
     * @param  list<string>  $aiTasks  the declared AI tasks' labels
     * @param  list<string>  $notices  the labels of the kinds of notice it declares
     * @param  list<string>  $securityKinds  the labels of the kinds of security log line it declares
     * @param  int|null  $downloadBytes  the largest file its downloads may hold, when its manifest declares one
     * @param  int  $tools  how many tools it declares (issue 785)
     * @param  list<string>  $accounts  the names of the providers whose connected accounts it uses
     */
    public static function capability(string $capability, array $hosts = [], array $imports = [], array $aiTasks = [], array $notices = [], array $securityKinds = [], ?int $downloadBytes = null, int $tools = 0, array $accounts = []): string
    {
        return self::core(fn (): string => match ($capability) {
            Capability::Ai->value => __('Use your site’s AI connection (Settings › AI) for: :tasks. What it sends goes to the AI service chosen there, and it spends your site’s AI budget.', ['tasks' => implode(', ', $aiTasks)]),
            Capability::ImportWordPress->value => self::imports($imports),
            Capability::MediaSources->value => __('Add its own sources of pictures to your media picker, so you can search them and bring a picture into your library'),
            Capability::ImportRead->value => __('Read another system’s export file, so its content can be imported into your site'),
            Capability::ContentRead->value => __('Read your posts, pages and other content, including drafts'),
            Capability::MediaRead->value => __('Read the media library'),
            Capability::CommentsCheck->value => __('Read comments’ text, names, email addresses, addresses, IP addresses and browsers before they are saved, to judge whether they are spam'),
            Capability::SearchRead->value => __('Receive visitors’ search words and the text of your published items, to answer searches from its own engine'),
            Capability::ContentInsert->value => __('Add content inside your articles, such as ads'),
            Capability::PagesInsert->value => __('Add content to every page of your site: in the head, at the top and bottom of the page, between items on lists, in the theme’s regions, and fixed to the screen’s edge'),
            Capability::ContentLinks->value => __('Change how links in your articles behave: nofollow, new tab'),
            Capability::ContentWrite->value => __('Create and change posts, pages and other content, for the person using it'),
            Capability::MediaWrite->value => __('Add files to the media library and change their details, for the person using it'),
            Capability::Jobs->value => __('Run work in the background and on a schedule'),
            Capability::Http->value => $downloadBytes === null
                ? __('Connect to services outside this site: :hosts', ['hosts' => implode(', ', $hosts)])
                : __('Connect to services outside this site: :hosts, and download files of up to :size MB', ['hosts' => implode(', ', $hosts), 'size' => intdiv($downloadBytes, 1_048_576)]),
            Capability::RoutesPublic->value => __('Answer addresses on the public site without anyone signing in'),
            Capability::FediverseRead->value => __('See who follows the site on the fediverse, and hear what they send it'),
            Capability::FediverseSend->value => __('Send activity to the site’s fediverse followers'),
            Capability::FeedsLinks->value => __('Add links to your site’s feeds, such as the hub feed readers subscribe through'),
            Capability::PeopleRead->value => __('See the names and IDs of the site’s people: who writes, who is invited, who joins. Never an email or a role.'),
            Capability::NoticesSend->value => __('Send notices to people on this site, by email or in their inbox: :kinds', ['kinds' => implode('; ', $notices)]),
            Capability::PagesHead->value => __('Add tags that search engines and social sites read, and structured data, to the head of your site’s public pages'),
            Capability::Sitemaps->value => __('Add its own sitemaps to your site’s sitemap, and choose which parts it lists, or turn it off.'),
            Capability::DirectoryRead->value => __('Read the plugins and themes listed in Teme’s directory, as Teme verified them'),
            Capability::ContentSubmissions->value => __('Keep what visitors send from its public forms, as items waiting for someone to review them'),
            Capability::Redirects->value => __('Add redirects from old addresses of your site, and remove the ones it added'),
            Capability::SecurityLog->value => __('Write lines into your site’s security log under its own name: :kinds', ['kinds' => implode('; ', $securityKinds)]),
            Capability::AccountsUse->value => $accounts === []
                ? __('Use the site’s connected accounts, without ever seeing their keys')
                : __('Use the site’s connected :providers accounts, without ever seeing their keys', ['providers' => implode(', ', $accounts)]),
            Capability::SecurityRead->value => __('Read the security log’s lines about its own rules and notes'),
            Capability::PeopleSignins->value => __('Hear when people sign in, fail to sign in and sign out'),
            Capability::TermsWrite->value => __('Create, change and remove terms of the taxonomies it brings, and add a category, tag or other term your site lacks when it files an article'),
            Capability::SiteScripts->value => __('Run its own code in visitors’ browsers on the pages that show its output'),
            Capability::Tools->value => trans_choice('Offer :count tool that can be run from the management API|Offer :count tools that can be run from the management API', $tools, ['count' => $tools]),
            Capability::MeaningRead->value => __('Find which of your published items are closest in meaning to one of them, or to text it sends. Text it sends is turned into numbers by your site’s AI connection and spends its AI budget.'),
            Capability::PluginsAsk->value => __('Ask the other plugins it names to do things for you, such as share an item now. Each action is named below and each plugin still checks the person is allowed'),
            Capability::HooksListenPlugins->value => __('Hear every other plugin’s announcements, such as that an article was written. It hears only what each plugin chooses to announce'),
            Capability::CardsAttributes->value => __('Add settings of its own to the image, gallery, video and embed cards in your articles, and read them when a page is shown'),
            Capability::AdminCode->value => __('Run its own screens in the admin'),
            Capability::ContentStatuses->value => __('Add stages of its own to your drafts, such as “Pitch” or “Assigned”, and let the people it names move drafts between them'),
            Capability::RequestsGate->value => __('Refuse visitors to your site, its API, sign-in and admin, by rules it gives Teme: by address, country, browser, path and how often they ask. The Plugins, Extensions and Updates pages are never refused'),
            Capability::PagesHeaders->value => __('Add security headers to every page'),
            Capability::FiguresProvide->value => __('Tell you how many views and visitors your pages have, and, if it counts them itself, be told each page that is viewed: which page, when, and a code for the reader that changes every day and says nothing of who they are'),
            Capability::SiteConsent->value => __('Decide which scripts may run before a reader agrees'),
            default => $capability,
        });
    }

    /**
     * The sentence for a capability whose details aren't known yet, such as
     * the hosts of a plugin only listed in the directory (issue 1899). The
     * plugin's own declaration names them before it is turned on.
     *
     * @since 4.12.0
     */
    public static function undeclared(string $capability): string
    {
        return match ($capability) {
            Capability::Ai->value => self::core(fn (): string => __('Use your site’s AI connection (Settings › AI), which spends your site’s AI budget')),
            Capability::Http->value => self::core(fn (): string => __('Connect to services outside this site')),
            Capability::ImportWordPress->value => self::core(fn (): string => __('Read the settings another plugin left on WordPress, when you import a site')),
            Capability::NoticesSend->value => self::core(fn (): string => __('Send notices to people on this site, by email or in their inbox')),
            Capability::SecurityLog->value => self::core(fn (): string => __('Write lines into your site’s security log under its own name')),
            Capability::Tools->value => self::core(fn (): string => __('Offer tools that can be run from the management API')),
            default => self::capability($capability),
        };
    }

    /**
     * The outbound door's sentence for a plugin that also takes hosts from
     * its settings (docs/plans/plugin-sockets-1.md, A2): its own hosts, then
     * the settings' labels, quoted and joined with "and".
     *
     * @param  list<string>  $hosts
     * @param  list<string>  $settings  the labels of the settings it takes hosts from
     *
     * @since 1.0.0
     */
    public static function httpWithSettings(array $hosts, array $settings): string
    {
        $quoted = array_map(fn (string $label): string => '“'.$label.'”', $settings);
        $last = array_pop($quoted);
        $named = $quoted === [] ? (string) $last : implode(', ', $quoted).' '.self::core(fn (): string => __('and')).' '.$last;

        return self::core(fn (): string => __('Connect to services outside this site: :hosts, and the hosts you enter in :settings', ['hosts' => implode(', ', $hosts), 'settings' => $named]));
    }

    /**
     * The line under it that lists the hosts those settings name now.
     *
     * @param  list<string>  $hosts
     *
     * @since 1.0.0
     */
    public static function settingHostsNow(array $hosts): string
    {
        return self::core(fn (): string => $hosts === [] ? __('They name no host yet.') : __('They name these hosts now: :hosts', ['hosts' => implode(', ', $hosts)]));
    }

    /**
     * What a plugin reads from the WordPress site an import reads, each
     * declared name listed (docs/proposals/plugin-import-socket.md).
     *
     * @param  array{options?: list<string>, postTypes?: array<string, list<string>>, userMeta?: list<string>, termMeta?: list<string>}  $imports
     */
    private static function imports(array $imports): string
    {
        $parts = [];

        if (($imports['options'] ?? []) !== []) {
            $parts[] = __('the options :names', ['names' => implode(', ', $imports['options'])]);
        }

        foreach ($imports['postTypes'] ?? [] as $type => $meta) {
            $parts[] = $meta === []
                ? __('the post type :type', ['type' => $type])
                : __('the post type :type with its meta :names', ['type' => $type, 'names' => implode(', ', $meta)]);
        }

        if (($imports['userMeta'] ?? []) !== []) {
            $parts[] = __('people’s meta :names', ['names' => implode(', ', $imports['userMeta'])]);
        }

        if (($imports['termMeta'] ?? []) !== []) {
            $parts[] = __('terms’ meta :names', ['names' => implode(', ', $imports['termMeta'])]);
        }

        return __('Read from the WordPress site you import: :what', ['what' => implode('; ', $parts)]);
    }

    /**
     * The consent's line for a plugin this one requires, which must stay
     * enabled while this one is (docs/plans/plugin-sockets-3.md).
     *
     * @since 1.0.0
     */
    public static function needs(string $plugin): string
    {
        return __('Needs :plugin, which must stay enabled.', ['plugin' => $plugin]);
    }

    /**
     * The consent's line for one editor panel: the content types it shows
     * on and its label.
     *
     * @param  list<string>  $types  the types' names, as the admin shows them
     *
     * @since 1.0.0
     */
    public static function editorPanel(string $label, array $types): string
    {
        return __('Add a panel to the editor for :types: “:label”, which can start its work on the item you’re editing and suggest changes you choose to use.', ['types' => implode(', ', $types), 'label' => $label]);
    }

    /**
     * The consent's line for records a plugin lets people carry in a settings file: their plural labels. No new capability: it uses the permission the area already asks.
     *
     * @param  list<string>  $plurals
     *
     * @since 1.21.0
     */
    public static function recordsTransfer(array $plurals): string
    {
        return __('Export and import its :records in a settings file, with the permission its area already asks for.', ['records' => implode(', ', $plurals)]);
    }

    /**
     * The consent's line for a plugin's editor checks: their labels and the
     * content types they run on.
     *
     * @param  list<string>  $labels
     * @param  list<string>  $types  the types' names, as the admin shows them
     *
     * @since 1.1.0
     */
    public static function editorChecks(array $labels, array $types): string
    {
        return __('Check the :types you edit and show what it finds beside the editor’s own checks: :labels.', ['types' => implode(', ', $types), 'labels' => implode(', ', $labels)]);
    }

    /**
     * The consent's line for a plugin's tab in Search and social.
     *
     * @param  list<string>  $types  the types' names, as the admin shows them
     *
     * @since 1.1.0
     */
    public static function searchSection(string $label, array $types): string
    {
        return __('Add a tab, “:label”, to Search and social for :types, whose values are saved with each item.', ['label' => $label, 'types' => implode(', ', $types)]);
    }

    /**
     * The consent's line for a plugin's own fields on core's Search tab, by
     * their labels and the types' names.
     *
     * @param  list<string>  $labels  the fields' labels
     * @param  list<string>  $types  the types' names, as the admin shows them
     *
     * @since 5.0.0
     */
    public static function fieldsOnSearch(array $labels, array $types): string
    {
        $quoted = array_map(fn (string $label): string => '“'.$label.'”', $labels);
        $last = array_pop($quoted);
        $named = $quoted === [] ? (string) $last : implode(', ', $quoted).' '.__('and').' '.$last;

        return __('Add :fields to the Search tab of Search and social for :types, saved with each item.', ['fields' => $named, 'types' => implode(', ', $types)]);
    }

    /**
     * The consent's line for a plugin's own fields drawn in the editor's side
     * panel, by the section's label and the types' names.
     *
     * @param  list<string>  $types  the types' names, as the admin shows them
     *
     * @since 1.11.0
     */
    public static function sideSection(string $label, array $types): string
    {
        return __('Add a section, “:label”, to the editor’s side panel for :types, whose values are saved with each item.', ['label' => $label, 'types' => implode(', ', $types)]);
    }

    /**
     * The consent's line for a plugin's own fields marked for search: their
     * words reach the site's public search once an item is published.
     *
     * @param  list<string>  $labels  the fields' labels
     *
     * @since 1.11.0
     */
    public static function searchableFields(array $labels): string
    {
        $quoted = array_map(fn (string $label): string => '“'.$label.'”', $labels);
        $last = array_pop($quoted);
        $named = $quoted === [] ? (string) $last : implode(', ', $quoted).' '.self::core(fn (): string => __('and')).' '.$last;

        return self::core(fn (): string => __('The words in its fields :fields are found by the site’s public search once an item is published.', ['fields' => $named]));
    }

    /**
     * The consent's line naming the sitemaps a plugin adds.
     *
     * @param  list<string>  $labels
     *
     * @since 1.1.0
     */
    public static function sitemaps(array $labels): string
    {
        return __('Its sitemaps: :labels.', ['labels' => implode(', ', $labels)]);
    }

    /**
     * The consent's line naming the old blocks and shortcodes a plugin takes over.
     *
     * @param  list<string>  $names
     *
     * @since 1.21.0
     */
    public static function importedBlocks(array $names): string
    {
        return __('Take over imported :names blocks.', ['names' => implode(', ', array_map(fn (string $name): string => '“'.$name.'”', $names))]);
    }

    /**
     * The sentence naming the hosts a plugin's inserted content may load
     * from (`contributes.csp`).
     *
     * @param  list<string>  $hosts
     *
     * @since 1.0.0
     */
    public static function insertionHosts(array $hosts): string
    {
        return __('Lets the content it inserts load from: :hosts', ['hosts' => implode(', ', $hosts)]);
    }

    /**
     * One declared AI task as the consent lists it: its label and what it
     * sends, and for a task that needs web-search that the AI service
     * searches the web with words it picks from what the task sends.
     *
     * @since 1.0.0
     * @since 1.11.0 Says when the task searches the web.
     * @since 1.24.0 Says when the task runs with tools, naming the plugin.
     */
    public static function aiTask(DeclaredAiTask $task, string $plugin = ''): string
    {
        if ($task->runs()) {
            return __('Let AI look through your site’s posts, pages and categories for the person using :plugin, and propose changes that person must approve.', ['plugin' => $plugin === '' ? $task->label : $plugin]);
        }

        if ($task->searches()) {
            return $task->sends === 'draft'
                ? __(':label: sends :what, and lets the AI service search the web. The service picks its search words from what the task sends, so a search may quote a draft.', ['label' => $task->label, 'what' => self::aiSends($task->sends)])
                : __(':label: sends :what, and lets the AI service search the web. The service picks its search words from what the task sends, so a search may quote it.', ['label' => $task->label, 'what' => self::aiSends($task->sends)]);
        }

        return __(':label: sends :what', ['label' => $task->label, 'what' => self::aiSends($task->sends)]);
    }

    /**
     * What an AI task sends, in words: its own brief, an item's unpublished
     * text, or published text only.
     *
     * @since 1.0.0
     */
    public static function aiSends(string $sends): string
    {
        return match ($sends) {
            'brief' => __('only what the plugin writes itself'),
            'draft' => __('an item’s unpublished text'),
            'published' => __('published text only'),
            default => $sends,
        };
    }

    /**
     * A public address a plugin answers, from its stored line (`METHOD path`, with
     * a condition after it when it has one), in words people read; the address
     * stays in the sentence. A line it can't read is returned as it is.
     */
    public static function route(string $line): string
    {
        if (preg_match('{^([A-Z]+) (\S+)(?: \((.*)\))?$}', $line, $found) !== 1) {
            return $line;
        }

        $words = match ($found[1]) {
            'GET' => __('Shows a page at :path', ['path' => $found[2]]),
            'POST' => __('Answers a form sent to :path', ['path' => $found[2]]),
            default => __('Answers :method requests at :path', ['method' => $found[1], 'path' => $found[2]]),
        };

        return ($found[3] ?? '') === '' ? $words : $words.' ('.$found[3].')';
    }

    /**
     * What a hook means, as a phrase after "It listens for".
     */
    public static function hook(string $hook): string
    {
        return isset(self::HOOKS[$hook]) ? self::core(fn (): string => __(self::HOOKS[$hook])) : $hook;
    }

    /**
     * Core's own words only: a plugin's language file never re-words what a
     * person agrees to (docs/plans/plugin-sockets-1.md, A-W14).
     *
     * @param  Closure(): string  $words
     */
    private static function core(Closure $words): string
    {
        return app(PluginSentences::class)->coreOnly($words);
    }
}

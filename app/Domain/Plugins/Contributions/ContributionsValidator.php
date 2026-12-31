<?php

/**
 * Checks what a plugin's manifest says it adds to the admin, `contributes`,
 * before anything of it is registered: its settings as Teme would register
 * them, and its Tools links (I-3353). The schema states the same lists and
 * patterns (ContributionsSchemaTest).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Contributions;

use App\Domain\Accounts\DeclaredAccountProviders;
use App\Domain\Accounts\DeclaredAccounts;
use App\Domain\Ai\Plugins\PluginAiTasks;
use App\Domain\Cards\Attributes\CardAttributeDeclarations;
use App\Domain\Cards\Plugin\PluginCardDefinition;
use App\Domain\Comments\Checks\CommentField;
use App\Domain\Comments\Checks\CommentFields;
use App\Domain\Figures\FiguresDeclaration;
use App\Domain\Media\Sources\MediaSourceDeclaration;
use App\Domain\Plugins\Actions\DeclaredActions;
use App\Domain\Plugins\Area\AreaValidator;
use App\Domain\Plugins\Consent\DeclaredConsent;
use App\Domain\Plugins\Console\DeclaredCommands;
use App\Domain\Plugins\Downloads\DeclaredDownloads;
use App\Domain\Plugins\Editor\PanelValidator;
use App\Domain\Plugins\Exports\DeclaredExports;
use App\Domain\Plugins\Headers\DeclaredPageHeaders;
use App\Domain\Plugins\Hooks\DeclaredHooks;
use App\Domain\Plugins\Images\ImageServiceDeclaration;
use App\Domain\Plugins\ImportedBlocks\DeclaredImportedBlocks;
use App\Domain\Plugins\Layout\FormLayout;
use App\Domain\Plugins\Notices\DeclaredNotices;
use App\Domain\Plugins\Pages\MenuPlace;
use App\Domain\Plugins\Readers\ImportReaderDeclaration;
use App\Domain\Plugins\Scripts\DeclaredScripts;
use App\Domain\Plugins\Seams\ContributionsCheck;
use App\Domain\Plugins\SecurityLines\DeclaredSecurityKinds;
use App\Domain\Plugins\Seo\SeoValidator;
use App\Domain\Plugins\Slots\PluginSlotDeclaration;
use App\Domain\Plugins\Stages\StageDeclarations;
use App\Domain\Plugins\Styles\DeclaredStyles;
use App\Domain\Plugins\Tools\DeclaredTools;
use App\Domain\Plugins\Types\PluginTypesFile;
use App\Domain\Settings\SettingsRegistry;
use InvalidArgumentException;
use Teme\Contracts\Plugins\Capability;

final class ContributionsValidator implements ContributionsCheck
{
    /** The setting types a plugin may declare. */
    public const array TYPES = ['text', 'textarea', 'number', 'boolean', 'select', 'multiselect', 'url', 'urls', 'email', 'secret', 'color', 'person', 'time', 'term', 'type', 'code', 'repeater', 'switches'];

    /** Where a plugin may add a link: Tools alone in the first release. */
    public const array SURFACES = ['tools'];

    /** The icons a plugin's link may use. */
    public const array ICONS = ['plug', 'link', 'external-link', 'settings', 'send', 'bell', 'refresh-cw', 'chart-line'];

    /** A declared setting's key. */
    public const string KEY = '/^[a-z][a-z0-9_]{1,40}$/D';

    /** A link's id. */
    public const string LINK_ID = '/^[a-z][a-z0-9-]{1,39}$/D';

    /** Where a link leads: the plugin's settings, or an https address. */
    public const string TO = '#^(settings|settings-export|settings-import|https://.+)$#D';

    /**
     * The kinds a list column may take.
     *
     * @since 1.0.0
     */
    public const array COLUMN_KINDS = ['text', 'number', 'badge'];

    /** The kinds a content list's column may take: those, and several counts in one cell. @since 2.5.0 */
    public const array CONTENT_COLUMN_KINDS = [...self::COLUMN_KINDS, 'group'];

    /** How wide a group column is when it names no width, in pixels: three counts and an icon. @since 2.5.0 */
    public const int GROUP_WIDTH = 216;

    /**
     * The widths a list column may take, in pixels.
     *
     * @since 1.0.0
     */
    public const array COLUMN_WIDTHS = ['narrow' => 100, 'medium' => 128, 'wide' => 168];

    /**
     * A list column's id.
     *
     * @since 1.0.0
     */
    public const string COLUMN_ID = '/^[a-z][a-z0-9-]{1,39}$/D';

    /**
     * A content type key a column may name.
     *
     * @since 1.0.0
     */
    public const string TYPE_KEY = '/^[a-z][a-z0-9_]{0,31}$/D';

    /**
     * At most this many columns per plugin.
     *
     * @since 1.0.0
     */
    public const int MOST_COLUMNS = 3;

    /** At most this many list filters per plugin (issue 802). */
    public const int MOST_LIST_FILTERS = 2;

    /** Options per list filter, 2 to this many. */
    public const int MOST_FILTER_OPTIONS = 20;

    /** A list filter's table, column and item: a column or table name. */
    public const string LIST_FILTER_NAME = '/^[a-z][a-z0-9_]{0,62}$/D';

    /** One option's value, matched exactly against the column. */
    public const string FILTER_VALUE = '/^[a-z0-9][a-z0-9_-]{0,39}$/D';

    /**
     * The relations a feed link may take: hub alone in this round (docs/plans/plugin-sockets-1.md, A3).
     *
     * @since 1.0.0
     */
    public const array FEED_LINK_RELS = ['hub'];

    /**
     * A feed link's href: an https address, or {key} naming one of the plugin's own settings.
     *
     * @since 1.0.0
     */
    public const string FEED_LINK_HREF = '#^(https://.+|\{[a-z][a-z0-9_]{1,40}\})$#D';

    /**
     * At most this many feed links per plugin.
     *
     * @since 1.0.0
     */
    public const int MOST_FEED_LINKS = 2;

    /**
     * At most this many actions per plugin.
     *
     * @since 1.0.0
     */
    public const int MOST_ACTIONS = 3;

    /**
     * At most this many list actions per plugin.
     *
     * @since 1.8.0
     */
    public const int MOST_LIST_ACTIONS = 3;

    /**
     * At most this many of a plugin's list actions offered on each row.
     *
     * @since 1.8.0
     */
    public const int MOST_ROW_ACTIONS = 2;

    /**
     * At most this many lists per plugin.
     *
     * @since 1.0.0
     */
    public const int MOST_LISTS = 2;

    /**
     * At most this many columns in one list.
     *
     * @since 1.0.0
     */
    public const int MOST_LIST_COLUMNS = 6;

    /**
     * The most rows a list may ask for.
     *
     * @since 1.0.0
     */
    public const int MOST_LIST_ROWS = 50;

    /**
     * The rows a list shows when it doesn't say.
     *
     * @since 1.0.0
     */
    public const int DEFAULT_LIST_ROWS = 20;

    /**
     * A card's id (docs/guides/developers/plugins/cards.md).
     *
     * @since 1.5.0
     */
    public const string CARD_ID = '/^[a-z][a-z0-9-]{1,40}$/D';

    /**
     * Where a card may be put: a theme's regions, an article's body.
     *
     * @since 1.21.0
     */
    public const array CARD_PLACES = ['regions', 'articles'];

    /**
     * The types a card's field may take: a setting's, without secret, code
     * and repeater, and with choice.
     *
     * @since 1.5.0
     */
    public const array CARD_FIELD_TYPES = ['text', 'textarea', 'number', 'boolean', 'select', 'multiselect', 'url', 'urls', 'email', 'color', 'person', 'content', 'term', 'type', 'choice'];

    /**
     * At most this many cards per plugin.
     *
     * @since 1.5.0
     */
    public const int MOST_CARDS = 20;

    /**
     * At most this many fields per card.
     *
     * @since 1.5.0
     */
    public const int MOST_CARD_FIELDS = 20;

    /** The code the settings are checked under; the real group takes the plugin's. */
    private const string CHECKED_CODE = 'settings';

    /**
     * Returns why the contributions can't be used, or nothing when they can.
     *
     * @param  array<array-key, mixed>  $contributes
     * @param  list<string>|null  $capabilities  what the manifest asks for; null where the manifest's validator already held `csp` to them, as when a plugin starts
     * @param  list<string>  $ownTypes  the content types the plugin's types file brings
     *
     * @return list<string>
     */
    public function errors(array $contributes, string $version, ?array $capabilities = null, array $ownTypes = []): array
    {
        $errors = [];
        $inserts = $capabilities === null || in_array(Capability::ContentInsert->value, $capabilities, true) || in_array(Capability::PagesInsert->value, $capabilities, true) || in_array(Capability::SiteScripts->value, $capabilities, true);

        foreach (array_keys($contributes) as $surface) {
            // The hosts inserted content or a plugin's own scripts load from, read only for a plugin that inserts or serves scripts (I-3375).
            if ($surface === 'csp' && ! $inserts) {
                $errors[] = __('A plugin’s csp is read only with content.insert, pages.insert or site.scripts.');
            } elseif ($surface === 'provides') {
                array_push($errors, ...PluginSlotDeclaration::errors($contributes['provides'], $capabilities));
            } elseif ($surface === 'fixedLabel') {
                $label = $contributes['fixedLabel'];

                if (! is_string($label) || trim($label) === '' || mb_strlen($label) > 24) {
                    $errors[] = __('fixedLabel must be text of 1 to 24 characters.');
                }
            } elseif ($surface === 'notices') {
                // A kind may go to the holders of a permission the plugin declares (docs/plans/plugin-sockets-3.md, D-T5).
                $permissions = array_values(array_filter(array_column(array_filter(is_array($contributes['permissions'] ?? null) ? $contributes['permissions'] : [], is_array(...)), 'id'), is_string(...)));
                array_push($errors, ...DeclaredNotices::errors($contributes['notices'], $permissions));
            } elseif ($surface === 'downloads') {
                // Larger downloads need http, which they reach their hosts with (docs/guides/developers/plugins/outbound-files.md).
                if ($capabilities !== null && ! in_array(Capability::Http->value, $capabilities, true)) {
                    $errors[] = __('It declares downloads, but the plugin doesn’t ask for http.');
                }

                array_push($errors, ...DeclaredDownloads::errors($contributes['downloads']));
            } elseif ($surface === 'securityLog') {
                // Its lines need security.log, as its notices need notices.send (docs/guides/developers/plugins/security-log.md).
                if ($capabilities !== null && ! in_array(Capability::SecurityLog->value, $capabilities, true)) {
                    $errors[] = __('It declares kinds of security log line, but the plugin doesn’t ask for security.log.');
                }

                array_push($errors, ...DeclaredSecurityKinds::errors($contributes['securityLog']));
            } elseif ($surface === 'accounts') {
                // Uses of the site's connected accounts need accounts.use (docs/guides/developers/plugins/connected-accounts.md).
                if ($capabilities !== null && ! in_array(Capability::AccountsUse->value, $capabilities, true)) {
                    $errors[] = __('It declares uses of connected accounts, but the plugin doesn’t ask for accounts.use.');
                }

                array_push($errors, ...DeclaredAccounts::errors($contributes['accounts']));
            } elseif ($surface === 'accountProviders') {
                // A service accounts can be connected on, signed in and kept by Teme (docs/guides/developers/plugins/connected-accounts.md).
                array_push($errors, ...DeclaredAccountProviders::errors($contributes['accountProviders']));
            } elseif ($surface === 'commands') {
                array_push($errors, ...DeclaredCommands::errors($contributes['commands']));
            } elseif ($surface === 'pluginActions') {
                // Actions other plugins may ask this one to do (docs/guides/developers/plugins/plugin-actions.md).
                array_push($errors, ...DeclaredActions::errors($contributes['pluginActions'], $contributes));
            } elseif ($surface === 'hooks') {
                array_push($errors, ...DeclaredHooks::errors($contributes['hooks']));
            } elseif ($surface === 'types') {
                // Its content types, from a teme-types file inside it (docs/architecture/plugins.md, *Content types from a plugin*).
                $problem = PluginTypesFile::pathProblem($contributes['types']);

                if ($problem !== null) {
                    $errors[] = $problem;
                }
            } elseif ($surface === 'settingsTransfer') {
                // Where Export settings and Import settings are placed: on the settings page by default (docs/guides/developers/plugins/settings.md).
                $transfer = $contributes['settingsTransfer'];

                if (! is_array($transfer) || array_is_list($transfer) && $transfer !== [] || array_diff(array_keys($transfer), ['onSettingsPage']) !== [] || (array_key_exists('onSettingsPage', $transfer) && ! is_bool($transfer['onSettingsPage']))) {
                    $errors[] = __('A plugin’s settingsTransfer holds only onSettingsPage, true or false.');
                }
            } elseif ($surface === 'cards') {
                // Cards for a theme's regions, drawn on every kind of page (docs/guides/developers/plugins/cards.md).
                if ($capabilities !== null && ! in_array(Capability::PagesInsert->value, $capabilities, true)) {
                    $errors[] = __('A plugin’s cards need pages.insert.');
                }

                array_push($errors, ...$this->cardErrors($contributes['cards'], $version));
            } elseif ($surface === 'importedBlocks') {
                // Blocks and shortcodes of an old WordPress site the plugin takes over (docs/guides/developers/plugins/import.md).
                array_push($errors, ...DeclaredImportedBlocks::errors($contributes['importedBlocks'], $contributes));
            } elseif ($surface === 'cardAttributes') {
                // Settings on the image, gallery, video and embed cards (docs/guides/developers/plugins/card-attributes.md).
                if ($capabilities !== null && ! in_array(Capability::CardsAttributes->value, $capabilities, true)) {
                    $errors[] = __('It declares card settings, but the plugin doesn’t ask for cards.attributes.');
                }

                array_push($errors, ...CardAttributeDeclarations::errors($contributes['cardAttributes']));
            } elseif ($surface === 'statuses') {
                // Editorial stages, kinds of draft (docs/guides/developers/plugins/editorial-stages.md).
                if ($capabilities !== null && ! in_array(Capability::ContentStatuses->value, $capabilities, true)) {
                    $errors[] = __('It declares stages, but the plugin doesn’t ask for content.statuses.');
                }

                $declaredIds = [];

                foreach (is_array($contributes['permissions'] ?? null) ? $contributes['permissions'] : [] as $permission) {
                    if (is_array($permission) && is_string($permission['id'] ?? null)) {
                        $declaredIds[] = $permission['id'];
                    }
                }

                array_push($errors, ...StageDeclarations::errors($contributes['statuses'], $declaredIds));
            } elseif (! in_array($surface, ['csp', 'settings', 'admin', 'columns', 'feedLinks', 'actions', 'lists', 'aiTasks', 'permissions', 'area', 'settingsSections', 'editorPanels', 'editorChecks', 'searchSection', 'sitemaps', 'structuredData', 'imageService', 'exports', 'provides', 'listActions', 'styles', 'homePanels', 'importReaders', 'securityLog', 'downloads', 'commentField', 'commentFields', 'scripts', 'listFilters', 'tools', 'pluginActions', 'mediaSources', 'settingsTransfer', 'importedBlocks', 'pages', 'pageHeaders', 'consent', 'figures', 'menuForEveryone'], true)) {
                $errors[] = __('Teme doesn’t offer the :surface surface to plugins yet.', ['surface' => $surface]);
            }
        }

        $settings = $contributes['settings'] ?? [];
        $settingErrors = $this->settingErrors(is_array($settings) ? $settings : []);
        $errors = [...$errors, ...$settingErrors];

        if ($settings !== [] && $settingErrors === []) {
            try {
                (new SettingsRegistry)->group(DeclaredSettings::group(self::CHECKED_CODE, self::CHECKED_CODE, self::CHECKED_CODE, $version, is_array($settings) ? array_values($settings) : [null]));
            } catch (InvalidArgumentException $refused) {
                $errors[] = __('Its settings can’t be used: :error', ['error' => $refused->getMessage()]);
            }
        }

        $links = $contributes['admin'] ?? [];

        $ids = [];

        foreach (is_array($links) ? $links : [null] as $link) {
            $errors = [...$errors, ...$this->linkErrors(is_array($link) ? $link : [])];
            $id = is_array($link) && is_string($link['id'] ?? null) ? $link['id'] : null;

            if ($id !== null && in_array($id, $ids, true)) {
                $errors[] = __('Two links can’t share the id :id.', ['id' => $id]);
            }

            $ids[] = $id;
        }

        $columns = $contributes['columns'] ?? [];
        $errors = [...$errors, ...$this->columnErrors(is_array($columns) ? $columns : [null], $contributes)];

        $listFilters = $contributes['listFilters'] ?? [];
        $errors = [...$errors, ...$this->listFilterErrors(is_array($listFilters) ? $listFilters : [null])];

        $feedLinks = $contributes['feedLinks'] ?? [];
        $errors = [...$errors, ...$this->feedLinkErrors(is_array($feedLinks) ? $feedLinks : [null], is_array($settings) ? $settings : [])];

        $actions = $contributes['actions'] ?? [];
        $errors = [...$errors, ...$this->actionErrors(is_array($actions) ? $actions : [null])];

        $listActions = $contributes['listActions'] ?? [];

        if ($listActions !== [] && $capabilities !== null && ! in_array(Capability::Jobs->value, $capabilities, true)) {
            $errors[] = __('A plugin’s list actions need jobs.');
        }

        $errors = [...$errors, ...$this->listActionErrors(is_array($listActions) ? $listActions : [null])];

        $lists = $contributes['lists'] ?? [];
        $errors = [...$errors, ...$this->listErrors(is_array($lists) ? $lists : [null])];

        // A plugin's permissions, its settings' sections and conditions, and its area (docs/plans/plugin-sockets-2.md, A1, A2, A4).
        $area = new AreaValidator;

        if (array_key_exists('permissions', $contributes)) {
            $errors = [...$errors, ...$area->permissionErrors($contributes['permissions'])];
        }

        $sections = [];

        if (array_key_exists('settingsSections', $contributes)) {
            $errors = [...$errors, ...$area->settingsSectionsErrors($contributes['settingsSections'])];
            $sections = array_values(array_filter(array_column(array_filter(is_array($contributes['settingsSections']) ? $contributes['settingsSections'] : [], is_array(...)), 'id'), is_string(...)));
        }

        $earlier = [];

        foreach (is_array($settings) ? $settings : [] as $setting) {
            if (is_array($setting)) {
                $errors = [...$errors, ...$area->settingPlacementErrors($setting, $sections, $earlier)];
                $earlier[is_string($setting['key'] ?? null) ? $setting['key'] : ''] = $setting;
            }
        }

        if (array_key_exists('area', $contributes)) {
            $errors = [...$errors, ...$area->areaErrors($contributes['area'], $contributes)];
        }

        // Panels on Home, each built from blocks of the area (docs/guides/developers/plugins/home-panels.md).
        if (array_key_exists('homePanels', $contributes)) {
            $errors = [...$errors, ...$area->homePanelErrors($contributes['homePanels'], $contributes['area'] ?? null)];
        }

        // How its fields and sections look on the forms (docs/guides/developers/plugins/form-layout.md).
        $errors = [...$errors, ...FormLayout::errors($contributes)];
        $errors = [...$errors, ...MenuPlace::errors($contributes)];

        if (array_key_exists('aiTasks', $contributes)) {
            $errors = [...$errors, ...PluginAiTasks::errors($contributes['aiTasks'])];
        }

        if (array_key_exists('editorPanels', $contributes)) {
            $errors = [...$errors, ...app(PanelValidator::class)->errors($contributes['editorPanels'], $contributes, $capabilities, $ownTypes)];
        }

        // What it declares for search engines (docs/guides/developers/plugins/seo.md).
        $errors = [...$errors, ...app(SeoValidator::class)->errors($contributes, $capabilities, $ownTypes)];

        // Its files in the site's export (docs/guides/developers/plugins/exports.md).
        $errors = [...$errors, ...DeclaredExports::errors($contributes)];

        // Its image service (docs/guides/developers/plugins/image-service.md).
        $errors = [...$errors, ...ImageServiceDeclaration::errors($contributes, $capabilities)];

        // Its hidden comment field, given to the comment check (docs/guides/developers/plugins/comment-check.md).
        $errors = [...$errors, ...CommentField::errors($contributes, $capabilities)];

        // Its visible comment fields, given to the comment check the same way.
        $errors = [...$errors, ...CommentFields::errors($contributes, $capabilities)];

        // Its figures source's beacon (docs/guides/developers/plugins/figures.md).
        $errors = [...$errors, ...FiguresDeclaration::errors($contributes, $capabilities)];

        // Its import readers (docs/guides/developers/plugins/import-readers.md).
        $errors = [...$errors, ...ImportReaderDeclaration::errors($contributes, $capabilities)];

        // Its media sources, tabs in the media picker (docs/guides/developers/plugins/media-sources.md).
        $errors = [...$errors, ...MediaSourceDeclaration::errors($contributes, $capabilities)];

        // Its stylesheets, one per output (docs/guides/developers/plugins/styles.md).
        $errors = [...$errors, ...DeclaredStyles::errors($contributes)];

        // Its scripts, one per output, which need site.scripts (docs/guides/developers/plugins/scripts.md).
        $errors = [...$errors, ...DeclaredScripts::errors($contributes, $capabilities)];

        // Its security headers on every page, each following one of its select settings (docs/guides/developers/plugins/page-headers.md).
        $errors = [...$errors, ...DeclaredPageHeaders::errors($contributes, $capabilities)];

        // Its place as the site's consent provider (docs/guides/developers/plugins/consent.md).
        $errors = [...$errors, ...DeclaredConsent::errors($contributes, $capabilities)];

        // Its tools, run from the management API with a preview first (docs/guides/developers/plugins/tools.md).
        if (array_key_exists('tools', $contributes)) {
            $errors = [...$errors, ...DeclaredTools::errors($contributes['tools'], $contributes, $capabilities)];
        }

        return $errors;
    }

    /**
     * Cards: at most 20, each with an id, a label, a description and up to
     * 20 fields declared as settings are, which Teme can build.
     *
     * @return list<string>
     */
    private function cardErrors(mixed $cards, string $version): array
    {
        if (! is_array($cards) || ! array_is_list($cards)) {
            return [__('cards must list the plugin’s cards.')];
        }

        $errors = count($cards) > self::MOST_CARDS ? [__('A plugin can offer at most 20 cards.')] : [];
        $ids = [];

        foreach ($cards as $card) {
            $card = is_array($card) ? $card : [];
            $id = is_string($card['id'] ?? null) ? $card['id'] : null;

            foreach (array_keys($card) as $key) {
                if (! in_array($key, ['id', 'label', 'description', 'icon', 'keywords', 'fields', 'places', 'edit', 'fallback'], true)) {
                    $errors[] = __('A card can’t have :key.', ['key' => (string) $key]);
                }
            }

            if (preg_match(self::CARD_ID, $id ?? '') !== 1) {
                $errors[] = __('A card’s id must be 2 to 41 lower-case letters, digits and hyphens, starting with a letter.');
            }

            if (! is_string($card['label'] ?? null) || trim($card['label']) === '' || mb_strlen($card['label']) > 40) {
                $errors[] = __('A card needs a label of 1 to 40 characters.');
            }

            if (! is_string($card['description'] ?? null) || trim($card['description']) === '' || mb_strlen($card['description']) > 160) {
                $errors[] = __('A card needs a description of 1 to 160 characters.');
            }

            if (array_key_exists('icon', $card) && (! is_string($card['icon']) || preg_match(self::CARD_ID, $card['icon']) !== 1)) {
                $errors[] = __('A card’s icon is the name of an icon, in lower-case letters, digits and hyphens.');
            }

            if (array_key_exists('keywords', $card) && (! is_array($card['keywords']) || ! array_is_list($card['keywords']) || count($card['keywords']) > 10 || array_any($card['keywords'], fn (mixed $word): bool => ! is_string($word) || trim($word) === '' || mb_strlen($word) > 40))) {
                $errors[] = __('A card’s keywords are at most 10 words of 1 to 40 characters.');
            }

            // The plain stand-in a card leaves while its plugin is off: one of its own text fields, as a paragraph or a quote.
            if (array_key_exists('fallback', $card)) {
                $fallback = $card['fallback'];
                $field = is_array($fallback) ? ($fallback['field'] ?? null) : null;
                $declaredText = is_array($card['fields'] ?? null) && array_any($card['fields'], fn (mixed $declared): bool => is_array($declared) && ($declared['key'] ?? null) === $field && in_array($declared['type'] ?? null, ['text', 'textarea'], true));

                if (! is_array($fallback) || array_diff(array_keys($fallback), ['field', 'as']) !== [] || ! is_string($field) || ! $declaredText || ! in_array($fallback['as'] ?? null, ['paragraph', 'quote'], true)) {
                    $errors[] = __('A card’s fallback names one of its own text fields, and shows it as a paragraph or a quote.');
                }
            }

            if (array_key_exists('places', $card) && (! is_array($card['places']) || ! array_is_list($card['places']) || $card['places'] === [] || array_diff($card['places'], self::CARD_PLACES) !== [] || count(array_unique($card['places'])) !== count($card['places']))) {
                $errors[] = __('A card’s places are regions, articles or both.');
            }

            if (array_key_exists('edit', $card) && ! in_array($card['edit'], PluginCardDefinition::EDITS, true)) {
                $errors[] = __('A card’s edit must be inline, panel or both.');
            }

            array_push($errors, ...$this->cardFieldErrors($card['fields'] ?? [], $version));

            if ($id !== null && in_array($id, $ids, true)) {
                $errors[] = __('Two cards can’t share the id :id.', ['id' => $id]);
            }

            $ids[] = $id;
        }

        return $errors;
    }

    /**
     * What's wrong with a card's fields, as a plugin's or a theme's manifest
     * declares them; a theme's can't be a choice, which only a plugin's
     * class can offer the options of.
     *
     * @return list<string>
     *
     * @since 1.5.0
     */
    public function cardFieldErrors(mixed $fields, string $version, bool $choice = true): array
    {
        if (! is_array($fields) || ! array_is_list($fields) || count($fields) > self::MOST_CARD_FIELDS) {
            return [__('A card’s fields are a list of at most 20.')];
        }

        $errors = [];
        $keys = [];

        foreach ($fields as $field) {
            $field = is_array($field) ? $field : [];
            $key = is_string($field['key'] ?? null) ? $field['key'] : null;

            if (! in_array($field['type'] ?? null, self::CARD_FIELD_TYPES, true) || (! $choice && $field['type'] === 'choice')) {
                $errors[] = __('A card’s field can’t be of the type :type.', ['type' => is_scalar($field['type'] ?? null) ? (string) $field['type'] : '']);

                continue;
            }

            if (! is_string($field['label'] ?? null) || trim($field['label']) === '') {
                $errors[] = __('A card’s field needs a label.');
            }

            if (array_key_exists('section', $field) || array_key_exists('visibleWhen', $field) || array_key_exists('enabledWhen', $field)) {
                $errors[] = __('A card’s field has no section or condition.');
            }

            try {
                DeclaredSettings::cardField([...$field, 'description' => is_string($field['description'] ?? null) ? $field['description'] : ''], $version);
            } catch (InvalidArgumentException $refused) {
                $errors[] = __('A card’s field can’t be used: :error', ['error' => $refused->getMessage()]);
            }

            if ($key !== null && in_array($key, $keys, true)) {
                $errors[] = __('Two of a card’s fields can’t share the key :key.', ['key' => $key]);
            }

            $keys[] = $key;
        }

        return $errors;
    }

    /**
     * The schema's demands Teme's settings registry words its own way: a
     * label and a description, each text.
     *
     * @param  array<array-key, mixed>  $settings
     *
     * @return list<string>
     */
    private function settingErrors(array $settings): array
    {
        $errors = [];

        foreach ($settings as $setting) {
            if (! is_array($setting)) {
                continue;
            }

            if (! is_string($setting['label'] ?? null)) {
                $errors[] = __('A setting needs a label.');
            }

            if (! is_string($setting['description'] ?? null)) {
                $errors[] = __('A setting needs a description.');
            }

            if (($setting['type'] ?? null) === 'term' && (! is_string($setting['taxonomy'] ?? null) || preg_match(self::TYPE_KEY, $setting['taxonomy']) !== 1)) {
                $errors[] = __('A term setting names the taxonomy its terms come from.');
            }

            if (array_key_exists('multiple', $setting) && ! is_bool($setting['multiple'])) {
                $errors[] = __('A setting’s multiple is true or false.');
            }

            if (array_key_exists('generate', $setting) && (($setting['type'] ?? null) !== 'secret' || ! is_int($setting['generate']) || $setting['generate'] < 16 || $setting['generate'] > 128)) {
                $errors[] = __('Only a secret may be generated, at 16 to 128 characters.');
            }
        }

        return $errors;
    }

    /**
     * @param  array<array-key, mixed>  $link
     *
     * @return list<string>
     */
    private function linkErrors(array $link): array
    {
        $errors = [];
        $surface = is_string($link['surface'] ?? null) ? $link['surface'] : '';
        $icon = $link['icon'] ?? null;
        $to = is_string($link['to'] ?? null) ? $link['to'] : '';

        if (! in_array($surface, self::SURFACES, true)) {
            $errors[] = __('Teme doesn’t offer the :surface surface to plugins yet.', ['surface' => $surface]);
        }

        if (preg_match(self::LINK_ID, is_string($link['id'] ?? null) ? $link['id'] : '') !== 1) {
            $errors[] = __('A link’s id must be 2 to 40 lower-case letters, digits and hyphens, starting with a letter.');
        }

        if (! is_string($link['label'] ?? null) || trim($link['label']) === '') {
            $errors[] = __('A link needs a label.');
        }

        if (array_key_exists('description', $link) && ! is_string($link['description'])) {
            $errors[] = __('A link’s description must be text.');
        }

        if ($icon !== null && ! in_array($icon, self::ICONS, true)) {
            $errors[] = __(':icon isn’t an icon a plugin can use.', ['icon' => is_scalar($icon) ? (string) $icon : '']);
        }

        if (preg_match(self::TO, $to) !== 1) {
            $errors[] = __('A link must go to settings or to an https:// address.');
        }

        return $errors;
    }

    /**
     * @param  array<array-key, mixed>  $columns
     * @param  array<array-key, mixed>  $contributes
     *
     * @return list<string>
     */
    private function columnErrors(array $columns, array $contributes): array
    {
        $errors = [];

        if (count($columns) > self::MOST_COLUMNS) {
            $errors[] = __('A plugin can add at most 3 columns.');
        }

        $ids = [];

        foreach ($columns as $column) {
            $entry = is_array($column) ? $column : [];
            $errors = [...$errors, ...$this->oneColumnErrors($entry), ...ShownTypes::errors($entry, $contributes, __('A column'))];
            $id = is_array($column) && is_string($column['id'] ?? null) ? $column['id'] : null;

            if ($id !== null && in_array($id, $ids, true)) {
                $errors[] = __('Two columns can’t share the id :id.', ['id' => $id]);
            }

            $ids[] = $id;
        }

        return $errors;
    }

    /**
     * @param  array<array-key, mixed>  $column
     *
     * @return list<string>
     */
    private function oneColumnErrors(array $column): array
    {
        $errors = [];

        if (array_key_exists('sortable', $column)) {
            $errors[] = __('Teme doesn’t sort a list by a plugin’s column yet.');
        }

        foreach (array_keys($column) as $key) {
            if (! in_array($key, ['id', 'label', 'kind', 'width', 'types', 'typesFrom', 'sortable'], true)) {
                $errors[] = __('A column can’t have :key.', ['key' => (string) $key]);
            }
        }

        if (preg_match(self::COLUMN_ID, is_string($column['id'] ?? null) ? $column['id'] : '') !== 1) {
            $errors[] = __('A column’s id must be 2 to 40 lower-case letters, digits and hyphens, starting with a letter.');
        }

        $label = is_string($column['label'] ?? null) ? trim($column['label']) : '';

        if ($label === '' || mb_strlen($label) > 40) {
            $errors[] = __('A column’s label must be 1 to 40 characters.');
        }

        if (! in_array($column['kind'] ?? null, self::CONTENT_COLUMN_KINDS, true)) {
            $errors[] = __('A column’s kind must be text, number, badge or group.');
        }

        if (array_key_exists('width', $column) && (! is_string($column['width']) || ! array_key_exists($column['width'], self::COLUMN_WIDTHS))) {
            $errors[] = __('A column’s width must be narrow, medium or wide.');
        }

        $types = $column['types'] ?? null;

        if ($types !== null) {
            if (! is_array($types) || ! array_is_list($types)) {
                $errors[] = __('A column’s type must be a lower-case content type key.');
            } else {
                foreach ($types as $type) {
                    if ($type !== ShownTypes::EVERY && (! is_string($type) || preg_match(self::TYPE_KEY, $type) !== 1)) {
                        $errors[] = __('A column’s type must be a lower-case content type key.');
                        break;
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * @param  array<array-key, mixed>  $filters
     *
     * @return list<string>
     */
    private function listFilterErrors(array $filters): array
    {
        $errors = [];

        if (count($filters) > self::MOST_LIST_FILTERS) {
            $errors[] = __('A plugin can add at most 2 list filters.');
        }

        $ids = [];

        foreach ($filters as $filter) {
            $errors = [...$errors, ...$this->oneListFilterErrors(is_array($filter) ? $filter : [])];
            $id = is_array($filter) && is_string($filter['id'] ?? null) ? $filter['id'] : null;

            if ($id !== null && in_array($id, $ids, true)) {
                $errors[] = __('Two list filters can’t share the id :id.', ['id' => $id]);
            }

            $ids[] = $id;
        }

        return $errors;
    }

    /**
     * One list filter: its id, label, the content types it applies to, its
     * declared options, and the plugin table, column and item column it reads.
     *
     * @param  array<array-key, mixed>  $filter
     *
     * @return list<string>
     */
    private function oneListFilterErrors(array $filter): array
    {
        $errors = [];

        foreach (array_keys($filter) as $key) {
            if (! in_array($key, ['id', 'label', 'types', 'options', 'table', 'column', 'item'], true)) {
                $errors[] = __('A list filter can’t have :key.', ['key' => (string) $key]);
            }
        }

        if (preg_match(self::COLUMN_ID, is_string($filter['id'] ?? null) ? $filter['id'] : '') !== 1) {
            $errors[] = __('A list filter’s id must be 2 to 40 lower-case letters, digits and hyphens, starting with a letter.');
        }

        $label = is_string($filter['label'] ?? null) ? trim($filter['label']) : '';

        if ($label === '' || mb_strlen($label) > 40) {
            $errors[] = __('A list filter’s label must be 1 to 40 characters.');
        }

        $types = $filter['types'] ?? null;

        if (! is_array($types) || $types === [] || ! array_is_list($types)) {
            $errors[] = __('A list filter needs at least one content type.');
        } else {
            foreach ($types as $type) {
                if (! is_string($type) || preg_match(self::TYPE_KEY, $type) !== 1) {
                    $errors[] = __('A list filter’s type must be a lower-case content type key.');
                    break;
                }
            }
        }

        $options = $filter['options'] ?? null;

        if (! is_array($options) || ! array_is_list($options) || count($options) < 2 || count($options) > self::MOST_FILTER_OPTIONS) {
            $errors[] = __('A list filter needs 2 to 20 options.');
        } else {
            $values = [];

            foreach ($options as $option) {
                $value = is_array($option) && is_string($option['value'] ?? null) ? $option['value'] : '';
                $optionLabel = is_array($option) && is_string($option['label'] ?? null) ? trim($option['label']) : '';

                if (preg_match(self::FILTER_VALUE, $value) !== 1 || $optionLabel === '' || mb_strlen($optionLabel) > 40) {
                    $errors[] = __('An option needs a value of lower-case letters, digits, hyphens or underscores, and a label of 1 to 40 characters.');

                    break;
                }

                if (in_array($value, $values, true)) {
                    $errors[] = __('Two options of a list filter can’t share the value :value.', ['value' => $value]);
                }

                $values[] = $value;
            }
        }

        foreach (['table', 'column', 'item'] as $name) {
            if (preg_match(self::LIST_FILTER_NAME, is_string($filter[$name] ?? null) ? $filter[$name] : '') !== 1) {
                $errors[] = __('A list filter’s table, column and item must be lower-case letters, digits and underscores, starting with a letter.');

                break;
            }
        }

        return $errors;
    }

    /**
     * Feed links: at most two, each `hub` and an https address of at most
     * 2,048 characters or `{key}` naming one of its own url or urls
     * settings (docs/plans/plugin-sockets-1.md, A3).
     *
     * @param  array<array-key, mixed>  $links
     * @param  array<array-key, mixed>  $settings
     *
     * @return list<string>
     */
    private function feedLinkErrors(array $links, array $settings): array
    {
        $errors = count($links) > self::MOST_FEED_LINKS ? [__('A plugin can add at most 2 feed links.')] : [];
        $urlSettings = [];

        foreach ($settings as $setting) {
            if (is_array($setting) && is_string($setting['key'] ?? null) && in_array($setting['type'] ?? null, ['url', 'urls'], true)) {
                $urlSettings[] = $setting['key'];
            }
        }

        foreach ($links as $link) {
            $rel = is_array($link) ? ($link['rel'] ?? null) : null;
            $href = is_array($link) && is_string($link['href'] ?? null) ? $link['href'] : '';

            if (! in_array($rel, self::FEED_LINK_RELS, true)) {
                $errors[] = __('A feed link’s rel must be hub.');
            }

            $named = preg_match('/^\{(.+)\}$/D', $href, $match) === 1 ? $match[1] : null;
            $fine = preg_match(self::FEED_LINK_HREF, $href) === 1 && strlen($href) <= 2048 && ($named === null || in_array($named, $urlSettings, true));

            if (! $fine) {
                $errors[] = __('A feed link’s href must be an https:// address or one of its url or urls settings, as {key}.');
            }
        }

        return $errors;
    }

    /**
     * Actions: buttons on the plugin's settings page that queue one of its
     * declared jobs (docs/plans/plugin-sockets-1.md). Contributions::add
     * checks that the job is declared.
     *
     * @param  array<array-key, mixed>  $actions
     *
     * @return list<string>
     */
    private function actionErrors(array $actions): array
    {
        $errors = [];

        if (count($actions) > self::MOST_ACTIONS) {
            $errors[] = __('A plugin can add at most 3 actions.');
        }

        $ids = [];

        $rowActions = 0;

        foreach ($actions as $action) {
            $action = is_array($action) ? $action : [];
            $id = is_string($action['id'] ?? null) ? $action['id'] : null;
            $label = $action['label'] ?? null;

            foreach (array_keys($action) as $key) {
                if (! in_array($key, ['id', 'label', 'description', 'job', 'row', 'confirm', 'toast', 'queued', 'icon'], true)) {
                    $errors[] = __('An action can’t have :key.', ['key' => (string) $key]);
                }
            }

            if (preg_match(self::LINK_ID, $id ?? '') !== 1) {
                $errors[] = __('An action’s id must be 2 to 40 lower-case letters, digits and hyphens, starting with a letter.');
            }

            if (! is_string($label) || trim($label) === '' || mb_strlen($label) > 40) {
                $errors[] = __('An action needs a label of 1 to 40 characters.');
            }

            if (array_key_exists('description', $action) && (! is_string($action['description']) || mb_strlen($action['description']) > 160)) {
                $errors[] = __('An action’s description must be text of at most 160 characters.');
            }

            if (! is_string($action['job'] ?? null) || $action['job'] === '') {
                $errors[] = __('An action must name the job it queues.');
            }

            if (array_key_exists('row', $action) && ! is_bool($action['row'])) {
                $errors[] = __('An action’s row must be true or false.');
            }

            if (($action['row'] ?? false) === true) {
                $rowActions++;
            }

            array_push($errors, ...$this->actionConfirmErrors($action['confirm'] ?? null));

            if (array_key_exists('toast', $action) && (! is_string($action['toast']) || trim($action['toast']) === '' || mb_strlen($action['toast']) > 200)) {
                $errors[] = __('An action’s toast must be text of 1 to 200 characters.');
            }

            if (array_key_exists('queued', $action) && (! is_string($action['queued']) || trim($action['queued']) === '' || mb_strlen($action['queued']) > 40)) {
                $errors[] = __('An action’s queued pill must be text of 1 to 40 characters.');
            }

            if (array_key_exists('icon', $action) && ! in_array($action['icon'], PanelValidator::icons(), true)) {
                $errors[] = __(':icon isn’t an icon a plugin can use.', ['icon' => is_scalar($action['icon']) ? (string) $action['icon'] : '']);
            }

            if ($id !== null && in_array($id, $ids, true)) {
                $errors[] = __('Two actions can’t share the id :id.', ['id' => $id]);
            }

            $ids[] = $id;
        }

        if ($rowActions > self::MOST_ROW_ACTIONS) {
            $errors[] = __('A plugin can mark at most 2 actions for table rows.');
        }

        return $errors;
    }

    /**
     * An action's confirm: a sentence, or an object of title, text, button
     * and cancel, each optional within the object when at least one is set.
     *
     * @return list<string>
     */
    private function actionConfirmErrors(mixed $confirm): array
    {
        if ($confirm === null) {
            return [];
        }

        if (is_string($confirm)) {
            return trim($confirm) === '' || mb_strlen($confirm) > 200
                ? [__('An action’s confirm sentence must be text of 1 to 200 characters.')]
                : [];
        }

        if (! is_array($confirm)) {
            return [__('An action’s confirm must be a sentence or an object of title, text, button and cancel.')];
        }

        $errors = [];

        foreach (array_keys($confirm) as $key) {
            if (! in_array($key, ['title', 'text', 'button', 'cancel'], true)) {
                $errors[] = __('An action’s confirm can’t have :key.', ['key' => (string) $key]);
            }
        }

        foreach (['title' => 120, 'text' => 200, 'button' => 40, 'cancel' => 40] as $key => $most) {
            if (! array_key_exists($key, $confirm)) {
                continue;
            }

            if (! is_string($confirm[$key]) || trim($confirm[$key]) === '' || mb_strlen($confirm[$key]) > $most) {
                $errors[] = __('An action’s confirm :key must be text of 1 to :most characters.', ['key' => $key, 'most' => $most]);
            }
        }

        if ($errors === [] && $confirm === []) {
            $errors[] = __('An action’s confirm object needs at least one of title, text, button or cancel.');
        }

        return $errors;
    }

    /**
     * List actions: buttons on the content lists that queue one of the
     * plugin's declared jobs as the person who clicked, for a row, the
     * selected items, or both. At most two of them are row actions. Contributions::add
     * checks that each job is declared.
     *
     * @param  array<array-key, mixed>  $actions
     *
     * @return list<string>
     */
    private function listActionErrors(array $actions): array
    {
        $errors = [];

        if (count($actions) > self::MOST_LIST_ACTIONS) {
            $errors[] = __('A plugin can add at most 3 list actions.');
        }

        $ids = [];
        $rowActions = 0;

        foreach ($actions as $action) {
            $action = is_array($action) ? $action : [];
            $id = is_string($action['id'] ?? null) ? $action['id'] : null;
            $label = $action['label'] ?? null;

            if (preg_match(self::LINK_ID, $id ?? '') !== 1) {
                $errors[] = __('A list action’s id must be 2 to 40 lower-case letters, digits and hyphens, starting with a letter.');
            }

            if (! is_string($label) || trim($label) === '' || mb_strlen($label) > 40) {
                $errors[] = __('A list action needs a label of 1 to 40 characters.');
            }

            if (! is_string($action['job'] ?? null) || $action['job'] === '') {
                $errors[] = __('A list action must name the job it queues.');
            }

            if (($action['row'] ?? false) !== true && ($action['bulk'] ?? false) !== true) {
                $errors[] = __('A list action must be offered on rows, in bulk, or both.');
            }

            if (($action['row'] ?? false) === true) {
                $rowActions++;
            }

            if (array_key_exists('confirm', $action) && (! is_string($action['confirm']) || trim($action['confirm']) === '' || mb_strlen($action['confirm']) > 200)) {
                $errors[] = __('A list action’s confirm sentence must be text of 1 to 200 characters.');
            }

            if ($id !== null && in_array($id, $ids, true)) {
                $errors[] = __('Two list actions can’t share the id :id.', ['id' => $id]);
            }

            $ids[] = $id;
        }

        if ($rowActions > self::MOST_ROW_ACTIONS) {
            $errors[] = __('A plugin can add at most 2 row actions.');
        }

        return $errors;
    }

    /**
     * Lists: small tables on the plugin's settings page, with cells of the
     * column kinds (docs/plans/plugin-sockets-1.md).
     *
     * @param  array<array-key, mixed>  $lists
     *
     * @return list<string>
     */
    private function listErrors(array $lists): array
    {
        $errors = [];

        if (count($lists) > self::MOST_LISTS) {
            $errors[] = __('A plugin can add at most 2 lists.');
        }

        $ids = [];

        foreach ($lists as $list) {
            $list = is_array($list) ? $list : [];
            $id = is_string($list['id'] ?? null) ? $list['id'] : null;
            $columns = $list['columns'] ?? null;
            $rows = $list['rows'] ?? self::DEFAULT_LIST_ROWS;

            if (preg_match(self::LINK_ID, $id ?? '') !== 1) {
                $errors[] = __('A list’s id must be 2 to 40 lower-case letters, digits and hyphens, starting with a letter.');
            }

            if (! is_string($list['label'] ?? null) || trim($list['label']) === '') {
                $errors[] = __('A list needs a label.');
            }

            if (array_key_exists('description', $list) && ! is_string($list['description'])) {
                $errors[] = __('A list’s description must be text.');
            }

            if (! is_int($rows) || $rows < 1 || $rows > self::MOST_LIST_ROWS) {
                $errors[] = __('A list shows 1 to 50 rows.');
            }

            if (! is_array($columns) || $columns === [] || ! array_is_list($columns) || count($columns) > self::MOST_LIST_COLUMNS) {
                $errors[] = __('A list needs 1 to 6 columns.');
                $columns = [];
            }

            $columnIds = [];

            foreach ($columns as $column) {
                $column = is_array($column) ? $column : [];
                $columnId = is_string($column['id'] ?? null) ? $column['id'] : null;

                if (preg_match(self::COLUMN_ID, $columnId ?? '') !== 1) {
                    $errors[] = __('A column’s id must be 2 to 40 lower-case letters, digits and hyphens, starting with a letter.');
                }

                $label = is_string($column['label'] ?? null) ? trim($column['label']) : '';

                if ($label === '' || mb_strlen($label) > 40) {
                    $errors[] = __('A column’s label must be 1 to 40 characters.');
                }

                if (! in_array($column['kind'] ?? null, self::COLUMN_KINDS, true)) {
                    $errors[] = __('A column’s kind must be text, number or badge.');
                }

                if ($columnId !== null && in_array($columnId, $columnIds, true)) {
                    $errors[] = __('Two columns can’t share the id :id.', ['id' => $columnId]);
                }

                $columnIds[] = $columnId;
            }

            if ($id !== null && in_array($id, $ids, true)) {
                $errors[] = __('Two lists can’t share the id :id.', ['id' => $id]);
            }

            $ids[] = $id;
        }

        return $errors;
    }
}

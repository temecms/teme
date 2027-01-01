<?php

/**
 * Once the items are here (I-342): the old site's title, tagline, feeds,
 * search engines' switch, Discussion, the comments module and its home
 * page, its icon, logo and default social image (issue 22), each group on
 * its own and what a person changed since kept; and its SEO plugin's
 * sitemaps sent on to /sitemap.xml. One job.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Phases\Settings;

use App\Domain\Addresses\AddressSettings;
use App\Domain\Import\ImportRunKind;
use App\Domain\Import\Operations\ClearRunMessages;
use App\Domain\Import\Operations\ImportSettings;
use App\Domain\Import\Operations\Input\ClearRunMessagesInput;
use App\Domain\Import\Operations\Input\ImportSettingsInput;
use App\Domain\Import\Phases\Addresses\WordPressAddresses;
use App\Domain\Import\Phases\ImportContext;
use App\Domain\Import\Phases\ImportMessage;
use App\Domain\Import\Phases\SourceRef;
use App\Domain\Import\Phases\StepPhase;
use App\Domain\Import\Phases\StepResult;
use App\Domain\Import\Planning\LeftBehind;
use App\Domain\Import\Queries\ImportMap;
use App\Domain\Import\Source\SourceReader;
use App\Domain\Media\Queries\SiteIconUse;
use App\Domain\Media\Queries\SiteLogoUse;
use App\Domain\Redirects\Operations\ImportRedirect;
use App\Domain\Redirects\Operations\Input\ImportRedirectInput;
use App\Domain\Seo\SearchAndSocial;
use App\Domain\Seo\SocialCards;
use App\Domain\Seo\WholeSite;
use App\Domain\Settings\SettingsRegistry;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Settings\SettingsReader;

final readonly class SiteSettingsStep implements StepPhase
{
    /** The map row this step's settings are kept on. */
    public const string OBJECT = 'site-settings';

    /** The codes of blocks the content phase leaves out, each naming its block. */
    private const array LEFT_OUT = ['block.dynamic', 'block.contents-list'];

    /** The code that says the front page came across empty, which the report shows first. */
    public const string FRONT_EMPTY = 'setting.front-page-empty';

    /** The code that says an export file names no logo or icon (issue 22). */
    public const string PICTURES_FROM_FILE = 'setting.pictures-from-file';

    /** The code that says the old site's logo, icon or default social image didn't come (issue 22). */
    public const string PICTURE_MISSING = 'setting.picture-missing';

    /** The code that says the old site's logo is a picture type Teme's logo doesn't take (issue 22). */
    public const string LOGO_TYPE = 'setting.logo-type';

    public function __construct(private ImportMap $map, private SettingsReader $settings) {}

    public function key(): string
    {
        return 'settings';
    }

    public function order(): int
    {
        return 1000;
    }

    public function label(): string
    {
        return 'Settings';
    }

    public function runsIn(ImportRunKind $kind): bool
    {
        return true;
    }

    public function run(ImportContext $context, SourceReader $reader, ?string $cursor): StepResult
    {
        if (LeftBehind::of($context->choices)->has(LeftBehind::SETTINGS)) {
            return StepResult::done();
        }

        // Cleared first, so a step run again says each thing once.
        app(ClearRunMessages::class)->execute(new ClearRunMessagesInput($context->runId, 'setting.', $context->actorId()));

        // An export file has none of this (docs/architecture/import.md), nor which picture was the logo or icon.
        if ($context->readsFile()) {
            return StepResult::done([new ImportMessage(self::PICTURES_FROM_FILE, 'An export file doesn’t say which picture was the logo or icon: choose them in Settings › Design.')]);
        }

        $answer = $reader->whole('settings');
        $options = is_array($answer['options'] ?? null) ? $answer['options'] : [];
        $pageType = WordPressAddresses::temeType(WordPressAddresses::PAGES);
        $later = WordPressSettings::later($options, WordPressAddresses::temeType(WordPressAddresses::POSTS), $pageType, $this->settings->stringList('discussion', 'open_for'), $this->tookComments($context->sourceId));
        $values = $later['values'];
        $messages = $later['messages'];

        if (! isset($values[SearchAndSocial::KEY]) && $this->settings->bool(SearchAndSocial::KEY, WholeSite::DISCOURAGE)) {
            $messages[] = new ImportMessage('setting.still-discouraged', 'This site still asks search engines to stay away, as it did before the import. Switch it off in Settings › Search and social once the site should be found.');
        }

        [$home, $said] = $this->home($options, $context->sourceId, $pageType);
        $messages = [...$messages, ...$said];
        $plugin = is_string($answer['seo_plugin'] ?? null) ? $answer['seo_plugin'] : null;
        [$pictures, $said] = $this->pictures($options, $plugin, $context->sourceId);

        // Brought after the articles, they aren't here yet: SettingPicturesStep sets them once they are.
        if ($context->bringsMediaLater()) {
            $said = array_filter($said, fn (ImportMessage $message): bool => $message->code !== self::PICTURE_MISSING);
        }

        $messages = [...$messages, ...$said];
        $kept = [];

        foreach ($pictures as $group => $groupValues) {
            $values[$group] = [...($values[$group] ?? []), ...$groupValues];
        }

        if ($home !== null) {
            $values['addresses'] = $home;
        }

        // Group by group: one Teme refuses leaves the rest written.
        foreach ($values as $group => $groupValues) {
            try {
                $written = app(ImportSettings::class)->execute(new ImportSettingsInput($context->sourceId, $context->runId, self::OBJECT, [$group => $groupValues], $context->actorId()));
                $kept = [...$kept, ...$written['kept']];
            } catch (ValidationException $refused) {
                $label = app(SettingsRegistry::class)->find($group)->label ?? $group;
                $reason = Str::limit((string) (Arr::first(Arr::flatten($refused->errors())) ?? ''), 600);
                $messages[] = new ImportMessage('setting.refused', "The old site’s {$label} settings couldn’t be copied: {$reason}", ['group' => $group]);
            }
        }

        if ($kept !== []) {
            $messages[] = new ImportMessage('setting.kept-here', 'Changed here since the last import, so kept as they are: '.WordPressSettings::labels($kept).'.', ['settings' => $kept]);
        }

        return StepResult::done([...$messages, ...$this->sitemaps($options, $plugin, $context)]);
    }

    /**
     * The home page and the posts page as the old site chose them, by the
     * pages the import made, with what didn't come said; null for the
     * values when its home page didn't come.
     *
     * @param  array<string, mixed>  $options
     *
     * @return array{0: array<string, string>|null, 1: list<ImportMessage>}
     */
    private function home(array $options, string $sourceId, ?string $pageType): array
    {
        if (self::text($options['show_on_front'] ?? '') !== WordPressSettings::FRONT_PAGE) {
            return [['front_shows' => AddressSettings::FRONT_LATEST, 'front_page_id' => '', 'posts_page_id' => ''], []];
        }

        $front = $this->page($sourceId, $options['page_on_front'] ?? 0, $pageType);

        if ($front === null) {
            return [null, [new ImportMessage('setting.home-page-missing', 'The old site’s home page was a page the import didn’t bring, so Teme’s home page stays as it was. Choose one in Settings › Home page and lists.')]];
        }

        $wanted = is_numeric($options['page_for_posts'] ?? null) && (int) $options['page_for_posts'] > 0;
        $posts = $wanted ? $this->page($sourceId, $options['page_for_posts'], $pageType) : '';
        $said = $posts === null ? [new ImportMessage('setting.posts-page-missing', 'The old site listed its posts on a page the import didn’t bring, so Teme has no posts page. Choose one in Settings › Home page and lists.')] : [];
        $empty = $this->emptyFront($sourceId, $front, (int) $options['page_on_front']);
        $said = $empty === null ? $said : [$empty, ...$said];

        return [['front_shows' => AddressSettings::FRONT_PAGE, 'front_page_id' => $front, 'posts_page_id' => $posts ?? ''], $said];
    }

    /**
     * An error when the page chosen as the front page shows nothing now,
     * because all it held was layout the import left out, such as a post
     * list or a theme's sections: readers would meet only its title. Null
     * for a page with content of its own, or one that held nothing to leave
     * out.
     */
    private function emptyFront(string $sourceId, string $front, int $wordpressId): ?ImportMessage
    {
        $page = DB::table('contents')->where('id', $front)->first(['title', 'published_revision_id']);
        $document = $page === null ? null : DB::table('content_revisions')->where('id', $page->published_revision_id)->value('document');
        $document = is_string($document) ? json_decode($document, true) : null;
        $nodes = is_array($document) && is_array($document['content'] ?? null) ? $document['content'] : [];

        foreach ($nodes as $node) {
            if (! is_array($node) || ($node['type'] ?? null) !== 'paragraph' || ($node['content'] ?? []) !== []) {
                return null;
            }
        }

        $mapId = DB::table('import_map')->where('source_id', $sourceId)->where('object_type', 'post')->where('object_id', (string) $wordpressId)->value('id');
        $names = $mapId === null ? [] : DB::table('import_messages')->where('map_id', $mapId)->whereIn('code', self::LEFT_OUT)
            ->orderBy('created_at')->orderBy('id')->selectRaw("context->>'name' AS name")->pluck('name')->filter(fn (mixed $name): bool => is_string($name) && $name !== '')->unique()->values()->all();

        if ($names === []) {
            return null;
        }

        $blocks = count($names) > 3
            ? implode(', ', array_slice($names, 0, 3)).' and others'
            : (count($names) === 1 ? $names[0] : implode(', ', array_slice($names, 0, -1)).' and '.end($names));
        $title = Str::limit((string) $page?->title, 200);

        return ImportMessage::error(self::FRONT_EMPTY, "The front page, {$title}, came across empty: what it showed was made by {$blocks} that Teme can’t bring. Choose to show your latest posts on the home page in Settings › Home page and lists, or add content to {$title}.", ['item' => $front, 'blocks' => array_slice($names, 0, 10)]);
    }

    /**
     * The old site's pictures by the media the import made of them (issue
     * 22): its icon, its logo when the companion sends `custom_logo`, and
     * its SEO plugin's default social image, which fills Teme's only while
     * that is empty here or was the import's own. One that didn't come, or
     * a logo of a type Teme's logo doesn't take, is said and left out.
     *
     * @param  array<string, mixed>  $options
     *
     * @return array{0: array<string, array<string, string>>, 1: list<ImportMessage>}
     */
    public function pictures(array $options, ?string $plugin, string $sourceId): array
    {
        /** @var list<array{0: string, 1: string, 2: mixed, 3: string}> $wanted */
        $wanted = [
            [SiteIconUse::GROUP, SiteIconUse::KEY, $options['site_icon'] ?? null, 'icon'],
        ];

        if (array_key_exists('custom_logo', $options)) {
            $wanted[] = [SiteLogoUse::GROUP, SiteLogoUse::KEY, $options['custom_logo'], 'logo'];
        }

        $social = match ($plugin) {
            'yoast' => $options['og_default_image_id'] ?? null,
            'rank_math' => $options['open_graph_image_id'] ?? null,
            default => null,
        };

        if ($social !== null && $this->socialImageOpen($sourceId)) {
            $wanted[] = [SearchAndSocial::KEY, SocialCards::DEFAULT_IMAGE, $social, 'default social image'];
        }

        $values = [];
        $messages = [];

        foreach ($wanted as [$group, $key, $id, $what]) {
            $number = is_numeric($id) ? (int) $id : 0;

            if ($number < 1) {
                continue;
            }

            $media = $this->map->temeId($sourceId, SourceRef::of('attachment', $number));
            $type = $media === null ? null : DB::table('media')->where('id', $media)->where('kind', 'image')->whereNull('deleted_at')->value('mime_type');
            $where = $group === SearchAndSocial::KEY ? 'Settings › Search and social' : 'Settings › Design';

            if ($type === null) {
                $messages[] = new ImportMessage(self::PICTURE_MISSING, "The old site’s {$what} was a picture the import didn’t bring, so it isn’t set here. Choose one in {$where}.", ['setting' => "{$group}.{$key}", 'attachment' => $number]);

                continue;
            }

            if ($key === SiteLogoUse::KEY && ! in_array(strtolower((string) $type), SiteLogoUse::TYPES, true)) {
                $messages[] = new ImportMessage(self::LOGO_TYPE, 'The old site’s logo isn’t a PNG, JPEG, WebP or SVG picture, which a logo must be, so it isn’t set here. Choose one in Settings › Design.', ['attachment' => $number]);

                continue;
            }

            $values[$group][$key] = (string) $media;
        }

        return [$values, $messages];
    }

    /**
     * Whether the default social image may be filled: empty here, or still
     * the one an earlier import wrote, which the kept rule then guards.
     */
    private function socialImageOpen(string $sourceId): bool
    {
        if ($this->settings->string(SearchAndSocial::KEY, SocialCards::DEFAULT_IMAGE) === '') {
            return true;
        }

        $facts = $this->map->entry($sourceId, new SourceRef('setting', self::OBJECT))->facts ?? [];

        return is_array($facts['written'] ?? null) && array_key_exists(SearchAndSocial::KEY.'.'.SocialCards::DEFAULT_IMAGE, $facts['written']);
    }

    /**
     * The published page the import made of WordPress's page $id, or null.
     */
    private function page(string $sourceId, mixed $id, ?string $pageType): ?string
    {
        $number = is_numeric($id) ? (int) $id : 0;

        if ($number < 1 || $pageType === null) {
            return null;
        }

        $item = $this->map->temeId($sourceId, SourceRef::of('post', $number));

        return $item !== null && DB::table('contents')->where('id', $item)->where('type', $pageType)->where('status', 'published')->whereNull('deleted_at')->exists() ? $item : null;
    }

    /**
     * Whether the import brought any comment, which switches comments on.
     */
    private function tookComments(string $sourceId): bool
    {
        return DB::table('import_map')->where('source_id', $sourceId)->where('object_type', 'comment')->whereNotNull('teme_id')->exists();
    }

    /**
     * The old SEO plugin's sitemaps, or WordPress's own, each a 301 to
     * /sitemap.xml; one Teme refuses, said. None for a site with plain
     * addresses, whose sitemaps had none of their own.
     *
     * @param  array<string, mixed>  $options
     *
     * @return list<ImportMessage>
     */
    private function sitemaps(array $options, ?string $plugin, ImportContext $context): array
    {
        if (self::text($options['permalink_structure'] ?? '') === '') {
            return [];
        }

        $messages = [];
        $taxonomies = [WordPressAddresses::CATEGORIES, WordPressAddresses::TAGS];

        foreach (SitemapAddresses::for($plugin, $this->counts($context->sourceId), $taxonomies) as $path) {
            try {
                app(ImportRedirect::class)->execute(new ImportRedirectInput(from: $path, to: '/sitemap.xml', actorId: $context->actorId()));
            } catch (ValidationException $refused) {
                $reason = Str::limit((string) (Arr::first(Arr::flatten($refused->errors())) ?? ''), 600);
                $messages[] = new ImportMessage('setting.sitemap-refused', "{$path}, one of the old site’s sitemaps, couldn’t be sent on to /sitemap.xml: {$reason}", ['address' => $path]);
            }
        }

        return $messages;
    }

    /**
     * How many published posts and pages, and categories and tags, the
     * import brought, by WordPress's names, and one page of authors.
     *
     * @return array<string, int>
     */
    private function counts(string $sourceId): array
    {
        $counts = [];

        foreach ([WordPressAddresses::POSTS, WordPressAddresses::PAGES] as $wordpress) {
            $type = WordPressAddresses::temeType($wordpress);

            if ($type !== null) {
                $counts[$wordpress] = DB::table('import_map')->join('contents', 'contents.id', '=', 'import_map.teme_id')
                    ->where('import_map.source_id', $sourceId)->where('import_map.object_type', 'post')
                    ->where('contents.type', $type)->where('contents.status', 'published')->count();
            }
        }

        foreach ([WordPressAddresses::CATEGORIES, WordPressAddresses::TAGS] as $wordpress) {
            $taxonomy = WordPressAddresses::temeTaxonomy($wordpress);

            if ($taxonomy !== null) {
                $counts[$wordpress] = DB::table('import_map')->join('terms', 'terms.id', '=', 'import_map.teme_id')
                    ->where('import_map.source_id', $sourceId)->where('import_map.object_type', 'term')
                    ->where('terms.taxonomy', $taxonomy->key)->count();
            }
        }

        $counts[SitemapAddresses::AUTHORS] = 1;

        return $counts;
    }

    /**
     * An option's value as trimmed text.
     */
    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}

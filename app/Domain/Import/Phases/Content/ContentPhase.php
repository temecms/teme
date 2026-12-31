<?php

/**
 * The posts and pages phase (I-335): each WordPress post, page and reusable
 * block, converted before its transaction, then written as WordPress had it
 * through ImportContent, or brought up to date through UpdateImportedContent
 * while nobody changed it here. Its map rows keep what comments, menus, the
 * check and the second pass read.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Phases\Content;

use App\Domain\Addresses\AddressPattern;
use App\Domain\Addresses\AddressSettings;
use App\Domain\Addresses\Paths;
use App\Domain\Contents\ImportedContents;
use App\Domain\Contents\ImportedItem;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\ImportContent;
use App\Domain\Contents\Operations\Input\ImportContentInput;
use App\Domain\Contents\Operations\Input\UpdateImportedContentInput;
use App\Domain\Contents\Operations\UpdateImportedContent;
use App\Domain\Contents\Slugs;
use App\Domain\Contents\Tree\SubtreeWords;
use App\Domain\Contents\Visibility;
use App\Domain\Fields\BuiltInFields;
use App\Domain\Fields\Field;
use App\Domain\Fields\FieldRegistry;
use App\Domain\Import\Convert\BlockConverter;
use App\Domain\Import\Convert\Conversion;
use App\Domain\Import\Convert\ConversionItem;
use App\Domain\Import\Convert\ConversionSite;
use App\Domain\Import\Convert\Media\ImageTrace;
use App\Domain\Import\Convert\PendingReference;
use App\Domain\Import\File\ItemRows;
use App\Domain\Import\ImportRunKind;
use App\Domain\Import\Models\ImportMapEntry;
use App\Domain\Import\OtherStatuses;
use App\Domain\Import\Phases\ImportContext;
use App\Domain\Import\Phases\ImportFailed;
use App\Domain\Import\Phases\ImportList;
use App\Domain\Import\Phases\ImportMessage;
use App\Domain\Import\Phases\ImportResult;
use App\Domain\Import\Phases\ListPhase;
use App\Domain\Import\Phases\Media\ImportedMedia;
use App\Domain\Import\Phases\PassesOverLeftKinds;
use App\Domain\Import\Phases\PreparedObject;
use App\Domain\Import\Phases\PreparesObjects;
use App\Domain\Import\Phases\SourceRef;
use App\Domain\Import\Planning\ImportAnalysis;
use App\Domain\Import\Planning\LeftBehind;
use App\Domain\Import\Queries\ChosenPosts;
use App\Domain\Import\Queries\ImportMap;
use App\Domain\Import\Queries\ImportSources;
use App\Domain\Import\Source\SourceReaders;
use App\Domain\Import\Source\SourceRefused;
use App\Domain\Import\Translations\ImportedLanguages;
use App\Domain\Languages\SiteLanguages;
use App\Domain\Media\OutsideImage;
use App\Domain\Plugins\Stages\PluginStages;
use App\Domain\Support\Network\AddressRefused;
use App\Domain\Taxonomy\TermRules;
use App\Domain\Types\ContentType;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Types\CoreTypes;
use App\Domain\Types\TaxonomyRegistry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Teme\Contracts\Settings\SettingsReader;

final class ContentPhase implements ListPhase, PassesOverLeftKinds, PreparesObjects
{
    /** Items a page: the companion's own default without rendered pages. */
    public const int PAGE = 50;

    /** WordPress's reusable blocks, which the second pass inlines (I-333). */
    public const string REUSABLE = 'wp_block';

    /** The most terms one item keeps, as CreateDraft allows. */
    public const int MOST_TERMS = 50;

    /** The free slugs tried before an item fails. */
    public const int SLUG_TRIES = 20;

    /** The statuses the list asks for; the companion sends the trash once it can (I-1709). */
    private const string STATUSES = 'publish,future,draft,pending,private,trash';

    /** The statuses a run without drafts asks for: published items, private ones and the trash, never drafts, pending or scheduled ones (issue 656). */
    private const string PUBLISHED_STATUSES = 'publish,private,trash';

    /** What the converter says of media Teme hasn't got yet. */
    private const array MISSING = ['image.missing', 'media.missing', 'file.missing'];

    /** The fields that hold an image, with their names in a message. */
    private const array IMAGES = [[BuiltInFields::FEATURED_IMAGE, 'featured image'], [BuiltInFields::SOCIAL_IMAGE, 'social image']];

    /** The old site's addresses, once a page job. */
    private ?ConversionSite $site = null;

    public function __construct(
        private readonly ImportMap $map,
        private readonly BlockConverter $converter,
        private readonly ContentSite $sites,
        private readonly ContentTypeRegistry $types,
        private readonly TaxonomyRegistry $taxonomies,
        private readonly FieldRegistry $fields,
        private readonly SettingsReader $settings,
        private readonly ImportSources $sources,
        private readonly SourceReaders $readers,
        private readonly ChosenPosts $chosen,
    ) {}

    public function key(): string
    {
        return 'content';
    }

    public function order(): int
    {
        return 500;
    }

    public function label(): string
    {
        return 'Posts and pages';
    }

    public function runsIn(ImportRunKind $kind): bool
    {
        return true;
    }

    public function lists(ImportContext $context): array
    {
        $left = LeftBehind::of($context->choices);
        $types = [];

        foreach ($this->types->all() as $type) {
            // Posts and pages left behind on Choose are never asked for; reusable blocks and custom types still are.
            if ($this->types->forWordpress((string) $type->wordpress) === $type && ! $left->hasContentType($type->key)) {
                $types[] = $type->wordpress;
            }
        }

        $statuses = $context->choice('drafts', true) === false ? self::PUBLISHED_STATUSES : self::STATUSES.app(ImportAnalysis::class)->otherStatuses($context->sourceId);
        $query = ['types' => implode(',', [...$types, self::REUSABLE]), 'statuses' => $statuses];

        if ($context->modifiedAfter !== null) {
            $query['modified_after'] = $context->modifiedAfter->utc()->format('Y-m-d H:i:s');
        }

        return [new ImportList('content', $query, self::PAGE, ['comment_count'])];
    }

    /**
     * A post or page of a kind the person left behind, or a draft, pending
     * or scheduled item when they left those out: never written, never
     * said, whatever the list sent (issue 656).
     */
    public function leftBehind(array $item, ImportContext $context): bool
    {
        $type = $this->typeOf($item);

        if ($type !== null && LeftBehind::of($context->choices)->hasContentType($type->key)) {
            return true;
        }

        // Only chosen categories' posts come (issue 1325).
        if ($type !== null && $type->key === CoreTypes::POST && ChosenPosts::activeIn($context) && ! $this->chosen->bringsPost($context->sourceId, $item)) {
            return true;
        }

        return $context->choice('drafts', true) === false
            && ! in_array($item['status'] ?? null, explode(',', self::PUBLISHED_STATUSES), true);
    }

    /**
     * Whether an item becomes one of Teme's: a post, a page or a type of its own, not a reusable block or a type Teme has no place for.
     *
     * @param  array<string, mixed>  $item
     *
     * @since 3.3.1
     */
    public function becomesItem(array $item): bool
    {
        return $this->typeOf($item) !== null;
    }

    public function identify(ImportList $list, array $item, int|string $key): SourceRef
    {
        return SourceRef::of('post', (int) $item['id']);
    }

    /**
     * The item's words converted, outside its transaction (the converter is
     * pure, and reads the map's targets only); nothing for an item that
     * won't be converted.
     */
    public function prepare(SourceRef $ref, array $item, ImportContext $context): PreparedObject
    {
        if ($this->typeOf($item) === null && ($item['type'] ?? null) !== self::REUSABLE) {
            return new PreparedContent(null, null);
        }

        $this->site ??= $this->sites->for($context->sourceId);
        $blocks = array_values(array_filter(is_array($item['blocks'] ?? null) ? $item['blocks'] : [], is_array(...)));

        return new PreparedContent($this->converter->convert(
            $blocks,
            $this->site,
            new ImportedMedia($context->sourceId),
            new MapTargets($context->sourceId, $context->keepsOldSiteMedia(), $context->bringsMediaLater(), fn (int $id): ?array => $this->listedAttachment($id, $context), $context->fileId),
            new ConversionItem((int) $ref->id, self::shortcodes($item)),
        ), $this->site, $this->liveFeatured($item, $context));
    }

    /**
     * A live site's featured image when its media stay on the old site as
     * links: its attachment as the companion lists it, asked for by its ID,
     * so the post keeps showing it from there (issue 656). Null for a file,
     * for media that come across, for an attachment Teme has, or when the
     * companion doesn't answer.
     *
     * @param  array<string, mixed>  $item
     *
     * @return array<string, mixed>|null
     */
    private function liveFeatured(array $item, ImportContext $context): ?array
    {
        $featured = self::number($item['featured_media'] ?? null);

        if ($featured < 1 || $context->readsFile() || ! $context->keepsOldSiteMedia() || $context->bringsMediaLater()
            || (new ImportedMedia($context->sourceId))->attachment($featured) !== null) {
            return null;
        }

        return $this->listedAttachment($featured, $context);
    }

    /**
     * An attachment as the old site lists it, by its ID: the export file's
     * row, or the companion's answer; null when it has none, or doesn't
     * answer.
     *
     * @return array<string, mixed>|null
     */
    private function listedAttachment(int $id, ImportContext $context): ?array
    {
        if ($context->fileId !== null) {
            $payload = DB::table('import_file_rows')->where('file_id', $context->fileId)->where('list', ItemRows::MEDIA)->where('object_id', $id)->value('payload');
            $row = is_string($payload) ? json_decode($payload, true) : null;

            return is_array($row) ? $row : null;
        }

        $source = $this->sources->find($context->sourceId);

        if ($source === null) {
            return null;
        }

        try {
            // The media list pages by ID: the one page after the ID before it starts with this attachment, when WordPress has it.
            $page = $this->readers->forSource($source)->page('media', [], $id - 1, 1);
        } catch (SourceRefused|AddressRefused) {
            return null;
        }

        $row = $page->items[0] ?? null;

        return is_array($row) && self::number($row['id'] ?? null) === $id ? $row : null;
    }

    public function import(SourceRef $ref, array $item, ImportContext $context, ?PreparedObject $prepared): ImportResult
    {
        $conversion = $prepared instanceof PreparedContent ? $prepared->conversion : null;
        $site = $prepared instanceof PreparedContent ? $prepared->site : null;

        if (($item['type'] ?? null) === self::REUSABLE) {
            return $this->reusable($conversion);
        }

        $type = $this->typeOf($item);

        if ($type === null) {
            $name = mb_substr((string) ($item['type'] ?? ''), 0, 40);

            return ImportResult::skipped(new ImportMessage('post.other-type', "It’s a {$name}, which Teme doesn’t import yet.", ['type' => $name]));
        }

        $state = WordPressPost::status($item);

        if ($state === null) {
            $status = mb_substr((string) ($item['status'] ?? ''), 0, 40);

            return ImportResult::skipped(new ImportMessage('post.status-skipped', "Its status on WordPress, {$status}, isn’t one Teme imports, so it wasn’t imported.", ['status' => $status]));
        }

        if ($conversion === null || $site === null) {
            throw new LogicException('The content phase converts every post and page in prepare().');
        }

        $entry = $this->map->entry($context->sourceId, $ref);
        $featured = $prepared->featured;

        return $entry?->teme_id !== null
            ? $this->again($ref, $entry, $item, $type, $state, $conversion, $site, $context, $featured)
            : $this->create($ref, $item, $type, $state, $conversion, $site, $context, $featured);
    }

    /**
     * A post or page met for the first time, written through ImportContent.
     *
     * @param  array<string, mixed>  $item
     * @param  array{status: string, visibility: string|null, trashed: bool, dropped: bool}  $state
     * @param  array<string, mixed>|null  $featured  a live site's featured attachment as the companion listed it
     */
    private function create(SourceRef $ref, array $item, ContentType $type, array $state, Conversion $conversion, ConversionSite $site, ImportContext $context, ?array $featured = null): ImportResult
    {
        $id = strtolower((string) Str::ulid());
        // Created in its language at its old address, linked to its translations at the end (I-3446).
        $language = app(ImportedLanguages::class)->stored($context->sourceId, $item['language'] ?? null, app(SiteLanguages::class)->translates($type->key));
        $notes = [];

        if ($language === false) {
            // A reader's unknown language lands in the default language with a warning (issue 810).
            if (($item['reader'] ?? false) === true) {
                $language = null;
                $notes[] = new ImportMessage('post.language-unknown', __('Its language on the old site isn’t one Teme offers yet, so it came across in this site’s default language.'));
            } else {
                return ImportResult::skipped(new ImportMessage('post.language-missing', __('Its language on the old site isn’t one of this site’s, so it wasn’t imported. The Languages step of the report says why.')));
            }
        }

        [$decided, $decideNotes, $extra] = $this->decide($ref, $item, $type, $state, $conversion, $site, $context, $language, $featured);
        $notes = [...$notes, ...$decideNotes];
        $same = $this->sameHere($decided, $context->sourceId);

        // Teme already has this post, with its title and publication time, from elsewhere: it isn't brought twice,
        // as WordPress's importer doesn't, and the import never changes it (no fingerprint, so it reads as changed here).
        if ($same !== null) {
            return ImportResult::updated('content', $same)
                ->withWarning(new ImportMessage('post.already-here', 'Teme already has it, with the same title and publication time, so it wasn’t brought twice. The import leaves the one here as it is.'))
                ->withFacts(['written' => null, 'path' => WordPressPost::path($item), 'shared' => true]);
        }

        [$decided, $slugNotes] = $this->freeSlug($decided, $id, $context);
        $written = app(ImportContent::class)->execute(new ImportContentInput($id, $decided, $context->actorId()));

        return $this->result(ImportResult::created('content', $written['contentId']), $item, $state, $conversion, $this->placedLater($type, $item) ? [...$written, 'moved' => null] : $written, [...$notes, ...$slugNotes], $extra);
    }

    /**
     * A post or page an earlier run made: left as it is when it was deleted,
     * trashed or changed here, or is another type now; else brought up to
     * date through UpdateImportedContent.
     *
     * @param  array<string, mixed>  $item
     * @param  array{status: string, visibility: string|null, trashed: bool, dropped: bool}  $state
     * @param  array<string, mixed>|null  $featured  a live site's featured attachment as the companion listed it
     */
    private function again(SourceRef $ref, ImportMapEntry $entry, array $item, ContentType $type, array $state, Conversion $conversion, ConversionSite $site, ImportContext $context, ?array $featured = null): ImportResult
    {
        $contentId = (string) $entry->teme_id;
        $content = Content::withTrashed()->find($contentId);

        if ($content === null) {
            return ImportResult::skipped(new ImportMessage('post.deleted-here', 'It was imported before and has since been deleted in Teme, so it wasn’t imported again.'));
        }

        $updated = ImportResult::updated('content', $contentId);

        if ($content->type !== $type->key) {
            $name = mb_substr((string) ($item['type'] ?? ''), 0, 40);

            return $updated->withWarning(new ImportMessage('post.type-changed', "It became a {$name} on WordPress since the last import. Teme can’t change an item’s type, so it stays as it was here.", ['type' => $name]));
        }

        $record = is_string($entry->facts['written'] ?? null) ? $entry->facts['written'] : '';

        // Before anything is decided: a person's change here is never refused, only kept. An item the
        // import itself trashed (its fingerprint unmoved) comes out when WordPress restores it.
        if ($record !== ImportedContents::fingerprint($content)) {
            return $updated->withWarning($content->trashed() && ! $state['trashed']
                ? new ImportMessage('post.trashed-here', 'It’s in Teme’s trash, so the import left it there as it was.')
                : self::changedHere());
        }

        [$decided, $notes, $extra] = $this->decide($ref, $item, $type, $state, $conversion, $site, $context, $content->language, $featured);
        [$decided, $slugNotes] = $this->freeSlug($decided, $contentId, $context);
        $written = app(UpdateImportedContent::class)->execute(new UpdateImportedContentInput($contentId, $record, $decided, $context->actorId()));

        if ($written['changedHere']) {
            return $updated->withWarning(self::changedHere());
        }

        return $this->result($updated, $item, $state, $conversion, $this->placedLater($type, $item) ? [...$written, 'moved' => null] : $written, [...$notes, ...$slugNotes], $extra);
    }

    /**
     * A reusable block: no item, its converted content kept on its map row
     * for the second pass to inline (I-333).
     */
    private function reusable(?Conversion $conversion): ImportResult
    {
        if ($conversion === null) {
            throw new LogicException('The content phase converts every reusable block in prepare().');
        }

        $result = ImportResult::skipped(new ImportMessage('post.reusable-block', 'It’s a reusable block: Teme puts its content into each post and page that uses it.'));

        foreach ($conversion->messages as $message) {
            $result = $result->withWarning($message);
        }

        return $result->withFacts([
            'kind' => 'reusable',
            'document' => $conversion->document['content'],
            'path' => null,
            'parent' => 0,
            'menu_order' => 0,
            'written' => null,
            'references' => array_map(fn (PendingReference $reference): array => $reference->toArray(), $conversion->references),
            'pending_links' => $conversion->pendingLinks,
            'waiting_block_media' => $conversion->waitingMedia,
            'waiting_galleries' => $conversion->waitingGalleries,
            'picture_hosts' => $conversion->pictureHosts,
            'pending_canonical' => null,
            'missing' => self::lacksMedia($conversion),
            'visibility' => null,
            'language' => null,
            'translations' => null,
        ]);
    }

    /**
     * The item as WordPress had it, in Teme's terms; what to say of it; and
     * what its map row keeps beside it.
     *
     * @param  array<string, mixed>  $item
     * @param  array{status: string, visibility: string|null, trashed: bool, dropped: bool}  $state
     * @param  array<string, mixed>|null  $liveFeatured  a live site's featured attachment as the companion listed it
     *
     * @return array{0: ImportedItem, 1: list<ImportMessage>, 2: array{pending_canonical: string|null, missing: bool, waiting: list<string>, featured: int|null, social: list<string>}}
     *
     * @throws ImportFailed when nobody can own it
     */
    private function decide(SourceRef $ref, array $item, ContentType $type, array $state, Conversion $conversion, ConversionSite $site, ImportContext $context, ?string $language, ?array $liveFeatured = null): array
    {
        $now = CarbonImmutable::now('UTC');
        $title = WordPressPost::title($item);
        $slug = WordPressPost::slug($item, $title['title']);
        $dates = WordPressPost::dates($item, $this->settings->string('general', 'timezone'), $now);
        $path = WordPressPost::path($item);
        $supported = array_map(fn (Field $field): string => $field->key, $this->fields->forType($type->key));
        [$authorId, $notes] = $this->author($item, $context);
        $terms = $this->terms($item, $type, $context, $language);
        $seo = (new WordPressSeo($site, new MapTargets($context->sourceId), new ImportedMedia($context->sourceId)))
            ->read($item['seo'] ?? null, (int) $ref->id, $path, $supported, $terms['primaryTaxonomy']);
        $fields = $seo['fields'];
        $shortened = $title['shortened'] ? ['title'] : [];
        $missing = $seo['missingImage'] || self::lacksMedia($conversion);
        $notes = [...$notes, ...$terms['messages'], ...$seo['messages']];

        if ($title['untitled']) {
            $notes[] = new ImportMessage('post.untitled', 'It had no title on WordPress, so it’s called “Untitled” here.');
        }

        $excerpt = WordPressPost::excerpt($item);

        if ($excerpt['text'] !== null && in_array(BuiltInFields::EXCERPT, $supported, true)) {
            $fields[BuiltInFields::EXCERPT] = $excerpt['text'];
            $shortened = [...$shortened, ...($excerpt['shortened'] ? ['excerpt'] : [])];
        }

        $featured = self::number($item['featured_media'] ?? null);
        $waiting = [];
        $waitingFeatured = null;

        if ($featured > 0 && in_array(BuiltInFields::FEATURED_IMAGE, $supported, true)) {
            $mediaId = (new ImportedMedia($context->sourceId))->attachment($featured);

            if ($mediaId !== null) {
                $fields[BuiltInFields::FEATURED_IMAGE] = ['id' => $mediaId, 'alt' => null, 'decorative' => false];
            } else {
                $missing = true;

                // The pictures come after the articles: the picture pass sets it, shown from the old site until then where the file says where (#716).
                if ($context->bringsMediaLater()) {
                    $outside = self::outsideFeatured($context, $featured, $site);
                    $waiting = ["a:{$featured}", ...($outside['key'] === null ? [] : [$outside['key']])];
                    $waitingFeatured = $featured;

                    if ($outside['value'] !== null) {
                        $fields[BuiltInFields::FEATURED_IMAGE] = $outside['value'];
                    }
                } elseif ($context->keepsOldSiteMedia()) {
                    // Media kept on the old site as links, chosen or left behind on Choose: the featured image keeps showing from there (issue 656).
                    $outside = self::outsideFeatured($context, $featured, $site, $liveFeatured);

                    if ($outside['value'] !== null) {
                        $fields[BuiltInFields::FEATURED_IMAGE] = $outside['value'];
                    }
                }

                // Media kept on the old site, as links or until the picture pass: the address check says so once for every post (CheckStep).
                if (! $context->keepsOldSiteMedia()) {
                    $notes[] = new ImportMessage('post.featured-missing', 'Its featured image isn’t in Teme’s library, so it has none for now. A later import sets it if the image comes across.');
                }
            }
        }

        // Its own social image is set by the picture pass too, once its file is here (issue 1478).
        $waitingSocial = $context->bringsMediaLater() ? $seo['waitingImage'] : [];
        $waiting = [...$waiting, ...$waitingSocial];

        [$fields, $imageNotes] = self::images($fields);
        $notes = [...$notes, ...$imageNotes];

        if (($item['sticky'] ?? null) === true && in_array(BuiltInFields::STICKY, $supported, true)) {
            $fields[BuiltInFields::STICKY] = true;
        }

        $byTermId = $terms['byTermId'];

        if ($byTermId !== [] && in_array(BuiltInFields::PRIMARY_CATEGORY, $supported, true)) {
            $chosen = $seo['primaryTermId'];
            $fields[BuiltInFields::PRIMARY_CATEGORY] = $chosen !== null && isset($byTermId[$chosen]) ? $byTermId[$chosen] : $byTermId[min(array_keys($byTermId))];
        }

        $shortened = [...$shortened, ...$seo['shortened']];

        if ($shortened !== []) {
            $listed = WordPressPost::listed($shortened);
            $notes[] = count($shortened) === 1
                ? new ImportMessage('post.shortened', "Its {$listed} was longer than Teme keeps, so it was cut short.", ['fields' => $shortened])
                : new ImportMessage('post.shortened', "Its {$listed} were longer than Teme keeps, so they were cut short.", ['fields' => $shortened]);
        }

        $published = $dates['published'] ?? (in_array($state['status'], ['published', 'scheduled'], true) ? $dates['created'] : null);
        $notes = [...$notes, ...self::stateNotes($state, $published, $now)];

        $decided = new ImportedItem(
            type: $type->key,
            title: $title['title'],
            slug: $slug,
            status: $state['status'],
            publishedAt: $published,
            createdAt: $dates['created'],
            modifiedAt: $dates['modified'],
            trashedAt: WordPressPost::trashedAt($item, $now),
            authorId: $authorId,
            schedulerId: $state['status'] === 'scheduled' ? $this->scheduler($authorId, $type) : null,
            discussion: WordPressPost::discussion($item),
            document: $conversion->document,
            fields: $fields,
            terms: $terms['terms'],
            guid: WordPressPost::guid($item),
            wordpressPath: $path,
            oldSlugs: WordPressPost::oldSlugs($item, $slug),
            // Its own local date too: WordPress finds an old slug by the local post_date, which Teme's may not be.
            oldDates: array_values(array_unique([...WordPressPost::oldDates($item), ...WordPressPost::oldDates(['old_dates' => [$item['date'] ?? '']])])),
            visibility: Visibility::from($state['visibility'] ?? 'public'),
            password: WordPressPost::password($item),
            language: $language,
            // Categories or tags left behind: an item keeps those an earlier import gave it (issue 656).
            keptTaxonomies: array_values(array_filter($type->taxonomies, fn (string $key): bool => LeftBehind::of($context->choices)->hasTaxonomy($key))),
            // A draft whose WordPress status a plugin maps to one of its stages comes in that stage (issue 972).
            stage: $state['status'] === 'draft' && ($other = WordPressPost::otherStatus($item)) !== null ? app(PluginStages::class)->importedStage($other) : null,
        );

        return [$decided, $notes, ['pending_canonical' => $seo['pendingCanonical'], 'missing' => $missing, 'waiting' => $waiting, 'featured' => $waitingFeatured, 'social' => $waitingSocial]];
    }

    /**
     * The result with what was said and what the map keeps: the
     * converter's messages, the decisions' notes, the addresses' outcome,
     * and every fact, each key written every time, since the map merges
     * facts at the top level.
     *
     * @param  array<string, mixed>  $item
     * @param  array{status: string, visibility: string|null, trashed: bool, dropped: bool}  $state
     * @param  array{written: string, moved: array{from: string, to: string}|null, taken: int, many: bool, clash: array{from: string, holder: string}|null, links: list<array{from: string, to: string|null}>}  $written
     * @param  list<ImportMessage>  $notes
     * @param  array{pending_canonical: string|null, missing: bool, waiting: list<string>, featured: int|null, social: list<string>}  $extra
     */
    private function result(ImportResult $result, array $item, array $state, Conversion $conversion, array $written, array $notes, array $extra): ImportResult
    {
        foreach ([...$conversion->messages, ...$notes, ...self::addressNotes($written)] as $message) {
            $result = $result->withWarning($message);
        }

        // A path the normaliser turned into an ID on save is no work for the second pass (I-1669).
        $resolved = [];

        foreach ($written['links'] as $link) {
            if (is_string($link['to']) && str_starts_with($link['to'], 'teme:')) {
                $resolved[] = $link['from'];
            }
        }

        $other = WordPressPost::otherStatus($item);

        // A status Teme has no word for: the item is a draft here, and says what it was (issue 967).
        if ($other !== null) {
            $result = $result->withWarning(new ImportMessage('post.other-status-draft', __('Came across as a draft. Its status on WordPress was :status.', ['status' => OtherStatuses::name($other)]), ['status' => $other]));
        }

        return $result->withSourceStatus($other)->withFacts([
            'path' => WordPressPost::path($item),
            'parent' => max(0, self::number($item['parent'] ?? null)),
            'menu_order' => self::number($item['menu_order'] ?? null),
            'written' => $written['written'],
            'references' => array_map(fn (PendingReference $reference): array => $reference->toArray(), $conversion->references),
            'pending_links' => array_values(array_diff($conversion->pendingLinks, $resolved)),
            'pending_canonical' => $extra['pending_canonical'],
            'missing' => $extra['missing'],
            // What the post's outside pictures wait for: the picture pass swaps them as each file arrives (#716).
            'waiting_media' => array_values(array_unique([...$conversion->waitingMedia, ...$extra['waiting']])),
            'waiting_featured' => $extra['featured'],
            'waiting_social' => $extra['social'],
            // The galleries it holds as single pictures until then (issue 1455).
            'waiting_galleries' => $conversion->waitingGalleries,
            // The other sites it shows pictures from, which the editor may show too (issue 1839).
            'picture_hosts' => $conversion->pictureHosts,
            'visibility' => $state['visibility'],
            'language' => is_string($item['language'] ?? null) ? $item['language'] : null,
            'translations' => is_array($item['translations'] ?? null) ? $item['translations'] : null,
            'translation_group' => is_string($item['translation_group'] ?? null) ? $item['translation_group'] : null,
        ]);
    }

    /**
     * The item under a slug and an address free for it: its own, else the
     * next free one, {slug}-2 to {slug}-20, while the slug is taken in its
     * type or its address is the site's own or another's, as WordPress does
     * for a post whose address is taken, whoever holds it.
     *
     * @return array{0: ImportedItem, 1: list<ImportMessage>}
     *
     * @throws ImportFailed
     */
    private function freeSlug(ImportedItem $item, string $contentId, ImportContext $context): array
    {
        $base = $item->slug;

        for ($try = 1; $try <= self::SLUG_TRIES; $try++) {
            $suffix = $try === 1 ? '' : "-{$try}";
            $candidate = $item->withSlug(rtrim(mb_substr($base, 0, 200 - strlen($suffix)), '-').$suffix);
            $address = ImportedContents::address($contentId, $candidate);
            $holder = $address === null ? null : DB::table('paths')->where('path', $address)->where('is_current', true)->first(['target_type', 'target_id']);
            $mine = $holder !== null && $holder->target_type === 'content' && (string) $holder->target_id === $contentId;

            $slugFree = $candidate->trashedAt !== null || Slugs::isAvailable($candidate->type, $candidate->slug, $contentId, $candidate->language);
            // Another language's address is checked after its prefix (I-3360).
            $segments = explode('/', (string) $address);
            $addressFree = $address === null || ($holder === null || $mine) && ! Paths::taken($segments[$candidate->language !== null && count($segments) > 1 ? 1 : 0]);

            if ($slugFree && $addressFree) {
                return [$candidate, $try === 1 ? [] : [new ImportMessage('post.slug-changed', "Its address name “{$base}” is taken here, so it became “{$candidate->slug}”.", ['from' => $base, 'to' => $candidate->slug])]];
            }
        }

        throw new ImportFailed(ImportMessage::error('post.no-free-address', 'Teme couldn’t find a free address for it in 20 tries, so it wasn’t imported. Change its address name on WordPress or here, then run a full import.'));
    }

    /**
     * The person it belongs to, saying so when it isn't WordPress's author:
     * the author through the map, still here; else the owner the choices
     * name; else the run's actor; else the first administrator by ID.
     *
     * @param  array<string, mixed>  $item
     *
     * @return array{0: string, 1: list<ImportMessage>}
     *
     * @throws ImportFailed
     */
    private function author(array $item, ImportContext $context): array
    {
        $wordpress = self::number($item['author'] ?? null);
        // An export file numbers the authors it names only on its items below zero.
        $mapped = $wordpress !== 0 ? $this->map->temeId($context->sourceId, SourceRef::of('user', $wordpress)) : null;

        if ($mapped !== null && User::query()->whereKey($mapped)->exists()) {
            return [$mapped, []];
        }

        // People left behind on Choose: every item is the owner's, as the person chose, and that's no warning (issue 656).
        $chosen = LeftBehind::of($context->choices)->has(LeftBehind::PEOPLE);
        $missing = $chosen ? [] : [new ImportMessage('post.author-missing', 'Its author on the old site didn’t come across as a person here, so it’s credited to the person you chose under Items whose author is gone.')];

        foreach ([$context->choice('owner'), $context->actorId()] as $candidate) {
            if (is_string($candidate) && ctype_digit($candidate) && User::query()->whereKey($candidate)->exists()) {
                return [$candidate, $missing];
            }
        }

        $first = User::role('administrator')->orderBy('id')->value('id');

        if ($first === null) {
            throw new ImportFailed(ImportMessage::error('post.no-owner', 'Its author on the old site didn’t come across, and Teme has no administrator to own it, so it wasn’t imported.'));
        }

        return [(string) $first, $missing];
    }

    /**
     * The item's terms in WordPress's order (each Teme taxonomy of its type
     * taking WordPress's terms of its WordPress name, through the map, still
     * here and ones the item may be filed under, at most 50; a term of
     * another language is left off); its categories
     * by WordPress's term_id, for the primary category; the WordPress name
     * of the type's first hierarchical taxonomy; and what to say.
     *
     * @param  array<string, mixed>  $item
     *
     * @return array{terms: list<string>, byTermId: array<int, string>, primaryTaxonomy: string|null, messages: list<ImportMessage>}
     */
    private function terms(array $item, ContentType $type, ImportContext $context, ?string $language): array
    {
        $sent = is_array($item['terms'] ?? null) ? $item['terms'] : [];
        $wanted = [];
        $kept = [];
        $primaryTaxonomy = null;

        // A reader's post names its taxonomies as its terms do: by WordPress's name, else by the taxonomy's key.
        $reader = ($item['reader'] ?? false) === true;
        $left = LeftBehind::of($context->choices);

        foreach ($type->taxonomies as $key) {
            $taxonomy = $this->taxonomies->get($key);
            $name = $reader ? ($taxonomy->wordpress ?? $taxonomy->key) : $taxonomy->wordpress;

            if ($name === null) {
                continue;
            }

            $kept[] = $name;
            $primaryTaxonomy ??= $taxonomy->hierarchical ? $name : null;

            // Categories or tags left behind on Choose: the item isn't filed under them, and says nothing of it.
            if ($left->hasTaxonomy($key)) {
                continue;
            }

            foreach (is_array($sent[$name] ?? null) ? $sent[$name] : [] as $value) {
                $number = self::number($value);

                // An export file numbers the terms it names only on its items below zero.
                if ($number !== 0) {
                    $wanted[] = [$name, $number];
                }
            }
        }

        /** @var array<int|string, ImportMapEntry> $rows */
        $rows = [];

        foreach (ImportMapEntry::query()->where('source_id', $context->sourceId)->where('object_type', 'term')->whereNotNull('teme_id')
            ->whereIn('object_id', array_map(fn (array $pair): string => (string) $pair[1], $wanted))->get(['object_id', 'teme_id', 'facts']) as $row) {
            $rows[(string) $row->object_id] = $row;
        }

        $temeIds = array_values(array_map(fn (ImportMapEntry $row): string => (string) $row->teme_id, $rows));
        // Each of those terms still here, with its taxonomy here.
        $stored = DB::table('terms')->whereIn('id', $temeIds)->get(['id', 'taxonomy'])->keyBy(fn (object $term): string => (string) $term->id);
        // Only terms the item may be filed under, so a term the save would refuse never fails the item.
        $here = TermRules::usableAmong($temeIds, $type->key, $language);
        $terms = [];
        // The primary taxonomy's terms by WordPress's term_id, for the primary category (I-869).
        $byTermId = [];
        $missing = 0;
        $otherLanguage = 0;

        foreach ($wanted as [$wordpress, $number]) {
            $row = $rows[(string) $number] ?? null;
            $termId = $row === null ? null : (string) $row->teme_id;

            if ($termId === null || ! in_array($termId, $here, true)) {
                // Here, in a taxonomy of its type, yet refused: it is another language's.
                if ($termId !== null && in_array($stored->get($termId)?->taxonomy, $type->taxonomies, true)) {
                    $otherLanguage++;
                } else {
                    $missing++;
                }

                continue;
            }

            if (in_array($termId, $terms, true)) {
                continue;
            }

            $terms[] = $termId;

            if ($wordpress === $primaryTaxonomy) {
                $byTermId[self::number($row->facts['term_id'] ?? null)] = $termId;
            }
        }

        $messages = [];

        if ($missing > 0) {
            $messages[] = $missing === 1
                ? new ImportMessage('post.terms-missing', 'One of its categories and tags didn’t come across, so it isn’t filed under it here.', ['count' => 1])
                : new ImportMessage('post.terms-missing', "{$missing} of its categories and tags didn’t come across, so it isn’t filed under them here.", ['count' => $missing]);
        }

        if ($otherLanguage > 0) {
            $messages[] = $otherLanguage === 1
                ? new ImportMessage('post.terms-other-language', __('One of its categories and tags is in another language here, so it was left off.'), ['count' => 1])
                : new ImportMessage('post.terms-other-language', __(':count of its categories and tags are in another language here, so they were left off.', ['count' => $otherLanguage]), ['count' => $otherLanguage]);
        }

        if (count($terms) > self::MOST_TERMS) {
            $count = count($terms);
            $messages[] = new ImportMessage('post.terms-many', "It had {$count} categories and tags on the old site, more than the 50 Teme keeps on one item, so only the first 50 came across.", ['count' => $count]);
            $terms = array_slice($terms, 0, self::MOST_TERMS);
            $byTermId = array_filter($byTermId, fn (string $termId): bool => in_array($termId, $terms, true));
        }

        $left = array_values(array_diff(array_map(strval(...), array_keys($sent)), $kept));

        if ($left !== []) {
            $names = WordPressPost::listed(array_map(fn (string $name): string => mb_substr($name, 0, 40), array_slice($left, 0, 5)));
            $plural = mb_strtolower($type->plural);
            $messages[] = new ImportMessage('post.terms-left', "It’s filed under {$names} on the old site, which Teme’s {$plural} don’t have, so it isn’t filed under those here.", ['taxonomies' => array_slice($left, 0, 5)]);
        }

        return ['terms' => $terms, 'byTermId' => $byTermId, 'primaryTaxonomy' => $primaryTaxonomy, 'messages' => $messages];
    }

    /**
     * Who Teme's scheduler publishes a scheduled item as: its author, when
     * they may publish its type, else the first administrator by ID.
     */
    private function scheduler(string $authorId, ContentType $type): ?string
    {
        if (User::query()->find($authorId)?->can($type->ability('publish')) === true) {
            return $authorId;
        }

        $first = User::role('administrator')->orderBy('id')->value('id');

        return $first === null ? null : (string) $first;
    }

    /**
     * Whether this source made the item, term or person at an address.
     */
    /**
     * Returns the ID of a published item of the same type, title and
     * publication time that this source didn't make, or null when there is
     * none or the item isn't published.
     */
    private function sameHere(ImportedItem $item, string $sourceId): ?string
    {
        if ($item->publishedAt === null) {
            return null;
        }

        $id = DB::table('contents')
            ->join('content_revisions', 'content_revisions.id', '=', 'contents.working_revision_id')
            ->where('contents.type', $item->type)
            ->where('contents.published_at', $item->publishedAt)
            ->where('content_revisions.title', $item->title)
            ->whereNull('contents.deleted_at')
            ->whereNotExists(fn (Builder $query): Builder => $query->select(DB::raw(1))->from('import_map')
                ->where('import_map.source_id', $sourceId)
                ->where('import_map.teme_type', 'content')
                ->whereColumn('import_map.teme_id', 'contents.id'))
            ->orderBy('contents.id')
            ->value('contents.id');

        return $id === null ? null : (string) $id;
    }

    /**
     * The type whose WordPress name is the item's, or null.
     *
     * @param  array<string, mixed>  $item
     */
    private function typeOf(array $item): ?ContentType
    {
        return is_string($item['type'] ?? null) ? $this->types->forWordpress($item['type']) : null;
    }

    /**
     * A featured image shown from the old site: its address, size and alt
     * text as the export file gives them, or as the companion listed them
     * ($listed, for a live site whose media stay there as links), and the
     * file's waiting key; nothing to show for a live site's post with no
     * such listing, for a file that isn't an image, nor for an address on
     * another site than the old one's (issue 737).
     *
     * @param  array<string, mixed>|null  $listed
     *
     * @return array{value: array{source: string, width: int, height: int, alt: string|null, decorative: false}|null, key: string|null}
     */
    private static function outsideFeatured(ImportContext $context, int $attachmentId, ConversionSite $site, ?array $listed = null): array
    {
        $payload = $listed !== null || $context->fileId === null ? null : DB::table('import_file_rows')
            ->where('file_id', $context->fileId)->where('list', ItemRows::MEDIA)->where('object_id', $attachmentId)->value('payload');
        $row = $listed ?? (is_string($payload) ? (array) json_decode($payload, true) : []);
        $file = is_string($row['file'] ?? null) && $row['file'] !== '' ? 'f:'.ImageTrace::original(strtolower($row['file'])) : null;
        $url = is_string($row['url'] ?? null) ? $row['url'] : '';
        $width = is_array($row['metadata'] ?? null) ? ($row['metadata']['width'] ?? null) : null;
        $height = is_array($row['metadata'] ?? null) ? ($row['metadata']['height'] ?? null) : null;

        if (! OutsideImage::isWebAddress($url) || ! $site->isOwn($url) || ! is_int($width) || ! is_int($height) || $width < 1 || $height < 1) {
            return ['value' => null, 'key' => $file];
        }

        $alt = is_string($row['alt'] ?? null) ? trim($row['alt']) : '';

        return ['value' => ['source' => $url, 'width' => $width, 'height' => $height, 'alt' => $alt === '' ? null : $alt, 'decorative' => false], 'key' => $file];
    }

    /**
     * The image fields left only where they hold an image, as the field
     * accepts; what to say of each that didn't.
     *
     * @param  array<string, mixed>  $fields
     *
     * @return array{0: array<string, mixed>, 1: list<ImportMessage>}
     */
    private static function images(array $fields): array
    {
        $ids = [];

        foreach (self::IMAGES as [$key]) {
            if (is_array($fields[$key] ?? null) && is_string($fields[$key]['id'] ?? null)) {
                $ids[] = $fields[$key]['id'];
            }
        }

        $kinds = $ids === [] ? [] : DB::table('media')->whereIn('id', $ids)->pluck('kind', 'id')->all();
        $notes = [];

        foreach (self::IMAGES as [$key, $name]) {
            $id = is_array($fields[$key] ?? null) ? ($fields[$key]['id'] ?? null) : null;

            if (is_string($id) && ($kinds[$id] ?? null) !== 'image') {
                unset($fields[$key]);
                $notes[] = new ImportMessage('post.not-an-image', "Its {$name} on WordPress is a file Teme can’t show as an image, so it has none.", ['field' => $name]);
            }
        }

        return [$fields, $notes];
    }

    /**
     * What to say of its status: a private item's password left behind, the
     * trash, a schedule whose time has passed.
     *
     * @param  array{status: string, visibility: string|null, trashed: bool, dropped: bool}  $state
     *
     * @return list<ImportMessage>
     */
    private static function stateNotes(array $state, ?CarbonImmutable $published, CarbonImmutable $now): array
    {
        $notes = [];

        if ($state['dropped']) {
            $notes[] = new ImportMessage('post.password-dropped', 'It was private on WordPress and had a password as well. Teme keeps it private, readable only by people who can edit it, so the password wasn’t kept.');
        }

        if ($state['trashed']) {
            $notes[] = new ImportMessage('post.trashed', 'It was in WordPress’s trash, so it’s in Teme’s trash too, counted from the day it was trashed there.');
        }

        if ($state['status'] === 'scheduled' && $published !== null && ! $published->greaterThan($now)) {
            $when = $published->utc()->format('Y-m-d H:i').' UTC';
            $notes[] = new ImportMessage('post.schedule-passed', "It was scheduled on WordPress for {$when}, which has passed, so Teme publishes it within a minute, as WordPress meant to.", ['when' => $when]);
        }

        return $notes;
    }

    /**
     * Whether the page-parents step will put it under its WordPress parent,
     * at its WordPress address, so its flat address now is no move to warn
     * of (I-3363).
     *
     * @param  array<string, mixed>  $item
     */
    private function placedLater(ContentType $type, array $item): bool
    {
        $settings = AddressSettings::current();

        return $type->hierarchical
            && self::number($item['parent'] ?? null) > 0
            && $settings->hasPattern($type->key)
            && in_array(AddressPattern::PARENT, $settings->pattern($type->key)->tokens(), true);
    }

    /**
     * What to say of its addresses: WordPress's own kept answering, or
     * answering another target (an error, so the check can't pass a wrong
     * page), old ones another target holds, more than an item keeps. A
     * message holds 1,000 characters, so an address is cut to 300.
     *
     * @param  array{moved: array{from: string, to: string}|null, taken: int, many: bool, clash: array{from: string, holder: string}|null, kept?: list<array{title: string, path: string, address: string, holder: string}>}  $written
     *
     * @return list<ImportMessage>
     */
    private static function addressNotes(array $written): array
    {
        $notes = [];

        if ($written['moved'] !== null) {
            $from = mb_substr($written['moved']['from'], 0, 300);
            $to = mb_substr($written['moved']['to'], 0, 300);
            $notes[] = new ImportMessage('post.address-moved', "WordPress had it at /{$from}/, and Teme gives it /{$to}/, so the old address sends readers on to the new one.", ['from' => $from, 'to' => $to]);
        }

        if ($written['clash'] !== null) {
            $from = mb_substr($written['clash']['from'], 0, 300);
            $holder = mb_substr($written['clash']['holder'], 0, 300);
            $notes[] = new ImportMessage('post.address-taken', "WordPress had it at /{$from}/, which is {$holder} here, so that old address leads there and this one has the address above.", ['from' => $from]);
        }

        if ($written['taken'] > 0) {
            $count = $written['taken'];
            $notes[] = $count === 1
                ? new ImportMessage('post.old-addresses-taken', 'One of its old addresses already leads somewhere else here, so it doesn’t lead to this item.', ['count' => 1])
                : new ImportMessage('post.old-addresses-taken', "{$count} of its old addresses already lead somewhere else here, so they don’t lead to this item.", ['count' => $count]);
        }

        if ($written['many']) {
            $notes[] = new ImportMessage('post.old-addresses-many', 'It had more old addresses on WordPress than Teme keeps for one item, so only the first 50 were kept.');
        }

        // A page under it that couldn't move, because its new address is someone else's (I-3363).
        foreach ($written['kept'] ?? [] as $kept) {
            $notes[] = new ImportMessage('page.kept-address', app(SubtreeWords::class)->kept($kept['title'], $kept['path'], $kept['address'], $kept['holder']), ['title' => mb_substr($kept['title'], 0, 300)]);
        }

        return $notes;
    }

    private static function changedHere(): ImportMessage
    {
        return new ImportMessage('post.changed-here', 'It was changed in Teme since the last import, so Teme kept its version rather than WordPress’s.');
    }

    /**
     * Whether the converter left out media Teme hasn't got yet.
     */
    private static function lacksMedia(Conversion $conversion): bool
    {
        foreach ($conversion->messages as $message) {
            if (in_array($message->code, self::MISSING, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * What each active shortcode drew on the old site, once the companion
     * sends it (I-1704).
     *
     * @param  array<string, mixed>  $item
     *
     * @return list<array{open: string, html: string}>
     */
    private static function shortcodes(array $item): array
    {
        $kept = [];

        foreach (is_array($item['shortcodes'] ?? null) ? $item['shortcodes'] : [] as $one) {
            if (is_array($one) && is_string($one['open'] ?? null) && is_string($one['html'] ?? null)) {
                $kept[] = ['open' => $one['open'], 'html' => $one['html']];
            }
        }

        return $kept;
    }

    /**
     * A whole number the companion sent as a number or digits, else 0.
     */
    private static function number(mixed $value): int
    {
        return is_int($value) ? $value : (is_string($value) && preg_match('/^-?\d{1,18}$/', $value) === 1 ? (int) $value : 0);
    }
}

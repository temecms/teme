<?php

/**
 * Builds the parts of a site through Operations, as one person: terms, pictures, published articles with their
 * comments, a theme's regions, menus and settings. `teme:demo:seed` and the testing kit's theme helpers both
 * use it, so a demo site and a test site are made the same way.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Demo;

use App\Domain\Comments\CommentStatus;
use App\Domain\Comments\Models\Comment;
use App\Domain\Comments\Operations\Input\ModerateCommentInput;
use App\Domain\Comments\Operations\Input\SubmitCommentInput;
use App\Domain\Comments\Operations\ModerateComment;
use App\Domain\Comments\Operations\SubmitComment;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\CreateDraft;
use App\Domain\Contents\Operations\Input\CreateDraftInput;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\Input\UpdateContentDetailsInput;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Contents\Operations\SaveDraft;
use App\Domain\Contents\Operations\UpdateContentDetails;
use App\Domain\Design\Operations\Input\PublishDesignInput;
use App\Domain\Design\Operations\Input\SaveDesignDraftInput;
use App\Domain\Design\Operations\PublishDesign;
use App\Domain\Design\Operations\SaveDesignDraft;
use App\Domain\Fields\BuiltInFields;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Operations\Input\UploadMediaInput;
use App\Domain\Media\Operations\UploadMedia;
use App\Domain\Menus\Models\Navigation;
use App\Domain\Menus\Operations\BindNavigationSlot;
use App\Domain\Menus\Operations\CreateNavigation;
use App\Domain\Menus\Operations\Input\BindNavigationSlotInput;
use App\Domain\Menus\Operations\Input\CreateNavigationInput;
use App\Domain\Menus\Operations\Input\SaveNavigationItemsInput;
use App\Domain\Menus\Operations\SaveNavigationItems;
use App\Domain\Regions\Operations\CreateRegion;
use App\Domain\Regions\Operations\Input\CreateRegionInput;
use App\Domain\Regions\RegionDeclarations;
use App\Domain\Taxonomy\Models\Term;
use App\Domain\Taxonomy\Operations\CreateTerm;
use App\Domain\Taxonomy\Operations\Input\SaveTermInput;
use App\Domain\Types\CoreTypes;
use Illuminate\Support\Str;

final class SiteBuilder
{
    /**
     * @param  string  $actorId  the account every write is made as; it needs the roles' abilities for what is built
     */
    public function __construct(private readonly string $actorId) {}

    /**
     * Returns the ID of the term with this name in the taxonomy, made through CreateTerm when there is none.
     */
    public function term(string $taxonomy, string $name, ?string $parentId = null, ?string $description = null): string
    {
        $found = Term::query()->where('taxonomy', $taxonomy)->where('name', $name)->first();

        if ($found !== null) {
            return (string) $found->id;
        }

        $made = app(CreateTerm::class)->execute(new SaveTermInput($taxonomy, $name, null, $parentId, $description, $this->actorId));

        return (string) $made->id;
    }

    /**
     * Returns a new picture, uploaded through UploadMedia: this file, or a generated one when $path is null.
     */
    public function picture(string $name, int $seed, ?string $path = null): Media
    {
        $path ??= DemoPictures::file($seed);

        return app(UploadMedia::class)->execute(new UploadMediaInput($path, $name, $this->actorId, allowDuplicate: true));
    }

    /**
     * Returns the item written and published through CreateDraft, SaveDraft's staged fields and PublishRevision.
     * $options: `by` (the author's account ID, this builder's actor when absent), `category` (a name, or a list of
     * names), `tags` (names), `body` (paragraphs), `headings` (each placed before the paragraph that follows the first),
     * `image` (a Media to feature), `excerpt`, `sticky`, `at` (the publication date, as the clock reads it),
     * `language` and `cards` (card nodes, after the paragraphs).
     *
     * @param  array{by?: string, category?: string|list<string>, tags?: list<string>, body?: list<string>, headings?: list<string>, image?: Media|null, excerpt?: string, sticky?: bool, at?: string, language?: string, cards?: list<array<string, mixed>>}  $options
     */
    public function article(string $title, string $type = CoreTypes::POST, array $options = []): Content
    {
        $by = $options['by'] ?? $this->actorId;
        $terms = [];

        foreach ((array) ($options['category'] ?? []) as $category) {
            $terms[] = $this->term(CoreTypes::CATEGORY, $category);
        }

        foreach ($options['tags'] ?? [] as $tag) {
            $terms[] = $this->term(CoreTypes::TAG, $tag);
        }

        $fields = [];
        $image = $options['image'] ?? null;

        if ($image !== null) {
            $fields[BuiltInFields::FEATURED_IMAGE] = ['id' => $image->id, 'alt' => $title, 'decorative' => false];
        }

        if (($options['excerpt'] ?? '') !== '') {
            $fields[BuiltInFields::EXCERPT] = $options['excerpt'];
        }

        if (($options['sticky'] ?? false) === true) {
            $fields[BuiltInFields::STICKY] = true;
        }

        $content = app(CreateDraft::class)->execute(new CreateDraftInput(
            type: $type,
            title: $title,
            document: self::document($options['body'] ?? [], $options['headings'] ?? [], $options['cards'] ?? []),
            fields: $fields,
            actorId: $by,
            terms: $terms,
            language: $options['language'] ?? null,
        ));

        app(PublishRevision::class)->execute(new PublishRevisionInput($content->id, (string) $content->working_revision_id, $by));
        $content->refresh();

        if (($options['at'] ?? null) !== null) {
            app(UpdateContentDetails::class)->execute(new UpdateContentDetailsInput(
                $content->id, (string) $content->working_revision_id, $by, publishedAt: $options['at'],
            ));
            $content->refresh();
        }

        return $content;
    }

    /**
     * Returns a Tiptap document of these paragraphs, each heading set before the paragraph at the same place after
     * the first one; a heading with no paragraph left reads on a short line of its own.
     *
     * @param  list<string>  $paragraphs
     * @param  list<string>  $headings
     * @param  list<array<string, mixed>>  $cards  card nodes, after everything else
     *
     * @return array<string, mixed>
     */
    public static function document(array $paragraphs, array $headings = [], array $cards = []): array
    {
        $nodes = [];

        if ($paragraphs !== []) {
            $nodes[] = self::paragraph($paragraphs[0]);
        }

        foreach ($headings as $position => $heading) {
            $nodes[] = ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => $heading]]];
            $nodes[] = self::paragraph($paragraphs[$position + 1] ?? $heading.'.');
        }

        foreach (array_slice($paragraphs, count($headings) + 1) as $paragraph) {
            $nodes[] = self::paragraph($paragraph);
        }

        return ['type' => 'doc', 'content' => [...$nodes, ...$cards]];
    }

    /**
     * A paragraph node of this text.
     *
     * @return array<string, mixed>
     */
    private static function paragraph(string $text): array
    {
        return ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]];
    }

    /**
     * Returns the comment written on the item and approved: as the account named, or as a guest with this name
     * and email when no account is named. Replies name the comment they answer.
     */
    public function comment(Content $item, string $text, ?string $name = null, ?string $parentId = null, ?string $accountId = null): Comment
    {
        $tag = Str::lower(Str::random(8));
        $submitted = app(SubmitComment::class)->execute(new SubmitCommentInput(
            contentId: $item->id,
            text: $text,
            parentId: $parentId,
            name: $accountId === null ? ($name ?? 'A reader') : null,
            email: $accountId === null ? 'reader.'.$tag.'@example.com' : null,
            commenterToken: 'demo-'.$tag.'-0123456789abcdef',
            ip: '203.0.113.'.random_int(1, 250),
            userAgent: 'Mozilla/5.0 (Demo)',
            actorId: $accountId,
        ));

        if ($submitted->status !== CommentStatus::APPROVED) {
            app(ModerateComment::class)->execute(new ModerateCommentInput($submitted->commentId, CommentStatus::APPROVED, $this->actorId));
        }

        return Comment::query()->findOrFail($submitted->commentId);
    }

    /**
     * Returns the theme's region filled with these card nodes and published: made through CreateRegion when it has no
     * content yet, saved through SaveDraft and published through PublishRevision. A node with no `attrs.id` is given one.
     *
     * @param  list<array<string, mixed>>  $cards
     */
    public function fillRegion(string $themeCode, string $region, array $cards): Content
    {
        $slug = RegionDeclarations::slug($themeCode, $region);
        $content = Content::query()->where('type', CoreTypes::REGION)->where('slug', $slug)->first()
            ?? app(CreateRegion::class)->execute(new CreateRegionInput($themeCode, $region, $this->actorId));

        $nodes = array_map(function (array $card): array {
            $card['attrs'] = ['id' => (string) Str::ulid(), ...($card['attrs'] ?? [])];

            return $card;
        }, $cards);

        $saved = app(SaveDraft::class)->execute(new SaveDraftInput(
            $content->id, $content->title, ['type' => 'doc', 'content' => $nodes], [], (string) $content->working_revision_id, $this->actorId,
        ));

        app(PublishRevision::class)->execute(new PublishRevisionInput($saved->id, (string) $saved->working_revision_id, $this->actorId));

        return $saved->refresh();
    }

    /**
     * Returns the menu made for this place of the theme and shown there: created through CreateNavigation, its items
     * saved through SaveNavigationItems and the place bound through BindNavigationSlot. An item is an array in the
     * shape SaveNavigationItems takes (`kind` home, content, term or url, with `target_id` or `url` and `label`).
     *
     * @param  list<array<string, mixed>>  $items
     */
    public function menu(string $themeCode, string $slot, string $name, array $items): Navigation
    {
        $navigation = app(CreateNavigation::class)->execute(new CreateNavigationInput($name, $this->actorId));

        app(SaveNavigationItems::class)->execute(new SaveNavigationItemsInput($navigation->id, $items, $this->actorId));
        app(BindNavigationSlot::class)->execute(new BindNavigationSlotInput($themeCode, $slot, $navigation->id, $this->actorId));

        return $navigation;
    }

    /**
     * Saves these values of the theme's own settings and publishes them, through SaveDesignDraft and PublishDesign.
     *
     * @param  array<string, mixed>  $values  setting key => value
     */
    public function themeSettings(string $themeCode, array $values): void
    {
        app(SaveDesignDraft::class)->execute(new SaveDesignDraftInput(['theme.'.$themeCode => $values], $this->actorId));
        app(PublishDesign::class)->execute(new PublishDesignInput($this->actorId));
    }
}

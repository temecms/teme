<?php

/**
 * The editor screen: it opens an article on the person's own autosave or the
 * working revision, and turns their autosave into a revision when they save
 * explicitly. It changes nothing itself; the Operations do.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Contents;

use App\Domain\Ai\Asking\Queries\EditorAssistant;
use App\Domain\Cards\CardManifest;
use App\Domain\Cards\CardRegistry;
use App\Domain\Comments\Operations\Input\SetDiscussionInput;
use App\Domain\Comments\Operations\SetDiscussion;
use App\Domain\Comments\Queries\ItemDiscussion;
use App\Domain\Contents\Exceptions\StaleRevisionException;
use App\Domain\Contents\Operations\ChangeVisibility;
use App\Domain\Contents\Operations\CheckpointDraft;
use App\Domain\Contents\Operations\CreateDraft;
use App\Domain\Contents\Operations\Input\ChangeVisibilityInput;
use App\Domain\Contents\Operations\Input\CheckpointDraftInput;
use App\Domain\Contents\Operations\Input\CreateDraftInput;
use App\Domain\Contents\Operations\Input\MoveToStageInput;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\Input\UpdateContentDetailsInput;
use App\Domain\Contents\Operations\MoveToStage;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Contents\Operations\UpdateContentDetails;
use App\Domain\Contents\Queries\EditorPresence;
use App\Domain\Contents\Queries\EditorSession;
use App\Domain\Contents\Queries\EditorStages;
use App\Domain\Contents\Queries\ParentChoices;
use App\Domain\Contents\Queries\RevisionAuthor;
use App\Domain\Contents\SaveWarnings;
use App\Domain\Contents\Slugs;
use App\Domain\Fields\FieldManifest;
use App\Domain\Figures\Queries\FiguresReport;
use App\Domain\Media\PictureHosts;
use App\Domain\Media\Queries\MissingAltText;
use App\Domain\Plugins\Editor\EditorPanels;
use App\Domain\Plugins\Pages\PluginPageEntries;
use App\Domain\Plugins\Seo\PluginSearchFields;
use App\Domain\Regions\Queries\RegionScreens;
use App\Domain\Seo\Queries\EditorSearchAndSocial;
use App\Domain\SiteCode\RegionCode;
use App\Domain\SiteCode\SiteCode;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Users\Queries\AuthorOptions;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Teme\Contracts\Settings\SettingsReader;

final class ContentEditorController extends Controller
{
    public function edit(Request $request, string $content, SettingsReader $settings, RegionScreens $regions, ItemDiscussion $discussion, EditorSearchAndSocial $seo, EditorAssistant $assistant, AuthorOptions $authorOptions, ContentTypeRegistry $types, EditorPanels $panels, FiguresReport $figures): Response
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $session = EditorSession::for($content, $userId);

        abort_if($session === null, 404);
        abort_unless($session->can['edit'], 403, __("You can't edit this item."));

        // A theme's region opens in the editor's region mode: no title, address
        // or fields, and a card menu of the region's cards only (study B §3e).
        $region = $regions->editorMode($content);

        return Inertia::render('content/edit', [
            'session' => $session,
            'manifest' => CardManifest::forBrowser(app(CardRegistry::class)),
            'fields' => FieldManifest::forEditor($session->type),
            'can' => $session->can,
            // The people an item may be credited to, for those who may change who wrote it (UpdateContentDetails); null for anyone else.
            'authors' => $request->user()?->can($types->ability($session->type, 'edit.any')) === true ? $authorOptions->all() : null,
            // The item it sits under, and whether this person may change that; null for a type that doesn't nest (issue 57).
            'place' => $region === null && $types->get($session->type)->hierarchical ? [
                'parent' => app(ParentChoices::class)->chosen($content),
                'canMove' => $request->user()?->can($types->ability($session->type, 'edit.any')) === true,
            ] : null,
            'kind' => $region === null ? 'content' : 'region',
            'allowedCards' => $region['cards'] ?? null,
            'themeRegion' => $region === null ? null : ['label' => $region['label'], 'themeName' => $region['themeName'], 'inUse' => $region['inUse'], 'cardLabels' => $region['cardLabels'], 'max' => $region['max'], 'size' => $region['size'], 'takes' => $region['takes']],
            // Whether this person may read and change a Custom HTML card's code, and the host's switch; null outside region mode.
            'canManageSiteCode' => $region === null ? null : RegionCode::manages($request->user()),
            'siteCodeLocked' => $region === null ? null : SiteCode::disallowed(),
            // The Views row of the Publish section: views over 7 and 30 days from the figures cache; null for a draft or with no source (issue 609).
            'figures' => $session->status === 'published' && $region === null ? $figures->lineFor($content) : null,
            'siteUrl' => url('/'),
            // Every time the editor shows or asks for is on this clock, named.
            'siteTimezone' => $settings->string('general', 'timezone'),
            // The sites whose pictures may stay there, which Checks doesn't name (issue 587).
            'pictureHosts' => app(PictureHosts::class)->all(),
            // The Discussion row: null while comments are off or for a type that takes none.
            'discussion' => $discussion->of($content),
            // The Search and social section's rules beside the fields (I-290).
            'seo' => $seo->for($session),
            // The assistant pane's offer, or null for none (I-321).
            'ai' => $assistant->for($request->user()),
            // A draft's editorial stage and the stages this person may move it to; null when there is none to show (issue 972).
            'stages' => $region === null ? app(EditorStages::class)->for($content, $request->user()) : null,
            // The plugins' panels this person sees on this item, as tools in the bar (docs/proposals/plugin-sockets-3.md).
            'panels' => $panels->toolsOn($content, $userId),
            // The parts plugins draw themselves here: panes, and the controls of their own fields (issue 1362).
            'spots' => $region === null ? [
                'panes' => app(PluginPageEntries::class)->spots('editor', $request->user()),
                'fields' => app(PluginPageEntries::class)->spots('editor-field', $request->user()),
            ] : ['panes' => [], 'fields' => []],
            // The plugins' tabs in Search and social for this type (docs/guides/developers/plugins/seo.md).
            'searchTabs' => $region === null ? app(PluginSearchFields::class)->tabsFor($session->type) : [],
            // Asked for on its own, every half presence window, so someone
            // reading without typing still learns who else is in the article.
            'otherEditors' => Inertia::optional(fn (): array => EditorPresence::othersIn($content, $userId)),
            'editor' => [
                'presenceWindow' => (int) config('editor.presence_window', 120),
                'autosaveIdleMs' => (int) config('editor.autosave_idle_ms', 2000),
                'autosaveMaxMs' => (int) config('editor.autosave_max_ms', 10000),
                'checkpointAfterMinutes' => (int) config('editor.checkpoint_after_minutes', 5),
            ],
        ]);
    }

    /**
     * The person's autosave, gathered into a revision. A stale one is 409,
     * which the editor treats exactly like a stale autosave. A draft Save
     * may send a slug with this request; a live post's address is never
     * changed here (only Update / Publish may).
     */
    public function checkpoint(Request $request, string $content, CheckpointDraft $checkpoint, SaveWarnings $warnings): JsonResponse
    {
        $actorId = (string) $request->user()?->getAuthIdentifier();
        $session = EditorSession::for($content, $actorId);

        // Drafts only: the address travels with Save draft, checked and written
        // inside CheckpointDraft's own transaction. A live post keeps its
        // public address until Update or Publish sends the slug.
        $slug = $request->exists('slug') && $session !== null && $session->status !== 'published'
            ? $this->slugFromRequest($request, $session)
            : null;

        try {
            // Only the Save draft the person pressed asks plugins (issue 781); a timed one never does.
            $revisionId = $checkpoint->execute(new CheckpointDraftInput($content, $actorId, $slug, asked: $request->boolean('asked')));
        } catch (StaleRevisionException) {
            $current = EditorSession::for($content, $actorId)?->workingRevisionId;
            $author = RevisionAuthor::of($current);

            return response()->json([
                'stale' => true,
                'workingRevisionId' => $current,
                'changedBy' => $author['name'] ?? null,
                'changedAt' => $author['at'] ?? null,
            ], 409);
        }

        $session = EditorSession::for($content, $actorId);

        // What plugins changed is said beside the save, and the editor takes the values stored.
        $changed = $warnings->changed();
        $taken = $warnings->take();

        // The address too: a draft's first title may have given it one (I-425).
        return response()->json([
            'revisionId' => $revisionId,
            'slug' => $session?->slug,
            'warnings' => $taken,
            // As the editor opens with them, so it shows what plugins left and the next autosave keeps it.
            'stored' => $changed && $session !== null ? ['title' => $session->title, 'fields' => (object) $session->fields] : null,
        ]);
    }

    /**
     * Publishes the revision the rail names (the one the explicit save before
     * it returned), and answers with the new state and any images that went
     * live without alt text. A pending address may travel with this request
     * so PublishRevision applies it in the same transaction, including its
     * redirect.
     */
    public function publish(Request $request, string $content, PublishRevision $publish, MissingAltText $missingAlt, SaveWarnings $warnings): JsonResponse
    {
        $actorId = (string) $request->user()?->getAuthIdentifier();
        $revisionId = $request->string('revision_id')->toString();
        $slug = null;

        if ($request->exists('slug')) {
            $session = EditorSession::for($content, $actorId);
            abort_if($session === null, 404);
            $slug = $this->slugFromRequest($request, $session);
        }

        try {
            $publish->execute(new PublishRevisionInput($content, $revisionId, $actorId, slug: $slug));
        } catch (StaleRevisionException) {
            return response()->json(['stale' => true], 409);
        }

        $session = EditorSession::for($content, $actorId);

        return response()->json([
            'status' => $session?->status,
            'publishedAt' => $session?->publishedAt,
            'unpublishedChanges' => $session?->unpublishedChanges,
            'missingAlt' => $missingAlt->inPublished($content),
            'slug' => $session?->slug,
            'warnings' => $warnings->take(),
        ]);
    }

    /**
     * The slug a save or publish asked for: empty means the title's address.
     */
    private function slugFromRequest(Request $request, EditorSession $session): string
    {
        $raw = $request->input('slug');
        $text = is_string($raw) ? $raw : '';

        return $text === '' ? Slugs::fromTitle($session->title) : $text;
    }

    /**
     * Changes the article's address. It writes no revision, so autosaving
     * carries on as it was; a stale expected revision is 409, as a save is.
     */
    public function address(Request $request, string $content, UpdateContentDetails $update): JsonResponse
    {
        $actorId = (string) $request->user()?->getAuthIdentifier();

        try {
            $update->execute(new UpdateContentDetailsInput(
                contentId: $content,
                expectedRevisionId: $request->string('expected_revision_id')->toString(),
                actorId: $actorId,
                slug: $request->string('slug')->toString(),
            ));
        } catch (StaleRevisionException) {
            return response()->json(['stale' => true], 409);
        }

        return response()->json(['slug' => EditorSession::for($content, $actorId)?->slug]);
    }

    /**
     * Sets the item's Discussion from the Publish panel (I-571): live at once
     * and outside any revision, so autosaving carries on as it was, as the
     * address does.
     */
    public function discussion(Request $request, string $content, SetDiscussion $set): JsonResponse
    {
        $wanted = $request->string('discussion')->toString();

        $set->execute(new SetDiscussionInput($content, $wanted, (string) $request->user()?->getAuthIdentifier()));

        return response()->json(['discussion' => $wanted]);
    }

    /**
     * Changes who may read the item, from the Publish panel: at once and
     * outside any revision, as Discussion is. Refusals answer as Laravel
     * answers them: 403, or 422 with the field.
     */
    public function visibility(Request $request, string $content, ChangeVisibility $change): JsonResponse
    {
        $actorId = (string) $request->user()?->getAuthIdentifier();

        abort_if(EditorSession::for($content, $actorId) === null, 404);

        $change->execute(new ChangeVisibilityInput(
            $content,
            $request->string('visibility')->toString(),
            $request->has('password') ? (string) $request->input('password') : null,
            $actorId,
        ));

        $session = EditorSession::for($content, $actorId);

        return response()->json([
            'visibility' => $session->visibility,
            'readerPassword' => $session->readerPassword,
            'passwordUnreadable' => $session->passwordUnreadable,
            'url' => $session->url,
        ]);
    }

    /**
     * Moves the draft to the editorial stage the request names, or to a plain
     * draft when it names none, at once and outside any revision, as the
     * address is. Refusals answer as Laravel answers them: 403, or 422 with
     * the field (issue 972).
     */
    public function stage(Request $request, string $content, MoveToStage $move): JsonResponse
    {
        $actorId = (string) $request->user()?->getAuthIdentifier();

        abort_if(EditorSession::for($content, $actorId) === null, 404);

        $stage = $request->string('stage')->toString();

        $move->execute(new MoveToStageInput($content, $stage === '' ? null : $stage, $actorId));

        return response()->json(['stages' => app(EditorStages::class)->for($content, $request->user())]);
    }

    /**
     * Changes who wrote the article, from the Publish panel: at once and
     * outside any revision, as the address is. Only someone the Author
     * select offers, or the current author, may be chosen (422 otherwise);
     * UpdateContentDetails refuses anyone who may not edit everyone's items
     * of the type, and a stale expected revision is 409, as a save is. The
     * answer carries the address too, which a pattern may build from the
     * author.
     */
    public function author(Request $request, string $content, UpdateContentDetails $update, AuthorOptions $authorOptions): JsonResponse
    {
        $actorId = (string) $request->user()?->getAuthIdentifier();
        $session = EditorSession::for($content, $actorId);

        abort_if($session === null, 404);
        abort_unless($session->can['edit'], 403, __("You can't edit this item."));

        $wanted = $request->integer('author_id');

        if ($wanted !== ($session->author['id'] ?? null) && ! in_array($wanted, array_column($authorOptions->all(), 'value'), true)) {
            return response()->json(['message' => __('Choose someone who may write on this site.')], 422);
        }

        try {
            $update->execute(new UpdateContentDetailsInput(
                contentId: $content,
                expectedRevisionId: $request->string('expected_revision_id')->toString(),
                actorId: $actorId,
                authorId: $wanted,
            ));
        } catch (StaleRevisionException) {
            return response()->json(['stale' => true], 409);
        }

        $after = EditorSession::for($content, $actorId);

        return response()->json([
            'author' => $after?->author,
            'addressPattern' => $after?->addressPattern,
            'url' => $after?->url,
        ]);
    }

    /**
     * Someone's refused work, kept as a new draft of the same type, so
     * nobody's text is lost to a stale save. The article is not touched.
     */
    public function saveAsDraft(Request $request, string $content, CreateDraft $create, SaveWarnings $warnings): JsonResponse
    {
        $actorId = (string) $request->user()?->getAuthIdentifier();
        $type = EditorSession::for($content, $actorId)?->type;

        abort_if($type === null, 404);

        $draft = $create->execute(new CreateDraftInput(
            type: $type,
            title: $request->string('title')->toString(),
            document: (array) $request->input('document', []),
            fields: (array) $request->input('fields', []),
            actorId: $actorId,
            terms: array_values(array_map('strval', (array) $request->input('terms', []))),
        ));

        $taken = $warnings->take();

        // The page that opens the new draft shows the warnings as its toast (the editor is left for the new draft).
        if ($taken !== []) {
            Inertia::flash('toast', ['type' => 'success', 'message' => implode(' ', $taken)]);
        }

        return response()->json([
            'id' => $draft->id,
            'editUrl' => route('content.edit', ['content' => $draft->id]),
            'warnings' => $taken,
        ], 201);
    }
}

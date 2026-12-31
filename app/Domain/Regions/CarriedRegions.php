<?php

/**
 * What a site placed in one theme's regions, brought to the same regions of
 * the theme it switches to (issue 1757). A region is matched by its own fixed
 * name in the two manifests and by nothing else, and only one that never held
 * anything is filled. The old theme's contents stay where they are, and come
 * back with it.
 *
 * @package Teme
 * @since   4.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Regions;

use App\Domain\Cards\Exceptions\InvalidDocumentException;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Operations\CreateDraft;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Fields\BuiltInFields;
use App\Domain\Languages\TranslationGroups;
use App\Domain\Plugins\ManifestText;
use App\Domain\Themes\Theme;
use App\Domain\Types\CoreTypes;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final readonly class CarriedRegions
{
    public function __construct(private RegionDeclarations $declarations, private PublishRevision $publish) {}

    /**
     * What a switch can do with what visitors see now in the old theme's
     * regions: `copy`, those the new one has too and has never filled, and
     * `kept`, the labels of those it has no place for. `whole` is false for one
     * some of whose cards can't come along.
     *
     * @return array{copy: list<array{key: string, label: string, whole: bool}>, kept: list<string>}
     */
    public function offered(Theme $leaving, Theme $arriving): array
    {
        $places = $this->declarations->for($arriving);
        $words = ManifestText::in($leaving->path);
        $copy = [];
        $kept = [];

        foreach ($this->declarations->for($leaving) as $key => $region) {
            $versions = $this->live($leaving, $key);

            if ($versions->isEmpty()) {
                continue;
            }

            $label = $words->text($region['label'], app()->getLocale());

            if (! isset($places[$key])) {
                $kept[] = $label;
            } elseif (! $this->everFilled($arriving, $key)) {
                $given = $versions->map(fn (Content $content): array => $this->blocks($content));
                $fitting = $given->map(fn (array $blocks): array => $this->fitting($blocks, $places[$key], $arriving));

                if ($fitting->flatten(1)->isNotEmpty()) {
                    $copy[] = ['key' => $key, 'label' => $label, 'whole' => $fitting->all() === $given->all()];
                }
            }
        }

        return ['copy' => $copy, 'kept' => $kept];
    }

    /**
     * Copies these regions, in every language they have, and publishes the
     * copies. One not offered, or filled meanwhile, is passed over.
     *
     * @param  list<string>  $regions
     */
    public function copy(Theme $leaving, Theme $arriving, array $regions, string $actorId): void
    {
        $actor = User::query()->find($actorId);

        if ($actor === null || ! Gate::forUser($actor)->allows('create', [Content::class, CoreTypes::REGION])) {
            return;
        }

        $places = $this->declarations->for($arriving);

        foreach (array_intersect($regions, array_column($this->offered($leaving, $arriving)['copy'], 'key')) as $key) {
            $versions = $this->live($leaving, $key);
            $group = $versions->count() > 1 ? TranslationGroups::newId() : null;

            foreach ($versions as $version) {
                $blocks = $this->fitting($this->blocks($version), $places[$key], $arriving);

                if ($blocks === []) {
                    continue;
                }

                $copy = CreateDraft::start(
                    CoreTypes::REGION,
                    RegionDeclarations::slug($arriving->code, $key),
                    $places[$key]['label'],
                    ['type' => 'doc', 'content' => $blocks],
                    // A card hidden there stays hidden here.
                    $this->hidden($version, $blocks),
                    [],
                    $actorId,
                    $version->language,
                    $group,
                );
                $this->publish->execute(new PublishRevisionInput((string) $copy->id, (string) $copy->working_revision_id, $actorId));
            }
        }
    }

    /**
     * The region's published contents, one for each language it has.
     *
     * @return Collection<int, Content>
     */
    private function live(Theme $theme, string $region): Collection
    {
        return Content::query()
            ->where('type', CoreTypes::REGION)
            ->where('slug', RegionDeclarations::slug($theme->code, $region))
            ->where('status', 'published')
            ->whereNotNull('published_revision_id')
            ->orderByRaw('language IS NOT NULL')
            ->orderBy('language')
            ->get()
            ->toBase()
            ->filter(fn (Content $content): bool => $this->blocks($content) !== [])
            ->values();
    }

    /** Whether the region holds anything, or did before it went to the trash. */
    private function everFilled(Theme $theme, string $region): bool
    {
        return Content::withTrashed()->where('type', CoreTypes::REGION)->where('slug', RegionDeclarations::slug($theme->code, $region))->exists();
    }

    /**
     * @return list<array<mixed>>
     */
    private function blocks(Content $content): array
    {
        $document = ContentRevision::query()->whereKey($content->published_revision_id)->value('document');
        $blocks = is_array($document) ? ($document['content'] ?? []) : [];

        return is_array($blocks) ? array_values(array_filter($blocks, is_array(...))) : [];
    }

    /**
     * The fields the copy starts with: which of the blocks it takes are hidden, if any.
     *
     * @param  list<array<mixed>>  $blocks
     *
     * @return array<string, mixed>
     */
    private function hidden(Content $content, array $blocks): array
    {
        $hidden = Regions::hiddenIn(ContentRevision::query()->whereKey($content->published_revision_id)->value('fields'));
        $kept = array_values(array_intersect($hidden, array_map(fn (array $block): mixed => $block['attrs']['id'] ?? '', $blocks)));

        return $kept === [] ? [] : [BuiltInFields::HIDDEN_CARDS => $kept];
    }

    /**
     * The blocks the new region takes, in order and no more than it holds:
     * the old theme's own cards never, nor a card it doesn't allow.
     *
     * @param  list<array<mixed>>  $blocks
     * @param  array{cards: '*'|list<string>, max: int, ...}  $place
     *
     * @return list<array<mixed>>
     */
    private function fitting(array $blocks, array $place, Theme $arriving): array
    {
        $rules = new RegionRules($place['cards'], $place['max'], theme: $arriving->code);

        $taken = array_values(array_filter($blocks, function (array $block) use ($rules): bool {
            try {
                $rules->check(['type' => 'doc', 'content' => [$block]]);

                return true;
            } catch (InvalidDocumentException) {
                return false;
            }
        }));

        return array_slice($taken, 0, $place['max']);
    }
}

<?php

/**
 * Categories, tags and other terms as an outside tool adds, changes and
 * removes them (issue 1880), each through the Operation the admin runs, as
 * the person the key acts as.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi;

use App\Domain\Addresses\Addresses;
use App\Domain\Languages\SiteLanguages;
use App\Domain\ManageApi\Changes\ChangeKind;
use App\Domain\ManageApi\Changes\ChangeLog;
use App\Domain\Taxonomy\Models\Term;
use App\Domain\Taxonomy\Operations\CreateTerm;
use App\Domain\Taxonomy\Operations\DeleteTerm;
use App\Domain\Taxonomy\Operations\Input\DeleteTermInput;
use App\Domain\Taxonomy\Operations\Input\SaveTermInput;
use App\Domain\Taxonomy\Operations\UpdateTerm;
use App\Domain\Types\TaxonomyRegistry;
use Throwable;

final readonly class TermActions
{
    public function __construct(private TaxonomyRegistry $taxonomies, private SiteLanguages $languages, private ChangeLog $changes) {}

    /**
     * Adds a term; without a slug, its address is made from its name.
     *
     * @param  array{name: string, slug?: string|null, parent?: string|null, description?: string|null, language?: string|null}  $given
     *
     * @return array<string, mixed>
     */
    public function create(ApiCaller $caller, string $taxonomy, array $given): array
    {
        $caller->need(ApiAbility::TermsWrite);
        $this->requireTaxonomy($taxonomy);
        $this->changes->ready($caller);

        try {
            $term = app(CreateTerm::class)->execute(new SaveTermInput(
                $taxonomy, $given['name'], $given['slug'] ?? null, $given['parent'] ?? null, $given['description'] ?? null, $caller->personId, language: $given['language'] ?? null,
            ));
        } catch (Throwable $refusal) {
            throw ManageApiProblem::fromRefusal($refusal);
        }

        $this->changes->made($caller, ChangeKind::TermCreated, (string) $term->id, (string) $term->name, ['taxonomy' => $taxonomy]);

        return $this->shape($term);
    }

    /**
     * What of a term can be changed, by the names update() takes.
     *
     * @return array{name: string, slug: string, parent: string|null, description: string|null}
     */
    public static function details(Term $term): array
    {
        return [
            'name' => (string) $term->name,
            'slug' => (string) $term->slug,
            'parent' => $term->parent_id === null ? null : (string) $term->parent_id,
            'description' => $term->description,
        ];
    }

    /**
     * Changes what is given and leaves the rest: a new name keeps the
     * address unless a slug is given too.
     *
     * @param  array{name?: string, slug?: string, parent?: string|null, description?: string|null}  $given
     *
     * @return array<string, mixed>
     */
    public function update(ApiCaller $caller, string $taxonomy, string $id, array $given): array
    {
        $caller->need(ApiAbility::TermsWrite);
        $term = $this->one($taxonomy, $id);

        if ($given === []) {
            throw ManageApiProblem::invalid(['name' => __('Name what to change: name, slug, parent or description.')]);
        }

        $this->changes->ready($caller);
        $was = self::details($term);

        try {
            $term = app(UpdateTerm::class)->execute(new SaveTermInput(
                $taxonomy,
                $given['name'] ?? (string) $term->name,
                $given['slug'] ?? (string) $term->slug,
                $given['parent'] ?? null,
                $given['description'] ?? null,
                $caller->personId,
                (string) $term->id,
                keepParent: ! array_key_exists('parent', $given),
                keepDescription: ! array_key_exists('description', $given),
            ));
        } catch (Throwable $refusal) {
            throw ManageApiProblem::fromRefusal($refusal);
        }

        $this->changes->made($caller, ChangeKind::TermChanged, (string) $term->id, (string) $term->name, [
            'taxonomy' => $taxonomy, 'before' => array_intersect_key($was, $given), 'after' => array_intersect_key(self::details($term), $given),
        ]);

        return $this->shape($term);
    }

    /**
     * Removes a term from the site and from every item filed under it; the
     * terms beneath it move up to its parent. It can't be undone.
     *
     * @return array{id: string, deleted: true}
     */
    public function delete(ApiCaller $caller, string $taxonomy, string $id): array
    {
        $caller->need(ApiAbility::TermsWrite);
        $term = $this->one($taxonomy, $id);
        $this->changes->ready($caller);

        try {
            app(DeleteTerm::class)->execute(new DeleteTermInput((string) $term->id, $caller->personId));
        } catch (Throwable $refusal) {
            throw ManageApiProblem::fromRefusal($refusal);
        }

        $this->changes->made($caller, ChangeKind::TermDeleted, (string) $term->id, (string) $term->name);

        return ['id' => (string) $term->id, 'deleted' => true];
    }

    /**
     * @return array{id: string, taxonomy: string, name: string, slug: string, parent: string|null, description: string|null, language: string, items: int, url: string|null}
     */
    private function shape(Term $term): array
    {
        $address = Addresses::relativeUrl($term);

        return [
            'id' => (string) $term->id,
            'taxonomy' => (string) $term->taxonomy,
            'name' => (string) $term->name,
            'slug' => (string) $term->slug,
            'parent' => $term->parent_id === null ? null : (string) $term->parent_id,
            'description' => $term->description,
            'language' => $this->languages->of($term->language),
            'items' => (int) $term->published_count,
            'url' => $address === null ? null : rtrim(url('/'), '/').$address,
        ];
    }

    private function one(string $taxonomy, string $id): Term
    {
        $this->requireTaxonomy($taxonomy);
        $term = Term::query()->where('taxonomy', $taxonomy)->find($id);

        return $term ?? throw ManageApiProblem::notFound(ManageApiWords::noTerm($taxonomy, $id));
    }

    private function requireTaxonomy(string $taxonomy): void
    {
        if (! $this->taxonomies->has($taxonomy)) {
            throw ManageApiProblem::notFound(ManageApiWords::noTaxonomy($taxonomy));
        }
    }
}

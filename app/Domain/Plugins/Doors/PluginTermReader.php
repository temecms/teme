<?php

/**
 * A plugin's door to read the site's terms with content.read (issue 1773):
 * what any reader sees of a category or tag, whoever brought its taxonomy.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Hooks\Payloads;
use App\Domain\Taxonomy\Models\Term;
use App\Domain\Types\TaxonomyRegistry;
use InvalidArgumentException;
use Teme\Contracts\Taxonomy\TermReader;
use Teme\Contracts\Taxonomy\TermRef;

final readonly class PluginTermReader implements TermReader
{
    public const int MOST = 500;

    public function __construct(private TaxonomyRegistry $taxonomies) {}

    public function byId(array $ids): array
    {
        if (count($ids) > self::MOST) {
            throw new InvalidArgumentException('At most '.self::MOST.' terms are read at once.');
        }

        return Term::query()->whereKey($ids)->orderBy('id')->get()->mapWithKeys(fn (Term $term): array => [(string) $term->id => Payloads::term($term)])->all();
    }

    public function in(string $taxonomy, ?string $after = null, int $limit = 100): array
    {
        if (! $this->taxonomies->has($taxonomy)) {
            throw new InvalidArgumentException("This site has no taxonomy [{$taxonomy}].");
        }

        if ($limit < 1 || $limit > self::MOST) {
            throw new InvalidArgumentException('A page lists 1 to '.self::MOST.' terms.');
        }

        return array_values(Term::query()->where('taxonomy', $taxonomy)
            ->when($after !== null, fn ($terms) => $terms->where('id', '>', $after))
            ->orderBy('id')->limit($limit)->get()
            ->map(fn (Term $term): TermRef => Payloads::term($term))->all());
    }
}

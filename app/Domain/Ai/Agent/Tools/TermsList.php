<?php

/**
 * The tool that lists a taxonomy's terms, such as the categories, with their
 * ids, for choosing what to propose.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Agent\Tools;

use App\Domain\Ai\Agent\AgentTool;
use App\Domain\Ai\Agent\ToolCallContext;
use App\Domain\Ai\Agent\ToolKind;
use App\Domain\Ai\Agent\ToolOutcome;
use App\Domain\Taxonomy\Queries\TermPicker;
use App\Domain\Types\ContentType;
use App\Domain\Types\TaxonomyRegistry;
use Illuminate\Contracts\JsonSchema\JsonSchema;

final class TermsList implements AgentTool
{
    /** The most terms one call gives back. */
    public const int MOST_TERMS = 300;

    public function __construct(private readonly TermPicker $terms, private readonly TaxonomyRegistry $taxonomies) {}

    public function id(): string
    {
        return 'terms.list';
    }

    public function kind(): ToolKind
    {
        return ToolKind::Reads;
    }

    public function description(): string
    {
        return 'Lists the categories or tags a type of item may use, with their ids, up to 300.';
    }

    public function schema(JsonSchema $schema): array
    {
        return ['taxonomy' => $schema->string()->description('The taxonomy, such as category or tag.')->required()];
    }

    public function run(ToolCallContext $context, array $input): ToolOutcome
    {
        $person = ToolAccess::person($context);
        $key = trim((string) ($input['taxonomy'] ?? ''));

        if ($person === null || $key === '') {
            return ToolOutcome::refused('invalid', __('Say which taxonomy to list.'));
        }

        $used = [];

        foreach (ToolAccess::types($person) as $type) {
            $used = [...$used, ...$this->keysOf($type)];
        }

        if (! in_array($key, $used, true)) {
            return ToolOutcome::refused('not-found', __('No such taxonomy for the types you can use.'));
        }

        $terms = $this->terms->tree($key);
        $shown = array_slice($terms, 0, self::MOST_TERMS);
        $lines = array_map(fn (array $term): string => $term['id'].' | '.$term['name'].($term['parentId'] === null ? '' : ' | inside '.$term['parentId']), $shown);
        $note = count($terms) > count($shown) ? "\n".__('Cut at :count terms.', ['count' => self::MOST_TERMS]) : '';

        return ToolOutcome::answered(($lines === [] ? __('There are none.') : implode("\n", $lines)).$note, count: count($shown));
    }

    /**
     * @return list<string>
     */
    private function keysOf(ContentType $type): array
    {
        return array_map(fn ($taxonomy): string => $taxonomy->key, $this->taxonomies->forType($type->key));
    }
}

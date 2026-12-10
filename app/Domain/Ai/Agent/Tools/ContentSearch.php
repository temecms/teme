<?php

/**
 * The tool that finds posts and pages by words in their title or body, as the
 * person's own lists would: up to 20 rows of what each list shows them.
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
use App\Domain\Contents\Queries\ContentList;
use App\Domain\Contents\Queries\ContentListRequest;
use App\Domain\Types\ContentType;
use Illuminate\Contracts\JsonSchema\JsonSchema;

final class ContentSearch implements AgentTool
{
    /** The most rows one search gives back. */
    public const int MOST_ROWS = 20;

    public function __construct(private readonly ContentList $list) {}

    public function id(): string
    {
        return 'content.search';
    }

    public function kind(): ToolKind
    {
        return ToolKind::Reads;
    }

    public function description(): string
    {
        return 'Finds posts and pages by words in their title or text, up to 20 at a time, from the lists the person can see.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('The words to look for in a title or in the published text.')->required(),
            'type' => $schema->string()->description('Only items of this type, such as post or page.'),
            'status' => $schema->string()->enum(['published', 'draft'])->description('Only published items, or only drafts.'),
        ];
    }

    public function run(ToolCallContext $context, array $input): ToolOutcome
    {
        $person = ToolAccess::person($context);
        $query = trim((string) ($input['query'] ?? ''));

        if ($person === null || $query === '') {
            return ToolOutcome::refused('invalid', __('Say which words to look for.'));
        }

        $types = ToolAccess::types($person);
        $asked = isset($input['type']) && is_string($input['type']) && $input['type'] !== '' ? $input['type'] : null;

        if ($asked !== null) {
            $types = array_values(array_filter($types, fn (ContentType $type): bool => $type->key === $asked));

            if ($types === []) {
                return ToolOutcome::refused('not-allowed', __('You can not look through that type.'));
            }
        }

        $tab = ($input['status'] ?? null) === 'published' ? 'published' : (($input['status'] ?? null) === 'draft' ? 'drafts' : 'all');
        $rows = [];

        foreach ($types as $type) {
            // Titles first, then the text, so a title match leads.
            foreach (['title', 'body'] as $in) {
                $page = $this->list->page(new ContentListRequest(
                    type: $type->key,
                    tab: $tab,
                    search: $query,
                    searchIn: $in,
                    viewerId: (int) $person->getKey(),
                    perPage: 25,
                ));

                foreach ($page['rows'] as $row) {
                    $rows[(string) $row['id']] ??= ['type' => $type->key, ...$row];
                }
            }
        }

        $rows = array_slice(array_values($rows), 0, self::MOST_ROWS);

        if ($rows === []) {
            return ToolOutcome::answered(__('Nothing found.'), count: 0);
        }

        $lines = array_map(fn (array $row): string => implode(' | ', [
            $row['id'], $row['type'], $row['title'] === '' ? __('(no title)') : $row['title'], $row['status'], substr((string) $row['updatedAt'], 0, 10),
        ]), $rows);

        return ToolOutcome::answered("id | type | title | status | updated\n".implode("\n", $lines), count: count($rows));
    }
}

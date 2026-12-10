<?php

/**
 * The tool that reads one post or page: its title, excerpt, text, fields and
 * terms. Anyone may read what is published and public; an item still being
 * written is read only by someone who may edit it, as its working revision.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Agent\Tools;

use App\Domain\Ai\Agent\AgentTool;
use App\Domain\Ai\Agent\ToolCallContext;
use App\Domain\Ai\Agent\ToolKind;
use App\Domain\Ai\Agent\ToolOutcome;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Fields\FieldRegistry;
use App\Domain\Types\CoreTypes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ContentRead implements AgentTool
{
    /** The most characters of text one read gives back. */
    public const int MOST_CHARACTERS = 40_000;

    public function __construct(private readonly FieldRegistry $fields) {}

    public function id(): string
    {
        return 'content.read';
    }

    public function kind(): ToolKind
    {
        return ToolKind::Reads;
    }

    public function description(): string
    {
        return 'Reads one post or page: its title, excerpt, text, fields and categories, as far as the person may read it.';
    }

    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->string()->description('The item\'s id, from a search.')->required()];
    }

    public function run(ToolCallContext $context, array $input): ToolOutcome
    {
        $person = ToolAccess::person($context);
        $id = trim((string) ($input['id'] ?? ''));

        if ($person === null || ! Str::isUlid($id)) {
            return ToolOutcome::refused('invalid', __('Give the id of a post or page.'));
        }

        $content = Content::query()->find($id);

        if ($content === null || $content->type === CoreTypes::REGION || ToolAccess::typeOf((string) $content->type)?->listed !== true) {
            return ToolOutcome::refused('not-found', __('There is no such post or page.'), $id);
        }

        if (! ToolAccess::mayRead($person, $content)) {
            return ToolOutcome::refused('not-allowed', __('You may not read this one.'), $id);
        }

        // Someone who may edit it reads what is being written; anyone else, what is published.
        $revisionId = ToolAccess::mayChange($person, $content) ? $content->working_revision_id : $content->published_revision_id;
        $revision = $revisionId === null ? null : ContentRevision::query()->find($revisionId);

        if ($revision === null) {
            return ToolOutcome::refused('not-found', __('There is no such post or page.'), $id);
        }

        $text = (string) $revision->plain_text;
        $cut = mb_strlen($text) > self::MOST_CHARACTERS;
        $lines = [
            'id: '.$content->id,
            'type: '.$content->type,
            'status: '.$content->status,
            'revision: '.$revision->id,
            'title: '.$revision->title,
            ...$this->fieldLines((string) $content->type, (array) $revision->fields),
            ...$this->termLines((array) $revision->terms),
            'text:',
            mb_substr($text, 0, self::MOST_CHARACTERS).($cut ? "\n".__('(Cut at :count characters.)', ['count' => number_format(self::MOST_CHARACTERS)]) : ''),
        ];

        return ToolOutcome::answered(implode("\n", $lines), (string) $content->id, 1);
    }

    /**
     * @param  array<string, mixed>  $values
     *
     * @return list<string>
     */
    private function fieldLines(string $type, array $values): array
    {
        $lines = [];

        foreach ($this->fields->forType($type) as $field) {
            $value = $values[$field->key] ?? null;

            // The excerpt and every text field; media, links and the like are not for a model to read.
            if (! is_string($value) || $value === '' || ! in_array($field->type->name(), ['text', 'textarea'], true)) {
                continue;
            }

            $lines[] = $field->handle.': '.mb_substr($value, 0, 1000);
        }

        return $lines;
    }

    /**
     * @param  array<mixed>  $ids
     *
     * @return list<string>
     */
    private function termLines(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('terms')->whereIn('id', $ids)->orderBy('taxonomy')->orderByRaw('lower(name)')->get(['id', 'taxonomy', 'name']);

        return $rows->map(fn (object $row): string => $row->taxonomy.': '.$row->id.' | '.$row->name)->all();
    }
}

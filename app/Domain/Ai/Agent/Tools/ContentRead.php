<?php

/**
 * The tool that reads one post or page: its title, excerpt, text, fields and
 * terms. Anyone may read what is published and public; an item still being
 * written is read only by someone who may edit it, as its working revision.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Agent\Tools;

use App\Domain\Ai\Agent\AgentTool;
use App\Domain\Ai\Agent\RunSession;
use App\Domain\Ai\Agent\ToolCallContext;
use App\Domain\Ai\Agent\ToolKind;
use App\Domain\Ai\Agent\ToolOutcome;
use App\Domain\Ai\Proposals\ProposalText;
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

    /** The most characters of the paragraphs list, as it is written. */
    private const int MOST_PARAGRAPH_CHARACTERS = 12_000;

    /** The most characters of the field and category lines together. */
    private const int MOST_HEADER_CHARACTERS = 8_000;

    /** Room kept for the labels and cut notes of an answer. */
    private const int SPARE = 600;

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
        return 'Reads one post or page: its title, excerpt, text, the paragraphs a change counts them by, fields and categories, as far as the person may read it.';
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

        $head = [
            'id: '.$content->id,
            'type: '.$content->type,
            'status: '.$content->status,
            'revision: '.$revision->id,
            'title: '.$revision->title,
            ...$this->capped([...$this->fieldLines((string) $content->type, (array) $revision->fields), ...$this->termLines((array) $revision->terms)]),
        ];

        // The paragraphs and the text share one answer, so each has its own share of it and its own cut note.
        $paragraphs = $this->paragraphs((array) $revision->document);
        $listed = (string) json_encode($paragraphs['listed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $more = $paragraphs['more'] === 0 ? '' : "\n".__('(:count more paragraphs not listed. Only the listed paragraphs can be changed: a paragraph sent past the list replaces the next unlisted paragraph, it is not added.)', ['count' => number_format($paragraphs['more'])]);
        $room = RunSession::MOST_ANSWER - mb_strlen(implode("\n", $head)) - mb_strlen($listed.$more) - self::SPARE;
        $most = max(0, min(self::MOST_CHARACTERS, $room));
        $text = (string) $revision->plain_text;
        $cut = mb_strlen($text) > $most;
        $lines = [
            ...$head,
            'paragraphs: '.$listed.$more,
            'text:',
            mb_substr($text, 0, $most).($cut ? "\n".__('(Cut at :count characters.)', ['count' => number_format($most)]) : ''),
        ];

        return ToolOutcome::answered(implode("\n", $lines), (string) $content->id, 1);
    }

    /**
     * The paragraphs a change can replace, as it counts them: the first ones
     * that fit in their share of the answer, and how many were left out.
     *
     * @param  array<mixed>  $document
     *
     * @return array{listed: list<string>, more: int}
     */
    private function paragraphs(array $document): array
    {
        $slots = ProposalText::slots($document);
        $listed = [];
        $length = 0;

        foreach ($slots as $words) {
            $length += mb_strlen((string) json_encode($words, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) + 1;

            if ($length > self::MOST_PARAGRAPH_CHARACTERS) {
                break;
            }

            $listed[] = $words;
        }

        return ['listed' => $listed, 'more' => count($slots) - count($listed)];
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
     * The field and category lines that fit in their share of the answer, then a note of how many were left out.
     *
     * @param  list<string>  $lines
     *
     * @return list<string>
     */
    private function capped(array $lines): array
    {
        $kept = [];
        $length = 0;

        foreach ($lines as $line) {
            $length += mb_strlen($line) + 1;

            if ($length > self::MOST_HEADER_CHARACTERS) {
                break;
            }

            $kept[] = $line;
        }

        $left = count($lines) - count($kept);

        return $left === 0 ? $kept : [...$kept, __('(:count more fields and categories not listed.)', ['count' => number_format($left)])];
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

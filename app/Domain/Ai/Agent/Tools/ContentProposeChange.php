<?php

/**
 * The tool that proposes a change to one post or page for the person to
 * approve: a new title, text, excerpt or categories, checked as a save of
 * the item's working revision would be. Nothing is saved: the proposal
 * waits with the revision it was made against, and only the person using
 * it, through SaveDraft, writes a revision. Five changes a run; a region, or
 * anything the person may not edit, is refused.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Agent\Tools;

use App\Domain\Ai\Agent\AgentTool;
use App\Domain\Ai\Agent\PendingProposal;
use App\Domain\Ai\Agent\ToolCallContext;
use App\Domain\Ai\Agent\ToolKind;
use App\Domain\Ai\Agent\ToolOutcome;
use App\Domain\Ai\Proposals\ProposalChecks;
use App\Domain\Ai\Proposals\ProposalText;
use App\Domain\Cards\DocumentNormaliser;
use App\Domain\Cards\PlainText;
use App\Domain\Contents\DraftChecks;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Taxonomy\TermRules;
use App\Domain\Types\CoreTypes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ContentProposeChange implements AgentTool
{
    /** The most changes one run may propose. */
    public const int MOST = 5;

    public function id(): string
    {
        return 'content.propose_change';
    }

    public function kind(): ToolKind
    {
        return ToolKind::Proposes;
    }

    public function description(): string
    {
        return 'Proposes a change to one post or page, at most five a run. The person reads it and chooses whether to use it; nothing is saved. A paragraph you change is written as plain text and loses its links and other marks; one you send word for word keeps them.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The item\'s id.')->required(),
            'title' => $schema->string()->description('A new title.'),
            'body' => $schema->string()->description('New text: plain paragraphs separated by a blank line. The Nth paragraph sent replaces the item\'s Nth paragraph (see `paragraphs` in content.read); to change paragraph 3, send paragraphs 1 and 2 word for word, then the new 3. Paragraphs after the last one sent stay as they are, and so do the item\'s other blocks. Only the paragraphs content.read lists can be changed: one sent past that list replaces the next unlisted paragraph, it is not added.'),
            'excerpt' => $schema->string()->description('A new excerpt.'),
            'meta_description' => $schema->string()->description('A new meta description.'),
            'add_terms' => $schema->array()->items($schema->string())->description('Ids of categories or tags to add, from terms.list.'),
            'remove_terms' => $schema->array()->items($schema->string())->description('Ids of categories or tags to take off.'),
        ];
    }

    public function run(ToolCallContext $context, array $input): ToolOutcome
    {
        $person = ToolAccess::person($context);
        $id = trim((string) ($input['id'] ?? ''));

        if ($person === null || ! Str::isUlid($id)) {
            return ToolOutcome::refused('invalid', __('Give the id of a post or page.'));
        }

        $content = Content::query()->find($id);
        $type = $content === null ? null : ToolAccess::typeOf((string) $content->type);

        if ($content === null || $type === null || ! $type->listed || $content->type === CoreTypes::REGION) {
            return ToolOutcome::refused('not-found', __('There is no such post or page.'), $id);
        }

        // Asked as SaveDraft asks.
        if (! ToolAccess::mayChange($person, $content)) {
            return ToolOutcome::refused('not-allowed', __('You may not change this one.'), $id);
        }

        if ($context->session->counted('change') >= self::MOST) {
            return ToolOutcome::refused('limit', __('This run has proposed as many changes as it may.'), $id);
        }

        $base = $content->working_revision_id === null ? null : ContentRevision::query()->find($content->working_revision_id);

        if ($base === null) {
            return ToolOutcome::refused('not-found', __('There is no such post or page.'), $id);
        }

        $body = is_string($input['body'] ?? null) ? $input['body'] : null;

        if (($body !== null && (trim($body) === '' || mb_strlen($body) > ProposalText::MOST_CHARACTERS)) || (isset($input['title']) && (! is_string($input['title']) || trim($input['title']) === ''))) {
            return ToolOutcome::refused('invalid', __('A new title or text can not be empty.'), $id);
        }

        $changed = $body === null ? null : ProposalText::into((array) $base->document, $body);

        if ($body !== null && $changed === null) {
            return ToolOutcome::refused('invalid', __('A change can not replace the whole text. Send the paragraphs to change.'), $id);
        }

        $newFields = ProposalChecks::fields((string) $content->type, $input);

        if ($newFields === null) {
            return ToolOutcome::refused('invalid', __('That type has no such field.'), $id);
        }

        $title = isset($input['title']) ? trim((string) $input['title']) : (string) $base->title;
        $document = $changed === null ? (array) $base->document : DocumentNormaliser::normalise($changed);
        $fields = [...(array) $base->fields, ...$newFields];
        $terms = $this->terms($input, (array) $base->terms, (string) $content->type, $content->language);
        $parts = $this->parts((string) $content->type, $base, $title, $document, $newFields, $terms);

        if ($parts === []) {
            return ToolOutcome::refused('invalid', __('There is nothing to change.'), $id);
        }

        try {
            DraftChecks::validate($id, $title, $document, $fields, $terms);
        } catch (ValidationException $refused) {
            return ToolOutcome::refused('invalid', __('The change was not accepted: :why', ['why' => (string) collect($refused->errors())->flatten()->first()]), $id);
        }

        $context->session->count('change');
        $proposal = strtolower((string) Str::ulid());
        $context->session->hold(new PendingProposal($proposal, 'change', (string) $content->type, $id, (string) $base->id, [
            'title' => $title,
            'document' => $document,
            'fields' => $fields,
            'terms' => $terms,
        ], [
            'title' => $title,
            'parts' => $parts,
            'words' => PlainText::words($document),
        ]));

        return ToolOutcome::proposed(__('The change is proposed. The person will decide whether to use it.'), $proposal, $id);
    }

    /**
     * The item's terms with those added and without those taken off; an added term the type can't use is left out.
     *
     * @param  array<string, mixed>  $input
     * @param  array<mixed>  $current
     *
     * @return list<string>
     */
    private function terms(array $input, array $current, string $type, ?string $language): array
    {
        $current = array_values(array_filter($current, is_string(...)));
        $add = TermRules::usableAmong(array_values(array_filter((array) ($input['add_terms'] ?? []), is_string(...))), $type, $language);
        $remove = array_values(array_filter((array) ($input['remove_terms'] ?? []), is_string(...)));

        return array_values(array_unique([...array_diff($current, $remove), ...$add]));
    }

    /**
     * What differs from the working revision, as the words a person reads it by.
     *
     * @param  array<mixed>  $document
     * @param  array<string, string>  $newFields
     * @param  list<string>  $terms
     *
     * @return list<string>
     */
    private function parts(string $type, ContentRevision $base, string $title, array $document, array $newFields, array $terms): array
    {
        $parts = [];

        if ($title !== (string) $base->title) {
            $parts[] = 'title';
        }

        if ($document !== (array) $base->document) {
            $parts[] = 'text';
        }

        array_push($parts, ...ProposalChecks::changed($type, $newFields, (array) $base->fields));

        $current = array_values(array_filter((array) $base->terms, is_string(...)));

        if (array_diff($terms, $current) !== [] || array_diff($current, $terms) !== []) {
            $parts[] = 'terms';
        }

        return $parts;
    }
}

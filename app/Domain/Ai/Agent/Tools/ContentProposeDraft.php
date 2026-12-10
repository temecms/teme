<?php

/**
 * The tool that proposes a new draft for the person to approve. It stores
 * nothing in the site's content: the proposal waits, and only the person
 * making the draft, through CreateDraft, creates it. One draft a call, three
 * a run.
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
use App\Domain\Contents\Models\Content;
use App\Domain\Taxonomy\TermRules;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ContentProposeDraft implements AgentTool
{
    /** The most drafts one run may propose. */
    public const int MOST = 3;

    public function id(): string
    {
        return 'content.propose_draft';
    }

    public function kind(): ToolKind
    {
        return ToolKind::Proposes;
    }

    public function description(): string
    {
        return 'Proposes a new draft, at most three a run. The person reads it and chooses whether to make it; nothing is published.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->description('The type of the draft, such as post or page.')->required(),
            'title' => $schema->string()->description('The draft\'s title.')->required(),
            'body' => $schema->string()->description('The text: plain paragraphs separated by a blank line, or a Teme document as JSON.')->required(),
            'excerpt' => $schema->string()->description('A short summary, where the type has an excerpt.'),
            'meta_description' => $schema->string()->description('The summary search engines may show, where the type has one.'),
            'terms' => $schema->array()->items($schema->string())->description('Ids of categories or tags to put it in, from terms.list.'),
        ];
    }

    public function run(ToolCallContext $context, array $input): ToolOutcome
    {
        $person = ToolAccess::person($context);
        $type = ToolAccess::typeOf(is_string($input['type'] ?? null) ? $input['type'] : '');
        $title = trim((string) ($input['title'] ?? ''));
        $body = (string) ($input['body'] ?? '');

        if ($person === null || $type === null || ! $type->listed || $title === '' || trim($body) === '' || mb_strlen($body) > ProposalText::MOST_CHARACTERS) {
            return ToolOutcome::refused('invalid', __('A draft needs a type, a title and some text.'));
        }

        // Asked as CreateDraft asks.
        if (! Gate::forUser($person)->allows('create', [Content::class, $type->key])) {
            return ToolOutcome::refused('not-allowed', __('You may not make a draft of that type.'));
        }

        if ($context->session->counted('draft') >= self::MOST) {
            return ToolOutcome::refused('limit', __('This run has proposed as many drafts as it may.'));
        }

        $fields = ProposalChecks::fields($type->key, $input);
        $terms = TermRules::usableAmong(array_values(array_filter((array) ($input['terms'] ?? []), is_string(...))), $type->key);

        if ($fields === null) {
            return ToolOutcome::refused('invalid', __('That type has no such field.'));
        }

        $document = DocumentNormaliser::normalise(ProposalText::document($body));

        try {
            ProposalChecks::draft($type->key, $title, $document, $fields, $terms);
        } catch (ValidationException $refused) {
            return ToolOutcome::refused('invalid', __('The draft was not accepted: :why', ['why' => (string) collect($refused->errors())->flatten()->first()]));
        }

        $context->session->count('draft');
        $id = strtolower((string) Str::ulid());
        $context->session->hold(new PendingProposal($id, 'draft', $type->key, null, null, [
            'title' => $title,
            'document' => $document,
            'fields' => $fields,
            'terms' => $terms,
        ], [
            'title' => $title,
            'parts' => ['text', ...ProposalChecks::named($input, $fields), ...($terms === [] ? [] : ['terms'])],
            'words' => PlainText::words($document),
        ]));

        return ToolOutcome::proposed(__('The draft is proposed. The person will decide whether to make it.'), $id);
    }
}

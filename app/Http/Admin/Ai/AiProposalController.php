<?php

/**
 * A person's AI proposals: the list for one plugin, using one, undoing a used one and putting
 * one aside. Each is the signed-in person's own; anyone else's is not found.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Ai;

use App\Domain\Ai\Proposals\Exceptions\ProposalAlreadySettled;
use App\Domain\Ai\Proposals\Operations\DiscardAiProposal;
use App\Domain\Ai\Proposals\Operations\Input\DiscardAiProposalInput;
use App\Domain\Ai\Proposals\Operations\Input\UndoAiProposalInput;
use App\Domain\Ai\Proposals\Operations\Input\UseAiProposalInput;
use App\Domain\Ai\Proposals\Operations\UndoAiProposal;
use App\Domain\Ai\Proposals\Operations\UseAiProposal;
use App\Domain\Ai\Proposals\Queries\AiProposalList;
use App\Domain\Contents\Exceptions\StaleRevisionException;
use App\Domain\Themes\ManifestValidator;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

final class AiProposalController extends Controller
{
    public function index(Request $request, AiProposalList $list): JsonResponse
    {
        $plugin = $request->string('plugin')->toString();

        abort_unless(preg_match('/^'.ManifestValidator::CODE_PATTERN.'$/', $plugin) === 1, 422);

        return response()->json($list->for((int) $request->user()?->getAuthIdentifier(), $plugin));
    }

    public function use(Request $request, string $proposal, UseAiProposal $use, AiProposalList $list): JsonResponse
    {
        $this->own($request, $proposal, $list);

        try {
            $used = $use->execute(new UseAiProposalInput($proposal, (string) $request->user()?->getAuthIdentifier()));
        } catch (ProposalAlreadySettled $settled) {
            return response()->json(['message' => __($settled->getMessage())], 409);
        } catch (ValidationException $refused) {
            // A check a plugin or the type makes now refused it: the proposal stays as it was.
            return response()->json(['message' => (string) collect($refused->errors())->flatten()->first()], 422);
        }

        return response()->json(['state' => $used->state->value, 'revisionId' => $used->revisionId, 'contentId' => $used->contentId]);
    }

    /**
     * Takes back a used change, only while the item was not saved again since.
     */
    public function undo(Request $request, string $proposal, UndoAiProposal $undo, AiProposalList $list): JsonResponse
    {
        $this->own($request, $proposal, $list);

        try {
            $restored = $undo->execute(new UndoAiProposalInput($proposal, (string) $request->user()?->getAuthIdentifier()));
        } catch (StaleRevisionException) {
            return response()->json(['message' => __('This was saved again since, so it can’t be undone here.')], 409);
        } catch (ValidationException $refused) {
            return response()->json(['message' => (string) collect($refused->errors())->flatten()->first()], 422);
        }

        return response()->json(['contentId' => $restored->id, 'revisionId' => $restored->working_revision_id]);
    }

    public function destroy(Request $request, string $proposal, DiscardAiProposal $discard, AiProposalList $list): Response|JsonResponse
    {
        $this->own($request, $proposal, $list);

        try {
            $discard->execute(new DiscardAiProposalInput($proposal, (string) $request->user()?->getAuthIdentifier()));
        } catch (ProposalAlreadySettled $settled) {
            return response()->json(['message' => __($settled->getMessage())], 409);
        }

        return response()->noContent();
    }

    /**
     * Someone else's proposal is as good as none.
     */
    private function own(Request $request, string $proposal, AiProposalList $list): void
    {
        abort_unless($list->owns((int) $request->user()?->getAuthIdentifier(), $proposal), 404);
    }
}

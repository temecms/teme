<?php

/**
 * The editor's Convert button on an imported plugin block: asks the plugin
 * that takes it over for its card and values. Read only; the editor swaps
 * the card in and the person saves (issue 970).
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Contents;

use App\Domain\Cards\Types\ImportedBlockCard;
use App\Domain\Plugins\ImportedBlocks\Queries\ConvertImportedBlock;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ConvertImportedBlockController extends Controller
{
    public function __invoke(Request $request, string $content, ConvertImportedBlock $convert): JsonResponse
    {
        $given = $request->validate([
            'kind' => ['required', Rule::in(ImportedBlockCard::KINDS)],
            'name' => ['required', 'string', 'max:200'],
            'plugin' => ['nullable', 'string', 'max:40'],
            'settings' => ['present', 'array'],
            'original' => ['nullable', 'string'],
        ]);

        $answer = $convert->for($content, $request->user(), $given['kind'], $given['name'], $given['settings'], (string) ($given['original'] ?? ''), $given['plugin'] ?? null);

        if (isset($answer['refused'])) {
            abort_if($answer['refused'] === 'forbidden', 403);
            abort_if($answer['refused'] === 'none', 404);

            return response()->json(['message' => __(':plugin couldn’t convert this block.', ['plugin' => $answer['plugin'] ?? __('The plugin')])], 422);
        }

        return response()->json($answer);
    }
}

<?php

/**
 * Runs an action a person ran from one of a plugin's own admin pages (issue 821) through
 * RunPluginPageAction, and answers with the plugin's answer. A page or action the plugin
 * doesn't declare answers 404; a person not allowed the page's permission is refused by
 * the operation.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin;

use App\Domain\Plugins\Operations\Input\RunPluginPageActionInput;
use App\Domain\Plugins\Operations\RunPluginPageAction;
use App\Domain\Plugins\Pages\PluginPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Teme\Contracts\Plugins\ActionAnswer;

final class PluginPageActionController
{
    /**
     * The plugin's answer to the action, as JSON: whether it was accepted, why not, and its data.
     */
    public function run(Request $request, string $code, string $page, string $action, PluginPages $pages, RunPluginPageAction $run): JsonResponse
    {
        abort_if($pages->declaration($code, $page) === null, 404);

        $input = $request->input('input', []);

        /** @var ActionAnswer $answer */
        $answer = $run->execute(new RunPluginPageActionInput(
            code: $code,
            page: $page,
            action: $action,
            input: is_array($input) ? $input : [],
            actorId: (string) $request->user()?->getAuthIdentifier(),
            itemId: $request->filled('item') ? $request->string('item')->toString() : null,
            mediaId: $request->filled('media') ? $request->string('media')->toString() : null,
        ));

        return response()->json(['accepted' => $answer->accepted, 'reason' => $answer->reason, 'data' => $answer->data]);
    }
}

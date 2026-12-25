<?php

/**
 * One warning in the log for each document save the server refuses, so a
 * failed save leaves a trace (issue 44): the item, the person, the route,
 * the place in the document and the reason. Never the document's words.
 *
 * @package Teme
 * @since   3.3.6
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin;

use App\Domain\Cards\Exceptions\InvalidDocumentException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class RefusedDocuments
{
    /**
     * Logs the refusal when it was a signed-in person's save of an item; a
     * reader's comment is no such save.
     */
    public static function log(InvalidDocumentException $refused, Request $request): void
    {
        $content = $request->route('content');

        if ($request->user() === null || ! is_string($content)) {
            return;
        }

        Log::warning('A document save was refused.', [
            'content' => $content,
            'user' => $request->user()->getAuthIdentifier(),
            'route' => $request->route()?->getName(),
            'path' => $refused->path,
            'reason' => mb_substr((string) ($refused->errors()['document'][0] ?? ''), 0, 300),
        ]);
    }
}

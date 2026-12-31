<?php

/**
 * /storage/media/{id}/v{n}/{file}: the answer for an image copy the web
 * server did not find on disk, made the first time it is asked for (issue
 * 1012). Public, and outside the session, so every answer is the same for
 * everyone and a CDN may keep it.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Media;

use App\Domain\Media\MediaCopyAnswer;
use App\Domain\Media\MediaCopyFormat;
use App\Domain\Media\MediaDisks;
use App\Domain\Media\ServeMediaCopy;
use App\Domain\Media\SvgCleaner;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

final class MediaCopyController extends Controller
{
    public function show(string $id, int $version, string $file, ServeMediaCopy $copies): SymfonyResponse
    {
        $answer = $copies->answer($id, $version, $file);

        return match ($answer->kind) {
            MediaCopyAnswer::FILE => new Response(MediaDisks::public()->get((string) $answer->path), 200, [
                'Content-Type' => MediaCopyFormat::mimeOf((string) $answer->extension),
                'Cache-Control' => 'public, max-age=31536000, immutable',
                'X-Content-Type-Options' => 'nosniff',
                ...($answer->extension === SvgCleaner::EXTENSION ? ['Content-Security-Policy' => SvgCleaner::POLICY] : []),
            ]),
            // Not cached: the next request should find the copy, which is on its way.
            MediaCopyAnswer::REDIRECT => new Response('', 302, ['Location' => (string) $answer->address, 'Cache-Control' => 'no-store']),
            MediaCopyAnswer::WAIT => new Response('', 503, ['Retry-After' => '5', 'Cache-Control' => 'no-store']),
            default => new Response('', 404, ['Cache-Control' => 'no-store']),
        };
    }
}

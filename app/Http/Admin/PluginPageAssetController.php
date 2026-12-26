<?php

/**
 * Serves a built script or stylesheet of a plugin's own admin page (issue 821), to a signed-in
 * administrator only: a file its manifest declares under contributes.pages, and nothing else.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin;

use App\Domain\Extensions\PackagePictures;
use App\Domain\Plugins\Pages\PluginPageFiles;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class PluginPageAssetController
{
    /**
     * The file, with a long cache life since its address carries its content hash.
     */
    public function __invoke(Request $request, string $code, string $file, PluginPageFiles $files): Response
    {
        // A file has one address: an encoded slash would name the same file as a plain one, so it is refused.
        if (str_contains(strtolower($request->getPathInfo()), '%2f')) {
            return response('', 404);
        }

        $served = $files->serve($code, $file);

        if ($served === null) {
            return response('', 404);
        }

        return response($served['body'], 200, [
            'Content-Type' => $served['contentType'],
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            // A picture opened on its own can run and fetch nothing.
            ...(str_starts_with($served['contentType'], 'image/') ? ['Content-Security-Policy' => PackagePictures::headers($served['contentType'])['Content-Security-Policy']] : []),
        ]);
    }
}

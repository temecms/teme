<?php

/**
 * A picture of what is new in a Teme release (issue 1918), from this site's
 * own copy: a browser never asks GitHub for one.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Tools\Updates;

use App\Domain\Updates\TemeVersion;
use App\Domain\Updates\WhatsNew\WhatsNew;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

final class WhatsNewPictureController extends Controller
{
    public function __invoke(string $version, string $at, WhatsNew $news): Response
    {
        $picture = TemeVersion::isRelease($version) ? $news->picture($version, (int) $at) : null;
        abort_if($picture === null, 404);

        return response($picture['bytes'], 200, [
            'Content-Type' => $picture['type'],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}

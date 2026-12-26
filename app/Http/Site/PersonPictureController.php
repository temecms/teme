<?php

/**
 * Serves the copy of a person's Gravatar that Teme's own server keeps, so
 * no reader's browser contacts Gravatar. Only hashes of accounts on this
 * site are answered, and only while Settings › Sign-in chooses Gravatar.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Site;

use App\Domain\People\Pictures\GravatarPictures;
use App\Domain\People\Pictures\PeoplePictures;
use finfo;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

final class PersonPictureController extends Controller
{
    public function __invoke(string $hash, PeoplePictures $pictures, GravatarPictures $gravatar): Response
    {
        $bytes = $pictures->mayFetch($hash) ? $gravatar->bytes($hash) : null;

        if ($bytes === null) {
            return response('', 404, ['Cache-Control' => 'public, max-age=3600']);
        }

        return response($bytes, 200, [
            'Content-Type' => (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes),
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

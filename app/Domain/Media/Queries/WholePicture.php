<?php

/**
 * An image as it was uploaded, small enough to look at (issue 79): what Edit
 * image draws on when the picture is cropped, turned or flipped already, since
 * its copies are of the edited one and its original is private and may be of
 * any size. Made for the request and kept nowhere.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Queries;

use App\Domain\Media\Images\ImageEngine;
use App\Domain\Media\MediaDisks;
use App\Domain\Media\MemoryLimit;
use Illuminate\Support\Facades\DB;

final readonly class WholePicture
{
    /** Its longer side, in pixels: past what the page has room for. */
    private const int SIDE = 1600;

    public function __construct(private ImageEngine $engine) {}

    /**
     * Returns it as WebP, upright, or null when there is no such image or its original can't be read.
     */
    public function of(string $id): ?string
    {
        $path = DB::table('media')->where('id', $id)->where('kind', 'image')->value('original_path');
        $bytes = $path === null ? null : MediaDisks::originals()->get((string) $path);

        if ($bytes === null) {
            return null;
        }

        MemoryLimit::raiseTo(1024 * 1024 * 1024);

        return $this->engine->reencode($bytes, self::SIDE, 80)['bytes'] ?? null;
    }
}

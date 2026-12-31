<?php

/**
 * What the variant maker needs to know about one image.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Queries;

use App\Domain\Media\Images\ImageEdits;
use Illuminate\Support\Facades\DB;

final class MediaForProcessing
{
    /**
     * The image's current file version, the path of its original, its stored
     * name, extension, focal point and size, and how it is turned, flipped and
     * cropped (null for not at all) — or null if there is no such image.
     *
     * @return array{id: string, fileVersion: int, originalPath: string, name: string, extension: string, focalX: int, focalY: int, width: int, height: int, edits: ImageEdits|null}|null
     */
    public static function find(string $id): ?array
    {
        $row = DB::table('media')->where('id', $id)->where('kind', 'image')
            ->first(['id', 'file_version', 'original_path', 'name', 'extension', 'focal_x', 'focal_y', 'width', 'height', 'edits']);

        return $row === null ? null : [
            'id' => (string) $row->id,
            'fileVersion' => (int) $row->file_version,
            'originalPath' => (string) $row->original_path,
            'name' => (string) $row->name,
            'extension' => (string) $row->extension,
            'focalX' => (int) $row->focal_x,
            'focalY' => (int) $row->focal_y,
            'width' => (int) $row->width,
            'height' => (int) $row->height,
            'edits' => ImageEdits::stored($row->edits),
        ];
    }
}

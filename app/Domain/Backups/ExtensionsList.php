<?php

/**
 * The list of plugins and themes installed from the admin, as a backup keeps
 * it (issue 643): the extensions folder's current composer.json and
 * composer.lock, a few kilobytes naming every package and its exact version,
 * never the packages' code, which the installer fetches again.
 *
 * @package Teme
 * @since   1.12.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Backups;

use App\Domain\Extensions\Queries\ExtensionsScreen;
use JsonException;

final class ExtensionsList
{
    /**
     * The backup part's file as JSON, {"composer.json": …, "composer.lock": …},
     * each file's own text; null when this server has no extensions folder
     * with a current release, or that release's composer.json can't be read.
     */
    public static function current(?ExtensionsScreen $extensions = null): ?string
    {
        $release = ($extensions ?? app(ExtensionsScreen::class))->currentRelease();

        if ($release === null) {
            return null;
        }

        $project = @file_get_contents($release.'/composer.json');

        if ($project === false || ! json_validate($project)) {
            return null;
        }

        $lock = @file_get_contents($release.'/composer.lock');

        return json_encode(
            ['composer.json' => $project, 'composer.lock' => $lock === false ? null : $lock],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * What a backup's part holds, as composer.json's and composer.lock's
     * decoded contents; null when it isn't a part Teme wrote.
     *
     * @param  array<array-key, mixed>  $part  the part's file, decoded
     *
     * @return array{project: array<string, mixed>, lock: array<string, mixed>}|null
     */
    public static function read(array $part): ?array
    {
        try {
            $project = is_string($part['composer.json'] ?? null) ? json_decode($part['composer.json'], true, flags: JSON_THROW_ON_ERROR) : null;
            $lock = is_string($part['composer.lock'] ?? null) ? json_decode($part['composer.lock'], true, flags: JSON_THROW_ON_ERROR) : [];
        } catch (JsonException) {
            return null;
        }

        return is_array($project) && is_array($lock) ? ['project' => $project, 'lock' => $lock] : null;
    }
}

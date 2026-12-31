<?php

/**
 * Each account's picture as an address made now from the site's own address
 * (rule 9): the image's square thumbnail, or none while the account has no
 * picture, the image is in the trash, or its thumbnail is not made yet.
 *
 * @package Teme
 * @since   0.8.0-alpha.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Users\Queries;

use App\Domain\Media\MediaUrls;
use Illuminate\Support\Facades\DB;

final class PersonPictures
{
    /**
     * The picture address of each account that has one, keyed by account ID.
     *
     * @param  list<int>  $userIds
     *
     * @return array<int, string>
     */
    public function for(array $userIds): array
    {
        $pictures = [];

        foreach ($this->read('users', $userIds) as $id => $url) {
            $pictures[(int) $id] = $url;
        }

        return $pictures;
    }

    /**
     * The picture address of each person with no account that has one, keyed
     * by their ID (issue 1903).
     *
     * @param  list<string>  $personIds
     *
     * @return array<string, string>
     */
    public function forPeople(array $personIds): array
    {
        return $this->read('people', $personIds);
    }

    /**
     * @param  'users'|'people'  $table
     * @param  list<int|string>  $ids
     *
     * @return array<string, string>
     */
    private function read(string $table, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $pictures = [];

        foreach (DB::table($table)
            ->join('media', 'media.id', '=', "{$table}.picture_media_id")
            ->whereIn("{$table}.id", $ids)
            ->whereNull('media.deleted_at')
            ->where('media.kind', 'image')
            ->get(["{$table}.id", 'media.id as media_id', 'media.kind', 'media.processing', 'media.variants', 'media.file_version', 'media.name', 'media.extension', 'media.width', 'media.height']) as $row) {
            $url = MediaUrls::thumbOf((object) [...(array) $row, 'id' => $row->media_id]);

            if ($url !== null) {
                $pictures[(string) $row->id] = $url;
            }
        }

        return $pictures;
    }

    /** One account's picture address, or null. */
    public function of(int $userId): ?string
    {
        return $this->for([$userId])[$userId] ?? null;
    }
}

<?php

/**
 * The app key's signature on an update request the admin recorded, so the updater can tell a real
 * request, whose administrators were already emailed, from a row written into the database by hand.
 *
 * @package Teme
 * @since   1.19.4
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\Requests;

final class RequestSignature
{
    /** Returns the signature RequestTemeUpdate stores with a request it records. */
    public static function sign(string $id, string $kind, string $toVersion, ?int $requestedBy): string
    {
        return hash_hmac('sha256', self::message($id, $kind, $toVersion, $requestedBy), (string) config('app.key'));
    }

    /**
     * Whether a teme_updates row carries a signature this site's key made for exactly its id, kind,
     * version and requester: false for a row with none, or one whose values were changed since.
     */
    public static function signed(object $row): bool
    {
        $signature = $row->request_signature ?? null;

        if (! is_string($signature) || $signature === '') {
            return false;
        }

        $requestedBy = $row->requested_by ?? null;

        return hash_equals(self::sign((string) $row->id, (string) $row->kind, (string) $row->to_version, $requestedBy === null ? null : (int) $requestedBy), $signature);
    }

    private static function message(string $id, string $kind, string $toVersion, ?int $requestedBy): string
    {
        return implode('|', ['teme-update-request', $id, $kind, $toVersion, $requestedBy ?? '']);
    }
}

<?php

/**
 * The key pair that signs connected apps' tokens (issue 1880): made the
 * first time it is needed and kept in the database, its private half
 * encrypted with the site's own key, so every container of the site reads the
 * same one and nothing has to be set up. When the site's key has changed, as
 * on a site restored without it, a new pair is made and every app signs in
 * again.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Apps;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class SigningKeys
{
    /** The one row's ID. */
    private const int ROW = 1;

    /**
     * The pair, both halves PEM.
     *
     * @return array{public: string, private: string}
     */
    public function pair(): array
    {
        return $this->stored() ?? $this->make();
    }

    /**
     * @return array{public: string, private: string}|null
     */
    private function stored(): ?array
    {
        $row = DB::table('app_signing_keys')->where('id', self::ROW)->pluck('private_key', 'public_key');

        if ($row->isEmpty()) {
            return null;
        }

        try {
            return ['public' => (string) $row->keys()->first(), 'private' => Crypt::decryptString((string) $row->first())];
        } catch (DecryptException) {
            return null;
        }
    }

    /**
     * @return array{public: string, private: string}
     */
    private function make(): array
    {
        return DB::transaction(function (): array {
            // One maker at a time: two containers asked at once end with one pair.
            DB::select("SELECT pg_advisory_xact_lock(hashtext('teme.app_signing_keys'))");
            $made = $this->stored();

            if ($made !== null) {
                return $made;
            }

            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            $details = $key === false ? false : openssl_pkey_get_details($key);

            if ($key === false || $details === false || ! openssl_pkey_export($key, $private) || ! is_string($private)) {
                throw new RuntimeException('The server could not make a key pair.');
            }

            $pair = ['public' => (string) $details['key'], 'private' => $private];
            DB::table('app_signing_keys')->updateOrInsert(['id' => self::ROW], [
                'public_key' => $pair['public'],
                'private_key' => Crypt::encryptString($pair['private']),
                'created_at' => Date::now(),
            ]);

            return $pair;
        });
    }
}

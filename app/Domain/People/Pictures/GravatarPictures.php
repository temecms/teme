<?php

/**
 * Teme's own copy of the pictures people have set at Gravatar: Teme's server
 * asks Gravatar for a picture by the hash of an email address, keeps the
 * answer in its own storage for seven days, and serves it from the site, so
 * no reader's browser contacts Gravatar. A missing picture is remembered as
 * missing for the same time.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\People\Pictures;

use App\Domain\Site\SiteCopy;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class GravatarPictures
{
    /** Seconds a copy, or the knowledge that there is none, is kept. */
    public const int KEEP_SECONDS = 7 * 86400;

    /** Where Gravatar answers; only the hash of an address is sent. */
    private const string ORIGIN = 'https://www.gravatar.com/avatar/';

    /** The pixel size asked for: twice the largest circle Teme draws, for sharp screens. */
    private const int SIZE = 192;

    /** The most bytes a picture may be. */
    private const int MOST_BYTES = 1_048_576;

    /**
     * The hash Gravatar names an address by: SHA-256 of the trimmed, lower-case address.
     */
    public static function hashOf(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }

    /**
     * What Teme knows of this hash now: true when it holds a fresh picture, false when it knows Gravatar has none, null when it has not asked or its answer is older than seven days.
     */
    public function known(string $hash): ?bool
    {
        if ($this->fresh($this->path($hash))) {
            return true;
        }

        return $this->fresh($this->path($hash).'.none') ? false : null;
    }

    /**
     * The picture's bytes, from the copy Teme holds or, when there is none or it is old, from Gravatar once; null when Gravatar has none or can't be reached.
     */
    public function bytes(string $hash): ?string
    {
        $disk = Storage::disk('local');

        if ($this->fresh($this->path($hash))) {
            return $disk->get($this->path($hash));
        }

        if ($this->fresh($this->path($hash).'.none')) {
            return null;
        }

        if (SiteCopy::holdsOutbound()) {
            return $disk->get($this->path($hash));
        }

        try {
            $answer = Http::timeout(5)->withHeaders(['Accept' => 'image/*'])->get(self::ORIGIN.$hash, ['s' => self::SIZE, 'd' => '404']);
        } catch (Throwable) {
            // Not asked again for this request; the next one tries.
            return $disk->exists($this->path($hash)) ? $disk->get($this->path($hash)) : null;
        }

        if ($answer->status() === 404) {
            $disk->delete($this->path($hash));
            $disk->put($this->path($hash).'.none', '');

            return null;
        }

        $body = $answer->body();

        if (! $answer->successful() || $body === '' || strlen($body) > self::MOST_BYTES || ! str_starts_with((string) $answer->header('Content-Type'), 'image/')) {
            // Gravatar's trouble, not the person's: the copy Teme holds stays in use (issue 1586).
            return $disk->exists($this->path($hash)) ? $disk->get($this->path($hash)) : null;
        }

        $disk->delete($this->path($hash).'.none');
        $disk->put($this->path($hash), $body);

        return $body;
    }

    /** Where a hash's copy is kept on the private disk. */
    private function path(string $hash): string
    {
        return 'gravatar/'.$hash;
    }

    private function fresh(string $path): bool
    {
        $disk = Storage::disk('local');

        return $disk->exists($path) && now()->getTimestamp() - $disk->lastModified($path) < self::KEEP_SECONDS;
    }
}

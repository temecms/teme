<?php

/**
 * Readies the 400 page of a request that named another host than the site's
 * (issue 1747): notes the name, links the page to the site's own address,
 * and loads its styles from the address that was asked, since a link built
 * from the refused name has no host in it.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Standalone;

use App\Domain\Deployment\Health\RefusedHosts;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Throwable;

final class RefusedHostPage
{
    /**
     * Does nothing for any other bad request.
     */
    public static function prepare(Throwable $exception): void
    {
        $host = RefusedHosts::named($exception->getPrevious());

        if ($host === null) {
            return;
        }

        app(RefusedHosts::class)->note($host);

        $address = (string) config('app.url');
        URL::forceRootUrl($address);
        URL::forceScheme((string) (parse_url($address, PHP_URL_SCHEME) ?: 'https'));
        Vite::createAssetPathsUsing(fn (string $path): string => '/'.ltrim($path, '/'));
    }
}

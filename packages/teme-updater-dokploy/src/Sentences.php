<?php

/**
 * Teme's own sentences for the Dokploy drivers' refusals.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\UpdaterDokploy;

use Illuminate\Http\Client\Response;
use Teme\Contracts\Updates\PlatformRefused;

final class Sentences
{
    /** The sentence when Teme holds no Dokploy API key. */
    public const string NO_KEY = 'Teme has no Dokploy API key. Paste one in Settings › Updates.';

    /** The refusal when Teme holds no Dokploy API key. */
    public static function noKey(): PlatformRefused
    {
        return new PlatformRefused(self::NO_KEY);
    }

    /**
     * Returns whether a 401 or 403 is Dokploy's own refusal of the key. Its API answers a JSON object with a message:
     * {"message":"Unauthorized"} when the key is refused before any route runs, and {"message":…,"code":"UNAUTHORIZED"
     * or "FORBIDDEN"} from inside a route. An HTML page, an empty body or JSON without a message came from something
     * else.
     */
    public static function isDokploysRefusal(Response $response): bool
    {
        $json = $response->json();

        return is_array($json) && is_string($json['message'] ?? null) && (! isset($json['code']) || in_array($json['code'], ['UNAUTHORIZED', 'FORBIDDEN'], true));
    }

    /**
     * The refusal for a 401 or 403 that did not come from Dokploy: a proxy, a firewall or Cloudflare in front of it.
     * Built from the status and the headers' names alone, never from the body.
     */
    public static function blocked(Response $response): PlatformRefused
    {
        $status = $response->status();

        if ($response->hasHeader('cf-ray') || strtolower($response->header('server')) === 'cloudflare') {
            return new PlatformRefused(__('Cloudflare answered :status before the request reached Dokploy, so this isn’t the API key. Let Teme’s server through Cloudflare, or set TEME_DOKPLOY_URL to an address that skips it.', ['status' => $status]));
        }

        return new PlatformRefused(__('Something in front of Dokploy, such as a proxy or firewall, answered :status, not Dokploy, so this isn’t the API key. Let Teme’s server through it, or set TEME_DOKPLOY_URL to an address that skips it.', ['status' => $status]));
    }
}

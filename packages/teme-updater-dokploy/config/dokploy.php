<?php

/**
 * What the Dokploy drivers read, merged under `teme.updater.dokploy` so every site's environment keeps working.
 *
 * Dokploy's API key is not here: it is Settings › Updates' secret, or TEME_DOKPLOY_TOKEN on the server, read when
 * the drivers call Dokploy and never kept in configuration. The drivers find a Compose service by app_name, unless
 * the server names compose_id. They replace the service's compose file only with the Dokploy template's current one,
 * and only when compose_hashes_url lists the service's file as released.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

return [
    'url' => env('TEME_DOKPLOY_URL') ?: 'http://dokploy:3000', // @phpstan-ignore larastan.noEnvCallsOutsideOfConfig (this is a package's own config file)
    'compose_id' => env('TEME_DOKPLOY_COMPOSE_ID'), // @phpstan-ignore larastan.noEnvCallsOutsideOfConfig (this is a package's own config file)
    'app_name' => env('TEME_DOKPLOY_APP_NAME'), // @phpstan-ignore larastan.noEnvCallsOutsideOfConfig (this is a package's own config file)
    'compose_hashes_url' => env('TEME_DOKPLOY_COMPOSE_HASHES_URL') ?: 'https://raw.githubusercontent.com/temecms/temecms-for-dokploy/main/compose-hashes.json', // @phpstan-ignore larastan.noEnvCallsOutsideOfConfig (this is a package's own config file)
];

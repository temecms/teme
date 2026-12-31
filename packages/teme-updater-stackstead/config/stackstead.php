<?php

/**
 * What the Stackstead driver reads, merged under `teme.updater.stackstead`: the address of the Stackstead panel, with
 * no default. The deploy token is not here: it is Settings › Updates' secret, or TEME_STACKSTEAD_TOKEN on the server,
 * read when the driver calls Stackstead and never kept in configuration.
 *
 * @package Teme
 * @since   1.13.0
 * @license MIT
 */

declare(strict_types=1);

return [
    'url' => env('TEME_STACKSTEAD_URL'), // @phpstan-ignore larastan.noEnvCallsOutsideOfConfig (this is a package's own config file)
];

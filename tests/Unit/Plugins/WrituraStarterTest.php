<?php

/**
 * Tests that the Writura starter under docs/examples is a plugin Teme accepts: its
 * manifest passes the validator, and its plugin class is the one the manifest names.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\ManifestValidator;

it('accepts the Writura starter manifest', function (): void {
    config(['teme.version' => '1.21.0']);

    $path = base_path('docs/examples/plugins/writura-starter');
    $manifest = json_decode((string) file_get_contents($path.'/teme-plugin.json'), true, 512, JSON_THROW_ON_ERROR);
    $composer = ['autoload' => ['psr-4' => ['KraftySprouts\\Writura\\' => 'src/']]];

    expect(app(ManifestValidator::class)->errors($manifest, $path, $composer))->toBe([]);
});

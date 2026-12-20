<?php

declare(strict_types=1);

/**
 * Returns the Composer version the application offers plugin and theme authors.
 * Release tooling reads the same version before Composer is installed.
 */
function pluginKitVersion(string $root): string
{
    $file = $root.'/composer.json';
    $composer = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

    foreach ($composer['repositories'] ?? [] as $repository) {
        if (($repository['url'] ?? null) !== 'packages/teme-contracts') {
            continue;
        }

        $version = $repository['options']['versions']['teme/contracts'] ?? null;

        if (is_string($version) && preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/D', $version) === 1) {
            return $version;
        }

        break;
    }

    throw new RuntimeException('Set the plugin kit version in composer.json, under the packages/teme-contracts repository’s options.versions.');
}

<?php

/**
 * The change that made the plugins and themes that run now (issue 1751): the finished request that built
 * the extensions folder's current release, and what it changed, read from that release and the one it was
 * built from. Undoing it goes back to that one. It reads files as data and runs nothing.
 *
 * @package Teme
 * @since   4.9.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Queries;

use App\Domain\Extensions\ExtensionAction;
use App\Domain\Extensions\RequestStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class LastExtensionChange
{
    /**
     * The release the one with this ID was built from, or null when no request here built it, it was the
     * first, or Teme rebuilt it for a new version, which nothing goes back from.
     */
    public function builtFrom(string $release): ?string
    {
        $from = $this->request($release)?->from_release;

        return is_string($from) && $from !== '' ? $from : null;
    }

    /**
     * What undoing it would undo, or null when there is nothing to go back to.
     *
     * @return array{kind: string, action: string, package: string, label: string, version: ?string, before: ?string, at: string}|null
     */
    public function in(string $root, string $release): ?array
    {
        $request = $this->request($release);
        $from = $this->builtFrom($release);

        if ($request === null || $from === null || ! is_dir("{$root}/releases/{$from}")) {
            return null;
        }

        $package = (string) $request->package;
        $now = self::package("{$root}/releases/{$release}", $package);
        $then = self::package("{$root}/releases/{$from}", $package);

        return [
            'kind' => (string) $request->kind,
            'action' => (string) $request->action,
            'package' => $package,
            'label' => $now['label'] ?? $then['label'] ?? $package,
            'version' => $now['version'] ?? null,
            'before' => $then['version'] ?? null,
            'at' => CarbonImmutable::parse((string) $request->finished_at)->toIso8601String(),
        ];
    }

    private function request(string $release): ?object
    {
        $built = DB::table('extension_requests')
            ->where('to_release', $release)
            ->where('status', RequestStatus::Done->value)
            ->where('action', '!=', ExtensionAction::Rollback->value)
            ->orderByDesc('finished_at')
            ->first(['action', 'kind', 'package', 'from_release', 'finished_at']);

        return $built === null || $built->action === ExtensionAction::Rebuild->value ? null : $built;
    }

    /**
     * One package of a release: its version, and the name its own manifest gives it.
     *
     * @return array{version: string, label: string}|null
     */
    private static function package(string $release, string $name): ?array
    {
        $installed = self::json("{$release}/vendor/composer/installed.json");

        foreach (is_array($installed['packages'] ?? null) ? $installed['packages'] : [] as $package) {
            if (! is_array($package) || ($package['name'] ?? null) !== $name) {
                continue;
            }

            $plugin = self::json("{$release}/vendor/{$name}/teme-plugin.json")['label'] ?? null;
            $theme = self::json("{$release}/vendor/{$name}/teme-theme.json")['name'] ?? null;
            $label = is_string($plugin) && $plugin !== '' ? $plugin : $theme;

            return [
                'version' => ltrim(is_string($package['version'] ?? null) ? $package['version'] : '', 'v'),
                'label' => is_string($label) && $label !== '' ? $label : $name,
            ];
        }

        return null;
    }

    /**
     * @return array<mixed>
     */
    private static function json(string $file): array
    {
        $decoded = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($decoded) ? $decoded : [];
    }
}

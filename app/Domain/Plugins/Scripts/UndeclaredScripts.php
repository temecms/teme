<?php

/**
 * Plugins that write `<script src>` straight into their markup on a public page instead of declaring
 * the script under contributes.scripts, so Teme can't tell where it is needed. Each is recorded as a
 * fault once per plugin and version, as the scripts' size is, and the Plugins screen warns on its row.
 * It never stops the plugin or its markup (docs/guides/developers/plugins/scripts.md).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Scripts;

use App\Domain\Hooks\ListenerFaults;
use App\Domain\Plugins\FoundPlugin;
use App\Domain\Plugins\PluginRegistry;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

final readonly class UndeclaredScripts
{
    public function __construct(
        private PluginRegistry $registry,
        private ListenerFaults $faults,
    ) {}

    /**
     * Records the plugin's fault, once for its version, when its cleaned markup still carries a script
     * loaded from an address other than one of the plugin's own declared scripts.
     *
     * @param  string  $code  the plugin's code
     * @param  string  $html  the markup as cleaned, as the page draws it
     */
    public function check(string $code, string $html): void
    {
        if (stripos($html, '<script') === false || ! $this->carriesScript($code, $html)) {
            return;
        }

        $plugin = $this->plugin($code);

        if ($plugin === null) {
            return;
        }

        if (Cache::add(self::key($plugin->name, $plugin->manifest?->version() ?? ''), true)) {
            $this->faults->record($plugin->name, 'scripts#undeclared', self::class, new InvalidArgumentException('It writes <script src> into its markup without declaring the script under contributes.scripts.'));
        }
    }

    /**
     * Whether this version of the plugin was found writing an undeclared script into a page.
     */
    public static function seen(string $name, string $version): bool
    {
        return Cache::has(self::key($name, $version));
    }

    private static function key(string $name, string $version): string
    {
        return 'plugin-scripts-undeclared:'.$name.':'.$version;
    }

    /**
     * Whether the markup has a script with an address that isn't core's own for the plugin's declared scripts.
     */
    private function carriesScript(string $code, string $html): bool
    {
        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html, LIBXML_NOERROR, 'UTF-8');
        $own = route('teme.plugins.scripts', ['code' => $code, 'file' => 'x'], false);
        $own = substr($own, 0, -1);

        foreach ($document->querySelectorAll('script[src]') as $script) {
            $path = (string) parse_url(trim((string) $script->getAttribute('src')), PHP_URL_PATH);

            if (! str_starts_with($path, $own)) {
                return true;
            }
        }

        return false;
    }

    private function plugin(string $code): ?FoundPlugin
    {
        foreach ($this->registry->all() as $plugin) {
            if ($plugin->code === $code) {
                return $plugin;
            }
        }

        return null;
    }
}

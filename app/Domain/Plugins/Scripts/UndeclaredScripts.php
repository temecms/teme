<?php

/**
 * Plugins that write `<script src>` straight into their markup on a public page instead of declaring
 * the script under contributes.scripts, so Teme can't tell where it is needed. A finding is noted while
 * the page is drawn and kept on the plugin's row after the page is sent, once per plugin version, by
 * RecordUndeclaredScripts; the Plugins screen then warns on that row. It never stops the plugin or its
 * markup (docs/guides/developers/plugins/scripts.md). Scoped to a request.
 *
 * @package Teme
 * @since   1.16.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Scripts;

use App\Domain\Hooks\ListenerFaults;
use App\Domain\Plugins\FoundPlugin;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\Input\RecordUndeclaredScriptsInput;
use App\Domain\Plugins\Operations\RecordUndeclaredScripts;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use Dom\HTMLDocument;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

final class UndeclaredScripts
{
    /** The key the finding is kept under among the plugin's faults. */
    public const string FAULT = 'scripts#undeclared';

    /** What the kept fault says, for whoever reads the plugin's faults. */
    public const string MESSAGE = 'It writes <script src> into its markup without declaring the script under contributes.scripts.';

    /** @var array<string, array{name: string, version: string}> the plugins found on this page, by name and version */
    private array $found = [];

    public function __construct(
        private readonly PluginRegistry $registry,
        private readonly PluginRecords $records,
        private readonly ListenerFaults $faults,
    ) {}

    /**
     * Notes the plugin, while the page is drawn, when its cleaned markup still carries a script loaded
     * from an address other than one of its own declared scripts, unless its enabled row keeps this
     * version's finding already. Nothing is written here.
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
        $version = $plugin?->manifest?->version();
        $record = $plugin === null ? null : $this->enabledRecord($plugin->name);

        // The enabled rows are read for every page already, so knowing it is kept costs nothing more.
        if ($plugin === null || $version === null || $record === null || self::recordedIn($record->faults, $version)) {
            return;
        }

        $this->found[$plugin->name.':'.$version] = ['name' => $plugin->name, 'version' => $version];
    }

    /**
     * Whether this request's drawing found this version of the plugin writing an undeclared script.
     */
    public function foundNow(string $name, string $version): bool
    {
        return isset($this->found[$name.':'.$version]);
    }

    /**
     * Keeps what this page found, after it was sent. RecordUndeclaredScripts reads the row under its
     * lock and writes only when this version isn't kept there yet.
     */
    public function record(): void
    {
        $found = $this->found;

        foreach ($found as $finding) {
            try {
                if (app(RecordUndeclaredScripts::class)->execute(new RecordUndeclaredScriptsInput($finding['name'], $finding['version'])) === true) {
                    $this->faults->record($finding['name'], self::FAULT, self::class, new InvalidArgumentException(self::MESSAGE));
                }
            } catch (AuthorizationException) {
                continue;
            }
        }

        $this->found = [];
    }

    /**
     * Whether a plugin's kept faults hold the finding for this version.
     *
     * @param  array<array-key, mixed>  $faults
     */
    public static function recordedIn(array $faults, string $version): bool
    {
        $kept = $faults[self::FAULT] ?? null;

        return is_array($kept) && ($kept['version'] ?? null) === $version;
    }

    /**
     * Whether the markup has a script with an address that isn't core's own for the plugin's declared scripts.
     */
    private function carriesScript(string $code, string $html): bool
    {
        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html, LIBXML_NOERROR, 'UTF-8');
        $own = substr(route('teme.plugins.scripts', ['code' => $code, 'file' => 'x'], false), 0, -1);

        foreach ($document->querySelectorAll('script[src]') as $script) {
            $path = (string) parse_url(trim((string) $script->getAttribute('src')), PHP_URL_PATH);

            if (! str_starts_with($path, $own)) {
                return true;
            }
        }

        return false;
    }

    private function enabledRecord(string $name): ?PluginRecord
    {
        foreach ($this->records->enabled() as $record) {
            if ($record->name === $name) {
                return $record;
            }
        }

        return null;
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

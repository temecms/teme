<?php

/**
 * Plugins that write `<script src>` straight into their markup on a public page instead of declaring
 * the script under contributes.scripts, so Teme can't tell where it is needed. From developer kit 2.0.0
 * such a script is taken out of the page (issue 820), unless it comes from a website a person allowed
 * for the plugin, as an ad's does. One from the site's own address is a finding: it is noted while the page is drawn and kept on the plugin's
 * row after the page is sent, once per plugin version, by RecordUndeclaredScripts; the Plugins screen
 * then warns on that row. A plugin written for kit 1 keeps its script and gets the warning alone
 * (docs/guides/developers/plugins/scripts.md). Scoped to a request.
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
use App\Domain\Updates\TemeVersion;
use Dom\Element;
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
     * The markup without the scripts the plugin didn't declare: those loaded from an address that is
     * neither one of its own declared scripts nor on a website allowed for it. The plugin is noted for
     * one from the site's own address, while the page is drawn, unless its enabled row keeps this
     * version's finding already. Nothing is written here. A plugin written for kit 1 gets its markup
     * back as it came.
     *
     * @param  string  $code  the plugin's code
     * @param  string  $html  the markup as cleaned
     * @param  list<string>  $allowed  the origins its scripts may load from, as the page's policy lists them
     */
    public function without(string $code, string $html, array $allowed): string
    {
        if (stripos($html, '<script') === false) {
            return $html;
        }

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html, LIBXML_NOERROR, 'UTF-8');
        $undeclared = $this->undeclared($document, $code, $allowed);

        if ($undeclared === []) {
            return $html;
        }

        $plugin = $this->plugin($code);

        // One from another website waits for a person's yes, which the Plugins screen asks for: no fault of the plugin's.
        if (array_any($undeclared, fn (Element $script): bool => ! is_string(parse_url(trim((string) $script->getAttribute('src')), PHP_URL_HOST)))) {
            $this->note($plugin);
        }

        if ($document->body === null || TemeVersion::namesKitOne($plugin?->manifest?->teme() ?? '')) {
            return $html;
        }

        foreach ($undeclared as $script) {
            $script->remove();
        }

        $kept = '';

        foreach ($document->body->childNodes as $child) {
            $kept .= $document->saveHtml($child);
        }

        return $kept;
    }

    private function note(?FoundPlugin $plugin): void
    {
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
     * The scripts whose address is neither core's own for the plugin's declared scripts nor on an allowed website.
     *
     * @param  list<string>  $allowed
     *
     * @return list<Element>
     */
    private function undeclared(HTMLDocument $document, string $code, array $allowed): array
    {
        $own = substr(route('teme.plugins.scripts', ['code' => $code, 'file' => 'x'], false), 0, -1);
        $undeclared = [];

        foreach ($document->querySelectorAll('script[src]') as $script) {
            $address = parse_url(trim((string) $script->getAttribute('src')));
            $address = is_array($address) ? $address : [];
            $host = isset($address['host']) ? strtolower($address['host']).(isset($address['port']) ? ':'.$address['port'] : '') : null;

            if ($host === null ? ! str_starts_with($address['path'] ?? '', $own) : ! in_array('https://'.$host, $allowed, true)) {
                $undeclared[] = $script;
            }
        }

        return $undeclared;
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

<?php

/**
 * The security headers every public page carries because enabled plugins
 * asked for them (contributes.pageHeaders): each plugin's value is read from
 * the select setting it names, so the administrator sees and changes it in
 * the plugin's settings. Two plugins asking for one header get the stricter
 * value by a fixed order, and a value weaker than the one core's web server
 * sends anyway is never used, so a plugin can't weaken what core sets.
 * content-security-policy is never here: it stays core's.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Headers;

use App\Domain\Plugins\Headers\DeclaredPageHeaders;
use App\Domain\Plugins\Headers\HeaderGrammar;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Settings\SettingsRegistry;
use Teme\Contracts\Plugins\Capability;
use Teme\Contracts\Settings\SettingsReader;

final readonly class SiteHeaders
{
    /** What core's web server sends with every page when PHP sent none: a plugin may only make these stricter. */
    public const array CORE = [
        'x-frame-options' => 'SAMEORIGIN',
        'x-content-type-options' => 'nosniff',
        'referrer-policy' => 'strict-origin-when-cross-origin',
    ];

    public function __construct(
        private PluginRecords $records,
        private PluginRegistry $registry,
        private SettingsRegistry $settings,
        private SettingsReader $reader,
    ) {}

    /**
     * The headers the enabled plugins ask for, name to value, each name lower case; none when no plugin
     * that agreed to pages.headers declares any. A value that is not in its header's grammar is left out.
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        return $this->collected()['headers'];
    }

    /**
     * The labels of the plugins whose headers are in effect, in name order; none when no plugin adds one.
     *
     * @return list<string>
     */
    public function plugins(): array
    {
        return $this->collected()['plugins'];
    }

    /**
     * @return array{headers: array<string, string>, plugins: list<string>}
     */
    private function collected(): array
    {
        $headers = [];
        $plugins = [];

        foreach ($this->records->enabled() as $record) {
            $consent = (array) $record->consent;
            $granted = array_values(array_filter((array) ($consent['capabilities'] ?? []), is_string(...)));
            $manifest = $this->registry->all()[(string) $record->name]->manifest ?? null;

            if ($manifest === null || ! in_array(Capability::PagesHeaders->value, $granted, true)) {
                continue;
            }

            $values = $this->values($manifest->code(), $manifest->contributes());

            foreach (DeclaredPageHeaders::entries($manifest->contributes()) as $entry) {
                $value = is_string($values[$entry['setting']] ?? null) ? HeaderGrammar::normal($entry['name'], $values[$entry['setting']]) : null;

                if ($value === null) {
                    continue;
                }

                $headers[$entry['name']] = isset($headers[$entry['name']]) ? HeaderGrammar::stricter($entry['name'], $headers[$entry['name']], $value) : $value;
                $plugins[(string) $record->name] = $manifest->label();
            }
        }

        foreach (self::CORE as $name => $floor) {
            if (isset($headers[$name])) {
                $headers[$name] = HeaderGrammar::stricter($name, $headers[$name], $floor);
            }
        }

        ksort($headers);
        ksort($plugins);

        return ['headers' => $headers, 'plugins' => array_values($plugins)];
    }

    /**
     * Whether any enabled plugin's headers are in effect, so pages that carry them are never web-server files.
     */
    public function any(): bool
    {
        return $this->all() !== [];
    }

    /**
     * The plugin's settings as they stand: read through the settings once its group is registered,
     * otherwise its declared defaults under what was saved.
     *
     * @param  array<string, mixed>  $contributes
     *
     * @return array<string, mixed>
     */
    private function values(string $code, array $contributes): array
    {
        $group = 'plugin.'.$code;

        if ($this->settings->find($group) !== null) {
            return $this->reader->group($group);
        }

        $values = [];

        foreach (is_array($contributes['settings'] ?? null) ? $contributes['settings'] : [] as $setting) {
            if (is_array($setting) && is_string($setting['key'] ?? null)) {
                $values[$setting['key']] = $setting['default'] ?? null;
            }
        }

        $stored = SettingsGroupRecord::query()->find($group)?->overrides;

        return [...$values, ...(is_array($stored) ? $stored : [])];
    }
}

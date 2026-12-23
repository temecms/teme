<?php

/**
 * The outside hosts people name in a plugin's records (issue 469): an entry
 * of `hostsFrom` such as `webhook.endpoint` names a record's url field. A
 * host saved there waits until someone who manages plugins agrees to it, and
 * the plugin reaches it from then on, until someone removes it. Kept with
 * the plugin's consent: each host with the record that last named it, and
 * who agreed.
 *
 * @package Teme
 * @since   2.9.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins;

use App\Domain\Plugins\Models\PluginRecord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Notices\NoticeMessage;
use Teme\Contracts\Notices\Notices;

final readonly class RecordHosts
{
    /** The notice that a new host waits, sent to people who manage plugins. */
    public const string NOTICE = 'plugins.host_waiting';

    /** The most hosts kept beside a plugin's consent; past it the oldest that waits is dropped. */
    private const int MOST = 500;

    public function __construct(private PluginRecords $records, private Notices $notices) {}

    /**
     * Returns the url fields of the plugin's records, as `hostsFrom` names
     * them, each with its label.
     *
     * @return array<string, string>
     */
    public static function urlFields(Manifest $manifest): array
    {
        $found = [];
        $area = $manifest->contributes()['area'] ?? null;

        foreach (is_array($area['records'] ?? null) ? $area['records'] : [] as $record) {
            foreach (is_array($record['sections'] ?? null) ? $record['sections'] : [] as $section) {
                foreach (is_array($section['fields'] ?? null) ? $section['fields'] : [] as $field) {
                    if (($field['type'] ?? null) === 'url' && is_string($record['id'] ?? null) && is_string($field['key'] ?? null)) {
                        $found[$record['id'].'.'.$field['key']] = is_string($field['label'] ?? null) ? $field['label'] : $field['key'];
                    }
                }
            }
        }

        return $found;
    }

    /**
     * Returns the hosts a record's values name, in the fields a person agreed
     * the plugin takes hosts from.
     *
     * @param  array<string, mixed>  $consent
     * @param  array<string, mixed>  $values
     *
     * @return list<string>
     */
    public static function in(array $consent, Manifest $manifest, string $record, array $values): array
    {
        $prefix = $record.'.';
        $fields = array_filter(Consent::hostsFrom($consent, $manifest), fn (string $entry): bool => str_starts_with($entry, $prefix));

        $hosts = SettingHosts::hostsIn($values, array_values(array_map(fn (string $entry): string => substr($entry, strlen($prefix)), $fields)));

        // A host its manifest's agreed hosts cover is reachable already.
        return array_values(array_filter($hosts, fn (string $host): bool => ! HostPattern::anyCovers(Consent::hosts($consent, $manifest), $host)));
    }

    /**
     * Returns each url field of a record's form that names a host no one
     * agreed to yet, with that host.
     *
     * @param  array<string, mixed>  $values
     *
     * @return array<string, string>
     */
    public function waitingIn(string $name, Manifest $manifest, string $record, array $values): array
    {
        $consent = PluginRecord::query()->where('name', $name)->first()->consent ?? [];
        $agreed = self::agreed($consent);
        $waiting = [];

        foreach ($values as $key => $value) {
            foreach (array_diff(self::in($consent, $manifest, $record, [$key => $value]), $agreed) as $host) {
                $waiting[$key] = $host;
            }
        }

        return $waiting;
    }

    /**
     * Returns the hosts an enabled plugin may reach or asks to reach because
     * people named them, for its details: waiting ones first, then agreed
     * ones, then those its settings name now. Null when it takes none.
     *
     * @return list<array{host: string, waiting: bool, by: string|null, at: string|null, title: string, setting: bool}>|null
     */
    public function listed(PluginRecord $plugin, Manifest $manifest): ?array
    {
        if (SettingHosts::declared($manifest) === []) {
            return null;
        }

        $rows = [];

        foreach (self::all($plugin->consent) as $row) {
            $rows[] = ['host' => $row['host'], 'waiting' => $row['at'] === null, 'by' => $row['by'], 'at' => $row['at'], 'title' => $row['title'], 'setting' => false];
        }

        $history = is_array($plugin->consent['settingHostsAgreed'] ?? null) ? $plugin->consent['settingHostsAgreed'] : [];

        foreach (array_intersect(app(SettingHosts::class)->current($manifest), (array) ($plugin->consent['settingHosts'] ?? [])) as $host) {
            $agreed = array_find($history, fn (mixed $one): bool => is_array($one) && in_array($host, (array) ($one['hosts'] ?? []), true));
            $rows[] = ['host' => $host, 'waiting' => false, 'by' => isset($agreed['by']) ? (int) $agreed['by'] : null, 'at' => isset($agreed['at']) ? (string) $agreed['at'] : null, 'title' => '', 'setting' => true];
        }

        $names = User::query()->whereKey(array_values(array_unique(array_filter(array_column($rows, 'by')))))->pluck('name', 'id');

        return array_map(fn (array $row): array => [...$row, 'by' => $row['by'] === null ? null : ($names[$row['by']] ?? null)], $rows);
    }

    /**
     * Returns every host kept, waiting ones first: where it was named, and
     * who agreed and when, or null for one that waits.
     *
     * @param  array<string, mixed>  $consent
     *
     * @return list<array{host: string, title: string, by: int|null, at: string|null}>
     */
    public static function all(array $consent): array
    {
        $rows = [];

        foreach (is_array($consent['recordHosts'] ?? null) ? $consent['recordHosts'] : [] as $host => $kept) {
            $rows[] = ['host' => (string) $host, 'title' => (string) ($kept['title'] ?? ''), 'by' => isset($kept['by']) ? (int) $kept['by'] : null, 'at' => isset($kept['at']) ? (string) $kept['at'] : null];
        }

        usort($rows, fn (array $a, array $b): int => [$a['at'] !== null, $a['host']] <=> [$b['at'] !== null, $b['host']]);

        return $rows;
    }

    /**
     * Returns the hosts someone agreed to.
     *
     * @param  array<string, mixed>  $consent
     *
     * @return list<string>
     */
    public static function agreed(array $consent): array
    {
        return array_values(array_map(fn (array $row): string => $row['host'], array_filter(self::all($consent), fn (array $row): bool => $row['at'] !== null)));
    }

    /**
     * Keeps the hosts a saved record names, from inside the save, and tells
     * the people who manage plugins of each new one; returns those that wait.
     *
     * @param  list<string>  $hosts
     *
     * @return list<string>
     */
    public function named(PluginRecord $plugin, string $label, string $title, array $hosts, string $actorId): array
    {
        $waiting = [];
        $new = [];

        if ($hosts === []) {
            return [];
        }

        $this->write((string) $plugin->name, function (array $kept) use ($hosts, $title, &$waiting, &$new): array {
            foreach ($hosts as $host) {
                if (! isset($kept[$host])) {
                    $new[] = $host;
                }

                if (! isset($kept[$host]['at'])) {
                    $waiting[] = $host;
                }

                $kept[$host] = [...($kept[$host] ?? []), 'title' => mb_substr($title, 0, 200)];
            }

            while (count($kept) > self::MOST) {
                $oldest = array_find_key($kept, fn (array $row): bool => ! isset($row['at']));

                if ($oldest === null) {
                    break;
                }

                unset($kept[$oldest]);
            }

            return $kept;
        });

        if ($new !== []) {
            $this->tell($label, $new, $actorId);
        }

        return $waiting;
    }

    /**
     * Marks these hosts as agreed to by this person, now, from inside the Operation.
     *
     * @param  list<string>  $hosts
     */
    public function agree(string $name, array $hosts, int $by): void
    {
        $this->write($name, function (array $kept) use ($hosts, $by): array {
            foreach ($hosts as $host) {
                // A record saved before the plugin took hosts from it names a host not kept yet.
                if (! isset($kept[$host]['at'])) {
                    $kept[$host] = ['title' => $kept[$host]['title'] ?? '', 'by' => $by, 'at' => CarbonImmutable::now()->toIso8601String()];
                }
            }

            return $kept;
        });
    }

    /**
     * Takes back the yes to a host, from inside the Operation: the records
     * keep their address, and it waits again.
     */
    public function remove(string $name, string $host): void
    {
        $this->write($name, function (array $kept) use ($host): array {
            if (isset($kept[$host])) {
                $kept[$host] = ['title' => $kept[$host]['title'] ?? ''];
            }

            return $kept;
        });
    }

    /**
     * @param  callable(array<string, array<string, mixed>>): array<string, array<string, mixed>>  $change
     */
    private function write(string $name, callable $change): void
    {
        $record = PluginRecord::query()->where('name', $name)->lockForUpdate()->firstOrFail();
        $consent = $record->consent;
        $kept = is_array($consent['recordHosts'] ?? null) ? $consent['recordHosts'] : [];
        $next = $change($kept);

        if ($next == $kept) {
            return;
        }

        $record->consent = [...$consent, 'recordHosts' => $next];
        $record->save();

        // A host that only waits changes nothing the plugin may reach, so the workers need not start again.
        if (self::agreed($record->consent) !== self::agreed($consent)) {
            DB::afterCommit(fn () => $this->records->changed());
        }
    }

    /**
     * @param  list<string>  $hosts
     */
    private function tell(string $label, array $hosts, string $actorId): void
    {
        $managers = User::permission(PluginAccess::MANAGE)->whereKeyNot($actorId)->pluck('id')->map(strval(...))->all();

        if ($managers === []) {
            return;
        }

        $this->notices->send(self::NOTICE, $managers, new NoticeMessage(
            subject: __(':plugin asks to reach :hosts', ['plugin' => $label, 'hosts' => implode(', ', $hosts)]),
            lines: [__('Someone saved this address in :plugin. It sends nothing there until someone who manages plugins agrees.', ['plugin' => $label])],
            actionLabel: __('Review the host'),
            actionRoute: 'plugins.index',
            actionParameters: [],
        ));
    }
}

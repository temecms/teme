<?php

/**
 * What the site's database address must look like, and what a DATABASE_URL holds. A host that is really
 * an address, or a URL that can't be read, is named in a sentence that never repeats either, since both carry
 * the password.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Deployment;

use Error;
use Exception;
use Illuminate\Contracts\Config\Repository;
use ReflectionProperty;
use SensitiveParameter;
use Throwable;

final class DatabaseAddress
{
    private const array SCHEMES = ['postgres', 'postgresql', 'pgsql'];

    /** The SSL settings an address may carry as query parameters, which the connection keeps. */
    private const array SSL = ['sslmode', 'sslcert', 'sslkey', 'sslrootcert'];

    /**
     * The test restore's two connections: each one's host variable and its own URL variable.
     *
     * @var array<string, array{string, string}>
     */
    private const array RESTORE_CONNECTIONS = [
        'teme_verify' => ['TEME_VERIFY_DB_HOST', 'TEME_VERIFY_DATABASE_URL'],
        'teme_restore' => ['TEME_RESTORE_DB_HOST', 'TEME_RESTORE_DATABASE_URL'],
    ];

    /**
     * Each thing wrong with the site's own database address, one sentence each; empty when nothing is. These
     * stop a production site from starting.
     *
     * @return list<string>
     */
    public static function problems(Repository $config): array
    {
        $problems = [];
        $host = $config->get('database.connections.pgsql.host');
        $url = $config->get('database.connections.pgsql.url');

        if (self::looksLikeAddress($host)) {
            $problems[] = 'DB_HOST holds an address, not a host name. Set DB_HOST to the server\'s name alone, such as db.internal, and give the rest in DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD, or give the whole address as DATABASE_URL.';
        }

        if (is_string($url) && $url !== '' && self::parts($url) === null) {
            $problems[] = 'DATABASE_URL isn\'t a PostgreSQL address Teme can read. Write it as postgresql://user:password@host:5432/database, with any special character in the password written as %XX.';
        }

        return $problems;
    }

    /**
     * What is wrong with the settings that are the test restore's own: a host variable of its own that holds an
     * address, or an address of its own that can't be read. A connection that only inherits DB_HOST adds nothing,
     * since DB_HOST's own sentence says it. The doctor reports these; they never stop the site.
     *
     * @return list<string>
     */
    public static function restoreProblems(Repository $config): array
    {
        $problems = [];

        foreach (array_keys(self::RESTORE_CONNECTIONS) as $connection) {
            $problems = [...$problems, ...self::problemsOf($config, $connection)];
        }

        return $problems;
    }

    /**
     * What is wrong with one test restore connection's own settings, as restoreProblems() words it.
     *
     * @return list<string>
     */
    public static function problemsOf(Repository $config, string $connection): array
    {
        [$hostVariable, $urlVariable] = self::RESTORE_CONNECTIONS[$connection];
        $problems = [];

        if ($config->get("database.connections.{$connection}.host_is_address") === true) {
            $problems[] = "{$hostVariable} holds an address, not a host name. Set {$hostVariable} to the server's name alone, or give the whole address as {$urlVariable}.";
        }

        if ($config->get("database.connections.{$connection}.address_unreadable") === true) {
            $problems[] = "{$urlVariable} isn't a PostgreSQL address Teme can read. Write it as postgresql://user:password@host:5432/database, with any special character in the password written as %XX.";
        }

        return $problems;
    }

    /**
     * Whether a host setting holds an address (a scheme, a login, a query or a path) instead of a name.
     */
    public static function looksLikeAddress(#[SensitiveParameter] mixed $host): bool
    {
        return is_string($host) && preg_match('~://|@|\?|^[^/]+/~', $host) === 1;
    }

    /** The shortest configured password replaced wherever it appears: shorter ones (postgres, password) are ordinary words; inside an address they are still hidden. */
    private const int SHORTEST_HIDDEN = 12;

    /**
     * The words with every password inside an address hidden as ***, whether the address has its scheme
     * (postgresql://user:password@host) or not (user:password@host), up to the address's last @ so a password
     * holding @ or / is hidden whole, and every configured database password of SHORTEST_HIDDEN characters or
     * more wherever it appears: for any database error that is printed, logged or stored.
     */
    public static function masked(string $words): string
    {
        $words = preg_replace('~([a-z][a-z0-9+.-]*://[^\s:/@"\']*:)[^\s"\']*(@)~i', '$1***$2', $words) ?? $words;
        $words = preg_replace('~((?<![a-z0-9+.-]://)(?<=^|[\s"\'(,=])[^\s:/@"\'\[\]]+:)(?!//)[^\s"\']+(@)~i', '$1***$2', $words) ?? $words;

        if (function_exists('app') && app()->bound('config')) {
            foreach ((array) config('database.connections') as $connection) {
                $password = is_array($connection) ? ($connection['password'] ?? null) : null;

                if (is_string($password) && mb_strlen($password) >= self::SHORTEST_HIDDEN) {
                    $words = str_replace($password, '***', $words);
                }
            }
        }

        return $words;
    }

    /**
     * Hides the passwords in an exception's message, and in each exception it carries, in place: whatever then
     * reports, logs, prints or stores it has only the hidden words.
     */
    public static function hide(Throwable $exception): void
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            $hidden = self::masked($current->getMessage());

            if ($hidden !== $current->getMessage()) {
                // An Error (a TypeError, say) keeps its message on Error, not Exception.
                (new ReflectionProperty($current instanceof Error ? Error::class : Exception::class, 'message'))->setValue($current, $hidden);
            }
        }
    }

    /**
     * Only the settings an address holds, none empty, port included only when written; nothing when it can't be
     * read or isn't given. For a configuration to fall back from one source to the next, field by field. An
     * address with no database name is read: the connection then names its own.
     *
     * @return array{host?: string, port?: string, database?: string, username?: string, password?: string, sslmode?: string, sslcert?: string, sslkey?: string, sslrootcert?: string}
     */
    public static function known(#[SensitiveParameter] mixed $url): array
    {
        $parts = is_string($url) && $url !== '' ? self::read($url, false) : null;

        return array_filter($parts ?? [], fn (string $value): bool => $value !== '');
    }

    /**
     * Whether a setting gives an address that can't be read.
     */
    public static function unreadable(#[SensitiveParameter] mixed $url): bool
    {
        return is_string($url) && $url !== '' && self::read($url, false) === null;
    }

    /**
     * The connection settings a PostgreSQL address holds, decoded, or null when it isn't one Teme can read.
     *
     * @return array{host: string, port: string, database: string, username: string, password: string}|null
     */
    public static function parts(#[SensitiveParameter] string $url): ?array
    {
        $parts = self::read($url, true);

        if ($parts === null) {
            return null;
        }

        return [
            'host' => $parts['host'],
            'port' => $parts['port'] === '' ? '5432' : $parts['port'],
            'database' => $parts['database'],
            'username' => $parts['username'],
            'password' => $parts['password'],
        ];
    }

    /**
     * @return array{host: string, port: string, database: string, username: string, password: string, sslmode: string, sslcert: string, sslkey: string, sslrootcert: string}|null
     */
    private static function read(#[SensitiveParameter] string $url, bool $needsDatabase): ?array
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! in_array(strtolower((string) ($parts['scheme'] ?? '')), self::SCHEMES, true)) {
            return null;
        }

        $host = (string) ($parts['host'] ?? '');
        $database = rawurldecode(ltrim((string) ($parts['path'] ?? ''), '/'));

        if ($host === '' || ($needsDatabase && $database === '') || str_contains($database, '/')) {
            return null;
        }

        parse_str((string) ($parts['query'] ?? ''), $query);

        $read = [
            'host' => trim($host, '[]'),
            'port' => isset($parts['port']) ? (string) $parts['port'] : '',
            'database' => $database,
            'username' => rawurldecode((string) ($parts['user'] ?? '')),
            'password' => rawurldecode((string) ($parts['pass'] ?? '')),
        ];

        foreach (self::SSL as $name) {
            $read[$name] = is_string($query[$name] ?? null) ? $query[$name] : '';
        }

        return $read;
    }
}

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

use Illuminate\Contracts\Config\Repository;
use SensitiveParameter;

final class DatabaseAddress
{
    private const array SCHEMES = ['postgres', 'postgresql', 'pgsql'];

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
     * Each thing wrong with the database connection's address, one sentence each; empty when nothing is.
     *
     * @return list<string>
     */
    public static function problems(Repository $config): array
    {
        $problems = [];
        $host = $config->get('database.connections.pgsql.host');
        $url = $config->get('database.connections.pgsql.url');

        if (is_string($host) && preg_match('~://|@|\?|^[^/]+/~', $host) === 1) {
            $problems[] = 'DB_HOST holds an address, not a host name. Set DB_HOST to the server\'s name alone, such as db.internal, and give the rest in DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD, or give the whole address as DATABASE_URL.';
        }

        if (is_string($url) && $url !== '' && self::parts($url) === null) {
            $problems[] = 'DATABASE_URL isn\'t a PostgreSQL address Teme can read. Write it as postgresql://user:password@host:5432/database, with any special character in the password written as %XX.';
        }

        foreach (self::RESTORE_CONNECTIONS as $connection => [$hostVariable, $urlVariable]) {
            $host = $config->get("database.connections.{$connection}.host");
            $own = $config->get("database.connections.{$connection}.teme_url");

            if (is_string($host) && preg_match('~://|@|\?|^[^/]+/~', $host) === 1) {
                $problems[] = "{$hostVariable} holds an address, not a host name. Set {$hostVariable} to the server's name alone, or give the whole address as {$urlVariable}.";
            }

            if (is_string($own) && $own !== '' && self::parts($own) === null) {
                $problems[] = "{$urlVariable} isn't a PostgreSQL address Teme can read. Write it as postgresql://user:password@host:5432/database, with any special character in the password written as %XX.";
            }
        }

        return $problems;
    }

    /**
     * The words with every password inside an address (scheme://user:password@host) replaced by ***, for any
     * database error that is printed or logged.
     */
    public static function masked(string $words): string
    {
        return preg_replace('~([a-z][a-z0-9+.-]*://[^\s:/@"\']*:)[^\s@"\']*(@)~i', '$1***$2', $words) ?? $words;
    }

    /**
     * Only the settings an address holds, none empty; nothing when it can't be read or isn't given. For a
     * configuration to fall back from one source to the next, field by field.
     *
     * @return array{host?: string, port?: string, database?: string, username?: string, password?: string}
     */
    public static function known(#[SensitiveParameter] mixed $url): array
    {
        $parts = is_string($url) && $url !== '' ? self::parts($url) : null;

        return array_filter($parts ?? [], fn (string $value): bool => $value !== '');
    }

    /**
     * The connection settings a PostgreSQL address holds, decoded, or null when it isn't one Teme can read.
     *
     * @return array{host: string, port: string, database: string, username: string, password: string}|null
     */
    public static function parts(#[SensitiveParameter] string $url): ?array
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! in_array(strtolower((string) ($parts['scheme'] ?? '')), self::SCHEMES, true)) {
            return null;
        }

        $host = (string) ($parts['host'] ?? '');
        $database = rawurldecode(ltrim((string) ($parts['path'] ?? ''), '/'));

        if ($host === '' || $database === '' || str_contains($database, '/')) {
            return null;
        }

        return [
            'host' => trim($host, '[]'),
            'port' => (string) ($parts['port'] ?? '5432'),
            'database' => $database,
            'username' => rawurldecode((string) ($parts['user'] ?? '')),
            'password' => rawurldecode((string) ($parts['pass'] ?? '')),
        ];
    }
}

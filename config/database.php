<?php

/**
 * The PostgreSQL connections Teme uses, and the Redis connections beside them.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Deployment\DatabaseAddress;
use Illuminate\Support\Str;
use Pdo\Mysql;

// The site's database address as one URL, when the host gives it that way. The test restore's two connections
// take their server (and, for the spare database, their login) from it, with a database of their own.
$siteUrl = DatabaseAddress::known(env('DB_URL', env('DATABASE_URL')));
$verifyUrl = DatabaseAddress::known(env('TEME_VERIFY_DATABASE_URL'));
$restoreUrl = DatabaseAddress::known(env('TEME_RESTORE_DATABASE_URL'));

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for database operations. This is
    | the connection which will be utilized unless another connection
    | is explicitly specified when you execute a query / statement.
    |
    */

    'default' => env('DB_CONNECTION', 'sqlite'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Below are all of the database connections defined for your application.
    | An example configuration is provided for each database system which
    | is supported by Laravel. You're free to add / remove connections.
    |
    */

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            'busy_timeout' => null,
            'journal_mode' => null,
            'synchronous' => null,
            'transaction_mode' => 'DEFERRED',
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                (PHP_VERSION_ID >= 80500 ? Mysql::ATTR_SSL_CA : PDO::MYSQL_ATTR_SSL_CA) => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'mariadb' => [
            'driver' => 'mariadb',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                (PHP_VERSION_ID >= 80500 ? Mysql::ATTR_SSL_CA : PDO::MYSQL_ATTR_SSL_CA) => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            // DATABASE_URL is the name most hosts show a database's address under.
            'url' => env('DB_URL', env('DATABASE_URL')),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
            // Seconds to wait for the database to answer a connection: a database that can't be
            // reached fails a command quickly with its error, instead of the driver's 30 seconds.
            'options' => [PDO::ATTR_TIMEOUT => (int) env('DB_CONNECT_TIMEOUT', 5)],
        ],

        // The scale benchmark's own database (docs/architecture/content-management.md).
        // teme:bench:* refuse any database whose name does not end in _bench.
        'bench' => [
            'driver' => 'pgsql',
            'url' => null,
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_BENCH_DATABASE', 'teme_bench'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
            // Seconds to wait for the database to answer a connection: a database that can't be
            // reached fails a command quickly with its error, instead of the driver's 30 seconds.
            'options' => [PDO::ATTR_TIMEOUT => (int) env('DB_CONNECT_TIMEOUT', 5)],
        ],

        // The host-run test restore's account (TEME_BACKUPS=host): it holds CREATEDB, makes the
        // temporary database each test restores into and drops it again. The site's own account
        // stays NOCREATEDB. Its database is the maintenance one the account creates from.
        'teme_restore' => [
            'driver' => 'pgsql',
            'url' => null,
            // Only whether a setting of its own is wrong, never its value: the doctor says which one.
            'host_is_address' => DatabaseAddress::looksLikeAddress(env('TEME_RESTORE_DB_HOST')),
            'address_unreadable' => DatabaseAddress::unreadable(env('TEME_RESTORE_DATABASE_URL')),
            'host' => $restoreUrl['host'] ?? env('TEME_RESTORE_DB_HOST', $siteUrl['host'] ?? env('DB_HOST', '127.0.0.1')),
            'port' => $restoreUrl['port'] ?? env('TEME_RESTORE_DB_PORT', $siteUrl['port'] ?? env('DB_PORT', '5432')),
            'database' => $restoreUrl['database'] ?? env('TEME_RESTORE_DATABASE', 'postgres'),
            'username' => $restoreUrl['username'] ?? env('TEME_RESTORE_DB_USERNAME'),
            'password' => $restoreUrl['password'] ?? env('TEME_RESTORE_DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => $restoreUrl['sslmode'] ?? $siteUrl['sslmode'] ?? env('DB_SSLMODE', 'prefer'),
            'sslcert' => $restoreUrl['sslcert'] ?? $siteUrl['sslcert'] ?? null,
            'sslkey' => $restoreUrl['sslkey'] ?? $siteUrl['sslkey'] ?? null,
            'sslrootcert' => $restoreUrl['sslrootcert'] ?? $siteUrl['sslrootcert'] ?? null,
            'options' => [PDO::ATTR_TIMEOUT => (int) env('DB_CONNECT_TIMEOUT', 5)],
        ],

        // The weekly test restore's spare database (I-2406). Teme empties it
        // before and after each test, so SpareDatabase refuses any database
        // whose name doesn't end in _verify, or that is the site's own.
        'teme_verify' => [
            'driver' => 'pgsql',
            'url' => null,
            'host_is_address' => DatabaseAddress::looksLikeAddress(env('TEME_VERIFY_DB_HOST')),
            'address_unreadable' => DatabaseAddress::unreadable(env('TEME_VERIFY_DATABASE_URL')),
            'host' => $verifyUrl['host'] ?? env('TEME_VERIFY_DB_HOST', $siteUrl['host'] ?? env('DB_HOST', '127.0.0.1')),
            'port' => $verifyUrl['port'] ?? env('TEME_VERIFY_DB_PORT', $siteUrl['port'] ?? env('DB_PORT', '5432')),
            'database' => $verifyUrl['database'] ?? env('TEME_VERIFY_DATABASE'),
            'username' => $verifyUrl['username'] ?? env('TEME_VERIFY_DB_USERNAME', $siteUrl['username'] ?? env('DB_USERNAME', 'root')),
            'password' => $verifyUrl['password'] ?? env('TEME_VERIFY_DB_PASSWORD', $siteUrl['password'] ?? env('DB_PASSWORD', '')),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => $verifyUrl['sslmode'] ?? $siteUrl['sslmode'] ?? env('DB_SSLMODE', 'prefer'),
            'sslcert' => $verifyUrl['sslcert'] ?? $siteUrl['sslcert'] ?? null,
            'sslkey' => $verifyUrl['sslkey'] ?? $siteUrl['sslkey'] ?? null,
            'sslrootcert' => $verifyUrl['sslrootcert'] ?? $siteUrl['sslrootcert'] ?? null,
            // Seconds to wait for the database to answer a connection: a database that can't be
            // reached fails a command quickly with its error, instead of the driver's 30 seconds.
            'options' => [PDO::ATTR_TIMEOUT => (int) env('DB_CONNECT_TIMEOUT', 5)],
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            // 'encrypt' => env('DB_ENCRYPT', 'yes'),
            // 'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', 'false'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run on the database.
    |
    */

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-database-'),
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

        // The page cache's Redis store (config/page_cache.php, slice 1.7d):
        // a database of its own, so `php artisan cache:clear` on a Redis
        // cache store never flushes the pages with it, and a second's
        // patience, so a Valkey that doesn't answer makes every page a miss,
        // never a slow page.
        'page-cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_PAGE_CACHE_DB', '2'),
            'timeout' => 1.0,
            'read_timeout' => 2.0,
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

    ],

];

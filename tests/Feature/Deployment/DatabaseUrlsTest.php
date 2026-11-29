<?php

declare(strict_types=1);

use App\Domain\Backups\BackupRefused;
use App\Domain\Backups\Verify\SpareDatabase;
use App\Domain\Deployment\DatabaseAddress;
use App\Domain\Deployment\Health\Checks\RestoreAccount;
use App\Domain\Deployment\Health\Checks\TestRestoreDatabase;
use App\Domain\Deployment\Health\Doctor;
use App\Domain\Deployment\Health\DoctorCheck;
use App\Domain\Deployment\StartRules;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Tests\Fixtures\Deployment\Edge;

/*
 * The test restore's two connections take a database URL (issue 838), and a URL
 * pasted into a host variable is named early, never printed (issue 238).
 */

uses(RefreshDatabase::class);

const URL_VARIABLES = [
    'DB_URL', 'DATABASE_URL', 'DB_HOST', 'DB_PORT', 'DB_USERNAME', 'DB_PASSWORD',
    'TEME_VERIFY_DATABASE_URL', 'TEME_VERIFY_DB_HOST', 'TEME_VERIFY_DB_PORT', 'TEME_VERIFY_DB_USERNAME', 'TEME_VERIFY_DB_PASSWORD', 'TEME_VERIFY_DATABASE',
    'TEME_RESTORE_DATABASE_URL', 'TEME_RESTORE_DB_HOST', 'TEME_RESTORE_DB_PORT', 'TEME_RESTORE_DB_USERNAME', 'TEME_RESTORE_DB_PASSWORD', 'TEME_RESTORE_DATABASE',
];

/**
 * The connection config/database.php builds from exactly these variables.
 *
 * @param  array<string, string>  $env
 *
 * @return array<string, mixed>
 */
function databaseConfigFrom(array $env): array
{
    $before = [];

    foreach (URL_VARIABLES as $name) {
        $before[$name] = [$_SERVER[$name] ?? null, $_ENV[$name] ?? null];
        unset($_SERVER[$name], $_ENV[$name]);
        putenv($name);
    }

    try {
        foreach ($env as $name => $value) {
            $_SERVER[$name] = $_ENV[$name] = $value;
            putenv("{$name}={$value}");
        }

        $config = require base_path('config/database.php');

        return $config;
    } finally {
        foreach (URL_VARIABLES as $name) {
            unset($_SERVER[$name], $_ENV[$name]);
            putenv($name);

            if ($before[$name][0] !== null) {
                $_SERVER[$name] = $before[$name][0];
                putenv("{$name}={$before[$name][0]}");
            }

            if ($before[$name][1] !== null) {
                $_ENV[$name] = $before[$name][1];
            }
        }
    }
}

/**
 * @param  array<string, string>  $env
 *
 * @return array<string, mixed>
 */
function connectionFrom(string $connection, array $env): array
{
    return databaseConfigFrom($env)['connections'][$connection];
}

/**
 * The configuration as the environment builds it, whole, for the checks that read several connections.
 *
 * @param  array<string, string>  $env
 */
function repositoryFrom(array $env): Repository
{
    return new Repository(['database' => databaseConfigFrom($env)]);
}

it('gives the spare database its own URL first', function (): void {
    $config = connectionFrom('teme_verify', [
        'TEME_VERIFY_DATABASE_URL' => 'postgresql://spare:s3cret-test@spare.internal:6543/app_verify',
        'TEME_VERIFY_DB_HOST' => 'ignored.internal',
        'TEME_VERIFY_DATABASE' => 'ignored_verify',
        'DATABASE_URL' => 'postgresql://site:other-test@db.internal:5432/app',
    ]);

    expect($config)->toMatchArray(['host' => 'spare.internal', 'port' => '6543', 'username' => 'spare', 'password' => 's3cret-test', 'database' => 'app_verify']);
});

it('gives the spare database its own settings when there is no URL of its own', function (): void {
    $config = connectionFrom('teme_verify', [
        'TEME_VERIFY_DB_HOST' => 'spare.internal',
        'TEME_VERIFY_DB_PORT' => '6543',
        'TEME_VERIFY_DB_USERNAME' => 'spare',
        'TEME_VERIFY_DB_PASSWORD' => 's3cret-test',
        'TEME_VERIFY_DATABASE' => 'app_verify',
        'DATABASE_URL' => 'postgresql://site:other-test@db.internal:5432/app',
    ]);

    expect($config)->toMatchArray(['host' => 'spare.internal', 'port' => '6543', 'username' => 'spare', 'password' => 's3cret-test', 'database' => 'app_verify']);
});

it('takes the spare database’s server and login from the site’s URL, with a database of its own', function (string $variable): void {
    $config = connectionFrom('teme_verify', [
        $variable => 'postgresql://site:s3cret-test@db.internal:5433/app',
        'TEME_VERIFY_DATABASE' => 'app_verify',
    ]);

    expect($config)->toMatchArray(['host' => 'db.internal', 'port' => '5433', 'username' => 'site', 'password' => 's3cret-test', 'database' => 'app_verify']);
})->with(['DB_URL', 'DATABASE_URL']);

it('never takes the site’s database for the spare one from the site’s URL', function (): void {
    $config = connectionFrom('teme_verify', ['DATABASE_URL' => 'postgresql://site:s3cret-test@db.internal/app']);

    expect($config['database'])->toBeNull();
});

it('keeps the DB_* variables for the spare database when no URL is given', function (): void {
    $config = connectionFrom('teme_verify', ['DB_HOST' => 'db.internal', 'DB_PORT' => '5434', 'DB_USERNAME' => 'site', 'DB_PASSWORD' => 's3cret-test', 'TEME_VERIFY_DATABASE' => 'app_verify']);

    expect($config)->toMatchArray(['host' => 'db.internal', 'port' => '5434', 'username' => 'site', 'password' => 's3cret-test', 'database' => 'app_verify']);
});

it('gives the restore account its own URL first', function (): void {
    $config = connectionFrom('teme_restore', [
        'TEME_RESTORE_DATABASE_URL' => 'postgresql://restorer:s3cret-test@restore.internal:6543/maintenance',
        'TEME_RESTORE_DB_USERNAME' => 'ignored',
        'DATABASE_URL' => 'postgresql://site:other-test@db.internal:5432/app',
    ]);

    expect($config)->toMatchArray(['host' => 'restore.internal', 'port' => '6543', 'username' => 'restorer', 'password' => 's3cret-test', 'database' => 'maintenance']);
});

it('gives the restore account its own settings when there is no URL of its own', function (): void {
    $config = connectionFrom('teme_restore', [
        'TEME_RESTORE_DB_HOST' => 'restore.internal',
        'TEME_RESTORE_DB_PORT' => '6543',
        'TEME_RESTORE_DB_USERNAME' => 'restorer',
        'TEME_RESTORE_DB_PASSWORD' => 's3cret-test',
        'DATABASE_URL' => 'postgresql://site:other-test@db.internal:5432/app',
    ]);

    expect($config)->toMatchArray(['host' => 'restore.internal', 'port' => '6543', 'username' => 'restorer', 'password' => 's3cret-test', 'database' => 'postgres']);
});

it('takes only the restore account’s server from the site’s URL, never the site’s login or database', function (): void {
    $config = connectionFrom('teme_restore', [
        'DATABASE_URL' => 'postgresql://site:other-test@db.internal:5433/app',
        'TEME_RESTORE_DB_USERNAME' => 'restorer',
        'TEME_RESTORE_DB_PASSWORD' => 's3cret-test',
    ]);

    expect($config)->toMatchArray(['host' => 'db.internal', 'port' => '5433', 'username' => 'restorer', 'password' => 's3cret-test', 'database' => 'postgres']);

    $unnamed = connectionFrom('teme_restore', ['DATABASE_URL' => 'postgresql://site:other-test@db.internal:5433/app']);

    expect($unnamed['username'])->toBeNull()->and($unnamed['password'])->toBe('');
});

it('names the restore account’s maintenance database as TEME_RESTORE_DATABASE', function (): void {
    $config = connectionFrom('teme_restore', ['DATABASE_URL' => 'postgresql://site:other-test@db.internal/app', 'TEME_RESTORE_DATABASE' => 'template1']);

    expect($config['database'])->toBe('template1');
});

it('refuses a spare database whose name isn’t _verify, even named by a URL naming the site’s own database, and never prints its password', function (): void {
    $live = DB::connection()->getConfig();
    $url = sprintf('postgresql://%s:s3cret-test@%s:%s/%s', $live['username'], $live['host'], $live['port'], $live['database']);
    config(['database.connections.teme_verify' => [...config('database.connections.teme_verify'), ...connectionFrom('teme_verify', ['TEME_VERIFY_DATABASE_URL' => $url])]]);
    Log::spy();
    $refusal = null;

    try {
        SpareDatabase::open();
    } catch (BackupRefused $refused) {
        $refusal = $refused->getMessage();
    }

    expect($refusal)->not->toBeNull()->not->toContain('s3cret-test');
    Log::shouldNotHaveReceived('warning', fn (string $line): bool => str_contains($line, 's3cret-test'));
});

it('gives one sentence for a URL pasted into DB_HOST, naming DB_HOST alone, since the other connections only inherit it', function (): void {
    $repository = repositoryFrom(['DB_HOST' => 'postgresql://user:s3cret-test@db.internal:5432/app']);

    $problems = DatabaseAddress::problems($repository);

    expect($problems)->toHaveCount(1)
        ->and($problems[0])->toContain('DB_HOST')->toContain('DATABASE_URL')->not->toContain('TEME_')->not->toContain('s3cret-test')
        ->and(DatabaseAddress::restoreProblems($repository))->toBe([]);
});

it('says which variable to use when a URL is pasted into the restore’s own host variable, and never prints it', function (string $variable, string $use): void {
    $repository = repositoryFrom([$variable => 'postgresql://user:s3cret-test@db.internal:5432/app']);

    $problems = DatabaseAddress::restoreProblems($repository);

    expect($problems)->toHaveCount(1)
        ->and($problems[0])->toContain($variable)->toContain($use)->not->toContain('s3cret-test')
        ->and(DatabaseAddress::problems($repository))->toBe([]);
})->with([
    'the spare database' => ['TEME_VERIFY_DB_HOST', 'TEME_VERIFY_DATABASE_URL'],
    'the restore account' => ['TEME_RESTORE_DB_HOST', 'TEME_RESTORE_DATABASE_URL'],
]);

it('says when a URL of its own for the spare database or the restore account can’t be read, and never prints it', function (string $variable): void {
    $repository = repositoryFrom([$variable => 'mysql://user:s3cret-test@db.internal/app_verify']);

    $problems = DatabaseAddress::restoreProblems($repository);

    expect($problems)->toHaveCount(1)->and($problems[0])->toContain($variable)->not->toContain('s3cret-test')
        ->and(json_encode($repository->all()))->not->toContain('s3cret-test');
})->with(['TEME_VERIFY_DATABASE_URL', 'TEME_RESTORE_DATABASE_URL']);

it('leaves the site starting when only a restore setting is wrong', function (): void {
    $config = Edge::startableConfig();
    $config->set('database', databaseConfigFrom(['TEME_VERIFY_DB_HOST' => 'postgresql://user:s3cret-test@db.internal/app', 'TEME_RESTORE_DATABASE_URL' => 'mysql://x@y/z']));

    expect(DatabaseAddress::restoreProblems($config))->toHaveCount(2)
        ->and(StartRules::problems($config))->toBe([]);
});

it('shows a bad restore setting in the doctor’s test restore and restore account checks, without connecting', function (): void {
    $verify = ['database.connections.teme_verify.host_is_address' => true];
    $restore = ['database.connections.teme_restore.address_unreadable' => true];
    config($verify + $restore);

    $one = (new TestRestoreDatabase)->examine();
    $two = (new RestoreAccount)->examine();

    expect($one)->toHaveCount(1)->and($one[0]->message)->toContain('TEME_VERIFY_DB_HOST')
        ->and($two)->toHaveCount(1)->and($two[0]->message)->toContain('TEME_RESTORE_DATABASE_URL');
});

it('reads a percent-encoded password, and postgres:// as well as postgresql://', function (string $scheme): void {
    $config = connectionFrom('teme_verify', ['DATABASE_URL' => "{$scheme}://site:p%40ss%2Fw0rd%3A1@db.internal:5433/app", 'TEME_VERIFY_DATABASE' => 'app_verify']);

    expect($config)->toMatchArray(['host' => 'db.internal', 'port' => '5433', 'username' => 'site', 'password' => 'p@ss/w0rd:1']);
})->with(['postgres', 'postgresql']);

it('keeps DB_PORT for a spare database when the site’s URL gives no port', function (): void {
    $config = connectionFrom('teme_verify', ['DATABASE_URL' => 'postgresql://site:s3cret-test@db.internal/app', 'DB_PORT' => '6432', 'TEME_VERIFY_DATABASE' => 'app_verify']);
    $restore = connectionFrom('teme_restore', ['DATABASE_URL' => 'postgresql://site:s3cret-test@db.internal/app', 'DB_PORT' => '6432']);

    expect($config['port'])->toBe('6432')->and($restore['port'])->toBe('6432');
});

it('carries a URL’s SSL settings to the spare database and the restore account', function (): void {
    $query = '?sslmode=verify-full&sslrootcert=/etc/ssl/db-ca.pem';

    $fromSite = connectionFrom('teme_verify', ['DATABASE_URL' => "postgresql://site:s3cret-test@db.internal/app{$query}", 'TEME_VERIFY_DATABASE' => 'app_verify']);
    $own = connectionFrom('teme_restore', ['TEME_RESTORE_DATABASE_URL' => "postgresql://r:s3cret-test@db.internal/postgres{$query}"]);
    $none = connectionFrom('teme_verify', ['DATABASE_URL' => 'postgresql://site:s3cret-test@db.internal/app', 'TEME_VERIFY_DATABASE' => 'app_verify']);

    expect($fromSite)->toMatchArray(['sslmode' => 'verify-full', 'sslrootcert' => '/etc/ssl/db-ca.pem'])
        ->and($own)->toMatchArray(['sslmode' => 'verify-full', 'sslrootcert' => '/etc/ssl/db-ca.pem'])
        ->and($none['sslmode'])->toBe('prefer');
});

it('falls back to the connection’s own database when a restore URL has no database path', function (): void {
    $restore = connectionFrom('teme_restore', ['TEME_RESTORE_DATABASE_URL' => 'postgresql://r:s3cret-test@db.internal:5433', 'TEME_RESTORE_DATABASE' => 'template1']);
    $verify = connectionFrom('teme_verify', ['TEME_VERIFY_DATABASE_URL' => 'postgresql://v:s3cret-test@db.internal/', 'TEME_VERIFY_DATABASE' => 'app_verify']);

    expect($restore)->toMatchArray(['host' => 'db.internal', 'port' => '5433', 'username' => 'r', 'database' => 'template1'])
        ->and($verify)->toMatchArray(['username' => 'v', 'database' => 'app_verify']);
});

it('hides a password in an address, with its scheme or without, and every configured password', function (): void {
    config(['database.connections.pgsql.password' => 'configured-test']);

    expect(DatabaseAddress::masked('could not translate host name "postgresql://user:s3cret-test@db.internal:5432/app" to address'))->toBe('could not translate host name "postgresql://user:***@db.internal:5432/app" to address')
        ->and(DatabaseAddress::masked('Host: someone:hunter2@db.internal, Port: 5432'))->toBe('Host: someone:***@db.internal, Port: 5432')
        ->and(DatabaseAddress::masked('password configured-test failed'))->toBe('password *** failed')
        ->and(DatabaseAddress::masked('no address here'))->toBe('no address here')
        ->and(DatabaseAddress::masked('Host: someone:pa@ss/w0rd@db.internal'))->toBe('Host: someone:***@db.internal')
        ->and(DatabaseAddress::masked('could not reach "postgresql://user:p@ss/x@db.internal/app"'))->toBe('could not reach "postgresql://user:***@db.internal/app"');
});

it('leaves ordinary words alone when a configured password is short', function (): void {
    config(['database.connections.pgsql.password' => 'postgres', 'database.connections.teme_verify.password' => 'a']);

    expect(DatabaseAddress::masked('the postgres server said a word'))->toBe('the postgres server said a word');
});

it('hides the password in an Error as well as an Exception, without failing', function (): void {
    $failure = new TypeError('Host: someone:hunter2@db.internal');

    DatabaseAddress::hide($failure);

    expect($failure->getMessage())->toBe('Host: someone:***@db.internal');
});

it('hides the password in the doctor’s words, and its JSON, when a check can’t run', function (string $pasted): void {
    $check = new class($pasted) implements DoctorCheck
    {
        public function __construct(private readonly string $pasted) {}

        public function title(): string
        {
            return 'Failing';
        }

        public function examine(): array
        {
            throw new RuntimeException("SQLSTATE[08006] could not translate host name \"{$this->pasted}\" to address");
        }
    };
    app()->instance($check::class, $check);

    $results = (new Doctor(['failing' => $check::class]))->examine();

    expect($results[0]->finding->message)->toContain('someone:***@')->not->toContain('hunter2')
        ->and(json_encode($results[0]->finding))->not->toContain('hunter2');
})->with([
    'with a scheme' => ['postgresql://someone:hunter2@db.internal/app'],
    'without one' => ['someone:hunter2@db.internal'],
]);

it('hides the password in an exception that is reported, so the log and a failed job carry ***', function (): void {
    $failure = new RuntimeException('connection to "someone:hunter2@db.internal" failed', 0, new PDOException('Host: someone:hunter2@db.internal'));
    Log::spy();

    app(ExceptionHandler::class)->report($failure);

    expect($failure->getMessage())->toContain('someone:***@')->not->toContain('hunter2')
        ->and($failure->getPrevious()->getMessage())->not->toContain('hunter2')
        ->and((string) $failure)->not->toContain('hunter2');
    Log::shouldHaveReceived('error', fn (string $line): bool => str_contains($line, 'someone:***@') && ! str_contains($line, 'hunter2'));
});

it('hides the password in an exception before the queue worker stores it as a failed job', function (string $event): void {
    $failure = new RuntimeException('Host: someone:hunter2@db.internal');
    $job = Mockery::mock(Job::class)->shouldIgnoreMissing();

    Event::dispatch(new $event('database', $job, $failure));

    expect((string) $failure)->not->toContain('hunter2')->toContain('someone:***@');
})->with([JobFailed::class, JobExceptionOccurred::class]);

it('logs a connection error to the spare database with *** and never the password', function (): void {
    config(['database.connections.teme_verify' => [...config('database.connections.pgsql'), 'database' => 'unreachable_verify', 'port' => 1, 'password' => 'spare-secret-test']]);
    Log::spy();

    try {
        SpareDatabase::open();
    } catch (BackupRefused) {
        // The refusal says it in words; the log has PostgreSQL's.
    }

    Log::shouldHaveReceived('warning')->once();
    Log::shouldNotHaveReceived('warning', fn (string $line): bool => str_contains($line, 'spare-secret-test'));
});

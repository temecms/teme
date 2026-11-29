<?php

declare(strict_types=1);

use App\Domain\Backups\BackupRefused;
use App\Domain\Backups\Verify\SpareDatabase;
use App\Domain\Deployment\DatabaseAddress;
use App\Domain\Deployment\Health\Doctor;
use App\Domain\Deployment\Health\DoctorCheck;
use Illuminate\Support\Facades\Log;

/*
 * The test restore's two connections take a database URL (issue 838), and a URL
 * pasted into a host variable is named early, never printed (issue 238).
 */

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
function connectionFrom(string $connection, array $env): array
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

        return $config['connections'][$connection];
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

it('still refuses a URL that names the site’s own database as the spare one, and never prints its password', function (): void {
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
});

it('says which variable to use when a URL is pasted into a host variable, and never prints it', function (string $variable, string $connection, string $use): void {
    config(["database.connections.{$connection}.host" => 'postgresql://user:s3cret-test@db.internal:5432/app']);

    $problems = DatabaseAddress::problems(config());

    expect($problems)->toHaveCount(1)
        ->and($problems[0])->toContain($variable)->toContain($use)
        ->and(implode("\n", $problems))->not->toContain('s3cret-test');
})->with([
    'the site' => ['DB_HOST', 'pgsql', 'DATABASE_URL'],
    'the spare database' => ['TEME_VERIFY_DB_HOST', 'teme_verify', 'TEME_VERIFY_DATABASE_URL'],
    'the restore account' => ['TEME_RESTORE_DB_HOST', 'teme_restore', 'TEME_RESTORE_DATABASE_URL'],
]);

it('says when a URL of its own for the spare database or the restore account can’t be read, and never prints it', function (string $connection, string $variable): void {
    config(["database.connections.{$connection}.teme_url" => 'mysql://user:s3cret-test@db.internal/app_verify']);

    $problems = DatabaseAddress::problems(config());

    expect($problems)->toHaveCount(1)->and($problems[0])->toContain($variable)->not->toContain('s3cret-test');
})->with([
    ['teme_verify', 'TEME_VERIFY_DATABASE_URL'],
    ['teme_restore', 'TEME_RESTORE_DATABASE_URL'],
]);

it('replaces a URL’s password with *** in any words', function (): void {
    $words = 'SQLSTATE[08006] could not translate host name "postgresql://user:s3cret-test@db.internal:5432/app" to address';

    expect(DatabaseAddress::masked($words))->toBe('SQLSTATE[08006] could not translate host name "postgresql://user:***@db.internal:5432/app" to address')
        ->and(DatabaseAddress::masked('no address here'))->toBe('no address here');
});

it('masks a URL’s password in the doctor’s words when a check can’t run', function (): void {
    $check = new class implements DoctorCheck
    {
        public function title(): string
        {
            return 'Failing';
        }

        public function examine(): array
        {
            throw new RuntimeException('could not translate host name "postgresql://user:s3cret-test@db.internal/app"');
        }
    };
    $doctor = new Doctor(['failing' => $check::class]);
    app()->instance($check::class, $check);

    $message = $doctor->examine()[0]->finding->message;

    expect($message)->not->toContain('s3cret-test')->toContain('user:***@');
});

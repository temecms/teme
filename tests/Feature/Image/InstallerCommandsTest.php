<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;
use Tests\Fixtures\Deployment\ImageFiles;

/*
 * teme-installer and teme-installer-check, for a host that starts a container
 * as root and can neither set a user per part nor order the parts. Dropping to
 * uid 9990 needs the image's own user, so that runs in the container test
 * (AllInOneContainerTest); what runs here is the refusal, and the way the
 * image places and starts the two commands.
 */

/**
 * Runs one of the commands as a user that isn't root, and returns it, finished.
 */
function runInstallerCommandAsOther(string $command): Process
{
    $script = base_path("docker/teme/bin/{$command}");
    $arguments = function_exists('posix_geteuid') && posix_geteuid() === 0
        ? ['setpriv', '--reuid=65534', '--regid=65534', '--clear-groups', 'sh', $script]
        : ['sh', $script];

    $process = new Process($arguments, null, ['PATH' => getenv('PATH')]);
    $process->run();

    return $process;
}

it('refuses in a plain sentence when started as a user that is not root, and starts nothing', function (string $command): void {
    $process = runInstallerCommandAsOther($command);

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())->toBe('')
        ->and($process->getErrorOutput())->toContain("{$command} starts as root")
        ->and($process->getErrorOutput())->toContain('uid 9990');
})->with(['teme-installer', 'teme-installer-check']);

it('hands both commands to the installer’s own path, with its narrowed environment', function (): void {
    expect(ImageFiles::text('docker/teme/bin/teme-installer'))->toContain('exec /usr/local/lib/teme/as-installer "$@"')
        ->and(ImageFiles::text('docker/teme/bin/teme-installer-check'))->toContain('/usr/local/lib/teme/as-installer --prepare-only');
});

it('puts both commands on the PATH, in the image and in the container test’s', function (string $file, string $path): void {
    expect(ImageFiles::stage('runtime'))->toContain("COPY --chmod=755 {$file} {$path}")
        ->and(ImageFiles::text('tests/Fixtures/Image/Dockerfile'))->toContain("COPY --chmod=755 {$file} {$path}")
        ->and(ImageFiles::text('docker/teme/build-checks.sh'))->toContain($path);
})->with([
    ['docker/teme/bin/teme-installer', '/usr/local/bin/teme-installer'],
    ['docker/teme/bin/teme-installer-check', '/usr/local/bin/teme-installer-check'],
]);

it('runs either command before the entrypoint drops to www-data, whoever started it', function (): void {
    $entrypoint = ImageFiles::text('docker/teme/bin/teme-entrypoint');

    expect($entrypoint)->toContain('teme-installer | teme-installer-check | /usr/local/bin/teme-installer | /usr/local/bin/teme-installer-check) exec "$@" ;;')
        ->and(strpos($entrypoint, 'teme-installer | teme-installer-check |'))->toBeLessThan(strpos($entrypoint, 'if [ "$(id -u)" != 0 ]'));
});

it('lets the installer take the database address a host gives as a URL, and no other secret', function (): void {
    $allowed = ImageFiles::text('docker/teme/lib/as-installer');

    expect($allowed)->toContain('DB_URL | DATABASE_URL')
        ->and($allowed)->not->toContain('TEME_DOKPLOY_TOKEN')
        ->and($allowed)->not->toContain('TEME_STACKSTEAD_TOKEN')
        ->and($allowed)->not->toContain('MEDIA_BUCKET');
});

it('gives the installer the log formatter, which is no secret', function (): void {
    expect(ImageFiles::text('docker/teme/lib/as-installer'))->toContain('LOG_CHANNEL | LOG_LEVEL | LOG_STDERR_FORMATTER |');
});

it('also runs either command given by its full path', function (): void {
    expect(ImageFiles::text('docker/teme/bin/teme-entrypoint'))->toContain('teme-installer | teme-installer-check | /usr/local/bin/teme-installer | /usr/local/bin/teme-installer-check) exec "$@" ;;');
});

it('says why the check failed in neutral words, and not that something is held', function (): void {
    $script = ImageFiles::text('docker/teme/bin/teme-installer-check');

    expect($script)->toContain('did not finish')
        ->and($script)->not->toContain('some are held');
});

<?php

declare(strict_types=1);

use App\Domain\Deployment\Health\Checks\WorkerMemory;
use App\Domain\Deployment\Health\Severity;
use Symfony\Component\Process\Process;

/*
 * docker/teme/lib/size-from-memory runs here for real, against a folder that
 * stands in for /sys/fs/cgroup.
 */

beforeEach(function (): void {
    $this->cgroup = sys_get_temp_dir().'/teme-cgroup-'.bin2hex(random_bytes(4));
    mkdir($this->cgroup.'/memory', 0777, true);

    $this->run = function (string $call, array $env = []): array {
        $process = new Process(['sh', '-c', '. '.base_path('docker/teme/lib/size-from-memory').'; '.$call], null, [
            'TEME_CGROUP_DIR' => $this->cgroup,
            'PHP_FPM_PM_MAX_CHILDREN' => false,
            'ARGON_MEMORY' => false,
            ...$env,
        ]);
        $process->run();

        return [trim($process->getOutput()), trim($process->getErrorOutput())];
    };
});

it('works the PHP workers out from the memory limit when they are not set', function (int $mib, string $workers): void {
    file_put_contents($this->cgroup.'/memory.max', ($mib * 1048576)."\n");

    [$out, $log] = ($this->run)('teme_size_php_workers; echo "$PHP_FPM_PM_MAX_CHILDREN"');

    expect($out)->toBe($workers)
        ->and($log)->toBe("{$mib} MB: {$workers} PHP workers (set PHP_FPM_PM_MAX_CHILDREN to choose)");
})->with([
    '512 MB' => [512, '2'],
    '1 GB' => [1024, '6'],
    '2 GB' => [2048, '13'],
    'too small for two' => [128, '2'],
    'the ceiling' => [65536, '32'],
]);

it('counts the hash by ARGON_MEMORY', function (): void {
    file_put_contents($this->cgroup.'/memory.max', (2048 * 1048576)."\n");

    [$out] = ($this->run)('teme_size_php_workers; echo "$PHP_FPM_PM_MAX_CHILDREN"', ['ARGON_MEMORY' => '131072']);

    expect($out)->toBe('9');
});

it('reads cgroup v1 when there is no v2 file', function (): void {
    file_put_contents($this->cgroup.'/memory/memory.limit_in_bytes', (1024 * 1048576)."\n");

    expect(($this->run)('teme_size_php_workers; echo "$PHP_FPM_PM_MAX_CHILDREN"')[0])->toBe('6');
});

it('keeps the base image’s default of 20 with no limit, never an empty value (#1073)', function (string $file, string $content): void {
    if ($file !== '') {
        file_put_contents($this->cgroup.'/'.$file, $content."\n");
    }

    expect(($this->run)('teme_size_php_workers; echo "[$PHP_FPM_PM_MAX_CHILDREN]"'))->toBe(['[20]', ''])
        ->and(($this->run)('teme_size_php_workers; echo "[$PHP_FPM_PM_MAX_CHILDREN]"', ['PHP_FPM_PM_MAX_CHILDREN' => ''])[0])->toBe('[20]');
})->with([
    'max' => ['memory.max', 'max'],
    'no file' => ['', ''],
    'a huge v1 number' => ['memory/memory.limit_in_bytes', '9223372036854771712'],
]);

it('sizes from the limit when PHP_FPM_PM_MAX_CHILDREN is empty, as Teme’s image leaves it (#1073)', function (): void {
    file_put_contents($this->cgroup.'/memory.max', (1024 * 1048576)."\n");

    expect(($this->run)('teme_size_php_workers; echo "$PHP_FPM_PM_MAX_CHILDREN"', ['PHP_FPM_PM_MAX_CHILDREN' => ''])[0])->toBe('6');
});

it('gives a container that runs every role the default of 20, and leaves a set value alone (#1073)', function (): void {
    file_put_contents($this->cgroup.'/memory.max', (1024 * 1048576)."\n");

    expect(($this->run)('teme_php_workers_default; echo "$PHP_FPM_PM_MAX_CHILDREN"', ['PHP_FPM_PM_MAX_CHILDREN' => '']))->toBe(['20', ''])
        ->and(($this->run)('teme_php_workers_default; echo "$PHP_FPM_PM_MAX_CHILDREN"', ['PHP_FPM_PM_MAX_CHILDREN' => '7']))->toBe(['7', '']);
});

it('lets a set PHP_FPM_PM_MAX_CHILDREN win', function (): void {
    file_put_contents($this->cgroup.'/memory.max', (512 * 1048576)."\n");

    expect(($this->run)('teme_size_php_workers; echo "$PHP_FPM_PM_MAX_CHILDREN"', ['PHP_FPM_PM_MAX_CHILDREN' => '10']))->toBe(['10', '']);
});

it('works the queue workers out as many 512 MB workers as fit, 1 to 8', function (string $content, string $workers): void {
    if ($content !== '') {
        file_put_contents($this->cgroup.'/memory.max', $content."\n");
    }

    expect(($this->run)('teme_queue_workers_for_limit')[0])->toBe($workers);
})->with([
    '256 MB' => [(string) (256 * 1048576), '1'],
    '512 MB' => [(string) (512 * 1048576), '1'],
    '1 GB' => [(string) (1024 * 1048576), '2'],
    '2 GB' => [(string) (2048 * 1048576), '4'],
    '16 GB' => [(string) (16384 * 1048576), '8'],
    'max' => ['max', '1'],
    'no file' => ['', '1'],
]);

it('warns when a set number of PHP workers cannot fit the limit', function (string $set, int $mib, Severity $severity): void {
    file_put_contents($this->cgroup.'/memory.max', ($mib * 1048576)."\n");
    config(['teme.php_workers' => $set, 'hashing.argon.memory' => 65536]);

    $findings = (new WorkerMemory($this->cgroup))->examine();

    expect($findings)->toHaveCount(1)
        ->and($findings[0]->severity)->toBe($severity);
})->with([
    '10 workers in 512 MB' => ['10', 512, Severity::Warning],
    '10 workers in 1 GB' => ['10', 1024, Severity::Warning],
    '10 workers in 2 GB' => ['10', 2048, Severity::Ok],
]);

it('says nothing when the workers are not set or there is no limit', function (?string $set, string $limit): void {
    if ($limit !== '') {
        file_put_contents($this->cgroup.'/memory.max', $limit."\n");
    }

    config(['teme.php_workers' => $set]);

    expect((new WorkerMemory($this->cgroup))->examine())->toBe([]);
})->with([
    'unset' => [null, '536870912'],
    'max' => ['10', 'max'],
    'no file' => ['10', ''],
    'not a number' => ['many', '536870912'],
]);

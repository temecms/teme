<?php

/**
 * Warns when PHP_FPM_PM_MAX_CHILDREN is set to more workers than the
 * container's memory limit holds: every worker may be hashing a password at
 * once, so workers times (PHP plus the hash's memory) must fit. Unset, the
 * image sizes the workers itself and there is nothing to check
 * (docs/guides/operators/sizing.md).
 *
 * @package Teme
 * @since   1.23.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Deployment\Health\Checks;

use App\Domain\Deployment\Health\DoctorCheck;
use App\Domain\Deployment\Health\Finding;
use App\Domain\Deployment\Health\Severity;

final readonly class WorkerMemory implements DoctorCheck
{
    /** MiB of PHP one worker uses: the figure docker/teme/lib/size-from-memory uses (not yet measured). */
    public const int PHP_WORKER_MIB = 80;

    /** @param  string  $cgroupDir  where the container's memory limit is read; a stand-in folder in tests */
    public function __construct(private string $cgroupDir = '/sys/fs/cgroup') {}

    public function title(): string
    {
        return 'PHP workers and memory';
    }

    public function examine(): array
    {
        $set = config('teme.php_workers');
        $limit = $this->limitMib();

        if (! is_string($set) || preg_match('/^[1-9]\d*$/', $set) !== 1 || $limit === null) {
            return [];
        }

        $workers = (int) $set;
        $hash = max(1, intdiv((int) config('hashing.argon.memory'), 1024));
        $needed = $workers * (self::PHP_WORKER_MIB + $hash);

        if ($needed > $limit) {
            return [new Finding(
                Severity::Warning,
                "PHP_FPM_PM_MAX_CHILDREN is {$workers}: that many workers, each with its PHP ({$this->mib(self::PHP_WORKER_MIB)}) and a password hash ({$this->mib($hash)}), can need {$this->mib($needed)}, and this container's limit is {$this->mib($limit)}. A few sign-ins at once could get it killed.",
                'Remove PHP_FPM_PM_MAX_CHILDREN so the image works it out from the memory limit, or raise the limit, or lower the number.',
            )];
        }

        return [new Finding(Severity::Ok, "{$workers} PHP workers fit in this container's {$this->mib($limit)}.")];
    }

    /** The container's memory limit in MiB, or null when it has none or it can't be read. */
    private function limitMib(): ?int
    {
        foreach (['/memory.max', '/memory/memory.limit_in_bytes'] as $file) {
            $text = is_readable($this->cgroupDir.$file) ? @file_get_contents($this->cgroupDir.$file) : false;

            if ($text === false) {
                continue;
            }

            $bytes = trim($text);

            // "max" is no limit; cgroup v1 says a number of a petabyte or more.
            return preg_match('/^\d{1,15}$/', $bytes) === 1 ? intdiv((int) $bytes, 1048576) : null;
        }

        return null;
    }

    private function mib(int $value): string
    {
        return "{$value} MB";
    }
}

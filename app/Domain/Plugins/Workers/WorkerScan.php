<?php

/**
 * What the worker-safety scan found in a plugin or a theme (issue 946):
 * each place its own code breaks a rule, in file and line order, and the
 * plugin's direct Composer dependencies that core's own vendor folder
 * doesn't hold, which the scan doesn't read and so reports as not checked.
 *
 * @package Teme
 * @since   1.18.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Workers;

final readonly class WorkerScan
{
    /**
     * @param  list<WorkerFinding>  $findings
     * @param  list<string>  $unchecked  Composer package names, sorted
     */
    public function __construct(
        public array $findings = [],
        public array $unchecked = [],
    ) {}

    /**
     * Whether the code breaks no rule. Dependencies not checked don't count.
     */
    public function clean(): bool
    {
        return $this->findings === [];
    }
}

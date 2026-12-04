<?php

declare(strict_types=1);

namespace Tests\Fixtures\Updates;

use RuntimeException;

/**
 * The end of a process an update cut off part way (UpdateDrill).
 */
final class CutOff extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The update cut this job off.');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Jobs;

use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;

/**
 * Says which try it is, so a test can run the last one.
 */
final class SayAttemptHandler implements JobHandler
{
    public function handle(JobContext $context): void
    {
        $context->summary('Try '.$context->attempt().'.');
    }
}

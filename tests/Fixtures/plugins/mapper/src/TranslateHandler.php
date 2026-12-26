<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Mapper;

use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;

/**
 * Mapper's prune job, which does nothing in the tests.
 */
final class TranslateHandler implements JobHandler
{
    public function handle(JobContext $context): void {}
}

<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Careless;

/**
 * A trait the plugin's class uses through another trait: rule 3.
 */
trait Forgets
{
    private int $forgotten = 0;

    public function forget(): void
    {
        $this->forgotten++;
    }
}

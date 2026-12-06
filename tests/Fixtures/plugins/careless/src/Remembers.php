<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Careless;

/**
 * A trait the plugin's class uses: its writes are the plugin class's own, rule 3.
 */
trait Remembers
{
    use Forgets;

    private ?string $last = null;

    public function remember(string $value): void
    {
        $this->last = $value;
    }
}

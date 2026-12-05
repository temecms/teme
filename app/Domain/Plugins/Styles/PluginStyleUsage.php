<?php

/**
 * The plugin outputs one public page drew, each as its plugin's code and its
 * output (`card:<id>` or `insertion:<id>`), recorded while the body
 * renders, so the document head links only those stylesheets. Outputs drawn
 * only in a region that waits for a viewport width are kept apart: their
 * stylesheets are linked, their scripts wait for the region. It is scoped
 * to a request, and start() empties it for each page.
 *
 * @package Teme
 * @since   1.8.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Styles;

use Closure;

final class PluginStyleUsage
{
    /** @var array<string, array{code: string, output: string}> */
    private array $entries = [];

    /** @var array<string, array{code: string, output: string}> the outputs drawn only in a region that waits for a viewport width */
    private array $waiting = [];

    /** Whether what is drawn now is a region that waits for a width. */
    private bool $inWaiting = false;

    /**
     * Empties it, for a page about to be built.
     */
    public function start(): void
    {
        $this->entries = [];
        $this->waiting = [];
        $this->inWaiting = false;
    }

    /**
     * Records one output of a plugin as drawn on the page, or, while a region that waits for a width
     * is drawn, as drawn only there unless the page itself drew it too.
     */
    public function record(string $code, string $output): void
    {
        $key = $code.':'.$output;
        $entry = ['code' => $code, 'output' => $output];

        if ($this->inWaiting) {
            if (! isset($this->entries[$key])) {
                $this->waiting[$key] = $entry;
            }

            return;
        }

        unset($this->waiting[$key]);
        $this->entries[$key] = $entry;
    }

    /**
     * Draws a region that waits for a viewport width: what it records is kept apart, since the page
     * carries only its placeholder and core's script adds its scripts once it loads (issue 783).
     *
     * @template T
     *
     * @param  Closure(): T  $draw
     *
     * @return T
     */
    public function whileWaiting(Closure $draw): mixed
    {
        $was = $this->inWaiting;
        $this->inWaiting = true;

        try {
            return $draw();
        } finally {
            $this->inWaiting = $was;
        }
    }

    /**
     * The outputs drawn only in a region that waits for a width, each once, in the order first drawn.
     *
     * @return list<array{code: string, output: string}>
     */
    public function waiting(): array
    {
        return array_values($this->waiting);
    }

    /**
     * The outputs the page itself drew, each once, in the order first drawn.
     *
     * @return list<array{code: string, output: string}>
     */
    public function entries(): array
    {
        return array_values($this->entries);
    }
}

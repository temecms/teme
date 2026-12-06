<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Careless;

use Teme\Contracts\Content\ContentPublished;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Settings\SettingsReader;

/**
 * Keeps the last site title it read after its constructor: rule 3.
 */
final class Careless implements Plugin
{
    private ?string $title = null;

    private Counter $counter;

    public function __construct(private readonly SettingsReader $settings)
    {
        $this->counter = new Counter;
        $this->title = null;
    }

    public function register(Hooks $hooks): void
    {
        $hooks->on(ContentPublished::class, function (ContentPublished $published): void {
            $this->title = $this->settings->string('general', 'site_title');
            $this->counter->add($published->item->id);
        });
    }

    public function title(): ?string
    {
        return $this->title;
    }
}

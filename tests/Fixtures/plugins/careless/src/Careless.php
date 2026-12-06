<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Careless;

use Closure;
use Teme\Contracts\Content\ContentPublished;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Settings\SettingsReader;

/**
 * Keeps the last site title it read after its constructor, in every way
 * a property can be written, and in the traits it uses: rule 3.
 */
final class Careless implements Plugin
{
    use Remembers;

    private ?string $title = null;

    private Counter $counter;

    private array $seen = [];

    private Closure $later;

    public function __construct(private readonly SettingsReader $settings)
    {
        $this->counter = new Counter;
        $this->title = null;
        $this->seen = [];
        $this->later = function (string $id): void {
            $this->seen[] = $id;
        };
        $count = fn (string $id): int => array_push($this->seen, $id);
        $this->seen[] = (string) $count('first');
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

    public function keep(string $name, string $value): void
    {
        $this->{$name} = $value;
        $this->$name = $value;
        array_push($this->seen, $value);
        $all = &$this->seen;
        sort($this->seen);
        $this->counter->add($value);
    }
}

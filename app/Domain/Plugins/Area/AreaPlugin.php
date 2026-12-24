<?php

/**
 * An enabled plugin that declares an area: its Composer name, code and
 * label, the area as declared, and its data while it runs in this process.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Area;

use Closure;
use Teme\Contracts\Admin\PluginArea;

final class AreaPlugin
{
    /**
     * What the running plugin hands over for its own screens and writes; null
     * when it has none or fails to. Asked for once, the first time it is
     * read: the menu needs only the declaration (issue 427).
     */
    public ?PluginArea $data {
        get {
            if ($this->given instanceof Closure) {
                $this->given = ($this->given)();
            }

            return $this->given;
        }
    }

    /**
     * @param  PluginArea|(Closure(): ?PluginArea)|null  $given  the area's data, or what asks the plugin for it
     */
    public function __construct(
        public readonly string $name,
        public readonly string $code,
        public readonly string $label,
        public readonly DeclaredArea $area,
        private PluginArea|Closure|null $given,
    ) {}

    /**
     * The permission the area's pages and writes need.
     */
    public function ability(): string
    {
        return PluginPermissions::name($this->code, $this->area->permission);
    }
}

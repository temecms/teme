<?php

/**
 * What ActivateTheme needs: the theme to draw the site with, by its code,
 * and who activates it.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Design\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class ActivateThemeInput implements OperationInput
{
    /**
     * @param  array<string, string>  $menus  a menu's ID for a place of the theme that would show none, by the place's setting key
     * @param  list<string>  $regions  the regions whose contents are copied from the theme left behind
     */
    public function __construct(
        public string $code,
        public string $actorId,
        /** @since 4.5.0 */
        public array $menus = [],
        /** @since 4.5.0 */
        public array $regions = [],
    ) {}

    public function actorId(): string
    {
        return $this->actorId;
    }
}

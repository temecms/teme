<?php

/**
 * What RunPluginPageAction needs: the plugin's code, the page it was run from, the
 * action's id, what the page sent with it, and the person who ran it.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class RunPluginPageActionInput implements OperationInput
{
    /**
     * @param  array<string, mixed>  $input  what the page sent with the action
     */
    public function __construct(
        public string $code,
        public string $page,
        public string $action,
        public array $input,
        public string $actorId,
        /** The item open in the editor, when the page fills a spot there. */
        public ?string $itemId = null,
        /** The file whose details are open, when the page fills the spot there. @since 2.11.0 */
        public ?string $mediaId = null,
    ) {}

    public function actorId(): string
    {
        return $this->actorId;
    }
}

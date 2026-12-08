<?php

/**
 * One editorial stage a plugin declared, as the lists and the editor draw it:
 * its stored value, its words in the person's language, its pill's tone and the
 * permission a person needs to move a draft into it.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Stages;

final readonly class DeclaredStage
{
    /**
     * @param  string  $value  `{code}:{key}`, as the item keeps it
     * @param  string|null  $permission  the plugin permission's full name (`plugin.{code}.{id}`), or null when whoever may edit the item may move it
     * @param  bool  $on  whether the plugin that declared it is enabled
     */
    public function __construct(
        public string $value,
        public string $code,
        public string $key,
        public string $label,
        public string $tone,
        public int $order,
        public ?string $permission,
        public string $plugin,
        public bool $on,
    ) {}

    /**
     * What the screens receive for it.
     *
     * @return array{value: string, label: string, tone: string, plugin: string, on: bool}
     */
    public function toArray(): array
    {
        return ['value' => $this->value, 'label' => $this->label, 'tone' => $this->tone, 'plugin' => $this->plugin, 'on' => $this->on];
    }
}

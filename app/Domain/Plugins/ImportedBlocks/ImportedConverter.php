<?php

/**
 * One block or shortcode of an old WordPress site that an enabled plugin
 * can take over, and the card it becomes.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\ImportedBlocks;

use App\Domain\Cards\Plugin\PluginCardDefinition;
use Teme\Contracts\Import\ConvertsImportedBlocks;

final readonly class ImportedConverter
{
    public function __construct(
        /** The plugin's Composer name, which its faults are recorded under. */
        public string $owner,
        public string $code,
        public string $pluginLabel,
        public string $kind,
        public string $name,
        public PluginCardDefinition $card,
        public ConvertsImportedBlocks $handler,
    ) {}

    /**
     * What the editor is told about it: the old block, the plugin and the
     * card's key.
     *
     * @return array{kind: string, name: string, plugin: string, pluginLabel: string, card: string}
     */
    public function forBrowser(): array
    {
        return ['kind' => $this->kind, 'name' => $this->name, 'plugin' => $this->code, 'pluginLabel' => $this->pluginLabel, 'card' => $this->card->key()];
    }
}

<?php

/**
 * Asks a plugin for the options of one of its own fields on items whose
 * manifest says "choices": "plugin" (issue 1764): when the editor opens, and
 * when a save changes the value. Within the editor's call budget; one that
 * throws or runs over gives none, and the fault is recorded under the plugin.
 *
 * @package Teme
 * @since   4.9.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Seo;

use App\Domain\Plugins\Editor\PanelChoices;
use App\Domain\Plugins\Editor\PanelReads;
use Teme\Contracts\Admin\OffersFieldChoices;

final readonly class PluginFieldChoices
{
    /** The socket's name for its time budget and faults, and the form a plugin is asked about. */
    public const string FORM = 'searchSection';

    public function __construct(private SeoPlugins $plugins) {}

    /**
     * The options the plugin lists now, in its order; null when it couldn't
     * answer.
     *
     * @return list<array{value: string, label: string}>|null
     */
    public function of(SeoPlugin $plugin, string $field): ?array
    {
        $running = $plugin->running;

        if (! $running instanceof OffersFieldChoices) {
            return null;
        }

        $given = $this->plugins->ask($plugin, self::FORM, OffersFieldChoices::class, PanelReads::CALL_BUDGET_MS, fn (): array => $running->fieldChoices(self::FORM, $field));

        if ($given === null) {
            return null;
        }

        ['options' => $options, 'refused' => $refused] = PanelChoices::read($given);

        if ($refused) {
            $this->plugins->fault($plugin, self::FORM, OffersFieldChoices::class, new SocketAnswerRefused("The choices of {$field} answered with the wrong shape."));
        }

        return $options;
    }
}

<?php

/**
 * Asks an editor panel for the options of one action field whose manifest
 * says "choices": "plugin", each time the panel is read: under the panel's
 * call budget, at most 50 options, labels as plain text. One that throws,
 * runs over or answers the wrong shape gives no options, and the fault is
 * recorded under the plugin.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Editor;

use App\Domain\Hooks\ListenerFaults;
use App\Domain\Plugins\Columns\ColumnClock;
use Teme\Contracts\Admin\FieldChoice;
use Teme\Contracts\Admin\OffersFieldChoices;
use Throwable;

final readonly class PanelChoices
{
    /** The most options one field may list. */
    public const int MOST_OPTIONS = 50;

    public function __construct(
        private ColumnClock $clock,
        private ListenerFaults $faults,
    ) {}

    /**
     * The options the panel lists for one field of one action, in the order
     * shown, each value once. Null when the panel couldn't answer in time or
     * doesn't offer choices for it.
     *
     * @return list<array{value: string, label: string}>|null
     */
    public function forAction(PanelPlugin $panel, string $action, string $field): ?array
    {
        if (! $panel->data instanceof OffersFieldChoices) {
            $this->fault($panel, new PanelAnswerRefused("{$panel->toolId()} doesn’t offer choices for {$action}.{$field}."));

            return null;
        }

        $started = $this->clock->nanoseconds();

        try {
            $given = $this->answer($panel->data, $action, $field);
        } catch (Throwable $failure) {
            $this->fault($panel, $failure);

            return null;
        }

        $took = $this->clock->nanoseconds() - $started;

        if ($took > PanelReads::CALL_BUDGET_MS * 1_000_000) {
            $this->fault($panel, new PanelTooSlow($panel->toolId(), intdiv($took, 1_000_000)));

            return null;
        }

        ['options' => $options, 'refused' => $refused] = self::read($given);

        if ($refused) {
            $this->fault($panel, new PanelAnswerRefused("The choices of {$action}.{$field} answered with the wrong shape."));
        }

        return $options;
    }

    /**
     * A plugin's answer as options: labels as plain text, each value once, at
     * most 50; and whether any part of it had the wrong shape.
     *
     * @return array{options: list<array{value: string, label: string}>, refused: bool}
     *
     * @since 4.9.1
     */
    public static function read(mixed $given): array
    {
        $options = [];
        $seen = [];
        $refused = ! is_array($given);

        foreach (is_array($given) ? $given : [] as $choice) {
            if (! $choice instanceof FieldChoice) {
                $refused = true;

                continue;
            }

            $value = mb_substr(trim(strip_tags($choice->value)), 0, 191);
            $label = mb_substr(trim(strip_tags($choice->label)), 0, 120);

            if ($value === '' || $label === '' || isset($seen[$value])) {
                continue;
            }

            $seen[$value] = true;
            $options[] = ['value' => $value, 'label' => $label];

            if (count($options) === self::MOST_OPTIONS) {
                break;
            }
        }

        return ['options' => $options, 'refused' => $refused];
    }

    /**
     * What the plugin answers, untyped: it is checked by the caller, whatever
     * the interface says it returns.
     */
    private function answer(OffersFieldChoices $data, string $action, string $field): mixed
    {
        return $data->fieldChoices($action, $field);
    }

    private function fault(PanelPlugin $panel, Throwable $failure): void
    {
        try {
            $this->faults->record($panel->name, "{$panel->name}#editor-panel", OffersFieldChoices::class, $failure);
        } catch (Throwable) {
            // A fault that can't be recorded never stops the editor.
        }
    }
}

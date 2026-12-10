<?php

/**
 * Refuses to switch Most read on for a list while no figures source is
 * chosen. A list that already had it ticked keeps it, so a choice made
 * earlier survives a save made without a source (issue 609).
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Figures;

use App\Domain\Settings\ReadingSettingsGroup;
use App\Domain\Settings\SettingsCheck;
use Teme\Contracts\Settings\SettingsReader;

final readonly class MostReadCheck implements SettingsCheck
{
    public function __construct(
        private SettingsReader $settings,
        private FiguresSource $source,
    ) {}

    public function group(): string
    {
        return ReadingSettingsGroup::KEY;
    }

    public function problems(array $values): array
    {
        $problems = [];
        $sourceChosen = null;

        foreach (array_values(ListSorts::LISTS) as $key) {
            $sent = $values[$key] ?? null;

            if (! is_array($sent) || ! in_array(ListSorts::MOST_READ, $sent, true)) {
                continue;
            }

            $stored = $this->settings->get(ReadingSettingsGroup::KEY, $key);

            if (is_array($stored) && in_array(ListSorts::MOST_READ, $stored, true)) {
                continue;
            }

            $sourceChosen ??= $this->source->collecting();

            if (! $sourceChosen) {
                $problems["values.{$key}"] = __('“Most read” needs figures from a source. Choose one on Plugins › Provider choices.');
            }
        }

        return $problems;
    }
}

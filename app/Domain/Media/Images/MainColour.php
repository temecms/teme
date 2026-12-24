<?php

/**
 * The main colour among a picture's pixels (issue 1215). A plain average
 * turns most photos brown, so pixels are grouped by hue, each counted by how
 * colourful it is, and the strongest group gives the colour. A picture with
 * hardly any colour in it gives its average, which is a grey.
 *
 * @package Teme
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Images;

final class MainColour
{
    /** How many groups the colour wheel is cut into. */
    private const int GROUPS = 12;

    /** Below this share of full colour across the whole picture, the strongest group is only a tint on a grey. */
    private const float FAINT = 0.02;

    /**
     * The colour as #rrggbb, or null when there are no pixels.
     *
     * @param  list<array{0: int, 1: int, 2: int}>  $pixels  red, green and blue, 0 to 255
     */
    public static function of(array $pixels): ?string
    {
        if ($pixels === []) {
            return null;
        }

        $groups = array_fill(0, self::GROUPS, [0.0, 0.0, 0.0, 0.0]);
        $all = [0.0, 0.0, 0.0, 0.0];

        foreach ($pixels as [$red, $green, $blue]) {
            $strongest = max($red, $green, $blue);
            $range = $strongest - min($red, $green, $blue);
            self::add($all, $red, $green, $blue, 1.0);

            if ($range === 0) {
                continue;
            }

            $sixth = match ($strongest) {
                $red => fmod(($green - $blue) / $range + 6, 6),
                $green => ($blue - $red) / $range + 2,
                default => ($red - $green) / $range + 4,
            };

            // Rounded, so pure red sits in the middle of its group rather than on an edge.
            self::add($groups[(int) round($sixth / 6 * self::GROUPS) % self::GROUPS], $red, $green, $blue, $range / 255);
        }

        $best = $all;
        $weight = self::FAINT * count($pixels);

        foreach ($groups as $group) {
            if ($group[3] > $weight) {
                [$best, $weight] = [$group, $group[3]];
            }
        }

        return sprintf('#%02x%02x%02x', (int) round($best[0] / $best[3]), (int) round($best[1] / $best[3]), (int) round($best[2] / $best[3]));
    }

    /**
     * @param  array{0: float, 1: float, 2: float, 3: float}  $group
     */
    private static function add(array &$group, int $red, int $green, int $blue, float $weight): void
    {
        $group[0] += $red * $weight;
        $group[1] += $green * $weight;
        $group[2] += $blue * $weight;
        $group[3] += $weight;
    }
}

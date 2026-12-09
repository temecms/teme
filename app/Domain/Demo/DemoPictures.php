<?php

/**
 * Draws the pictures a demo site and the testing kit use: a soft gradient with a few circles, in a colour the
 * seed picks, saved as a JPEG in the temporary folder. Nothing is downloaded, so a demo site needs no network.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Demo;

use Illuminate\Support\Str;

final class DemoPictures
{
    /**
     * Returns the path of a new JPEG of this size, its colours chosen by the seed: the same seed draws the same
     * picture.
     */
    public static function file(int $seed, int $width = 1600, int $height = 900): string
    {
        $image = imagecreatetruecolor($width, $height);
        $hue = ($seed * 47) % 360;

        for ($y = 0; $y < $height; $y++) {
            [$red, $green, $blue] = self::colour($hue, 0.55, 0.88 - 0.38 * $y / $height);
            imageline($image, 0, $y, $width, $y, (int) imagecolorallocate($image, $red, $green, $blue));
        }

        for ($circle = 0; $circle < 4; $circle++) {
            [$red, $green, $blue] = self::colour(($hue + 30 * ($circle + 1)) % 360, 0.5, 0.8);
            $colour = (int) imagecolorallocatealpha($image, $red, $green, $blue, 90);
            $size = (int) ($height * (0.3 + 0.18 * (($seed + $circle) % 4)));
            imagefilledellipse($image, (int) ($width * (0.15 + 0.23 * $circle)), (int) ($height * (0.3 + 0.2 * (($seed + $circle) % 3))), $size, $size, $colour);
        }

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'teme-demo-'.Str::random(12).'.jpg';
        imagejpeg($image, $path, 85);

        return $path;
    }

    /**
     * An RGB colour from a hue in degrees, a saturation and a lightness, each from 0 to 1 but the hue.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    private static function colour(int $hue, float $saturation, float $lightness): array
    {
        $chroma = (1 - abs(2 * $lightness - 1)) * $saturation;
        $second = $chroma * (1 - abs(fmod($hue / 60, 2) - 1));
        $match = $lightness - $chroma / 2;
        [$red, $green, $blue] = match (intdiv($hue, 60)) {
            0 => [$chroma, $second, 0],
            1 => [$second, $chroma, 0],
            2 => [0, $chroma, $second],
            3 => [0, $second, $chroma],
            4 => [$second, 0, $chroma],
            default => [$chroma, 0, $second],
        };

        return [(int) round(($red + $match) * 255), (int) round(($green + $match) * 255), (int) round(($blue + $match) * 255)];
    }
}

<?php

/**
 * What a picture's file name says, as words a person would write (issue
 * 590): "harbour-at-dawn-1024x768.jpg" says "Harbour at dawn". A camera's
 * or a phone's own name, such as IMG_2041, says nothing.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media;

use Illuminate\Support\Str;
use Normalizer;

final class WordsFromName
{
    /** Words a camera, a phone or a program names a file with: a name of nothing else says nothing. */
    private const array SAY_NOTHING = [
        'img', 'image', 'images', 'dsc', 'dscn', 'dscf', 'dcim', 'pxl', 'mvimg', 'gopr', 'pano', 'photo', 'picture', 'pic', 'screenshot', 'screen', 'shot',
        'snapshot', 'scan', 'untitled', 'unnamed', 'download', 'file', 'copy', 'final', 'edited', 'new', 'whatsapp', 'signal', 'telegram', 'fb', 'at', 'am', 'pm', 'wa', 'of',
    ];

    /**
     * The words, with a capital first, or null when the name holds none.
     */
    public static function of(string $filename): ?string
    {
        $name = pathinfo($filename, PATHINFO_FILENAME);
        $composed = Normalizer::normalize($name, Normalizer::FORM_C);
        $name = $composed === false ? $name : $composed;
        // A size WordPress and image programs add, and the mark of a second copy.
        $name = (string) preg_replace(['/[-_ ](?:\d{2,5}x\d{2,5}|scaled|e\d{10,13})(?=$|[-_ .(])/iu', '/\s*\(\d{1,3}\)$/u'], '', $name);
        $words = trim((string) preg_replace('/[\s_+.\-–—]+/u', ' ', $name));

        // The end's number counts copies; one before it, as in "Expo 2027 opening", belongs to the words.
        $shorter = (string) preg_replace('/ \d{1,3}$/u', '', $words);
        $words = self::says($shorter) ? $shorter : $words;

        return self::says($words) ? Str::ucfirst($words) : null;
    }

    /**
     * Whether any of these words means something: three letters or more in
     * a row, or a letter of a script that writes a word with fewer, that
     * isn't a camera's name, a date or a run of a random code.
     */
    private static function says(string $words): bool
    {
        foreach (explode(' ', mb_strtolower($words)) as $word) {
            if (in_array($word, self::SAY_NOTHING, true)) {
                continue;
            }

            if (preg_match('/^[\p{L}\p{M}\'’]{3,}$/u', $word) === 1 || preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Thai}]/u', $word) === 1) {
                return true;
            }
        }

        return false;
    }
}

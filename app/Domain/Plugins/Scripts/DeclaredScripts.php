<?php

/**
 * What a plugin's manifest declares for its scripts under contributes.scripts
 * (docs/guides/developers/plugins/scripts.md): one built JavaScript file per output, where
 * an output is a card or a page insertion. Checks each entry's shape and the capability
 * that lets it run, so a bad declaration is refused at enable rather than linked on a page.
 *
 * @package Teme
 * @since   1.9.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Scripts;

use Teme\Contracts\Insertions\ConsentKind;
use Teme\Contracts\Plugins\Capability;

final class DeclaredScripts
{
    /** An output: `card:<id>`, `insertion:<id>`, `insertions` or `group:<name>`. */
    private const string OUTPUT = '/^(card:[a-z][a-z0-9-]{1,40}|insertion:[a-z][a-z0-9-]{1,40}|insertions|group:[a-z][a-z0-9-]{1,40})$/';

    /** The start of an output that names a group of insertions the plugin declares in code. @since 1.22.0 */
    public const string GROUP = 'group:';

    /** A group's name, as a plugin's insertionGroups() gives it. @since 1.22.0 */
    public const string GROUP_NAME = '/^[a-z][a-z0-9-]{1,40}$/D';

    /** The output that covers every insertion the plugin draws, linked once per page. @since 1.11.0 */
    public const string EVERY_INSERTION = 'insertions';

    /**
     * Whether a declared output covers an output drawn: the same output, or every insertion for the
     * insertions output.
     *
     * @since 1.11.0
     */
    public static function covers(string $declared, string $drawn): bool
    {
        return $declared === $drawn || ($declared === self::EVERY_INSERTION && str_starts_with($drawn, 'insertion:'));
    }

    /** Most scripts a plugin may declare. */
    private const int MOST = 40;

    /**
     * The problems with what a plugin declared under contributes.scripts, or none. A file is a
     * relative path to a .js file inside the package, each output has at most one script, a card
     * output names a card the plugin declares, and the plugin must ask for site.scripts.
     *
     * The capability is checked only when the capabilities are given, as with the image service: null where the
     * manifest's validator already held the contributes to them, as when a plugin starts (consent covers it then).
     *
     * @param  array<array-key, mixed>  $contributes
     * @param  list<string>|null  $capabilities
     *
     * @return list<string>
     */
    public static function errors(array $contributes, ?array $capabilities): array
    {
        if (! array_key_exists('scripts', $contributes)) {
            return [];
        }

        $scripts = $contributes['scripts'];

        if (! is_array($scripts) || ! array_is_list($scripts)) {
            return [__('scripts must list the plugin’s scripts.')];
        }

        if (count($scripts) > self::MOST) {
            return [__('A plugin can declare at most 40 scripts.')];
        }

        if ($scripts !== [] && $capabilities !== null && ! in_array(Capability::SiteScripts->value, $capabilities, true)) {
            return [__('The plugin declares scripts, but it doesn’t ask for :capability.', ['capability' => Capability::SiteScripts->value])];
        }

        $errors = [];
        $outputs = [];
        $cards = self::cardIds($contributes);

        foreach ($scripts as $script) {
            $script = is_array($script) ? $script : [];
            $output = is_string($script['output'] ?? null) ? $script['output'] : '';
            $file = is_string($script['file'] ?? null) ? $script['file'] : '';

            if (preg_match(self::OUTPUT, $output) !== 1) {
                $errors[] = __('A script’s output must be card:<id>, insertion:<id>, insertions or group:<name>.');
            } elseif (str_starts_with($output, 'card:') && ! in_array(substr($output, 5), $cards, true)) {
                $errors[] = __('A script names a card the plugin doesn’t declare.');
            }

            if (in_array($output, $outputs, true)) {
                $errors[] = __('Each output can have one script.');
            }

            $outputs[] = $output;

            if (! self::isPackageJs($file)) {
                $errors[] = __('A script must be a .js file inside the plugin’s package.');
            }

            if (array_key_exists('consent', $script) && (! is_string($script['consent']) || ConsentKind::tryFrom($script['consent']) === null)) {
                $errors[] = __('A script’s consent must be necessary, preferences, statistics or marketing.');
            }
        }

        return $errors;
    }

    /**
     * The declared scripts, each as its output and its file, from what the manifest's contributes
     * gives. Entries that don't check are skipped.
     *
     * @param  array<array-key, mixed>  $contributes
     *
     * @return list<array{output: string, file: string, consent: string|null}> consent is the kind the script waits for, null when it declares none
     */
    public static function entries(array $contributes): array
    {
        $scripts = is_array($contributes['scripts'] ?? null) ? $contributes['scripts'] : [];
        $entries = [];

        foreach ($scripts as $script) {
            $script = is_array($script) ? $script : [];
            $output = is_string($script['output'] ?? null) ? $script['output'] : '';
            $file = is_string($script['file'] ?? null) ? $script['file'] : '';

            if (preg_match(self::OUTPUT, $output) === 1 && self::isPackageJs($file)) {
                $kind = is_string($script['consent'] ?? null) ? ConsentKind::tryFrom($script['consent'])?->value : null;
                $entries[] = ['output' => $output, 'file' => $file, 'consent' => $kind];
            }
        }

        return $entries;
    }

    /**
     * The ids of the cards the plugin declares, so a card's script can name one that exists.
     *
     * @param  array<array-key, mixed>  $contributes
     *
     * @return list<string>
     */
    private static function cardIds(array $contributes): array
    {
        $cards = is_array($contributes['cards'] ?? null) ? $contributes['cards'] : [];

        return array_values(array_filter(array_map(
            fn (mixed $card): ?string => is_array($card) && is_string($card['id'] ?? null) ? $card['id'] : null,
            $cards,
        ), fn (?string $id): bool => $id !== null));
    }

    /**
     * Whether a path is a relative .js path with no parent segments, no leading slash and no backslashes.
     */
    private static function isPackageJs(string $file): bool
    {
        return preg_match('/\.js\z/', $file) === 1
            && ! str_starts_with($file, '/')
            && ! str_contains($file, '\\')
            && ! in_array('..', explode('/', $file), true);
    }
}

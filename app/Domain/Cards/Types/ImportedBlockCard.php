<?php

/**
 * A plugin's block or shortcode from the old WordPress site that carried
 * settings but drew nothing the importer could keep: its name, its settings
 * and its original text, kept so a Teme plugin can take it over later.
 * Readers and feeds see nothing. Only the importer adds one (issue 970).
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cards\Types;

use App\Domain\Cards\CardAttribute;
use App\Domain\Cards\CardMenuEntry;
use App\Domain\Cards\CardReference;
use App\Domain\Cards\CardType;
use App\Domain\Cards\ChangeList;
use App\Domain\Cards\DocumentSchema;
use App\Domain\Cards\RenderContext;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ImportedBlockCard implements CardType
{
    /** What a card was on the old site. */
    public const array KINDS = ['block', 'shortcode'];

    /** The most bytes its settings, and its original text, may take each. */
    public const int MOST_BYTES = 16384;

    public function name(): string
    {
        return 'imported-block';
    }

    public function label(): string
    {
        return 'Imported plugin block';
    }

    public function description(): string
    {
        return 'A plugin’s block or shortcode from the old WordPress site, kept with its settings so a plugin can take it over. Readers see nothing. Only the importer adds one.';
    }

    public function since(): string
    {
        return '1.21.0';
    }

    public function attributes(): array
    {
        return [
            'id' => new CardAttribute('id', ['required', 'string', 'regex:'.DocumentSchema::NODE_ID]),
            'kind' => new CardAttribute('kind', ['required', 'in:'.implode(',', self::KINDS)]),
            'name' => new CardAttribute('name', ['required', 'string', 'min:1', 'max:200']),
            // The plugin on the old site, when the export says; the companion doesn't yet.
            'plugin' => new CardAttribute('plugin', ['nullable', 'string', 'max:200']),
            'settings' => new CardAttribute('settings', ['array'], []),
            'original' => new CardAttribute('original', ['nullable', 'string']),
        ];
    }

    /**
     * Never offered by + Insert or the slash menu: only the importer adds one.
     */
    public function menu(): CardMenuEntry
    {
        return new CardMenuEntry('Imported plugin block', 'Cards', ['imported', 'wordpress', 'plugin', 'shortcode'], 'puzzle', inMenus: false);
    }

    /**
     * Nothing, on every page: a plugin that takes the block over draws its own card.
     */
    public function renderHtml(array $attrs, RenderContext $context): string
    {
        return '';
    }

    public function plainText(array $attrs): string
    {
        return '';
    }

    /**
     * The articles and files its settings point at by ID.
     */
    public function references(array $attrs): array
    {
        $found = [];
        $settings = is_array($attrs['settings'] ?? null) ? $attrs['settings'] : [];

        array_walk_recursive($settings, function (mixed $value) use (&$found): void {
            $target = is_string($value) ? DocumentSchema::linkTarget($value) : null;

            if ($target !== null && in_array($target['kind'], ['content', 'media'], true)) {
                $found[$target['kind'].':'.$target['id']] = new CardReference($target['kind'], $target['id']);
            }
        });

        return array_values($found);
    }

    /**
     * Its settings and its original text each fit 16 KB, and hold characters
     * a JSONB column can keep.
     */
    public function validate(array $attrs): void
    {
        $settings = is_array($attrs['settings'] ?? null) ? $attrs['settings'] : [];
        $original = is_string($attrs['original'] ?? null) ? $attrs['original'] : '';

        if (! self::fits($settings, $original)) {
            throw ValidationException::withMessages(['settings' => __('An imported block keeps at most 16 KB of settings and 16 KB of its original text.')]);
        }
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function describeChange(array $before, array $after): string
    {
        $parts = [];

        foreach (['settings', 'original'] as $key) {
            if (ChangeList::differs($before, $after, $key)) {
                $parts[] = "{$key} changed";
            }
        }

        return ChangeList::line($this->label(), $parts);
    }

    /**
     * Whether these settings and this text can be kept: each within 16 KB,
     * valid UTF-8, no NUL.
     *
     * @param  array<mixed>  $settings
     */
    public static function fits(array $settings, string $original): bool
    {
        $json = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        return $json !== false
            && strlen($json) <= self::MOST_BYTES
            && strlen($original) <= self::MOST_BYTES
            && ! str_contains($json.$original, "\0")
            && mb_check_encoding($original, 'UTF-8');
    }

    /**
     * The node the importer puts in a document: a new node ID, what the
     * block or shortcode was and said.
     *
     * @param  array<string, mixed>  $settings
     *
     * @return array{type: string, attrs: array<string, mixed>}
     */
    public static function node(string $kind, string $name, array $settings, string $original, ?string $plugin = null): array
    {
        return ['type' => 'imported-block', 'attrs' => [
            'id' => (string) Str::ulid(),
            'kind' => $kind,
            'name' => $name,
            'plugin' => $plugin,
            'settings' => $settings,
            'original' => $original,
        ]];
    }
}

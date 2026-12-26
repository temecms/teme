<?php

/**
 * What a plugin's page shows when the plugin says it itself (issues 1785, 1786 and
 * 1787): the parts it gave, each checked, its words cleaned and shortened, its
 * buttons and links turned into addresses this person may open. One that isn't a
 * part, or stands where it can't, is left out and recorded; the rest is drawn.
 *
 * @package Teme
 * @since   4.3.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Area;

use App\Domain\Contents\Models\Content;
use App\Domain\Plugins\Columns\CellText;
use App\Domain\Plugins\Pages\PluginPageFiles;
use App\Models\User;
use Illuminate\Support\Str;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\Part;
use Teme\Contracts\Admin\PartBar;
use Teme\Contracts\Admin\PartButton;
use Teme\Contracts\Admin\PartLink;

/**
 * @phpstan-type Button array{label: string, href: string|null, action: string|null, value: string, question: string, explanation: string}
 */
final class AreaParts
{
    /** The most parts a page holds, those inside others counted. */
    public const int MOST = 40;

    /** An action, as its button names it. */
    public const string ACTION = '/^[a-z][a-z0-9-]{1,39}$/D';

    /** The longest value a button carries. */
    public const int MOST_VALUE = 191;

    /** The parts that hold others. */
    private const array HOLDERS = ['side-by-side', 'tabs', 'fold'];

    private const int TITLE = 120;

    private const int TEXT = 600;

    private int $count = 0;

    private bool $refused = false;

    /** @var list<string> */
    private array $blocks = [];

    /** @var array<string, string|null> each item's address in the editor, asked once */
    private array $items = [];

    public function __construct(
        private readonly AreaReads $reads,
        private readonly PluginPageFiles $files,
    ) {}

    /**
     * The page's parts, the ids of its own blocks among them, and the line to
     * show when the plugin couldn't say.
     *
     * @return array{parts: list<array<string, mixed>>, blocks: list<string>, failed: string|null}
     */
    public function for(AreaPlugin $plugin, string $page, User $person, AreaContext $context): array
    {
        $this->count = 0;
        $this->refused = false;
        $this->blocks = [];
        $failed = null;
        $given = $this->reads->parts($plugin, $page, $context, $failed);

        if ($given === null) {
            return ['parts' => [], 'blocks' => [], 'failed' => $failed];
        }

        $parts = $this->clean($given, $plugin, $page, $person, false);

        if ($this->refused) {
            $this->reads->refuse($plugin, "Some parts of the page {$page} couldn't be drawn as given.");
        }

        return ['parts' => $parts, 'blocks' => $this->blocks, 'failed' => null];
    }

    /**
     * The parts that can be drawn, in order; one that can't is left out, and noted in $refused.
     *
     * @param  array<array-key, mixed>  $given
     *
     * @return list<array<string, mixed>>
     *
     * @phpstan-impure
     */
    private function clean(array $given, AreaPlugin $plugin, string $page, User $person, bool $inside): array
    {
        $parts = [];

        foreach ($given as $part) {
            if ($this->count >= self::MOST) {
                $this->refused = true;

                break;
            }

            $drawn = $part instanceof Part ? $this->part($part, $plugin, $page, $person, $inside) : null;

            if ($drawn === null) {
                $this->refused = true;

                continue;
            }

            $parts[] = ['kind' => $part->kind, ...$drawn];
        }

        return $parts;
    }

    /**
     * One part as the page draws it, or null for one it can't.
     *
     * @return array<string, mixed>|null
     */
    private function part(Part $part, AreaPlugin $plugin, string $page, User $person, bool $inside): ?array
    {
        $this->count++;

        if (in_array($part->kind, self::HOLDERS, true)) {
            if ($inside) {
                return null;
            }

            return [
                'label' => $this->text($part->data['label'] ?? '', self::TITLE),
                'inside' => array_map(fn (array $one): array => [
                    'title' => $this->text($one['title'], self::TITLE),
                    'parts' => $this->clean($one['parts'], $plugin, $page, $person, true),
                ], $part->inside),
            ];
        }

        $words = ['title' => $this->text($part->data['title'] ?? '', self::TITLE), 'text' => $this->text($part->data['text'] ?? '', self::TEXT)];

        return match ($part->kind) {
            'heading' => $words['title'] === '' ? null : $words,
            'small', 'copy' => $words['text'] === '' ? null : $words,
            'text', 'nothing-yet' => $words['title'] === '' ? null : [...$words, 'button' => $this->button($part->data['button'] ?? null, $plugin)],
            'bars' => [...$words, 'bars' => $this->bars($part->data['bars'])],
            'values' => [...$words, 'values' => $this->values($part->data['values'], $person)],
            'picture' => $this->picture($part, $plugin, $page),
            'block' => $this->block($part, $plugin, $page),
            default => null,
        };
    }

    /**
     * @return list<array{label: string, value: float, outOf: float, shown: string}>
     */
    private function bars(mixed $bars): array
    {
        $drawn = [];

        foreach (is_array($bars) ? $bars : [] as $bar) {
            if (! $bar instanceof PartBar || ! is_finite($bar->value) || ! is_finite($bar->outOf) || $bar->outOf <= 0) {
                $this->refused = true;

                continue;
            }

            $value = min(max($bar->value, 0.0), $bar->outOf);
            $shown = $this->text($bar->shown, 40);
            $drawn[] = [
                'label' => $this->text($bar->label, self::TITLE),
                'value' => $value,
                'outOf' => $bar->outOf,
                'shown' => $shown !== '' ? $shown : round($value / $bar->outOf * 100).'%',
            ];
        }

        return $drawn;
    }

    /**
     * @return list<array{name: string, value: string, href: string|null}>
     */
    private function values(mixed $values, User $person): array
    {
        $drawn = [];

        foreach (is_array($values) ? $values : [] as $name => $value) {
            if (! is_string($value) && ! $value instanceof PartLink) {
                $this->refused = true;

                continue;
            }

            $drawn[] = [
                'name' => $this->text((string) $name, self::TITLE),
                'value' => $this->text($value instanceof PartLink ? $value->text : $value, self::TEXT),
                'href' => $value instanceof PartLink ? $this->item($value->itemId, $person) : null,
            ];
        }

        return $drawn;
    }

    /**
     * @return array{src: string, alt: string}|null
     */
    private function picture(Part $part, AreaPlugin $plugin, string $page): ?array
    {
        $path = is_string($part->data['path'] ?? null) ? $part->data['path'] : '';
        $address = in_array($path, $plugin->area->page($page)['pictures'] ?? [], true) ? $this->files->pictureUrl($plugin->code, $path) : null;

        return $address === null ? null : ['src' => $address, 'alt' => $this->text($part->data['alt'] ?? '', self::TITLE)];
    }

    /**
     * @return array{id: string}|null
     */
    private function block(Part $part, AreaPlugin $plugin, string $page): ?array
    {
        $id = is_string($part->data['id'] ?? null) ? $part->data['id'] : '';

        // Drawn once: its data is asked for by its id.
        if ($plugin->area->block($page, $id) === null || in_array($id, $this->blocks, true)) {
            return null;
        }

        $this->blocks[] = $id;

        return ['id' => $id];
    }

    /**
     * @return Button|null
     */
    private function button(mixed $button, AreaPlugin $plugin): ?array
    {
        if (! $button instanceof PartButton) {
            return null;
        }

        $label = $this->text($button->label, 40);
        $href = match (true) {
            $button->page === null => null,
            $button->page === 'settings' => route('plugins.area.settings', ['code' => $plugin->code], false),
            $plugin->area->page($button->page) !== null => route('plugins.area.show', [$plugin->code, $button->page], false),
            default => null,
        };
        $presses = $button->action !== null && preg_match(self::ACTION, $button->action) === 1 && mb_strlen($button->value) <= self::MOST_VALUE;

        if ($label === '' || ($href === null && ! $presses)) {
            $this->refused = true;

            return null;
        }

        return [
            'label' => $label,
            'href' => $href,
            'action' => $href === null ? $button->action : null,
            'value' => $button->value,
            'question' => $this->text($button->question, self::TITLE),
            'explanation' => $this->text($button->explanation, self::TEXT),
        ];
    }

    private function item(string $id, User $person): ?string
    {
        if (! array_key_exists($id, $this->items)) {
            $content = Str::isUlid($id) ? Content::query()->find($id) : null;
            $this->items[$id] = $content !== null && $person->can('update', $content) ? route('content.edit', ['content' => $content->id], false) : null;
        }

        return $this->items[$id];
    }

    private function text(mixed $text, int $most): string
    {
        return is_string($text) ? (CellText::clean($text, $most) ?? '') : '';
    }
}

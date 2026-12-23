<?php

/**
 * A media source an enabled plugin declares and was granted media.sources
 * for, with the plugin that offers it.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Sources;

use App\Domain\Plugins\Seo\SeoPlugin;

final readonly class MediaSourceOffer
{
    /**
     * @param  list<array{id: string, label: string, any: string, options: list<array{value: string, label: string}>}>  $filters
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $icon,
        public SeoPlugin $plugin,
        public array $filters = [],
    ) {}

    /**
     * The values asked for that this source declares, by filter ID: any other is dropped.
     *
     * @param  array<array-key, mixed>  $asked
     *
     * @return array<string, string>
     */
    public function chosen(array $asked): array
    {
        $chosen = [];

        foreach ($this->filters as $filter) {
            $value = $asked[$filter['id']] ?? null;

            if (is_string($value) && in_array($value, array_column($filter['options'], 'value'), true)) {
                $chosen[$filter['id']] = $value;
            }
        }

        return $chosen;
    }

    /** The source's key in the picker's address: the plugin's code, a slash and its ID. */
    public function key(): string
    {
        return $this->plugin->code.'/'.$this->id;
    }
}

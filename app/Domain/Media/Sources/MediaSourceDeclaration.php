<?php

/**
 * What a plugin's manifest declares for media sources
 * (docs/guides/developers/plugins/media-sources.md): each source's ID, label
 * and icon, how they are checked, and what a starting plugin must hand over
 * for them.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Sources;

use App\Domain\Plugins\Manifest;
use Teme\Contracts\Media\HasMediaSources;
use Teme\Contracts\Plugins\Capability;

/**
 * The media sources a manifest declares, read the way the import readers'
 * declaration reads its own: the validator refuses a malformed declaration
 * first, so a source read from a manifest is well formed.
 */
final class MediaSourceDeclaration
{
    /** A source's ID: a lower-case word, with hyphens. */
    public const string ID = '/^[a-z][a-z0-9-]{0,39}$/D';

    /** An icon's name: a lower-case word, with hyphens. */
    public const string ICON = '/^[a-z][a-z0-9-]{0,29}$/D';

    /** The most sources one plugin declares. */
    public const int MOST = 4;

    /** A filter's value: a lower-case word or number, with hyphens. */
    public const string VALUE = '/^[a-z0-9][a-z0-9-]{0,39}$/D';

    /** The most filters one source declares. */
    public const int MOST_FILTERS = 4;

    /** The most choices one filter declares. */
    public const int MOST_OPTIONS = 20;

    /**
     * The sources the manifest declares, each as its ID, label, icon and filters.
     *
     * @return list<array{id: string, label: string, icon: string, filters: list<array{id: string, label: string, any: string, options: list<array{value: string, label: string}>}>}>
     */
    public static function of(Manifest $manifest): array
    {
        $declared = $manifest->contributes()['mediaSources'] ?? [];

        if (! is_array($declared) || ! array_is_list($declared)) {
            return [];
        }

        $sources = [];

        foreach ($declared as $source) {
            if (! is_array($source) || ! is_string($source['id'] ?? null) || ! is_string($source['label'] ?? null)) {
                continue;
            }

            $sources[] = ['id' => $source['id'], 'label' => $source['label'], 'icon' => is_string($source['icon'] ?? null) ? $source['icon'] : 'photo', 'filters' => self::filters($source['filters'] ?? [])];
        }

        return $sources;
    }

    /**
     * The filters of one source, as the validator let them through.
     *
     * @return list<array{id: string, label: string, any: string, options: list<array{value: string, label: string}>}>
     */
    private static function filters(mixed $declared): array
    {
        return ! self::filtersHold($declared) ? [] : array_map(fn (array $filter): array => [
            'id' => $filter['id'],
            'label' => $filter['label'],
            'any' => $filter['any'] ?? __('Any'),
            'options' => array_map(fn (array $option): array => ['value' => $option['value'], 'label' => $option['label']], $filter['options']),
        ], $declared);
    }

    /**
     * Whether this is a well-formed list of filters.
     *
     * @phpstan-assert-if-true list<array{id: string, label: string, any?: string, options: list<array{value: string, label: string}>}> $declared
     */
    private static function filtersHold(mixed $declared): bool
    {
        $label = fn (mixed $text): bool => is_string($text) && trim($text) !== '' && mb_strlen($text) <= 40;

        if (! is_array($declared) || ! array_is_list($declared) || $declared === [] || count($declared) > self::MOST_FILTERS) {
            return false;
        }

        foreach ($declared as $filter) {
            if (! is_array($filter) || array_diff(array_keys($filter), ['id', 'label', 'any', 'options']) !== []
                || ! is_string($filter['id'] ?? null) || preg_match(self::ID, $filter['id']) !== 1
                || ! $label($filter['label'] ?? null) || (array_key_exists('any', $filter) && ! $label($filter['any']))
                || ! is_array($filter['options'] ?? null) || ! array_is_list($filter['options']) || $filter['options'] === [] || count($filter['options']) > self::MOST_OPTIONS) {
                return false;
            }

            foreach ($filter['options'] as $option) {
                if (! is_array($option) || array_diff(array_keys($option), ['value', 'label']) !== [] || ! is_string($option['value'] ?? null) || preg_match(self::VALUE, $option['value']) !== 1 || ! $label($option['label'] ?? null)) {
                    return false;
                }
            }

            if (count(array_unique(array_column($filter['options'], 'value'))) !== count($filter['options'])) {
                return false;
            }
        }

        return count(array_unique(array_column($declared, 'id'))) === count($declared);
    }

    /**
     * Why the declaration can't be used, or nothing when it can. The
     * capability is checked only when the capabilities are given, as when a
     * manifest is read.
     *
     * @param  array<array-key, mixed>  $contributes
     * @param  list<string>|null  $capabilities
     *
     * @return list<string>
     */
    public static function errors(array $contributes, ?array $capabilities): array
    {
        if (! array_key_exists('mediaSources', $contributes)) {
            return [];
        }

        $declared = $contributes['mediaSources'];

        if (! is_array($declared) || ! array_is_list($declared) || $declared === [] || count($declared) > self::MOST) {
            return [__('Its mediaSources must be a list of one to :most sources.', ['most' => self::MOST])];
        }

        $errors = [];
        $ids = [];

        foreach ($declared as $source) {
            if (! is_array($source) || array_diff(array_keys($source), ['id', 'label', 'icon', 'filters']) !== [] || ! isset($source['id'], $source['label'])) {
                $errors[] = __('Each media source must be an object of an id, a label and, if it wants them, an icon and filters.');

                continue;
            }

            if (! is_string($source['id']) || preg_match(self::ID, $source['id']) !== 1) {
                $errors[] = __('A media source’s id must be a lower-case word of up to 40 characters, with hyphens.');
            } elseif (in_array($source['id'], $ids, true)) {
                $errors[] = __('Two media sources share the id :id.', ['id' => $source['id']]);
            } else {
                $ids[] = $source['id'];
            }

            if (! is_string($source['label']) || trim($source['label']) === '' || mb_strlen($source['label']) > 40) {
                $errors[] = __('A media source’s label must be text of 1 to 40 characters.');
            }

            if (isset($source['icon']) && (! is_string($source['icon']) || preg_match(self::ICON, $source['icon']) !== 1)) {
                $errors[] = __('A media source’s icon must be a lower-case word of up to 30 characters, with hyphens.');
            }

            if (array_key_exists('filters', $source) && ! self::filtersHold($source['filters'])) {
                $errors[] = __('A media source’s filters must be a list of one to :most, each an id of its own, a label and one to :options options with a value and a label.', ['most' => self::MOST_FILTERS, 'options' => self::MOST_OPTIONS]);
            }
        }

        if ($capabilities !== null && ! in_array(Capability::MediaSources->value, $capabilities, true)) {
            $errors[] = __('It adds media sources, but the plugin doesn’t ask for :capability.', ['capability' => Capability::MediaSources->value]);
        }

        return $errors;
    }

    /**
     * What a starting plugin's class must hand over for what it declares.
     *
     * @param  array<array-key, mixed>  $contributes
     *
     * @return list<string>
     */
    public static function startErrors(array $contributes, object $plugin): array
    {
        $declared = array_key_exists('mediaSources', $contributes);

        if ($declared && ! $plugin instanceof HasMediaSources) {
            return [__('It declares media sources but doesn’t implement :interface.', ['interface' => HasMediaSources::class])];
        }

        if (! $declared && $plugin instanceof HasMediaSources) {
            return [__('It hands over media sources but declares none.')];
        }

        return [];
    }
}

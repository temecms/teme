<?php

/**
 * A plugin's door from a document's link by ID to the address it leads a
 * reader to, with content.read (issue 1771): LinkResolver's answer, which the
 * site's own pages draw, made absolute, and none for an item not every
 * visitor may open.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Api\Live;
use App\Domain\Cards\DocumentSchema;
use App\Domain\Cards\LinkResolver;
use App\Domain\Contents\Models\Content;
use InvalidArgumentException;
use Teme\Contracts\Content\LinkAddresses;

final readonly class PluginLinkAddresses implements LinkAddresses
{
    public const int MOST = 500;

    public function __construct(private LinkResolver $links) {}

    public function of(array $links): array
    {
        if (count($links) > self::MOST) {
            throw new InvalidArgumentException('At most '.self::MOST.' links are read at once.');
        }

        $targets = [];

        foreach ($links as $link) {
            $targets[$link] = str_starts_with($link, 'teme:') ? DocumentSchema::linkTarget($link) : null;
        }

        $items = array_values(array_unique(array_column(array_filter($targets, fn (?array $target): bool => ($target['kind'] ?? null) === 'content'), 'id')));
        $open = [];

        if ($items !== []) {
            $query = Content::query()->whereKey($items);
            Live::publicOnly(Live::apply($query->getQuery()));
            $open = array_flip($query->pluck('id')->map(strval(...))->all());
        }

        return array_map(function (?array $target) use ($open): ?string {
            if ($target === null || ($target['kind'] === 'content' && ! isset($open[$target['id']]))) {
                return null;
            }

            $address = $this->links->target($target['kind'], $target['id']);

            return $address === null ? null : (str_starts_with($address, '/') ? rtrim(url('/'), '/').$address : $address).$target['place'];
        }, $targets);
    }
}

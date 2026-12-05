<?php

/**
 * What a link by ID leads to, for the editor's link bubble: its title, a word
 * for its kind, and the address it is drawn with now. It reads only; the
 * address is worked out here, never stored (rule 9).
 *
 * @package Teme
 * @since   1.15.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Queries;

use App\Domain\Cards\DocumentSchema;
use App\Domain\Cards\LinkResolver;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Types\TaxonomyRegistry;
use Illuminate\Support\Facades\DB;

final class LinkSummary
{
    /**
     * The target of a link by ID as `title`, `kind` (the type's singular, "Author" or "File") and `url`
     * (null when it has no public page), or null when the stored link is not one by ID or its target is gone.
     *
     * @return array{title: string, kind: string, url: string|null}|null
     */
    public static function of(string $href): ?array
    {
        $target = DocumentSchema::linkTarget($href);

        if ($target === null) {
            return null;
        }

        [$kind, $id] = [$target['kind'], $target['id']];

        $found = match ($kind) {
            'content' => self::content($id),
            'term' => self::term($id),
            'user' => self::person($id),
            default => self::file($id),
        };

        if ($found === null) {
            return null;
        }

        $url = app(LinkResolver::class)->target($kind, $id);

        // A path is given the site's public address, as the editor knows it, so Open never lands on a path of the admin's own origin.
        if ($url !== null && str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            $url = rtrim(url('/'), '/').$url;
        }

        return [...$found, 'url' => $url === null ? null : $url.$target['place']];
    }

    /**
     * @return array{title: string, kind: string}|null
     */
    private static function content(string $id): ?array
    {
        $row = DB::table('contents')->where('id', $id)->whereNull('deleted_at')->first(['title', 'type']);

        if ($row === null) {
            return null;
        }

        $types = app(ContentTypeRegistry::class);

        return [
            'title' => (string) $row->title,
            'kind' => $types->has((string) $row->type) ? $types->get((string) $row->type)->singular : (string) $row->type,
        ];
    }

    /**
     * @return array{title: string, kind: string}|null
     */
    private static function term(string $id): ?array
    {
        $row = DB::table('terms')->where('id', $id)->first(['name', 'taxonomy']);

        if ($row === null) {
            return null;
        }

        $taxonomies = app(TaxonomyRegistry::class);

        return [
            'title' => (string) $row->name,
            'kind' => $taxonomies->isRegistered((string) $row->taxonomy) ? $taxonomies->get((string) $row->taxonomy)->singular : (string) $row->taxonomy,
        ];
    }

    /**
     * @return array{title: string, kind: string}|null
     */
    private static function person(string $id): ?array
    {
        $name = DB::table('users')->where('id', (int) $id)->value('name');

        return $name === null ? null : ['title' => (string) $name, 'kind' => __('Author')];
    }

    /**
     * @return array{title: string, kind: string}|null
     */
    private static function file(string $id): ?array
    {
        $row = DB::table('media')->where('id', $id)->whereNull('deleted_at')->first(['title', 'original_filename']);

        if ($row === null) {
            return null;
        }

        return [
            'title' => (string) $row->title !== '' ? (string) $row->title : (string) $row->original_filename,
            'kind' => __('File'),
        ];
    }
}

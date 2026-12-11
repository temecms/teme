<?php

/**
 * The companion's extension route as import lists
 * (docs/specs/companion-extension-route.md): for each plugin, one paged
 * list per declared post type, then its people's meta, then its terms'
 * meta, each asking only for the declared keys and naming the plugin it is
 * read for; and the map's reference for each record.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\PluginData;

use App\Domain\Import\File\ItemRows;
use App\Domain\Import\Models\ImportSource;
use App\Domain\Import\Phases\ImportList;
use App\Domain\Import\Phases\SourceRef;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Teme\Contracts\Import\WordPressRecord;

final readonly class PluginDataLists
{
    /** The companion's export API that first has the extension route. */
    public const int API = 2;

    /** The route's name under teme/v1/. */
    public const string ROUTE = 'extension';

    /** The map's object type for every plugin's record. */
    public const string TYPE = 'plugin';

    /** Each list kind of the route, the record kind it holds as the contract names it, and its page size: the route's largest. */
    private const array LISTS = [
        ['posts', WordPressRecord::POST, 200],
        ['usermeta', WordPressRecord::USER, 500],
        ['termmeta', WordPressRecord::TERM, 500],
    ];

    /** The types a file holds in lists of their own, not among its posts, so a plugin's data for them can't be read from it. */
    public const array FILE_UNREAD_TYPES = ['attachment', 'nav_menu_item', 'wp_navigation'];

    /**
     * Returns the post meta keys the enabled plugins declare, by post type:
     * what a file's read keeps, so nothing else of a post's meta is stored.
     *
     * @return array<string, list<string>>
     */
    public static function declaredPostMeta(): array
    {
        $declared = [];

        foreach (app(PluginImports::class)->all() as $import) {
            foreach ($import->imports['postTypes'] as $type => $keys) {
                $declared[(string) $type] = array_values(array_unique([...($declared[(string) $type] ?? []), ...$keys]));
            }
        }

        return $declared;
    }

    /**
     * Returns whether a plugin's import reader read the file, which keeps none of a WordPress export's post meta.
     */
    public static function readsWithReader(string $fileId): bool
    {
        return DB::table('import_files')->where('id', $fileId)->whereNotNull('reader')->exists();
    }

    /**
     * Returns the post meta keys a file's read kept, by post type; null for a
     * file read before it kept any.
     *
     * @return array<string, list<string>>|null
     */
    public static function keptFor(string $fileId): ?array
    {
        $stored = DB::table('import_file_rows')->where(['file_id' => $fileId, 'list' => ItemRows::PLUGIN_META, 'object_id' => 0])->value('payload');
        $kept = is_string($stored) ? json_decode($stored, true) : null;

        return is_array($kept) && is_array($kept['declared'] ?? null) ? $kept['declared'] : null;
    }

    /**
     * Returns the types this plugin declared that the file's read kept no
     * meta for (all of them, for a file read before it kept any), apart from
     * the types a file can't give.
     *
     * @return list<string>
     */
    public static function notKept(string $fileId, PluginImport $import): array
    {
        $kept = self::keptFor($fileId);
        $lacking = [];

        foreach ($import->imports['postTypes'] as $type => $keys) {
            if (in_array((string) $type, self::FILE_UNREAD_TYPES, true)) {
                continue;
            }

            if ($kept === null || array_diff($keys, $kept[(string) $type] ?? []) !== []) {
                $lacking[] = (string) $type;
            }
        }

        return $lacking;
    }

    /**
     * Returns whether the source's companion answers the extension route.
     */
    public static function answered(string $sourceId): bool
    {
        return (int) ImportSource::query()->whereKey($sourceId)->value('api_version') >= self::API;
    }

    /**
     * Returns the lists read for this plugin, in their order.
     *
     * @return list<ImportList>
     */
    public static function of(PluginImport $import): array
    {
        $lists = [];
        $declared = $import->imports;

        [[$posts, , $postLimit], [$people, , $peopleLimit], [$terms, , $termLimit]] = self::LISTS;

        foreach ($declared['postTypes'] as $type => $meta) {
            $lists[] = new ImportList(self::ROUTE, ['plugin' => $import->code, 'kind' => $posts, 'type' => $type, 'meta' => implode(',', $meta)], $postLimit);
        }

        if ($declared['userMeta'] !== []) {
            $lists[] = new ImportList(self::ROUTE, ['plugin' => $import->code, 'kind' => $people, 'keys' => implode(',', $declared['userMeta'])], $peopleLimit);
        }

        if ($declared['termMeta'] !== []) {
            $lists[] = new ImportList(self::ROUTE, ['plugin' => $import->code, 'kind' => $terms, 'keys' => implode(',', $declared['termMeta'])], $termLimit);
        }

        return $lists;
    }

    /**
     * Returns the map's reference for one item of a list:
     * `plugin:<code>:<kind>:<type>:<id>`, the type empty for a person.
     *
     * @param  array<string, mixed>  $item
     */
    public static function ref(ImportList $list, array $item): SourceRef
    {
        $kind = self::kindOf($list);
        $type = match ($kind) {
            WordPressRecord::POST => (string) ($list->query['type'] ?? ''),
            WordPressRecord::TERM => (string) ($item['taxonomy'] ?? ''),
            default => '',
        };

        return SourceRef::of(self::TYPE, implode(':', [(string) ($list->query['plugin'] ?? ''), $kind, $type, (int) ($item['id'] ?? 0)]));
    }

    /**
     * Reads a map reference back: the plugin's code, the record's kind, its
     * type (null for a person) and WordPress's ID.
     *
     * @return array{code: string, kind: string, type: string|null, id: int}
     *
     * @throws InvalidArgumentException for a reference this part didn't make
     */
    public static function parse(SourceRef $ref): array
    {
        $parts = explode(':', $ref->id);

        if ($ref->type !== self::TYPE || count($parts) !== 4 || ! in_array($parts[1], array_column(self::LISTS, 1), true) || preg_match('/^\d+$/', $parts[3]) !== 1) {
            throw new InvalidArgumentException("[{$ref->key()}] isn’t a plugin’s record.");
        }

        return ['code' => $parts[0], 'kind' => $parts[1], 'type' => $parts[2] === '' ? null : $parts[2], 'id' => (int) $parts[3]];
    }

    /**
     * Returns the record kind a list holds, as the contract names it.
     */
    public static function kindOf(ImportList $list): string
    {
        return self::kindOfQuery($list->query);
    }

    /**
     * Returns the record kind a list's query asks for, as the contract names it.
     *
     * @param  array<string, scalar>  $query
     */
    public static function kindOfQuery(array $query): string
    {
        foreach (self::LISTS as [$route, $kind]) {
            if (($query['kind'] ?? null) === $route) {
                return $kind;
            }
        }

        return WordPressRecord::POST;
    }
}

<?php

/**
 * The plugins' own WordPress data (docs/proposals/plugin-import-socket.md):
 * for each plugin granted import.wordpress, in code order, each record of
 * its declared post types, people's meta and terms' meta, read a page at a
 * time and handed to its importer inside the record's own transaction with
 * its map row (I-332). After core's people, terms and content, so a plugin
 * can look up what they became; before the second pass.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\PluginData;

use App\Domain\Import\ImportRunKind;
use App\Domain\Import\Phases\ImportContext;
use App\Domain\Import\Phases\ImportFailed;
use App\Domain\Import\Phases\ImportList;
use App\Domain\Import\Phases\ImportMessage;
use App\Domain\Import\Phases\ImportResult;
use App\Domain\Import\Phases\ListPhase;
use App\Domain\Import\Phases\PreparedObject;
use App\Domain\Import\Phases\SourceRef;
use App\Domain\Import\Queries\ImportMap;
use Teme\Contracts\Import\ImportOutcome;
use Teme\Contracts\Import\WordPressRecord;
use Throwable;

final readonly class PluginDataPhase implements ListPhase
{
    /** A post's fields a plugin is given, as the extension route sends them. */
    private const array FIELDS = ['guid', 'title', 'content', 'status', 'date_gmt', 'author', 'parent'];

    public function __construct(private PluginImports $imports, private ImportMap $map) {}

    public function key(): string
    {
        return 'plugin-data';
    }

    public function order(): int
    {
        return 550;
    }

    public function label(): string
    {
        return 'Plugins’ data';
    }

    public function runsIn(ImportRunKind $kind): bool
    {
        return true;
    }

    public function lists(ImportContext $context): array
    {
        // An export file holds each post's meta but no options, people's meta or terms' meta (docs/architecture/import.md).
        if ($context->readsFile()) {
            // A plugin's reader keeps no post meta rows: it has none of this either.
            if (PluginDataLists::readsWithReader((string) $context->fileId)) {
                return [];
            }

            $lists = [];

            foreach ($this->imports->all() as $import) {
                // A file read without a plugin's keys has nothing true to hand it: PluginOptionsStep says so.
                if (PluginDataLists::notKept((string) $context->fileId, $import) !== []) {
                    continue;
                }

                array_push($lists, ...array_filter(
                    PluginDataLists::of($import),
                    fn (ImportList $list): bool => PluginDataLists::kindOf($list) === WordPressRecord::POST && ! in_array($list->query['type'] ?? null, PluginDataLists::FILE_UNREAD_TYPES, true),
                ));
            }

            return $lists;
        }

        if (! PluginDataLists::answered($context->sourceId)) {
            return [];
        }

        $lists = [];

        foreach ($this->imports->all() as $import) {
            array_push($lists, ...PluginDataLists::of($import));
        }

        return $lists;
    }

    public function identify(ImportList $list, array $item, int|string $key): SourceRef
    {
        return PluginDataLists::ref($list, $item);
    }

    public function import(SourceRef $ref, array $item, ImportContext $context, ?PreparedObject $prepared): ImportResult
    {
        ['code' => $code, 'kind' => $kind, 'type' => $type, 'id' => $id] = PluginDataLists::parse($ref);
        $import = $this->imports->find($code)
            ?? throw new ImportFailed(ImportMessage::error('plugin-data.plugin-gone', 'The plugin this was read for no longer runs with access to WordPress data, so it wasn’t brought across.', ['plugin' => $code]));

        try {
            $importer = $import->importer();
        } catch (PluginImportRefused $refused) {
            throw new ImportFailed(ImportMessage::error('plugin-data.refused', $refused->getMessage(), ['plugin' => $code]));
        }

        $fields = $kind === WordPressRecord::POST ? array_intersect_key($item, array_flip(self::FIELDS)) : [];
        $meta = is_array($item['meta'] ?? null) ? array_map(fn (mixed $values): array => is_array($values) ? array_values($values) : [$values], $item['meta']) : [];

        try {
            $outcome = $importer->record(new WordPressRecord($kind, $id, $type, $fields, $meta), new RunScope($context, $this->map, $code));
        } catch (Throwable $failure) {
            report($failure);

            throw new ImportFailed(ImportMessage::error('plugin-data.unexpected', "{$import->label} couldn’t bring this across because of an unexpected error. The application log has the details.", ['plugin' => $code]));
        }

        $result = match ($outcome->status) {
            ImportOutcome::FAILED => throw new ImportFailed(ImportMessage::error('plugin-data.failed', $outcome->words, ['plugin' => $code])),
            ImportOutcome::SKIPPED => ImportResult::skipped(new ImportMessage('plugin-data.skipped', $outcome->words, ['plugin' => $code])),
            default => $this->map->temeId($context->sourceId, $ref) === null ? ImportResult::created(PluginDataLists::TYPE, $code) : ImportResult::updated(PluginDataLists::TYPE, $code),
        };

        // Only names the plugin declared for this list, as PluginOptionsStep keeps.
        $declared = match ($kind) {
            WordPressRecord::POST => $import->imports['postTypes'][(string) $type] ?? [],
            WordPressRecord::USER => $import->imports['userMeta'],
            default => $import->imports['termMeta'],
        };
        $objects = is_array($item['objects'] ?? null) ? array_values(array_intersect(array_filter($item['objects'], is_string(...)), $declared)) : [];

        $unreadable = is_array($item['unreadable'] ?? null) ? array_values(array_intersect(array_filter($item['unreadable'], is_string(...)), $declared)) : [];

        if ($objects !== []) {
            $result = $result->withWarning(PluginRecordMessages::objects($import, $objects));
        }

        return $unreadable === [] ? $result : $result->withWarning(PluginRecordMessages::unreadable($import, $unreadable));
    }
}

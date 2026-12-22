<?php

/**
 * Before the plugins' records, once a run: each plugin's declared WordPress
 * options, read whole and handed to its importer (docs/proposals/plugin-import-socket.md).
 * A companion too old for plugin data is reported once, and every plugin
 * step skips; a plugin that fails is reported, and the run goes on.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\PluginData;

use App\Domain\Import\ImportOutcome;
use App\Domain\Import\ImportRunKind;
use App\Domain\Import\Models\ImportMapEntry;
use App\Domain\Import\Operations\Input\RecordPluginOptionsInput;
use App\Domain\Import\Operations\RecordPluginOptions;
use App\Domain\Import\Phases\ImportContext;
use App\Domain\Import\Phases\ImportMessage;
use App\Domain\Import\Phases\StepPhase;
use App\Domain\Import\Phases\StepResult;
use App\Domain\Import\Queries\ImportMap;
use App\Domain\Import\Source\SourceReader;
use App\Domain\Import\Source\SourceRefused;
use App\Domain\Plugins\Doors\ImportWindow;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Import\ImportOutcome as OptionsOutcome;
use Teme\Contracts\Import\ReportsOptions;
use Throwable;

final readonly class PluginOptionsStep implements StepPhase
{
    public function __construct(private PluginImports $imports, private ImportMap $map) {}

    public function key(): string
    {
        return 'plugin-options';
    }

    public function order(): int
    {
        return 540;
    }

    public function label(): string
    {
        return 'Plugins’ settings';
    }

    public function runsIn(ImportRunKind $kind): bool
    {
        return true;
    }

    public function run(ImportContext $context, SourceReader $reader, ?string $cursor): StepResult
    {
        // An export file holds no options, people's meta or terms' meta (docs/architecture/import.md): each plugin that declared them says so.
        if ($context->readsFile()) {
            return StepResult::done($this->fromFile($context));
        }

        $imports = $this->imports->all();

        if ($imports === []) {
            return StepResult::done();
        }

        if (! PluginDataLists::answered($context->sourceId)) {
            return StepResult::done([new ImportMessage('plugin-data.companion-too-old', 'The companion on this site is too old for plugin data, so no plugin’s data was brought across. Update the companion on WordPress, then catch up.')]);
        }

        $messages = [];

        foreach ($imports as $import) {
            if ($import->imports['options'] !== []) {
                array_push($messages, ...$this->hand($import, $context, $reader));
            }
        }

        return StepResult::done($messages);
    }

    /**
     * What a file can't give, said once for each plugin that declared any of
     * it, and which plugin's post meta the file was read without.
     *
     * @return list<ImportMessage>
     */
    private function fromFile(ImportContext $context): array
    {
        // A file a plugin's reader read has none of this: no word of plugin data.
        if (PluginDataLists::readsWithReader((string) $context->fileId)) {
            return [];
        }

        $messages = [];

        foreach ($this->imports->all() as $import) {
            $names = array_keys(array_filter([
                'options' => $import->imports['options'] !== [],
                'people’s meta' => $import->imports['userMeta'] !== [],
                'terms’ meta' => $import->imports['termMeta'] !== [],
            ]));

            if ($names !== []) {
                $list = count($names) === 1 ? $names[0] : implode(', ', array_slice($names, 0, -1)).' and '.end($names);
                $messages[] = new ImportMessage('plugin-data.live-only', "An export file doesn’t hold the {$list} that {$import->label} reads from WordPress, so they weren’t brought across. To bring them, import from the live site.", ['plugin' => $import->code]);
            }

            $unread = array_values(array_intersect(array_map(strval(...), array_keys($import->imports['postTypes'])), PluginDataLists::FILE_UNREAD_TYPES));

            if ($unread !== []) {
                $types = implode(', ', $unread);
                $messages[] = new ImportMessage('plugin-data.file-type', "An export file doesn’t hold {$import->label}’s data for {$types} where Teme can read it, so it wasn’t brought across. To bring it, import from the live site.", ['plugin' => $import->code, 'types' => $unread]);
            }

            $unkept = PluginDataLists::notKept((string) $context->fileId, $import);

            if ($unkept !== []) {
                $types = implode(', ', $unkept);
                $messages[] = new ImportMessage('plugin-data.file-read-before', "This export file was read before {$import->label} asked for its data ({$types}), so none of it was brought across. Upload the file again, then import.", ['plugin' => $import->code, 'types' => $unkept]);
            }
        }

        return $messages;
    }

    /**
     * Reads one plugin's options and hands them over; the messages to report.
     *
     * @return list<ImportMessage>
     *
     * @throws SourceRefused
     */
    private function hand(PluginImport $import, ImportContext $context, SourceReader $reader): array
    {
        $names = $import->imports['options'];
        $answer = $reader->whole(PluginDataLists::ROUTE, ['plugin' => $import->code, 'kind' => 'options', 'names' => implode(',', $names)]);
        $read = $answer['options'] ?? null;
        $objects = $answer['objects'] ?? [];

        if (! is_array($read) || ! is_array($objects)) {
            throw SourceRefused::badAnswer();
        }

        $options = [];

        foreach ($names as $name) {
            $options[$name] = $read[$name] ?? null;
        }

        $messages = [];
        $objects = array_values(array_intersect($names, $objects));

        if ($objects !== []) {
            $messages[] = PluginRecordMessages::objects($import, $objects);
        }

        try {
            $importer = $import->importer();
            $scope = new RunScope($context, $this->map, $import->code);

            // An importer that reports its options gets a row in the run's report (issue 463).
            if ($importer instanceof ReportsOptions) {
                $outcome = app(ImportWindow::class)->during(fn (): OptionsOutcome => $importer->optionsOutcome($options, $scope));
                array_push($messages, ...$this->record($import, $outcome, $context));
            } else {
                app(ImportWindow::class)->during(fn () => $importer->options($options, $scope));
            }
        } catch (PluginImportRefused $refused) {
            $messages[] = ImportMessage::error('plugin-data.refused', $refused->getMessage(), ['plugin' => $import->code]);
        } catch (WriteRefused $refused) {
            // A refused write of the plugin's own setting says which one, and why (issue 463).
            $named = $refused->key === null ? $refused->getMessage() : "{$import->label} couldn’t take the setting “{$refused->key}”".($refused->reason !== '' ? ": {$refused->reason}" : '.');
            $messages[] = ImportMessage::error('plugin-data.options-refused', $named !== '' ? $named : "{$import->label} couldn’t take its settings from WordPress.", ['plugin' => $import->code, 'key' => $refused->key, 'reason' => $refused->reason]);
        } catch (Throwable $failure) {
            report($failure);
            $messages[] = ImportMessage::error('plugin-data.options-failed', "{$import->label} couldn’t take its settings from WordPress because of an unexpected error. The application log has the details.", ['plugin' => $import->code]);
        }

        return $messages;
    }

    /**
     * Records the importer's answer as the plugin's row for its settings; the messages a skip or a failure adds.
     *
     * @return list<ImportMessage>
     */
    private function record(PluginImport $import, OptionsOutcome $outcome, ImportContext $context): array
    {
        $existed = ImportMapEntry::query()->where('source_id', $context->sourceId)
            ->where('object_type', RecordPluginOptions::TYPE)->where('object_id', $import->code)->exists();
        $recorded = match ($outcome->status) {
            OptionsOutcome::FAILED => ImportOutcome::Failed,
            OptionsOutcome::SKIPPED => ImportOutcome::Skipped,
            default => $existed ? ImportOutcome::Updated : ImportOutcome::Created,
        };

        app(RecordPluginOptions::class)->execute(new RecordPluginOptionsInput($context->sourceId, $context->runId, $import->code, $recorded, $context->actorId()));

        return match ($outcome->status) {
            OptionsOutcome::FAILED => [ImportMessage::error('plugin-data.options-failed', $outcome->words, ['plugin' => $import->code])],
            OptionsOutcome::SKIPPED => [new ImportMessage('plugin-data.options-skipped', $outcome->words, ['plugin' => $import->code])],
            default => [],
        };
    }
}

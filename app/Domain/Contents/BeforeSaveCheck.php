<?php

/**
 * Asks the plugins listening for BeforeSave whether an item may be saved,
 * before the Operation's transaction opens. A plugin's refusal stops the
 * save and its reason is shown to the person; a plugin that fails or runs
 * over its time lets the save through, and its fault is recorded. Before
 * that, it lets the plugins listening for BeforeSaveChange change a new or
 * saved draft's title and fields (issue 781).
 *
 * @package Teme
 * @since   1.8.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents;

use App\Domain\Cards\DocumentNormaliser;
use App\Domain\Contents\Operations\Input\CreateDraftInput;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Fields\FieldRegistry;
use App\Domain\Hooks\HookDispatcher;
use App\Domain\Hooks\ListenerFailed;
use App\Domain\Hooks\TimeBudget;
use App\Domain\Import\ImportMode;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Seo\PluginSearchFields;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\BeforeSave;
use Teme\Contracts\Content\BeforeSaveChange;
use Teme\Contracts\Content\SaveDraftValues;

final readonly class BeforeSaveCheck
{
    /** Milliseconds one plugin's check may take before its answer is passed over. */
    public const int CALL_BUDGET_MS = 250;

    /** Milliseconds all the plugins' checks may take together for one save. */
    public const int PAGE_BUDGET_MS = 500;

    public function __construct(
        private HookDispatcher $dispatcher,
        private SaveWarnings $warnings,
    ) {}

    /**
     * Throws when a plugin refuses the save, with its reason under $key, or
     * under the field a FieldVeto names; returns normally otherwise. Nothing is asked for an AI suggestion, an
     * autosave or checkpoint, a plugin's own write (which names its $via),
     * or an import run, and nothing is asked when no plugin listens.
     *
     * @param  array<mixed>  $document
     * @param  array<string, mixed>  $fields
     *
     * @throws ValidationException when a plugin refuses the save
     */
    public function ask(
        ?string $itemId,
        string $type,
        ?string $language,
        string $title,
        array $document,
        array $fields,
        ?string $actorId,
        string $kind = 'save',
        ?string $via = null,
        string $key = 'title',
    ): void {
        // One save's plugins share one budget across its change and this check.
        $budget = $this->warnings->takeBudget($this->newBudget(...));

        if ($this->skipped($kind, $via) || ! $this->dispatcher->wants(BeforeSave::class)) {
            return;
        }

        $warnings = [];
        $refusal = $this->dispatcher->gate(
            new BeforeSave($itemId, $type, $language, $title, $document, $fields, $actorId),
            $budget,
            $warnings,
        );

        if ($refusal !== null) {
            // A refused save shows its refusal alone: nothing held for it reaches a later notice.
            $this->warnings->refused();

            // A refusal aimed at a field is shown beside it, under the key the editor reads for that field.
            throw ValidationException::withMessages([self::keyFor($refusal->field, $key) => $refusal->reason]);
        }

        foreach ($warnings as $warning) {
            $this->warnings->add($warning);
        }
    }

    /**
     * Returns the input with the title and fields the plugins listening for
     * BeforeSaveChange left, each given what the one before returned, or the
     * input itself when none changed anything. Nothing is asked in the cases
     * ask() passes over, nor when no plugin listens. A listener that fails,
     * answers anything but SaveDraftValues, or runs over its time is
     * recorded, and its change dropped. A restore is never changed. The
     * plugins that changed something are named in one sentence, held until
     * the save is written (SaveWarnings::keepHeld()). The save's budget,
     * started here, is shared with ask().
     *
     * @template T of CreateDraftInput|SaveDraftInput
     *
     * @param  T  $input
     *
     * @return T
     *
     * @since 1.16.0
     */
    public function change(CreateDraftInput|SaveDraftInput $input, ?string $itemId, string $type, ?string $language): CreateDraftInput|SaveDraftInput
    {
        $kind = $input instanceof SaveDraftInput ? $input->kind : 'save';

        // A restore brings back exactly what was there, so it is never changed.
        if ($kind === 'restore' || $this->skipped($kind, $input->via) || ! $this->dispatcher->wants(BeforeSaveChange::class)) {
            return $input;
        }

        // A sentence held by an earlier save that was then refused is never shown.
        $this->warnings->hold(null);
        $budget = $this->warnings->startBudget($this->newBudget(...));

        $before = new SaveDraftValues(trim($input->title), $input->fields);
        /** @var array<string, list<string>> $changed the labels of what each plugin changed, by plugin */
        $changed = [];

        $after = $this->dispatcher->transform(
            new BeforeSaveChange(
                $itemId,
                $type,
                $language,
                $input->actorId(),
                $input instanceof CreateDraftInput ? 'create' : 'save',
                DocumentNormaliser::normalise($input->document),
                $before,
            ),
            $budget,
            function (string $owner, mixed $previous, mixed $next) use (&$changed, $type): void {
                if (! $previous instanceof SaveDraftValues || ! $next instanceof SaveDraftValues) {
                    return;
                }

                $labels = $this->changedLabels($type, $previous, $next);

                if ($labels !== []) {
                    $changed[$owner] = array_values(array_unique([...($changed[$owner] ?? []), ...$labels]));
                }
            },
        );

        if ($changed === [] || ! $after instanceof SaveDraftValues) {
            return $input;
        }

        $this->warnings->hold(implode(' ', array_map(
            fn (string $owner, array $labels): string => __(':plugin changed: :fields.', ['plugin' => $this->pluginLabel($owner), 'fields' => implode(', ', $labels)]),
            array_keys($changed),
            $changed,
        )));

        return $input->with($after->title, $after->fields);
    }

    /**
     * A save's time budget: each plugin's call at most CALL_BUDGET_MS, and
     * all of them, across the save's change and its check, PAGE_BUDGET_MS.
     */
    private function newBudget(): TimeBudget
    {
        return new TimeBudget(
            self::CALL_BUDGET_MS,
            self::PAGE_BUDGET_MS,
            static fn (): int => (int) hrtime(true),
            fn (string $owner, int $milliseconds, int $budget): ListenerFailed => new ListenerFailed(
                $owner.' took '.$milliseconds.' ms on a save, over its '.$budget.' ms budget, so its answer was passed over and the save went ahead.',
            ),
        );
    }

    /**
     * Whether nothing is asked for this save: an AI suggestion, an autosave
     * or checkpoint, a plugin's own write (which names its $via), an import
     * run, or a write a plugin's content writer makes.
     */
    private function skipped(string $kind, ?string $via): bool
    {
        return $kind === 'ai' || $kind === 'checkpoint' || $via !== null
            || app(ImportMode::class)->active() || app(PluginWrites::class)->active();
    }

    /**
     * The error key a refusal is shown under: a field's own, as the editor
     * reads it, the title's, or the caller's when no field is named.
     */
    private static function keyFor(?string $field, string $key): string
    {
        return match ($field) {
            null => $key,
            'title' => 'title',
            default => 'fields.'.$field,
        };
    }

    /**
     * The labels of what a plugin changed, in the order the editor shows
     * them: the title first, then each field, by its label where one is
     * declared, else by its key.
     *
     * @return list<string>
     */
    private function changedLabels(string $type, SaveDraftValues $previous, SaveDraftValues $next): array
    {
        $labels = $previous->title !== $next->title ? [__('Title')] : [];
        $declared = [];

        foreach (app(FieldRegistry::class)->forType($type) as $field) {
            $declared[$field->key] = $field->label;
        }

        $sections = app(PluginSearchFields::class)->for($type);

        foreach (array_unique([...array_keys($previous->fields), ...array_keys($next->fields)]) as $key) {
            $was = $previous->fields[$key] ?? null;
            $now = $next->fields[$key] ?? null;

            if ($was === $now) {
                continue;
            }

            // A plugin's own fields are kept as one object: each changed one is named.
            if (isset($sections[$key]) && (is_array($was) || $was === null) && (is_array($now) || $now === null)) {
                $inner = array_column($sections[$key]['section']['fields'], 'label', 'key');

                foreach (array_unique([...array_keys($was ?? []), ...array_keys($now ?? [])]) as $innerKey) {
                    if (($was[$innerKey] ?? null) !== ($now[$innerKey] ?? null)) {
                        $labels[] = (string) ($inner[$innerKey] ?? $innerKey);
                    }
                }

                continue;
            }

            $labels[] = $declared[$key] ?? (string) $key;
        }

        return $labels;
    }

    /**
     * A plugin's own label, or its Composer name when it isn't found.
     */
    private function pluginLabel(string $owner): string
    {
        return app(PluginRegistry::class)->find($owner)?->manifest?->label() ?? $owner;
    }
}

<?php

/**
 * The door to its own editorial stages a plugin is given when it was granted
 * content.statuses (issue 2041): it makes, changes and removes them, and
 * moves drafts between them, through Teme's own Operations.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Contents\Operations\Input\MoveToStageInput;
use App\Domain\Contents\Operations\MoveToStage;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\Input\RemovePluginStageInput;
use App\Domain\Plugins\Operations\Input\SavePluginStageInput;
use App\Domain\Plugins\Operations\RemovePluginStage;
use App\Domain\Plugins\Operations\SavePluginStage;
use App\Domain\Plugins\Stages\PluginStages;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\EditorialStage;
use Teme\Contracts\Content\EditorialStages;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\WriteRefused;

final readonly class PluginEditorialStages implements EditorialStages
{
    public function __construct(private string $code) {}

    public function all(): array
    {
        $record = PluginRecord::query()->where('code', $this->code)->first();

        return $record === null ? [] : array_map(fn (array $stage): EditorialStage => new EditorialStage(
            $stage['key'], $stage['label'], $stage['tone'] ?? 'neutral', (int) ($stage['order'] ?? 0), $stage['permission'] ?? null,
        ), PluginStages::ofRecord($record));
    }

    public function drafts(string $key): int
    {
        return DB::table('contents')->where('stage', $this->code.':'.$key)->whereNull('deleted_at')->count();
    }

    public function save(EditorialStage $stage): void
    {
        $this->write(fn () => app(SavePluginStage::class)->execute(new SavePluginStageInput($this->code, $stage, ActingPerson::currentId())));
    }

    public function remove(string $key, ?string $draftsTo): void
    {
        $this->write(fn () => app(RemovePluginStage::class)->execute(new RemovePluginStageInput($this->code, $key, $draftsTo, ActingPerson::currentId())));
    }

    public function move(ItemRef $item, ?string $key, string $actingPersonId): void
    {
        $this->write(fn () => app(MoveToStage::class)->execute(new MoveToStageInput($item->id, $key === null ? null : $this->code.':'.$key, $actingPersonId)));
    }

    /**
     * Runs the write, its refusals turned into the contract's.
     *
     * @param  callable(): mixed  $write
     *
     * @throws WriteRefused
     */
    private function write(callable $write): void
    {
        ReadingWindow::refuseWrites();

        try {
            $write();
        } catch (ModelNotFoundException $refused) {
            throw new WriteRefused(__('That item does not exist.'), previous: $refused);
        } catch (AuthorizationException $refused) {
            throw new WriteRefused($refused->getMessage() !== '' ? $refused->getMessage() : __('Not permitted.'), previous: $refused);
        } catch (ValidationException $refused) {
            $first = collect($refused->errors())->flatten()->first();

            throw new WriteRefused(is_string($first) && $first !== '' ? $first : __('That stage was refused.'), previous: $refused);
        }
    }
}

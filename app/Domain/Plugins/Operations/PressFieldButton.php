<?php

/**
 * Runs the button beside a field of a plugin's settings or records' form: gives
 * the plugin what is typed, and returns its one sentence. Nothing is saved, and
 * only a person who may change that form can press it
 * (docs/guides/developers/plugins/form-layout.md).
 *
 * @package Teme
 * @since   4.2.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\Jobs\PersonPressed;
use App\Domain\Plugins\Layout\FormLayout;
use App\Domain\Plugins\Operations\Input\PressFieldButtonInput;
use App\Domain\Plugins\Pages\PluginPages;
use App\Domain\Plugins\PluginAccess;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Admin\AnswersFieldButtons;
use Teme\Contracts\Admin\FieldAnswer;
use Teme\Contracts\Admin\PageRequest;
use Teme\Contracts\Operations\OperationInput;
use Throwable;

final class PressFieldButton extends BaseOperation
{
    /** The most a form may send with one press, as JSON. */
    private const int MOST_INPUT_BYTES = 262_144;

    /** The longest answer shown, in characters. */
    private const int LONGEST_ANSWER = 300;

    public function __construct(
        private readonly Actors $actors,
        private readonly PluginPages $pages,
        private readonly PluginAreas $areas,
        private readonly PluginRecords $records,
        private readonly PluginRegistry $registry,
    ) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var PressFieldButtonInput $input */
        $person = $this->actors->find($input->actorId);
        $ability = PluginAccess::MANAGE;

        if ($input->form !== FormLayout::SETTINGS) {
            $plugin = $this->areas->find($input->code);
            $record = $plugin?->area->record($input->form);
            $ability = $plugin === null || $record === null || $record['readOnly'] ? null : $plugin->ability();
        }

        if ($person === null || $ability === null || ! $person->can($ability)) {
            throw new AuthorizationException(__('Not permitted.'));
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var PressFieldButtonInput $input */
        $contributes = [];

        foreach ($this->records->enabled() as $record) {
            if ((string) $record->code === $input->code) {
                $contributes = ($this->registry->all()[(string) $record->name] ?? null)?->manifest?->contributes() ?? [];
            }
        }

        $layout = FormLayout::find($contributes, $input->form, $input->field)['layout'] ?? null;

        if (! is_array($layout) || ! is_array($layout['button'] ?? null)) {
            throw ValidationException::withMessages(['field' => __('That button doesn’t exist.')]);
        }

        if (strlen((string) json_encode($input->values)) > self::MOST_INPUT_BYTES) {
            throw ValidationException::withMessages(['values' => __('That is too much to send with one button.')]);
        }
    }

    /**
     * The plugin's answer, cleaned to plain text; one that isn't running, answers no
     * buttons or throws gives a line that says so.
     */
    protected function perform(OperationInput $input): FieldAnswer
    {
        /** @var PressFieldButtonInput $input */
        $plugin = $this->pages->running($input->code);
        $silent = FieldAnswer::bad(__('The plugin couldn’t answer. Try again.'));

        if (! $plugin instanceof AnswersFieldButtons) {
            return $silent;
        }

        try {
            $answer = app(PersonPressed::class)->during($input->code, fn (): FieldAnswer => $plugin->fieldButton($input->form, $input->field, $input->values, new PageRequest(personId: $input->actorId, locale: app()->getLocale())));
        } catch (Throwable $failure) {
            report($failure);

            return $silent;
        }

        $text = mb_substr(trim(strip_tags($answer->text)), 0, self::LONGEST_ANSWER);

        return $text === '' ? $silent : ($answer->good ? FieldAnswer::good($text) : FieldAnswer::bad($text));
    }
}

<?php

/**
 * Runs a button on a plugin's page (issue 1787): the plugin does what the button
 * asks and answers with a sentence, then the page asks for its parts again. Only a
 * person who may open the plugin's area can press one.
 *
 * @package Teme
 * @since   4.3.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Plugins\Area\AreaContexts;
use App\Domain\Plugins\Area\AreaParts;
use App\Domain\Plugins\Area\AreaPlugin;
use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\Jobs\PersonPressed;
use App\Domain\Plugins\Operations\Input\PressPartButtonInput;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Admin\DrawsPageParts;
use Teme\Contracts\Admin\FieldAnswer;
use Teme\Contracts\Cache\CacheKeysFor;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Operations\OperationInput;
use Throwable;

final class PressPartButton extends BaseOperation
{
    /** The longest answer shown, in characters. */
    private const int LONGEST_ANSWER = 300;

    public function __construct(
        private readonly Actors $actors,
        private readonly PluginAreas $areas,
    ) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var PressPartButtonInput $input */
        $plugin = $this->areas->find($input->code);

        if ($plugin === null || $this->actors->find($input->actorId)?->can($plugin->ability()) !== true) {
            throw new AuthorizationException(__('Not permitted.'));
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var PressPartButtonInput $input */
        $drawn = $this->areas->find($input->code)?->area->page($input->page)['drawn'] ?? false;

        if (! $drawn || preg_match(AreaParts::ACTION, $input->action) !== 1 || mb_strlen($input->value) > AreaParts::MOST_VALUE) {
            throw ValidationException::withMessages(['action' => __('That button doesn’t exist.')]);
        }
    }

    /**
     * The plugin's answer, as plain text; one that isn't running or throws gives
     * a line that says so, and what it wrote is undone.
     */
    protected function perform(OperationInput $input): FieldAnswer
    {
        /** @var PressPartButtonInput $input */
        $plugin = $this->areas->find($input->code);

        if (! $plugin instanceof AreaPlugin || ! $plugin->data instanceof DrawsPageParts) {
            throw ValidationException::withMessages(['action' => $this->silent()]);
        }

        $data = $plugin->data;

        try {
            $answer = app(PersonPressed::class)->during($input->code, fn (): FieldAnswer => $data->pressed($input->page, $input->action, $input->value, AreaContexts::for($input->code, $input->actorId)));
        } catch (WriteRefused $refused) {
            throw ValidationException::withMessages(['action' => $refused->getMessage() !== '' ? $refused->getMessage() : $this->silent()]);
        } catch (Throwable $failure) {
            report($failure);

            throw ValidationException::withMessages(['action' => $this->silent()]);
        }

        if ($plugin->area->purges !== []) {
            $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::SITE, 'plugin:'.$plugin->code, $plugin->area->purges));
        }

        $text = mb_substr(trim(strip_tags($answer->text)), 0, self::LONGEST_ANSWER);

        return $answer->good ? FieldAnswer::good($text) : FieldAnswer::bad($text !== '' ? $text : $this->silent());
    }

    private function silent(): string
    {
        return __('The plugin couldn’t do that. Nothing was changed.');
    }
}

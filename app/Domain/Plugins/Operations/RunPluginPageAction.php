<?php

/**
 * Runs an action a person ran from one of a plugin's own admin pages (issue 821). The
 * person must be allowed the page's permission; only then is the plugin's pageAct called,
 * and the answer returned. A plugin that throws is contained: what it changed is undone,
 * the person gets a refusal with a sentence, and the failure is reported.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Plugins\Jobs\PersonPressed;
use App\Domain\Plugins\Operations\Input\RunPluginPageActionInput;
use App\Domain\Plugins\Pages\PageItem;
use App\Domain\Plugins\Pages\PluginPages;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Admin\HasPluginPages;
use Teme\Contracts\Admin\PageRequest;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Plugins\ActionAnswer;
use Throwable;

final class RunPluginPageAction extends BaseOperation
{
    /** An action id: a lower-case word, as a link carries it. */
    private const string ACTION = '/^[a-z][a-z0-9-]{1,39}$/D';

    /** The most a page may send with one action, as JSON. */
    private const int MOST_INPUT_BYTES = 8192;

    public function __construct(
        private readonly Actors $actors,
        private readonly PluginPages $pages,
    ) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var RunPluginPageActionInput $input */
        $person = $this->actors->find($input->actorId);
        $declared = $this->pages->declaration($input->code, $input->page);

        if ($person === null || $declared === null || ! $person->can($declared['permission'])) {
            throw new AuthorizationException(__('Not permitted.'));
        }

        if ($input->itemId !== null && ! PageItem::open($input->itemId, $person)) {
            throw new AuthorizationException(__('Not permitted.'));
        }

        if ($input->mediaId !== null && ! PageItem::file($input->mediaId)) {
            throw new AuthorizationException(__('Not permitted.'));
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var RunPluginPageActionInput $input */
        if (preg_match(self::ACTION, $input->action) !== 1) {
            throw ValidationException::withMessages(['action' => __('That action doesn’t exist.')]);
        }

        if (strlen((string) json_encode($input->input)) > self::MOST_INPUT_BYTES) {
            throw ValidationException::withMessages(['input' => __('That is too much to send with one action.')]);
        }
    }

    /**
     * The plugin's answer, or a refusal when the plugin can't run the action: it isn't
     * running, it doesn't draw pages, or it throws.
     */
    protected function perform(OperationInput $input): ActionAnswer
    {
        /** @var RunPluginPageActionInput $input */
        $plugin = $this->pages->running($input->code);

        if (! $plugin instanceof HasPluginPages) {
            return ActionAnswer::refused(__('This action couldn’t run. Try again.'));
        }

        $request = new PageRequest(personId: $input->actorId, locale: app()->getLocale(), query: array_filter(['item' => $input->itemId, 'media' => $input->mediaId], fn (?string $id): bool => $id !== null));

        try {
            // In a transaction of its own, so an action that throws leaves nothing half done: the refusal below commits the outer one (issue 1497).
            return DB::transaction(fn (): ActionAnswer => app(PersonPressed::class)->during($input->code, fn (): ActionAnswer => $plugin->pageAct($input->page, $input->action, $input->input, $request)));
        } catch (Throwable $failure) {
            report($failure);

            return ActionAnswer::refused(__('This action couldn’t run. Try again.'));
        }
    }
}

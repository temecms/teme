<?php

/**
 * Links another item as an item's version in a language, in place of the
 * version it has: UnlinkTranslation, then LinkTranslations, both or neither,
 * so a refused link never loses the version there was (issue 1532).
 *
 * @package Teme
 * @since   4.9.3
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Operations;

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\Input\LinkTranslationsInput;
use App\Domain\Contents\Operations\Input\ReplaceTranslationInput;
use App\Domain\Contents\Operations\Input\UnlinkTranslationInput;
use App\Domain\Support\Operations\BaseOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Teme\Contracts\Operations\OperationInput;

final class ReplaceTranslation extends BaseOperation
{
    /** Each of the two asks again for the items it changes. */
    protected function authorize(OperationInput $input): void
    {
        /** @var ReplaceTranslationInput $input */
        $actor = User::query()->find($input->actorId());

        if ($actor === null || ! Gate::forUser($actor)->allows('update', Content::withTrashed()->findOrFail($input->contentId))) {
            throw new AuthorizationException('Not permitted to edit this content.');
        }
    }

    protected function validate(OperationInput $input): void {}

    protected function perform(OperationInput $input): string
    {
        /** @var ReplaceTranslationInput $input */
        app(UnlinkTranslation::class)->execute(new UnlinkTranslationInput($input->replacesId, $input->actorId()));

        return app(LinkTranslations::class)->execute(new LinkTranslationsInput([$input->contentId, $input->withId], $input->actorId()));
    }
}

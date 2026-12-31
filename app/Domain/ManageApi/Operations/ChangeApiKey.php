<?php

/**
 * Changes what a token or a connected app may do (issue 1880), from its next
 * request. An administrator's change, after their password, as making one is.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Operations;

use App\Domain\ManageApi\ApiAbility;
use App\Domain\ManageApi\ManageApiAccess;
use App\Domain\ManageApi\Models\ApiKey;
use App\Domain\ManageApi\Operations\Input\ChangeApiKeyInput;
use App\Domain\Security\SecurityEventType;
use App\Domain\Security\SecurityLog;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\RequiresRecentElevation;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class ChangeApiKey extends BaseOperation implements RequiresRecentElevation
{
    public function requiresElevation(OperationInput $input): bool
    {
        return true;
    }

    protected function authorize(OperationInput $input): void
    {
        $actor = app(Actors::class)->find($input->actorId());

        if ($actor === null || ! $actor->can(ManageApiAccess::ABILITY)) {
            throw new AuthorizationException('Not permitted to manage API keys.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var ChangeApiKeyInput $input */
        Validator::make(
            ['may' => $input->abilities],
            ['may' => ['required', 'array', 'min:1'], 'may.*' => ['string', 'distinct', Rule::in(ApiAbility::values())]],
            ['may.required' => __('Choose what it may do.')],
        )->validate();
    }

    protected function perform(OperationInput $input): ApiKey
    {
        /** @var ChangeApiKeyInput $input */
        $key = ApiKey::query()->lockForUpdate()->find($input->keyId);

        if ($key === null || ! $key->isLive()) {
            throw ValidationException::withMessages(['may' => __('This is stopped already, so it can’t be changed.')]);
        }

        $was = $key->abilities;
        $key->abilities = array_values(array_intersect(ApiAbility::values(), $input->abilities));
        $key->save();

        app(SecurityLog::class)->record(SecurityEventType::ApiKeyChanged, $input->actorId(), context: [
            'key' => $key->id,
            'name' => $key->name,
            'acts_as' => $key->user_id,
            'before' => $was,
            'abilities' => $key->abilities,
        ]);

        return $key;
    }
}

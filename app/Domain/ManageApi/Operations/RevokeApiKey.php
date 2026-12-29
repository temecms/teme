<?php

/**
 * Revokes a management API key, or stops an app that signed in: it stops signing in at once and stays in
 * the list, marked revoked (docs/proposals/management-api.md). An
 * administrator's change, after their password. Revoking a revoked key
 * changes nothing.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Operations;

use App\Domain\ManageApi\ManageApiAccess;
use App\Domain\ManageApi\Models\ApiKey;
use App\Domain\ManageApi\Operations\Input\RevokeApiKeyInput;
use App\Domain\Security\SecurityEventType;
use App\Domain\Security\SecurityLog;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;

final class RevokeApiKey extends BaseOperation implements RequiresElevation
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
        // The key is found under its lock, in perform().
    }

    /**
     * @return bool whether the key was live until now
     */
    protected function perform(OperationInput $input): bool
    {
        /** @var RevokeApiKeyInput $input */
        $key = ApiKey::query()->lockForUpdate()->find($input->keyId)
            ?? throw ValidationException::withMessages(['key' => __('This key no longer exists.')]);

        if ($key->revoked_at !== null) {
            return false;
        }

        $key->revoked_at = Date::now();
        $key->save();

        // An app's own tokens too, so it is asked for again when it comes back.
        if ($key->app_id !== null) {
            $tokens = DB::table('oauth_access_tokens')->where('client_id', $key->app_id)->where('user_id', $key->user_id);
            DB::table('oauth_refresh_tokens')->whereIn('access_token_id', (clone $tokens)->select('id'))->update(['revoked' => true]);
            DB::table('oauth_auth_codes')->where('client_id', $key->app_id)->where('user_id', $key->user_id)->update(['revoked' => true]);
            $tokens->update(['revoked' => true]);
        }

        app(SecurityLog::class)->record(SecurityEventType::ApiKeyRevoked, $input->actorId(), context: [
            'key' => $key->id,
            'name' => $key->name,
            'acts_as' => $key->user_id,
        ]);

        return true;
    }
}

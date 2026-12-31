<?php

/**
 * Lets an app that signed in work on the site as the person who allows it
 * (issue 1880), with what they ticked. Allowing an app that is connected
 * already changes what it may do. An administrator's change, after their
 * password, as making a token is.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Operations;

use App\Domain\ManageApi\ApiAbility;
use App\Domain\ManageApi\Apps\ConnectedApps;
use App\Domain\ManageApi\ManageApiAccess;
use App\Domain\ManageApi\Models\ApiKey;
use App\Domain\ManageApi\Operations\Input\AllowAppInput;
use App\Domain\Security\SecurityEventType;
use App\Domain\Security\SecurityLog;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\RequiresRecentElevation;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Client;
use Teme\Contracts\Operations\OperationInput;

final class AllowApp extends BaseOperation implements RequiresRecentElevation
{
    public function __construct(private readonly ConnectedApps $apps) {}

    public function requiresElevation(OperationInput $input): bool
    {
        return true;
    }

    protected function authorize(OperationInput $input): void
    {
        $actor = app(Actors::class)->find($input->actorId());

        if ($actor === null || ! $actor->can(ManageApiAccess::ABILITY)) {
            throw new AuthorizationException('Not permitted to connect apps.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var AllowAppInput $input */
        Validator::make(
            ['may' => $input->abilities],
            ['may' => ['required', 'array', 'min:1'], 'may.*' => ['string', 'distinct', Rule::in(ApiAbility::values())]],
            ['may.required' => __('Choose what the app may do.')],
        )->validate();
    }

    protected function perform(OperationInput $input): ApiKey
    {
        /** @var AllowAppInput $input */
        // One at a time, so two apps of one name don't take the same one.
        DB::select("SELECT pg_advisory_xact_lock(hashtext('teme.api_keys.apps'))");

        $app = Str::isUuid($input->appId) ? Client::query()->where('revoked', false)->find($input->appId) : null;

        if ($app === null) {
            throw ValidationException::withMessages(['app' => __('This app must connect again from the start.')]);
        }

        $connection = $this->apps->connection((string) $app->id, (string) $input->actorId());
        $new = $connection === null;
        $connection ??= new ApiKey([
            'name' => $this->freeName(ConnectedApps::nameOf($app)),
            'user_id' => (int) $input->actorId(),
            'app_id' => (string) $app->id,
            'created_by' => (int) $input->actorId(),
        ]);
        $connection->abilities = array_values(array_intersect(ApiAbility::values(), $input->abilities));
        $connection->save();

        app(SecurityLog::class)->record($new ? SecurityEventType::AppConnected : SecurityEventType::ApiKeyChanged, $input->actorId(), context: [
            'key' => $connection->id,
            'name' => $connection->name,
            'acts_as' => $connection->user_id,
            'abilities' => $connection->abilities,
        ]);

        return $connection;
    }

    /** The app's name, or with a number when another connection or token has it, so the list tells them apart. */
    private function freeName(string $name): string
    {
        $taken = fn (string $try): bool => ApiKey::query()->whereNull('revoked_at')->whereRaw('lower(name) = lower(?)', [$try])->exists();
        $free = $name;

        for ($number = 2; $taken($free); $number++) {
            $free = $name.' '.$number;
        }

        return $free;
    }
}

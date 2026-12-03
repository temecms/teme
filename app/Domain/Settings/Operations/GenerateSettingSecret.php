<?php

/**
 * Generates a random key for one secret setting that declares its length,
 * stores it encrypted, and returns it once: the caller shows it, and it is
 * never shown again (issue 868). The person must hold the group's ability, and
 * a secret the server provides from its environment can't be generated.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Settings\Operations;

use App\Domain\Settings\Operations\Input\GenerateSettingSecretInput;
use App\Domain\Settings\SecretStore;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Settings\SettingsWrite;
use App\Domain\Settings\SettingsWriter;
use App\Domain\Support\Operations\BaseOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;
use Teme\Contracts\Settings\SettingType;

/**
 * Generates and stores a secret, answering it once.
 *
 * @since 1.11.0
 */
final class GenerateSettingSecret extends BaseOperation implements RequiresElevation
{
    public function __construct(
        private readonly SettingsRegistry $registry,
        private readonly SecretStore $secrets,
        private readonly SettingsWriter $writer,
    ) {}

    /**
     * A secret is always a change the person confirms with their password.
     *
     * @since 1.11.0
     */
    public function requiresElevation(OperationInput $input): bool
    {
        return true;
    }

    protected function authorize(OperationInput $input): void
    {
        /** @var GenerateSettingSecretInput $input */
        $definition = $this->registry->find($input->group);
        $actor = $input->actorId === null ? null : User::query()->find($input->actorId);

        if ($definition === null || $actor === null || ! $actor->can($definition->ability)) {
            throw new AuthorizationException(__('Not permitted to change these settings.'));
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var GenerateSettingSecretInput $input */
        $setting = $this->registry->find($input->group)?->setting($input->key);

        if ($setting === null || $setting->type !== SettingType::Secret || $setting->generates === null) {
            throw ValidationException::withMessages(['key' => __('This secret can’t be generated.')]);
        }

        if ($this->secrets->isProvidedByEnvironment($input->group, $input->key)) {
            throw ValidationException::withMessages(['key' => __('This value is provided by the server and cannot be changed here.')]);
        }
    }

    protected function perform(OperationInput $input): string
    {
        /** @var GenerateSettingSecretInput $input */
        $length = (int) $this->registry->find($input->group)?->setting($input->key)?->generates;
        $secret = Str::random($length);

        $this->writer->write(new SettingsWrite(
            group: $input->group,
            values: [],
            secrets: [$input->key => $secret],
            actorId: $input->actorId,
        ));

        return $secret;
    }
}

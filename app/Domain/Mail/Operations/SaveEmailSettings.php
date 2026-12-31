<?php

/**
 * Saves how the site sends email and who it comes from (issue 646), after the
 * person's password. A new mail server needs its password typed: the one kept
 * is never sent to another. No service chosen forgets them all. Refused while
 * the server's own settings say how email is sent.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Mail\Operations;

use App\Domain\Mail\Operations\Concerns\ReadsEmailSettings;
use App\Domain\Mail\Operations\Input\EmailSettingsInput;
use App\Domain\Mail\SiteEmail;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;

final class SaveEmailSettings extends BaseOperation implements RequiresElevation
{
    use ReadsEmailSettings;

    public function __construct(private readonly UpdateSettings $update) {}

    public function requiresElevation(OperationInput $input): bool
    {
        return true;
    }

    protected function authorize(OperationInput $input): void
    {
        /** @var EmailSettingsInput $input */
        $this->person($input);
    }

    protected function validate(OperationInput $input): void
    {
        /** @var EmailSettingsInput $input */
        if (SiteEmail::setByServer()) {
            throw ValidationException::withMessages(['values.service' => __('Your server’s own settings say how email is sent, so it can’t be changed here.')]);
        }

        $problems = $this->missing($input);

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    /**
     * @return int the settings' version after the save
     */
    protected function perform(OperationInput $input): int
    {
        /** @var EmailSettingsInput $input */
        $none = $input->value('service') === '';

        return $this->update->execute(new UpdateSettingsInput(
            group: SiteEmail::GROUP,
            values: $none ? [] : $input->values,
            reset: $none ? ['service', 'host', 'port', 'username', 'from_name', 'from_address'] : [],
            secrets: ['password' => $none ? null : ($input->password ?? '')],
            expectedVersion: $input->expectedVersion,
            actorId: $input->actorId,
        ))['version'];
    }
}

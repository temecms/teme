<?php

/**
 * Asks to install the plugin or theme at an address on GitHub (issue 1374):
 * keeps the address as a source, unless it is one already, then records the
 * request, both or neither. Someone who may install, with a fresh password.
 * Returns the request's ID.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations;

use App\Domain\Extensions\ExtensionAction;
use App\Domain\Extensions\Operations\Concerns\AuthorizesExtensionChanges;
use App\Domain\Extensions\Operations\Input\AddExtensionSourceInput;
use App\Domain\Extensions\Operations\Input\InstallFromGitHubInput;
use App\Domain\Extensions\Operations\Input\RequestExtensionChangeInput;
use App\Domain\Extensions\Queries\GitHubPackage;
use App\Domain\Extensions\Sources\GitSource;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;

final class InstallFromGitHub extends BaseOperation implements RequiresElevation
{
    use AuthorizesExtensionChanges;

    public function requiresElevation(OperationInput $input): bool
    {
        return true;
    }

    protected function validate(OperationInput $input): void
    {
        /** @var InstallFromGitHubInput $input */
        if (GitHubPackage::address($input->address) !== $input->address) {
            throw ValidationException::withMessages(['address' => [__('Paste the full address, such as https://github.com/name/plugin.')]]);
        }
    }

    protected function perform(OperationInput $input): string
    {
        /** @var InstallFromGitHubInput $input */
        $source = DB::table('extension_sources')->where('kind', GitSource::KEY)->whereIn('url', [$input->address, $input->address.'.git'])->value('id')
            ?? app(AddExtensionSource::class)->execute(new AddExtensionSourceInput(
                kind: GitSource::KEY,
                label: mb_substr(substr($input->address, strlen('https://github.com/')), 0, 100),
                url: $input->address,
                username: null,
                credential: null,
                actorId: $input->actorId(),
            ));

        return app(RequestExtensionChange::class)->execute(new RequestExtensionChangeInput(
            ExtensionAction::Install,
            $input->kind,
            $input->package,
            $input->constraint,
            GitSource::KEY,
            (string) $source,
            actorId: $input->actorId(),
        ));
    }
}

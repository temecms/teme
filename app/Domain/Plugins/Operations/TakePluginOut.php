<?php

/**
 * The one Uninstall of the Plugins screen (issue 1373): turns the plugin off,
 * deletes its data and settings when that was ticked, and has the installer
 * take out the files of one installed from the admin. All or nothing up to
 * the installer's part. A person who holds plugins.manage, with a fresh
 * password, and extensions.install for one installed from the admin; refused
 * while something still uses the plugin, naming it. Returns whether the
 * installer has files to take out.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Extensions\ExtensionAction;
use App\Domain\Extensions\ExtensionKind;
use App\Domain\Extensions\Operations\Input\RequestExtensionChangeInput;
use App\Domain\Extensions\Operations\RequestExtensionChange;
use App\Domain\Extensions\Queries\ExtensionsScreen;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\Concerns\AuthorizesPluginChanges;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\TakePluginOutInput;
use App\Domain\Plugins\Operations\Input\UninstallPluginInput;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;

final class TakePluginOut extends BaseOperation implements RequiresElevation
{
    use AuthorizesPluginChanges;

    public function __construct(private readonly ExtensionsScreen $extensions) {}

    public function requiresElevation(OperationInput $input): bool
    {
        return true;
    }

    protected function validate(OperationInput $input): void
    {
        /** @var TakePluginOutInput $input */
        $known = PluginRecord::query()->where('name', $input->name)->exists();

        // Files of the site's own build can't be taken out from here, so only its data can go.
        if (! $this->installed($input->name) && ! ($known && $input->deleteData)) {
            throw ValidationException::withMessages(['plugin' => [__('It is part of the site’s build. Whoever runs the server takes it out.')]]);
        }
    }

    protected function perform(OperationInput $input): bool
    {
        /** @var TakePluginOutInput $input */
        if (PluginRecord::query()->where('name', $input->name)->where('state', PluginRecord::ENABLED)->exists()) {
            app(DisablePlugin::class)->execute(new DisablePluginInput($input->name, $input->actorId()));
        }

        if ($input->deleteData && PluginRecord::query()->where('name', $input->name)->exists()) {
            app(UninstallPlugin::class)->execute(new UninstallPluginInput($input->name, $input->actorId()));
        }

        if (! $this->installed($input->name)) {
            return false;
        }

        app(RequestExtensionChange::class)->execute(new RequestExtensionChangeInput(ExtensionAction::Remove, ExtensionKind::Plugin, $input->name, actorId: $input->actorId()));

        return true;
    }

    /** Whether the installer put it here, asked for by its own name. */
    private function installed(string $name): bool
    {
        return ($this->extensions->folderPackages()[$name]['requested'] ?? false) === true;
    }
}

<?php

/**
 * Approves or refuses, in one go, the scripts and websites one piece of a
 * plugin's code waits for (issue 1875), such as an ad's: each through its
 * own Operation, all or none. Approving asks for the password; refusing
 * puts nothing on the site, so it doesn't.
 *
 * @package Teme
 * @since   4.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Operations;

use App\Domain\Site\Insertions\Operations\Input\AllowPluginWebsiteInput;
use App\Domain\Site\Insertions\Operations\Input\ApprovePluginScriptInput;
use App\Domain\Site\Insertions\Operations\Input\DecidePluginCodeInput;
use App\Domain\Site\Insertions\Operations\Input\RefusePluginScriptInput;
use App\Domain\Site\Insertions\Operations\Input\RefusePluginWebsiteInput;
use App\Domain\Site\Insertions\Scripts\PluginScript;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Domain\SiteCode\SiteCode;
use App\Domain\Support\Operations\BaseOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;

final class DecidePluginCode extends BaseOperation implements RequiresElevation
{
    public function requiresElevation(OperationInput $input): bool
    {
        /** @var DecidePluginCodeInput $input */
        return $input->approve;
    }

    protected function authorize(OperationInput $input): void
    {
        if (User::query()->find($input->actorId())?->can(SiteCode::ABILITY) !== true || SiteCode::disallowed()) {
            throw new AuthorizationException('Not permitted to decide on a plugin’s code.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var DecidePluginCodeInput $input */
        $scripts = PluginScript::query()->where('plugin_code', $input->pluginCode)->whereIn('id', $input->scripts)->count();
        $websites = PluginWebsite::query()->where('plugin_code', $input->pluginCode)->whereIn('id', $input->websites)->count();

        if ($input->scripts === [] && $input->websites === []) {
            throw ValidationException::withMessages(['code' => __('Nothing waits here any more.')]);
        }

        if ($scripts !== count($input->scripts) || $websites !== count($input->websites)) {
            throw ValidationException::withMessages(['code' => __('Some of this was decided on while you had it open. Look again.')]);
        }
    }

    protected function perform(OperationInput $input): null
    {
        /** @var DecidePluginCodeInput $input */
        $approve = $input->approve;

        foreach ($input->scripts as $id) {
            $approve
                ? app(ApprovePluginScript::class)->execute(new ApprovePluginScriptInput($id, $input->actorId))
                : app(RefusePluginScript::class)->execute(new RefusePluginScriptInput($id, $input->actorId));
        }

        foreach (PluginWebsite::query()->whereIn('id', $input->websites)->orderBy('id')->get() as $website) {
            $approve
                ? app(AllowPluginWebsite::class)->execute(new AllowPluginWebsiteInput($website->plugin_code, $website->kind, $website->host, $input->actorId, $website->place))
                : app(RefusePluginWebsite::class)->execute(new RefusePluginWebsiteInput((string) $website->id, $input->actorId));
        }

        return null;
    }
}

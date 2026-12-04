<?php

/**
 * Allows an outside website, of one kind, for a plugin's markup (issue
 * 872): typed under an ad's code, or a suggestion that waited there. Only a
 * person who may change site code, with the password asked again; never a
 * plugin.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Operations;

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Security\SecurityEventType;
use App\Domain\Site\Insertions\Operations\Concerns\DecidesPluginWebsites;
use App\Domain\Site\Insertions\Operations\Input\AllowPluginWebsiteInput;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Domain\Site\Insertions\Websites\WebsiteRules;
use App\Domain\Support\Operations\BaseOperation;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;

/**
 * Allows one website of one kind for one plugin's markup, so pages that
 * draw that markup let it load from there. The website joins only its
 * kind's directive of the page's policy.
 */
final class AllowPluginWebsite extends BaseOperation implements RequiresElevation
{
    use DecidesPluginWebsites;

    protected function validate(OperationInput $input): void
    {
        /** @var AllowPluginWebsiteInput $input */
        $problems = [];

        if (! isset(PluginWebsite::KINDS[$input->kind])) {
            $problems['kind'] = __('Choose what the ad loads from the website: scripts, frames, images or connections.');
        }

        $problem = WebsiteRules::problem(WebsiteRules::plain($input->host));

        if ($problem !== null) {
            $problems['host'] = $problem;
        }

        if (! PluginRecord::query()->where('code', $input->pluginCode)->exists()) {
            $problems['plugin'] = __('This plugin isn’t installed.');
        }

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    /**
     * @return array{id: string, host: string, kind: string, plugin: string, changed: bool}
     */
    protected function perform(OperationInput $input): array
    {
        /** @var AllowPluginWebsiteInput $input */
        $host = WebsiteRules::plain($input->host);
        $website = PluginWebsite::query()->lockForUpdate()
            ->where('plugin_code', $input->pluginCode)->where('kind', $input->kind)->where('host', $host)->first();

        if ($website?->state === PluginWebsite::ALLOWED) {
            return ['id' => $website->id, 'host' => $host, 'kind' => $input->kind, 'plugin' => $input->pluginCode, 'changed' => false];
        }

        $before = $website?->snapshot();
        $now = CarbonImmutable::now();
        $website ??= new PluginWebsite([
            'plugin_code' => $input->pluginCode,
            'kind' => $input->kind,
            'host' => $host,
            'source' => PluginWebsite::BY_PERSON,
            'place' => $input->place === null ? null : mb_substr(trim($input->place), 0, 120),
            'requested_by' => (int) $input->actorId,
            'requested_at' => $now,
        ]);
        $website->state = PluginWebsite::ALLOWED;
        $website->decided_by = (int) $input->actorId;
        $website->decided_at = $now;
        $website->save();

        $this->decided(SecurityEventType::PluginWebsiteAllowed, $input, $website->id, $before, $website->snapshot());

        return ['id' => $website->id, 'host' => $host, 'kind' => $input->kind, 'plugin' => $input->pluginCode, 'changed' => true];
    }
}

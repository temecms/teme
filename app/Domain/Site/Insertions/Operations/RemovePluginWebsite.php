<?php

/**
 * Removes an allowed outside website from a plugin's markup (issue 872):
 * it leaves the page's policy and is kept as refused, so the plugin's
 * markup doesn't suggest it again. Only a person who may change site code,
 * with the password asked again; logged.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Operations;

use App\Domain\Security\SecurityEventType;
use App\Domain\Site\Insertions\Operations\Concerns\DecidesPluginWebsites;
use App\Domain\Site\Insertions\Operations\Input\RemovePluginWebsiteInput;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Domain\Support\Operations\BaseOperation;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;

/**
 * Removes one allowed website: pages that draw the plugin's markup no
 * longer let it load from there.
 */
final class RemovePluginWebsite extends BaseOperation implements RequiresElevation
{
    use DecidesPluginWebsites;

    protected function validate(OperationInput $input): void
    {
        // The website is found under its lock, in perform().
    }

    /**
     * @return array{host: string, kind: string, plugin: string}
     */
    protected function perform(OperationInput $input): array
    {
        /** @var RemovePluginWebsiteInput $input */
        $website = $this->lockedWebsite($input->websiteId);

        if ($website->state !== PluginWebsite::ALLOWED) {
            throw ValidationException::withMessages(['website' => __('Only an allowed website can be removed.')]);
        }

        $before = $website->snapshot();
        $website->state = PluginWebsite::REFUSED;
        $website->decided_by = (int) $input->actorId;
        $website->decided_at = CarbonImmutable::now();
        $website->save();

        $this->decided(SecurityEventType::PluginWebsiteRemoved, $input, $website->id, $before, $website->snapshot());

        return ['host' => $website->host, 'kind' => $website->kind, 'plugin' => $website->plugin_code];
    }
}

<?php

/**
 * Refuses an outside website a plugin or a page suggested for a plugin's
 * markup (issue 872), so it isn't suggested again. Only a person who may
 * change site code, with the password asked again.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Operations;

use App\Domain\Security\SecurityEventType;
use App\Domain\Site\Insertions\Operations\Concerns\DecidesPluginWebsites;
use App\Domain\Site\Insertions\Operations\Input\RefusePluginWebsiteInput;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Domain\Support\Operations\BaseOperation;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;

/**
 * Refuses one waiting website: it stays out of the page's policy, and is
 * listed as refused, where it can still be allowed.
 */
final class RefusePluginWebsite extends BaseOperation implements RequiresElevation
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
        /** @var RefusePluginWebsiteInput $input */
        $website = $this->lockedWebsite($input->websiteId);

        if ($website->state !== PluginWebsite::WAITING) {
            throw ValidationException::withMessages(['website' => __('Only a website that waits for a decision can be refused.')]);
        }

        $before = $website->snapshot();
        $website->state = PluginWebsite::REFUSED;
        $website->decided_by = (int) $input->actorId;
        $website->decided_at = CarbonImmutable::now();
        $website->save();

        $this->decided(SecurityEventType::PluginWebsiteRefused, $input, $website->id, $before, $website->snapshot());

        return ['host' => $website->host, 'kind' => $website->kind, 'plugin' => $website->plugin_code];
    }
}

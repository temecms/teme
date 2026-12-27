<?php

/**
 * Suggests an outside website, of one kind, for a plugin's markup (issue
 * 872): the plugin asks through its door, or the markup names it as a page
 * is drawn or saved. A suggestion only waits for a person; nothing joins a
 * page's policy until a person allows it.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Operations;

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Site\Insertions\Operations\Input\SuggestPluginWebsiteInput;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Domain\Site\Insertions\Websites\PluginWebsites;
use App\Domain\Site\Insertions\Websites\WebsiteRules;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Actors;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Plugins\Capability;

/**
 * Records one website a plugin's markup would load from, waiting for a
 * person who may change site code to allow or refuse it; at most twenty
 * wait for one plugin.
 */
final class SuggestPluginWebsite extends BaseOperation
{
    /** The sources a suggestion may come from: never a person's. */
    private const array SOURCES = [PluginWebsite::BY_PLUGIN, PluginWebsite::FROM_PAGE];

    protected function authorize(OperationInput $input): void
    {
        /** @var SuggestPluginWebsiteInput $input */
        if ($input->actorId !== null && (! ctype_digit($input->actorId) || app(Actors::class)->find($input->actorId) === null)) {
            throw new AuthorizationException('A website is suggested on behalf of a person, or of Teme.');
        }

        $capabilities = PluginRecord::query()->where('code', $input->pluginCode)->where('state', PluginRecord::ENABLED)->first()?->consent['capabilities'] ?? [];

        if (! in_array(Capability::ContentInsert->value, $capabilities, true) && ! in_array(Capability::PagesInsert->value, $capabilities, true)) {
            throw new AuthorizationException('Only an enabled plugin that inserts content may suggest a website.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var SuggestPluginWebsiteInput $input */
        $host = WebsiteRules::plain($input->host);
        $problems = [];

        if (! in_array($input->source, self::SOURCES, true)) {
            $problems['source'] = __('A website is suggested by a plugin or found in its markup.');
        }

        if (! isset(PluginWebsite::KINDS[$input->kind])) {
            $problems['kind'] = __('A website is suggested for scripts, frames, images or connections.');
        }

        $problem = WebsiteRules::problem($host);

        if ($problem !== null) {
            $problems['host'] = $problem;
        }

        if ($input->note !== null && mb_strlen($input->note) > 200) {
            $problems['note'] = __('A suggestion’s note is at most 200 characters.');
        }

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    /**
     * @return 'waiting'|'allowed'|'refused' what the website now is for the plugin
     */
    protected function perform(OperationInput $input): string
    {
        /** @var SuggestPluginWebsiteInput $input */
        // The plugin's row, locked, so two suggestions can't both pass the count.
        PluginRecord::query()->where('code', $input->pluginCode)->lockForUpdate()->first();

        $host = WebsiteRules::plain($input->host);
        $known = PluginWebsite::query()->where('plugin_code', $input->pluginCode)->where('kind', $input->kind)->where('host', $host)->first();

        if ($known !== null) {
            /** @var 'waiting'|'allowed'|'refused' */
            return $known->state;
        }

        if (PluginWebsite::query()->where('plugin_code', $input->pluginCode)->where('state', PluginWebsite::WAITING)->count() >= PluginWebsite::MOST_WAITING) {
            throw ValidationException::withMessages(['host' => __('Too many websites wait for a decision. Ask an administrator to open Plugins and look at What it may do for this plugin.')]);
        }

        $now = CarbonImmutable::now();

        PluginWebsite::query()->create([
            'plugin_code' => $input->pluginCode,
            'kind' => $input->kind,
            'host' => $host,
            'state' => PluginWebsite::WAITING,
            'source' => $input->source,
            'place' => $input->place === null ? null : mb_substr(trim($input->place), 0, 120),
            'note' => $input->note === null || trim($input->note) === '' ? null : trim($input->note),
            'requested_by' => $input->actorId === null ? null : (int) $input->actorId,
            'requested_at' => $now,
        ]);

        return PluginWebsite::WAITING;
    }

    /** Run by BaseOperation after commit, so the next page reads the suggestion. */
    protected function invalidateCache(mixed $result): void
    {
        PluginWebsites::forget();
    }
}

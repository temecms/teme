<?php

/**
 * Asks, for a person, that one of an enabled plugin's inline scripts be
 * approved by its exact text (docs/plans/plugin-sockets-2.md, B4): a new
 * text waits; one already waiting, approved or refused keeps its state, and
 * only a script that ran always may now wait for a reader's consent. At most
 * MOST_WAITING wait for a plugin at once. Asking never approves.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Operations;

use App\Domain\Cache\PageTags;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Site\Insertions\Operations\Input\RequestPluginScriptInput;
use App\Domain\Site\Insertions\Scripts\ApprovedScripts;
use App\Domain\Site\Insertions\Scripts\PluginScript;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Actors;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Cache\CacheKeysFor;
use Teme\Contracts\Insertions\ConsentKind;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Plugins\Capability;

final class RequestPluginScript extends BaseOperation
{
    protected function authorize(OperationInput $input): void
    {
        /** @var RequestPluginScriptInput $input */
        if (! ctype_digit($input->actorId) || app(Actors::class)->find($input->actorId) === null) {
            throw new AuthorizationException('A plugin asks for a script on behalf of a person.');
        }

        $record = PluginRecord::query()->where('code', $input->pluginCode)->where('state', PluginRecord::ENABLED)->first();
        $capabilities = $record?->consent['capabilities'] ?? [];

        if (! in_array(Capability::ContentInsert->value, $capabilities, true) && ! in_array(Capability::PagesInsert->value, $capabilities, true)) {
            throw new AuthorizationException('Only an enabled plugin that inserts content may ask for a script.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var RequestPluginScriptInput $input */
        $errors = [];
        $name = trim($input->name);

        if ($name === '' || mb_strlen($name) > 80) {
            $errors['name'] = __('A script’s name is 1 to 80 characters.');
        }

        if (trim($input->script) === '') {
            $errors['script'] = __('The script is empty.');
        } elseif (mb_strlen($input->script) > PluginScript::LONGEST) {
            $errors['script'] = __('A script is at most :count characters.', ['count' => number_format(PluginScript::LONGEST)]);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @return 'waiting'|'approved'|'refused' what the script's text now is for the plugin
     */
    protected function perform(OperationInput $input): string
    {
        /** @var RequestPluginScriptInput $input */
        // The plugin's row, locked, so two requests can't both pass the count.
        PluginRecord::query()->where('code', $input->pluginCode)->lockForUpdate()->first();

        $hash = ApprovedScripts::hash($input->script);
        $known = PluginScript::query()->where('plugin_code', $input->pluginCode)->where('hash', $hash)->first();

        if ($known !== null) {
            // Only from running always to waiting for a reader's yes, which needs no new approval; never back (issue 1501).
            if ($known->consent === ConsentKind::Necessary->value && $input->consent !== ConsentKind::Necessary->value) {
                $known->consent = $input->consent;
                $known->save();
                $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::SETTINGS, 'plugin-scripts', [PageTags::INSERTIONS, PageTags::PAGE_INSERTIONS, 'plugin:'.$input->pluginCode]));
            }

            /** @var 'waiting'|'approved'|'refused' */
            return $known->state;
        }

        if (PluginScript::query()->where('plugin_code', $input->pluginCode)->where('state', PluginScript::WAITING)->count() >= PluginScript::MOST_WAITING) {
            throw ValidationException::withMessages(['script' => __('Too many scripts wait for approval. Ask an administrator to decide on them under Plugins.')]);
        }

        PluginScript::query()->create([
            'plugin_code' => $input->pluginCode,
            'name' => trim($input->name),
            'hash' => $hash,
            'script' => str_replace(["\r\n", "\r"], "\n", $input->script),
            'state' => PluginScript::WAITING,
            'consent' => $input->consent,
            'requested_by' => (int) $input->actorId,
            'requested_at' => CarbonImmutable::now(),
        ]);

        return PluginScript::WAITING;
    }

    /**
     * Run by BaseOperation after commit, before the page cache's purge, so a
     * page drawn again reads each script's kind as it now is.
     */
    protected function invalidateCache(mixed $result): void
    {
        ApprovedScripts::forget();
    }
}

<?php

/**
 * Approves what a person's own save brings to a plugin's code fields (issue
 * 1877): its websites, and its inline scripts, each through the Operation
 * that asks whether they may change site code. It stands with those
 * Operations, so nothing a plugin reaches allows a website for itself.
 *
 * @package Teme
 * @since   4.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Operations\Concerns;

use App\Domain\Site\Insertions\Operations\AllowPluginWebsite;
use App\Domain\Site\Insertions\Operations\ApprovePluginScript;
use App\Domain\Site\Insertions\Operations\Input\AllowPluginWebsiteInput;
use App\Domain\Site\Insertions\Operations\Input\ApprovePluginScriptInput;
use App\Domain\Site\Insertions\Scripts\ApprovedScripts;
use App\Domain\Site\Insertions\Scripts\PluginScript;
use App\Domain\Site\Insertions\Scripts\ScriptRequests;

final class OwnCode
{
    /**
     * Allows these websites for the plugin, and says how many.
     *
     * @param  list<array{kind: string, host: string, place: string}>  $websites
     */
    public static function allow(string $pluginCode, array $websites, string $actorId): int
    {
        foreach ($websites as $website) {
            app(AllowPluginWebsite::class)->execute(new AllowPluginWebsiteInput($pluginCode, $website['kind'], $website['host'], $actorId, $website['place']));
        }

        return count($websites);
    }

    /**
     * Approves this markup's waiting scripts that are among these, and says how many.
     *
     * @param  list<string>  $own  their hashes
     */
    public static function approve(string $pluginCode, string $markup, array $own, string $actorId): int
    {
        $hashes = $own === [] ? [] : array_intersect(array_map(ApprovedScripts::hash(...), ScriptRequests::inlineScripts($markup)), $own);
        $ids = $hashes === [] ? [] : PluginScript::query()->where('plugin_code', $pluginCode)->where('state', PluginScript::WAITING)->whereIn('hash', $hashes)->pluck('id')->all();

        foreach ($ids as $id) {
            app(ApprovePluginScript::class)->execute(new ApprovePluginScriptInput((string) $id, $actorId));
        }

        return count($ids);
    }
}

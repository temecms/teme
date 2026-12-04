<?php

/**
 * What allowing, refusing and removing a plugin's website share with site
 * code's own changes (issue 872): who may decide, the host's switch, the
 * password asked again, the security log's before and after, and the pages
 * that drew insertions or the plugin's cards purged after commit.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Operations\Concerns;

use App\Domain\Cache\PageTags;
use App\Domain\Security\SecurityEventType;
use App\Domain\Security\SecurityLog;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Domain\Site\Insertions\Websites\PluginWebsites;
use App\Domain\SiteCode\Operations\Concerns\ChangesSiteCode;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Cache\CacheKeysFor;
use Teme\Contracts\Operations\OperationInput;

trait DecidesPluginWebsites
{
    use ChangesSiteCode;

    /**
     * Run by BaseOperation after commit, before the page cache's purge, so a
     * page drawn again reads the websites as they now are.
     */
    protected function invalidateCache(mixed $result): void
    {
        PluginWebsites::forget();
    }

    /** The website, under its lock, or a refusal when it is gone. */
    private function lockedWebsite(string $id): PluginWebsite
    {
        return PluginWebsite::query()->lockForUpdate()->find($id)
            ?? throw ValidationException::withMessages(['website' => __('This website was decided on while you had it open.')]);
    }

    /**
     * The decision in the security log, with the website before and after
     * it, flat, and the pages that drew insertions or the plugin's cards
     * purged after commit.
     *
     * @param  array{plugin: string, kind: string, host: string, state: string, source: string}|null  $before
     * @param  array{plugin: string, kind: string, host: string, state: string, source: string}  $after
     */
    private function decided(SecurityEventType $type, OperationInput $input, string $websiteId, ?array $before, array $after): void
    {
        $context = ['website' => $websiteId, 'plugin' => $after['plugin'], 'kind' => $after['kind'], 'host' => $after['host'], 'before_state' => $before['state'] ?? null, 'after_state' => $after['state']];

        app(SecurityLog::class)->record($type, $input->actorId(), context: $context);
        $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::SETTINGS, 'plugin-websites', [PageTags::INSERTIONS, PageTags::PAGE_INSERTIONS, 'plugin:'.$after['plugin']]));
    }
}

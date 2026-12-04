<?php

/**
 * The update's one snapshot for one plugin (issue 872): exactly the
 * websites in the ad code it saved before the update are kept as allowed,
 * each under the rules any website meets, and shown as kept. It runs once,
 * as the operator; afterwards a website only waits for a person.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Operations;

use App\Domain\Cache\PageTags;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Site\Insertions\Operations\Input\KeepPluginWebsitesInput;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Domain\Site\Insertions\Websites\PluginWebsites;
use App\Domain\Site\Insertions\Websites\SavedAdCode;
use App\Domain\Site\Insertions\Websites\WebsiteRules;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\Operator;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Teme\Contracts\Cache\CacheKeysFor;
use Teme\Contracts\Operations\OperationInput;

/**
 * Keeps, for a plugin the update's migration marked, the websites its
 * saved ad code names, then clears the mark so it never runs again. A
 * website a person allowed or refused is left as it is; one waiting since
 * the update is kept; one that breaks a rule isn't.
 */
final class KeepPluginWebsites extends BaseOperation
{
    public function __construct(private readonly SavedAdCode $saved) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var KeepPluginWebsitesInput $input */
        if (! Operator::isPresent()) {
            throw new AuthorizationException('Only the operator keeps the websites a plugin’s ad code loaded from before the update.');
        }

        if (! PluginRecord::query()->where('code', $input->pluginCode)->where('websites_snapshot_pending', true)->exists()) {
            throw new AuthorizationException('This plugin’s ad code was already read for the update, or never needed to be.');
        }
    }

    protected function validate(OperationInput $input): void {}

    /**
     * @return list<string> each website kept, as "kind host"
     */
    protected function perform(OperationInput $input): array
    {
        /** @var KeepPluginWebsitesInput $input */
        $record = PluginRecord::query()->where('code', $input->pluginCode)->where('websites_snapshot_pending', true)->lockForUpdate()->first()
            ?? throw new AuthorizationException('This plugin’s ad code was already read for the update.');

        $now = CarbonImmutable::now();
        $kept = [];

        foreach ($this->saved->websites($record) as $website) {
            $host = WebsiteRules::plain($website['host']);
            $known = PluginWebsite::query()->where('plugin_code', $record->code)->where('kind', $website['kind'])->where('host', $host)->lockForUpdate()->first();

            // A person's decision stands; a website pages recorded as waiting since the update is kept like any other.
            if (($known !== null && $known->state !== PluginWebsite::WAITING) || WebsiteRules::problem($host) !== null) {
                continue;
            }

            $keptAs = ['state' => PluginWebsite::ALLOWED, 'source' => PluginWebsite::KEPT, 'place' => $website['place'], 'decided_by' => null, 'decided_at' => $now];

            if ($known !== null) {
                $known->update($keptAs);
            } else {
                PluginWebsite::query()->create([...$keptAs, 'plugin_code' => $record->code, 'kind' => $website['kind'], 'host' => $host, 'requested_at' => $now]);
            }

            $kept[] = "{$website['kind']} {$host}";
        }

        PluginRecord::query()->whereKey($record->getKey())->update(['websites_snapshot_pending' => false]);

        if ($kept !== []) {
            $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::SETTINGS, 'plugin-websites', [PageTags::INSERTIONS, PageTags::PAGE_INSERTIONS, 'plugin:'.$record->code]));
        }

        return $kept;
    }

    /** Run by BaseOperation after commit, so the next page reads what was kept. */
    protected function invalidateCache(mixed $result): void
    {
        PluginWebsites::forget();
    }
}

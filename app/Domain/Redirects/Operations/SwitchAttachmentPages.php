<?php

/**
 * Switches an imported site's old attachment pages on or off as one rule
 * (issue 1860), for whoever holds redirects.manage: off, each answers "not
 * found" unless a redirect of its own answers it. Recorded, and the kept
 * "not found" pages purged. Returns whether anything changed.
 *
 * @package Teme
 * @since   4.10.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Redirects\Operations;

use App\Domain\Import\Models\ImportSource;
use App\Domain\Import\Phases\Addresses\OldSiteUrls;
use App\Domain\Redirects\Operations\Input\SwitchAttachmentPagesInput;
use App\Domain\Redirects\Queries\OldAttachmentPages;
use App\Domain\Redirects\RedirectChanges;
use App\Domain\Redirects\RedirectLookup;
use App\Domain\Security\SecurityEventType;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Teme\Contracts\Cache\CacheKeysFor;
use Teme\Contracts\Operations\OperationInput;

final class SwitchAttachmentPages extends BaseOperation
{
    public function __construct(private readonly RedirectChanges $changes) {}

    protected function authorize(OperationInput $input): void
    {
        $actor = app(Actors::class)->find($input->actorId());

        if ($actor === null || ! $actor->can('redirects.manage')) {
            throw new AuthorizationException('Not permitted to manage redirects.');
        }
    }

    protected function validate(OperationInput $input): void {}

    protected function perform(OperationInput $input): bool
    {
        /** @var SwitchAttachmentPagesInput $input */
        $source = ImportSource::query()->whereKey($input->sourceId)->lockForUpdate()->firstOrFail();

        if (OldAttachmentPages::rule((string) $source->id)['on'] === $input->on) {
            return false;
        }

        $source->forceFill(['attachment_pages_on' => $input->on])->save();
        $this->changes->record(SecurityEventType::RedirectSwitched, $input->actorId(), [
            'attachment_pages_of' => OldSiteUrls::hostOf((string) $source->id),
            'on' => $input->on,
        ]);
        $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::SITE, 'redirects', [RedirectLookup::NOT_FOUND_TAG]));

        return true;
    }
}

<?php

/**
 * Warns administrators who manage plugins when a security plugin's rules
 * refuse public pages or the API while some of them are served with no PHP:
 * by the static-file driver, or a CDN Teme purges. A page served that way
 * reaches every visitor, refused or not (issue 357). It reads the compiled
 * gates file and the configuration only.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Status\Checks;

use App\Domain\Plugins\PluginAccess;
use App\Domain\Security\Gates\GateFile;
use App\Domain\Security\Gates\RequestGate;
use App\Domain\Status\StatusBanner;
use App\Domain\Status\StatusCheck;

final readonly class GatesUnseenPages implements StatusCheck
{
    /**
     * The check's stable key, matched by Home's summary rows.
     */
    public function key(): string
    {
        return 'request-gates';
    }

    public function ability(): string
    {
        return PluginAccess::MANAGE;
    }

    public function label(): string
    {
        return __('Request gates');
    }

    public function banner(): ?StatusBanner
    {
        $static = config('page_cache.enabled') === true && config('page_cache.driver') === 'static';
        $cdn = is_string(config('page_cache.cdn.driver')) && config('page_cache.cdn.driver') !== '';

        if ((! $static && ! $cdn) || ! RequestGate::on() || ! $this->gatesPublicPages()) {
            return null;
        }

        return new StatusBanner(
            'warning',
            $static
                ? __('A security plugin refuses some visitors, but the web server serves stored pages itself, with no PHP, so those visitors still see them. Use the file or Redis page store (PAGE_CACHE_DRIVER) for its rules to cover every page.')
                : __('A security plugin refuses some visitors, but the CDN in front of the site serves stored pages without asking Teme, so those visitors can still see them there. Refuse them at the CDN too.'),
            null,
            null,
            60,
        );
    }

    /**
     * Whether a compiled rule set covers public pages or the API.
     */
    private function gatesPublicPages(): bool
    {
        foreach (GateFile::sets() as $set) {
            if (isset($set['scopes']['public']) || isset($set['scopes']['api'])) {
                return true;
            }
        }

        return false;
    }
}

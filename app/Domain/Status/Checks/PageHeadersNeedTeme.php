<?php

/**
 * Tells administrators why the web server's own shortcut for stored pages is
 * off: while an enabled plugin adds security headers to every page, a page
 * is answered by Teme from its cache, as a plain file cannot carry them
 * (docs/guides/developers/plugins/page-headers.md). Nothing when no plugin does.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Status\Checks;

use App\Domain\Site\Headers\SiteHeaders;
use App\Domain\Status\StatusBanner;
use App\Domain\Status\StatusCheck;

final readonly class PageHeadersNeedTeme implements StatusCheck
{
    public function __construct(private SiteHeaders $headers) {}

    public function key(): string
    {
        return 'page-headers';
    }

    public function ability(): string
    {
        return 'settings.general.manage';
    }

    public function label(): string
    {
        return __('Page headers');
    }

    public function banner(): ?StatusBanner
    {
        $plugins = $this->headers->plugins();

        if ($plugins === []) {
            return null;
        }

        return new StatusBanner(
            'info',
            __('Pages are served by Teme, not as files from the web server, because :plugins adds security headers to every page. Pages stay cached; the web server’s own shortcut is off while these headers are on.', ['plugins' => implode(', ', $plugins)]),
            null,
            null,
            30,
        );
    }
}

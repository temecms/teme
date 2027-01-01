<?php

/**
 * Says whether a production site's address is https (I-378): without it
 * passwords and session cookies cross the network unencrypted. Says also
 * when readers keep asking for another address, which the site refuses.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Deployment\Health\Checks;

use App\Domain\Deployment\Health\DoctorCheck;
use App\Domain\Deployment\Health\Finding;
use App\Domain\Deployment\Health\RefusedHosts;
use App\Domain\Deployment\Health\Severity;

final readonly class SiteAddress implements DoctorCheck
{
    public function __construct(private RefusedHosts $refused) {}

    public function title(): string
    {
        return 'Site address';
    }

    public function examine(): array
    {
        $findings = $this->ofAddress();
        $asked = $this->refused->often();

        // The container is healthy while every reader is refused, so only what they asked for tells (issue 1748).
        if ($asked !== null) {
            $own = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
            $findings[] = new Finding(Severity::Warning, "Visitors are asking for {$asked}, and this site answers only to {$own}.", "If {$asked} is the site's address, set APP_URL to it and deploy again. If it isn't, send it to {$own} in the proxy or at the DNS provider.");
        }

        return $findings;
    }

    /**
     * What APP_URL says by itself.
     *
     * @return list<Finding>
     */
    private function ofAddress(): array
    {
        $url = (string) config('app.url');

        if (app()->isProduction() && ! str_starts_with(strtolower($url), 'https://')) {
            return [new Finding(Severity::Warning, "APP_URL is {$url}, not https, so passwords and session cookies cross the network unencrypted.", "Set APP_URL to the site's https address, and let the proxy in front answer https.")];
        }

        return [new Finding(Severity::Ok, "APP_URL is {$url}.")];
    }
}

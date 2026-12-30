<?php

/**
 * A plugin's door to what became of its own websites and inline scripts
 * (issue 1866). It reads the decisions and never makes one.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Site\Insertions\Scripts\ApprovedScripts;
use App\Domain\Site\Insertions\Scripts\PluginScript;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Domain\Site\Insertions\Websites\PluginWebsites;
use App\Domain\Site\Insertions\Websites\WebsiteRules;
use Teme\Contracts\Insertions\ApprovalStates;

final readonly class PluginApprovalStates implements ApprovalStates
{
    public function __construct(private string $code) {}

    public function website(string $kind, string $host): ?string
    {
        $host = WebsiteRules::plain($host);

        if (PluginWebsites::allows($this->code, $kind, $host)) {
            return self::ALLOWED;
        }

        return match (PluginWebsite::query()->where(['plugin_code' => $this->code, 'kind' => $kind, 'host' => $host])->value('state')) {
            PluginWebsite::WAITING => self::WAITING,
            PluginWebsite::REFUSED => self::REFUSED,
            PluginWebsite::ALLOWED => self::ALLOWED,
            default => null,
        };
    }

    public function script(string $script): ?string
    {
        return match (PluginScript::query()->where(['plugin_code' => $this->code, 'hash' => ApprovedScripts::hash($script)])->value('state')) {
            PluginScript::WAITING => self::WAITING,
            PluginScript::REFUSED => self::REFUSED,
            PluginScript::APPROVED => self::ALLOWED,
            default => null,
        };
    }
}

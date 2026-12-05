<?php

/**
 * Cleans markup a plugin gives a public page, a page insertion or a card,
 * and gives the page's policy what the kept markup needs: its origins, its
 * plugin's approved scripts and the hosts the plugin declared.
 *
 * @package Teme
 * @since   1.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions;

use App\Domain\Plugins\Scripts\UndeclaredScripts;
use App\Domain\Site\Insertions\Scripts\ApprovedScripts;
use App\Domain\Site\Insertions\Websites\MarkupWebsites;
use App\Domain\Site\Policy\PagePolicy;
use Illuminate\Contracts\Container\Container;

/**
 * Cleans markup a plugin gives a public page and notes in the page's
 * policy what the kept markup needs, so page insertions and plugin cards
 * are cleaned by one set of rules. The head keeps less than the body does.
 */
final readonly class PluginMarkup
{
    public function __construct(
        private Container $container,
        private MarkupWebsites $websites,
    ) {}

    /**
     * The markup, cleaned. Its plugin's approved scripts join the page's
     * policy, and of its origins those a person allowed or the plugin's
     * consent covers, and, when $hosts and anything is kept, the websites
     * allowed for the plugin and the hosts it declared for what it inserts.
     * A plugin's markup that still loads a script it didn't declare records
     * its fault, once for its version.
     *
     * @param  string|null  $code  the plugin's code; null for a contributor that isn't a plugin's
     */
    public function clean(?string $code, string $html, bool $head = false, bool $hosts = true): string
    {
        $approved = $code === null ? [] : ApprovedScripts::for($code);
        $cleaned = $head ? HeadCleaner::clean($html, $approved) : InsertionCleaner::clean($html, $approved);
        $policy = $this->container->make(PagePolicy::class);

        $policy->allowScriptHashes($cleaned['scripts']);

        // A script written straight into the markup, not declared, is a warning on the plugin's row (issue 783).
        if ($code !== null) {
            $this->container->make(UndeclaredScripts::class)->check($code, $cleaned['html']);
        }

        // A plugin's markup loads only from websites a person allowed or its consent covers (issue 872).
        $origins = $code === null ? $cleaned['origins'] : $this->websites->for($code, $cleaned['origins'], $hosts && trim($cleaned['html']) !== '');

        foreach ($origins as $directive => $listed) {
            $policy->allowOrigins($directive, $listed);
        }

        return $cleaned['html'];
    }
}

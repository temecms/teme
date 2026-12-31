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
use App\Domain\Site\Consent\ConsentProvider;
use App\Domain\Site\Insertions\Scripts\ApprovedScripts;
use App\Domain\Site\Insertions\Websites\MarkupWebsites;
use App\Domain\Site\Policy\PagePolicy;
use Dom\HTMLDocument;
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
     * A script the plugin neither declared nor loads from one of those
     * websites is left out, and recorded as its fault, once for its version.
     *
     * @param  string|null  $code  the plugin's code; null for a contributor that isn't a plugin's
     */
    public function clean(?string $code, string $html, bool $head = false, bool $hosts = true): string
    {
        $approved = $code === null ? [] : ApprovedScripts::for($code);
        $cleaned = $head ? HeadCleaner::clean($html, $approved) : InsertionCleaner::clean($html, $approved);
        $policy = $this->container->make(PagePolicy::class);

        $policy->allowScriptHashes($cleaned['scripts']);

        // A plugin's markup loads only from websites a person allowed or its consent covers (issue 872).
        $origins = $code === null ? $cleaned['origins'] : $this->websites->for($code, $cleaned['origins'], $hosts && trim($cleaned['html']) !== '');

        foreach ($origins as $directive => $listed) {
            $policy->allowOrigins($directive, $listed);
        }

        if ($code === null) {
            return $cleaned['html'];
        }

        return $this->scripts($code, $cleaned['html'], $origins['script-src'] ?? []);
    }

    /**
     * Cleaned markup with only the scripts it may carry, for insertions inside an article too, which
     * the article's plan cleans itself: one from the site's own address the plugin didn't declare goes,
     * and is a warning on its row; one from a website nobody allowed goes; and an approved one that
     * waits for consent is held.
     *
     * @param  list<string>  $allowed  the origins its scripts may load from
     *
     * @since 5.0.0
     */
    public function scripts(string $code, string $html, array $allowed): string
    {
        return $this->held($code, $this->container->make(UndeclaredScripts::class)->without($code, $html, $allowed));
    }

    /**
     * While the site has a consent provider, each approved inline script that waits for a kind of
     * consent is printed inert, `type="text/plain" data-teme-consent`, and core's loader runs it on a
     * grant; its text, and so its hash in the policy, is not touched. Markup with none is returned as it is.
     */
    private function held(string $code, string $html): string
    {
        $kinds = ApprovedScripts::kindsFor($code);

        if ($kinds === [] || ! str_contains($html, '<script') || ! $this->container->make(ConsentProvider::class)->active()) {
            return $html;
        }

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html, LIBXML_NOERROR, 'UTF-8');
        $changed = false;

        foreach ([...$document->getElementsByTagName('script')] as $element) {
            $type = strtolower(trim((string) $element->getAttribute('type')));
            $kind = $kinds[ApprovedScripts::hash((string) $element->textContent)] ?? null;

            if ($kind !== null && ! $element->hasAttribute('src') && ($type === '' || $type === 'text/javascript')) {
                $element->setAttribute('type', 'text/plain');
                $element->setAttribute('data-teme-consent', $kind);
                $changed = true;
            }
        }

        if (! $changed || $document->body === null) {
            return $html;
        }

        $held = '';

        foreach ($document->body->childNodes as $child) {
            $held .= $document->saveHtml($child);
        }

        return $held;
    }
}

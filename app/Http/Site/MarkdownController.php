<?php

/**
 * The plain-text copy of an item at its address with `.md` added (I-713),
 * as Markdown in UTF-8, kept out of search results itself, with the page
 * as its canonical address. Anything else ending `.md`, and every address
 * while the switch is off or the site discourages search engines (as for
 * llms.txt), goes back to PublicController unchanged, so redirects and the
 * 404 log still see it. Marked cacheable by its route. A copy asked for at
 * `/a-post/.md` or `/a-post/index.md` moves to `/a-post.md` (issue 953).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Site;

use App\Domain\Api\Delivery\DeliverySwitches;
use App\Domain\Api\Llms\MarkdownPages;
use App\Domain\Seo\WholeSite;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

final class MarkdownController extends Controller
{
    public function __construct(private readonly PublicController $public) {}

    public function __invoke(Request $request, string $path): BaseResponse
    {
        $page = DeliverySwitches::llmsOn() && ! WholeSite::discouraged() ? MarkdownPages::find($path) : null;

        if ($page === null) {
            // The address people copy ends in a slash, so `.md` lands after it (issue 953).
            // The page's path starts with a letter, digit, "_" or "-", so the
            // relative Location can never name another host.
            $bare = (string) preg_replace('~/(?:index)?$~', '', $path);

            if ($bare !== $path && preg_match('~^[A-Za-z0-9_-]~', $bare) === 1 && DeliverySwitches::llmsOn() && ! WholeSite::discouraged() && MarkdownPages::find($bare) !== null) {
                return redirect('/'.$bare.'.md', 301);
            }

            return $this->public->handle($request);
        }

        return new Response(MarkdownPages::text($page), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'X-Robots-Tag' => 'noindex',
            'Link' => '<'.$page['url'].'>; rel="canonical"',
        ]);
    }
}

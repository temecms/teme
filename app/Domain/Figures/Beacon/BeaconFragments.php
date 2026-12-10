<?php

/**
 * Prints the counting beacon at the end of the public pages a figures source counts: a hidden element with the page's signed path, and the one script.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Figures\Beacon;

use App\Domain\Site\Document\DocumentPage;
use App\Domain\Site\Document\Fragment;
use App\Domain\Site\Document\Placement;
use App\Domain\Site\Document\PlacementContributor;
use App\Domain\Site\Document\Precedence;
use App\Domain\Site\Policy\PagePolicy;
use App\Domain\Site\ViewModels\ArticleView;

final class BeaconFragments implements PlacementContributor
{
    /** The pages a view is counted on: content and its lists, never errors, searches, forms or a locked page. */
    private const array KINDS = ['latest', 'single', 'archive', 'taxonomy', 'author', 'date'];

    public function precedence(): Precedence
    {
        return Precedence::Core;
    }

    public function fragments(Placement $placement, DocumentPage $page): array
    {
        if ($placement !== Placement::BodyEnd || $page->intent === null || ! in_array($page->intent->kind, self::KINDS, true)) {
            return [];
        }

        if (app(Beacon::class)->counter() === null) {
            return [];
        }

        $path = request()->getPathInfo();
        $itemId = $page->model instanceof ArticleView ? $page->model->id : null;

        app(PagePolicy::class)->allowScript(Beacon::SCRIPT);

        return [new Fragment('core.figures-beacon', sprintf(
            '<span id="teme-hit" hidden data-u="%s" data-p="%s" data-s="%s"%s></span><script>%s</script>',
            e(Beacon::ADDRESS),
            e($path),
            e(Beacon::sign($path, $itemId)),
            $itemId === null ? '' : ' data-i="'.e($itemId).'"',
            Beacon::SCRIPT,
        ))];
    }
}

<?php

/**
 * The Keyphrase rewrite panel: the rewrites the site's AI made of the item
 * around a keyphrase, each a proposal the person sees word by word before
 * using it.
 *
 * @package teme/seo
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Seo\Panels;

use Teme\Contracts\Editor\EditorPanel;
use Teme\Contracts\Editor\EditorPanelContext;
use Teme\Contracts\Editor\PanelView;
use Teme\Seo\Storage\ItemIndex;
use Teme\Seo\Storage\SuggestionStore;

final readonly class KeyphrasePanel implements EditorPanel
{
    public const string ID = 'keyphrase';

    public function __construct(
        private SuggestionStore $suggestions,
        private ItemIndex $index,
    ) {}

    /**
     * Returns the panel's status line and the rewrites still waiting.
     */
    public function view(EditorPanelContext $context): PanelView
    {
        $waiting = $this->suggestions->waiting($context->itemId, self::ID, $context->revisionId);

        if ($waiting === []) {
            return new PanelView($this->intro($context->itemId));
        }

        return new PanelView(__('Open a rewrite to see each change before you use it.'), 'info', $waiting);
    }

    /**
     * What an empty panel says: the item's target keyword, when it has one.
     */
    private function intro(string $itemId): string
    {
        $keyword = $this->index->keywords([$itemId])[$itemId] ?? '';

        return $keyword === ''
            ? __('Give a keyword and choose what to rewrite. Nothing changes until you use a rewrite.')
            : __('Rewrites for “:keyword” unless you give another. Nothing changes until you use a rewrite.', ['keyword' => $keyword]);
    }

    /**
     * Records that the person used or discarded a rewrite.
     */
    public function settled(string $suggestionId, bool $used, EditorPanelContext $context): void
    {
        $this->suggestions->settle($context->itemId, self::ID, $suggestionId, $used);
    }
}

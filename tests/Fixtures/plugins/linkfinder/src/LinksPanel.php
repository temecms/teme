<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Linkfinder;

use Teme\Contracts\Admin\FieldChoice;
use Teme\Contracts\Admin\OffersFieldChoices;
use Teme\Contracts\Editor\EditorPanel;
use Teme\Contracts\Editor\EditorPanelContext;
use Teme\Contracts\Editor\HearsSuggestionAnswers;
use Teme\Contracts\Editor\PanelView;

/**
 * The link suggestions panel: what the test set, else a quiet status line.
 */
final class LinksPanel implements EditorPanel, HearsSuggestionAnswers, OffersFieldChoices
{
    /**
     * The options of a choices select, asked with the action's id.
     *
     * @return list<FieldChoice>
     */
    public function fieldChoices(string $form, string $field): array
    {
        Linkfinder::$choiceAsks[] = [$form, $field];

        if (Linkfinder::$choices !== null) {
            /** @var list<FieldChoice> */
            return (Linkfinder::$choices)($form, $field);
        }

        return [new FieldChoice('a', 'Alpha'), new FieldChoice('b', 'Beta')];
    }

    public function view(EditorPanelContext $context): PanelView
    {
        Linkfinder::$asked[] = $context;

        if (Linkfinder::$view !== null) {
            /** @var PanelView */
            return (Linkfinder::$view)($context);
        }

        return new PanelView(status: 'No links suggested yet.');
    }

    public function settled(string $suggestionId, bool $used, EditorPanelContext $context): void
    {
        Linkfinder::$settles[] = [$suggestionId, $used];

        if (Linkfinder::$settled !== null) {
            (Linkfinder::$settled)($suggestionId, $used, $context);
        }
    }

    public function answered(string $suggestionId, string $answerId, EditorPanelContext $context): void
    {
        Linkfinder::$answers[] = [$suggestionId, $answerId];
    }
}

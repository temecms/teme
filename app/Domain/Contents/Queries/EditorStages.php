<?php

/**
 * What the editor's status pill says about an item's editorial stage: the stage
 * it is in, as its plugin declares it, and the stages this person may move it
 * to (issue 972).
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Queries;

use App\Domain\Contents\Models\Content;
use App\Domain\Plugins\Stages\PluginStages;
use App\Models\User;

final readonly class EditorStages
{
    public function __construct(private PluginStages $stages) {}

    /**
     * The item's stage and the stages this person may choose, for a draft only;
     * null for an item that is not a draft or when no plugin offers a stage and
     * the draft is in none. A person who may not edit the item is offered none.
     *
     * @return array{current: array{value: string, label: string, tone: string, plugin: string, on: bool}|null, choices: list<array{value: string, label: string, tone: string, plugin: string, on: bool}>}|null
     */
    public function for(string $contentId, ?User $viewer): ?array
    {
        $content = Content::query()->find($contentId);

        if ($content === null || $content->status !== 'draft') {
            return null;
        }

        $current = $content->stage === null ? null : ($this->stages->describe([(string) $content->stage])[(string) $content->stage] ?? null);
        $choices = [];

        foreach ($this->stages->offered() as $stage) {
            if ($viewer !== null && $viewer->can('update', $content) && $this->stages->permits($viewer, $stage)) {
                $choices[] = $stage->toArray();
            }
        }

        if ($current === null && $choices === []) {
            return null;
        }

        return ['current' => $current?->toArray(), 'choices' => $choices];
    }
}

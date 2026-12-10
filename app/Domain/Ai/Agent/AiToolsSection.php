<?php

/**
 * Settings › AI's section "Tools the assistant may use": a switch for each
 * tool a run may offer the model, on until switched off, and the most rounds
 * one run may take. A tool switched off is not offered at all.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Agent;

use App\Domain\Ai\AiSettingsSection;
use Teme\Contracts\Settings\Setting;

final readonly class AiToolsSection implements AiSettingsSection
{
    /** Each core tool's name as the page shows it, by id; a tool another part adds is shown by its id. */
    public const array NAMES = [
        'content.search' => 'Search posts and pages',
        'content.read' => 'Read a post or page',
        'terms.list' => 'List categories and tags',
        'content.propose_draft' => 'Propose a new draft',
        'content.propose_change' => 'Propose a change',
    ];

    public function __construct(private RunTools $tools) {}

    public function order(): int
    {
        return 280;
    }

    public function key(): string
    {
        return 'tools';
    }

    public function label(): string
    {
        return 'Tools the assistant may use';
    }

    /**
     * The name a tool is shown by.
     */
    public static function nameOf(string $id): string
    {
        return self::NAMES[$id] ?? $id;
    }

    public function settings(): array
    {
        $settings = [];

        foreach ($this->tools->all() as $tool) {
            $settings[] = Setting::boolean(RunTools::switchKey($tool->id()), self::nameOf($tool->id()), $tool->description(), '1.24.0')->default(true);
        }

        $settings[] = Setting::number('max_rounds', 'Most rounds in one run', 'A run asks the model again after each round of tool calls. Lower it to keep runs short and cheap; a plugin may ask for fewer, never more.', '1.24.0')
            ->default(8)->min(1)->max(20)->unit('rounds')->required();

        return $settings;
    }
}

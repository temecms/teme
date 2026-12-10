<?php

/**
 * The tools a run may offer the model: every tool registered under the tag,
 * and those the site's owner has left switched on in Settings › AI. A tool
 * switched off is not offered at all.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Agent;

use App\Domain\Ai\AiSettings;
use Illuminate\Contracts\Container\Container;
use Teme\Contracts\Settings\SettingsReader;
use UnexpectedValueException;

final readonly class RunTools
{
    /** The container tag a tool is registered under, from its part's own provider's register(). */
    public const string TAG = 'teme.ai.tools';

    public function __construct(private Container $container, private SettingsReader $settings) {}

    /**
     * Every registered tool, in the order registered.
     *
     * @return list<AgentTool>
     */
    public function all(): array
    {
        $tools = [];
        $seen = [];

        foreach ($this->container->tagged(self::TAG) as $tool) {
            if (! $tool instanceof AgentTool) {
                throw new UnexpectedValueException('Registered as an AI tool, but '.get_debug_type($tool).' isn\'t one.');
            }

            if (isset($seen[$tool->id()])) {
                throw new UnexpectedValueException("Two AI tools share the id [{$tool->id()}].");
            }

            $seen[$tool->id()] = true;
            $tools[] = $tool;
        }

        return $tools;
    }

    /**
     * The tools switched on, by id.
     *
     * @return array<string, AgentTool>
     */
    public function enabled(): array
    {
        $on = [];

        foreach ($this->all() as $tool) {
            if ($this->settings->bool(AiSettings::KEY, self::switchKey($tool->id()))) {
                $on[$tool->id()] = $tool;
            }
        }

        return $on;
    }

    /**
     * The key of a tool's switch in the AI group: tool_ and its id with dots as underscores.
     */
    public static function switchKey(string $id): string
    {
        return 'tool_'.str_replace('.', '_', $id);
    }
}

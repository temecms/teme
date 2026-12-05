<?php

/**
 * Checks, when a plugin is enabled, that it hands over exactly the tools its
 * manifest declares (issue 785).
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Tools;

use Teme\Contracts\Tools\HasTools;
use Teme\Contracts\Tools\PreviewsChanges;
use Teme\Contracts\Tools\ToolHandler;
use Throwable;

/**
 * Whether a plugin's class offers its declared tools: it implements
 * HasTools, tools() gives exactly the declared ids, each a ToolHandler, and
 * each that changes things also previews them. Holds nothing.
 */
final class OfferedTools
{
    /**
     * Why the plugin's tools can't be used, or null when they can.
     *
     * @param  list<DeclaredTool>  $declared
     */
    public static function refusal(object $plugin, array $declared): ?string
    {
        if (! $plugin instanceof HasTools) {
            return __('It declares tools but doesn’t implement :interface.', ['interface' => HasTools::class]);
        }

        try {
            $given = $plugin->tools();
        } catch (Throwable $failure) {
            return __('Its tools() failed: :error', ['error' => $failure->getMessage()]);
        }

        $ids = array_map(fn (DeclaredTool $tool): string => $tool->id, $declared);
        $offered = array_map(strval(...), array_keys($given));
        sort($ids);
        sort($offered);

        if ($ids !== $offered) {
            return __('Its tools() must give exactly the tools it declares: :ids.', ['ids' => implode(', ', $ids)]);
        }

        foreach ($declared as $tool) {
            $handler = $given[$tool->id];

            if (! self::isHandler($handler)) {
                return __('Its tool :id must implement :interface.', ['id' => $tool->id, 'interface' => ToolHandler::class]);
            }

            if ($tool->writes() && ! $handler instanceof PreviewsChanges) {
                return __('Its tool :id changes things, so it must implement :interface.', ['id' => $tool->id, 'interface' => PreviewsChanges::class]);
            }
        }

        return null;
    }

    /**
     * Whether a value a plugin gave is a tool handler: plugins are not
     * checked by static analysis, so what they give is checked here.
     *
     * @return bool whether it implements ToolHandler
     */
    public static function isHandler(mixed $value): bool
    {
        return $value instanceof ToolHandler;
    }
}

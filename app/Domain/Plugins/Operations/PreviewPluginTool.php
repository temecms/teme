<?php

/**
 * Previews a plugin's tool for a caller of the management API (issue 785):
 * what a run of the same call would change, from inside a transaction that
 * is always rolled back while every write door refuses, within 2 seconds.
 * Returns the preview and a one-use token, bound to the key, the person,
 * the tool, the input's hash and the preview's hash, for 10 minutes; or the
 * refusal, whose line in the security log is kept.
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Plugins\Operations\Concerns\CallsPluginTools;
use App\Domain\Plugins\Operations\Input\PluginToolInput;
use App\Domain\Plugins\Tools\PluginTools;
use App\Domain\Plugins\Tools\PreviewedTool;
use App\Domain\Plugins\Tools\ToolPlugin;
use App\Domain\Plugins\Tools\ToolRefusal;
use App\Domain\Plugins\Tools\ToolTokens;
use App\Domain\Support\Operations\BaseOperation;
use DateTimeImmutable;
use Teme\Contracts\Operations\OperationInput;

/**
 * Previews a plugin's tool: the plugin's own preview() for a tool that
 * changes things, or "changes nothing" for one that only reads and offers
 * none. Writes nothing but the security log's line for a refusal.
 */
final class PreviewPluginTool extends BaseOperation
{
    use CallsPluginTools;

    private const string STEP = 'preview';

    protected function authorize(OperationInput $input): void
    {
        /** @var PluginToolInput $input */
        $this->allowed($input, self::STEP);
    }

    protected function validate(OperationInput $input): void
    {
        /** @var PluginToolInput $input */
        $this->checkInput($input, $this->tool($input), self::STEP);
    }

    protected function perform(OperationInput $input): PreviewedTool|ToolRefusal
    {
        /** @var PluginToolInput $input */
        $tool = $this->tool($input);
        $preview = $this->previewed($tool, $this->toolCall($input));

        if ($preview instanceof ToolRefusal) {
            return $this->refused($input, $preview, self::STEP);
        }

        $token = ToolTokens::issue([
            'key' => $input->keyId,
            'person' => $input->personId,
            'plugin' => $input->code,
            'tool' => $input->tool,
            'input' => ToolTokens::inputHash($input->input),
            'preview' => ToolTokens::previewHash($preview),
        ]);

        return new PreviewedTool($tool, $preview, $token, new DateTimeImmutable('+'.ToolTokens::SECONDS.' seconds'));
    }

    /**
     * The tool named, which authorize() found.
     */
    private function tool(PluginToolInput $input): ToolPlugin
    {
        return app(PluginTools::class)->find($input->code, $input->tool) ?? $this->allowed($input, self::STEP);
    }
}

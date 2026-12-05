<?php

/**
 * Why a call of a plugin's tool was refused (issue 785).
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Tools;

use RuntimeException;

/**
 * Why a call of a plugin's tool was refused: its kind, which the management
 * API answers by, one plain sentence, and each refused field's reason.
 * PreviewPluginTool and RunPluginTool throw it before their transaction,
 * and return it from inside, so the security log's line is kept while
 * everything the plugin wrote is undone.
 */
final class ToolRefusal extends RuntimeException
{
    /** The key wasn't given tools.run. */
    public const string ABILITY = 'ability';

    /** No enabled plugin granted tools declares this tool. */
    public const string NOT_FOUND = 'not_found';

    /** The key's person may not run it. */
    public const string PERMISSION = 'permission';

    /** The input, or the reason, is refused. */
    public const string INVALID = 'invalid';

    /** A write tool's run came without a valid preview token. */
    public const string TOKEN = 'token';

    /** The preview a run made again differs from the one the token was for. */
    public const string CHANGED = 'changed';

    /** The plugin refused, in its own sentence. */
    public const string REFUSED = 'refused';

    /** The plugin failed, ran over its time or gave a wrong output; recorded as a fault. */
    public const string FAILED = 'failed';

    /**
     * @param  array<string, string>  $errors  field => why
     */
    public function __construct(public readonly string $kind, string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }
}

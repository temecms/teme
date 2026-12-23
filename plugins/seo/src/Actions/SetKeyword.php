<?php

/**
 * The set-keyword action: another plugin gives an item its target keyword.
 *
 * @package Teme\Seo
 * @since   1.3.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Seo\Actions;

use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\ItemChanges;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Plugins\ActionAnswer;
use Teme\Contracts\Plugins\ActionRequest;

/**
 * Sets an item's target keyword for another plugin, as the person it works
 * for, who must be allowed to edit the item. A keyword the item already has
 * is never replaced: someone may have chosen it.
 */
final readonly class SetKeyword
{
    public const string NAME = 'set-keyword';

    public function __construct(private ContentReader $reader, private ContentWriter $writer) {}

    public function handle(ActionRequest $request): ActionAnswer
    {
        $keyword = trim((string) $request->payload['keyword']);

        if ($keyword === '') {
            return ActionAnswer::refused(__('Give a keyword.'));
        }

        try {
            $draft = $this->reader->draft((string) $request->payload['itemId'], $request->personId);
            $current = trim((string) ($draft->own['keyword'] ?? ''));

            if ($current === $keyword) {
                return ActionAnswer::accepted();
            }

            if ($current !== '') {
                return ActionAnswer::refused(__('This item already has a target keyword.'));
            }

            $this->writer->change($draft->item, new ItemChanges(own: ['keyword' => $keyword]), $request->personId);
        } catch (ReadRefused|WriteRefused $refused) {
            return ActionAnswer::refused($refused->getMessage());
        }

        return ActionAnswer::accepted();
    }
}

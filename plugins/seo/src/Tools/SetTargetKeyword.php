<?php

/**
 * The set-keyword tool: a connected app gives an item its target keyword.
 *
 * @package teme/seo
 * @since   1.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Seo\Tools;

use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\ItemChanges;
use Teme\Contracts\Content\ItemSnapshot;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Tools\PreviewsChanges;
use Teme\Contracts\Tools\ToolCall;
use Teme\Contracts\Tools\ToolChange;
use Teme\Contracts\Tools\ToolHandler;
use Teme\Contracts\Tools\ToolPreview;
use Teme\Contracts\Tools\ToolRefused;
use Teme\Contracts\Tools\ToolResult;
use Teme\Seo\Keywords\Keyword;

/**
 * Sets an item's target keyword as the person the app works for. Unlike the
 * action other plugins ask for (Actions\SetKeyword), it may replace one the
 * item has: its preview names the keyword it replaces first.
 */
final readonly class SetTargetKeyword implements PreviewsChanges, ToolHandler
{
    public const string NAME = 'set-keyword';

    /** The most of a title a preview's line quotes, so it stays within what Teme allows with two whole keywords. */
    private const int MOST_TITLE = 50;

    public function __construct(private ContentReader $reader, private ContentWriter $writer) {}

    public function preview(ToolCall $call): ToolPreview
    {
        $keyword = self::keyword($call);
        $draft = ItemToWorkOn::read($this->reader, $call);
        $current = self::current($draft);
        $words = ['title' => self::short($draft->item->title), 'keyword' => $keyword->words, 'old' => $current];

        if ($current === $keyword->words) {
            return ToolPreview::nothing(__('“:title” has that target keyword already.', $words));
        }

        $what = $current === ''
            ? __('Sets the target keyword of “:title” to “:keyword”.', $words)
            : __('Changes the target keyword of “:title” from “:old” to “:keyword”.', $words);

        return new ToolPreview($what, [new ToolChange(ToolChange::UPDATE, $what, $draft->item->id)]);
    }

    public function run(ToolCall $call): ToolResult
    {
        $keyword = self::keyword($call);
        $draft = ItemToWorkOn::read($this->reader, $call);
        $output = ['keyword' => $keyword->words];

        if (self::current($draft) === $keyword->words) {
            return new ToolResult(__('“:title” has that target keyword already.', ['title' => self::short($draft->item->title)]), $output);
        }

        try {
            $this->writer->change($draft->item, new ItemChanges(own: [Keyword::FIELD => $keyword->words]), $call->personId);
        } catch (WriteRefused $refused) {
            throw new ToolRefused($refused->getMessage(), previous: $refused);
        }

        return new ToolResult($draft->item->status === 'published' ? __('Saved as a draft. Publish the item to use it.') : __('Saved.'), $output);
    }

    /**
     * @throws ToolRefused when the words hold no letter or digit
     */
    private static function keyword(ToolCall $call): Keyword
    {
        return Keyword::from($call->input['keyword']) ?? throw new ToolRefused(__('Give a keyword.'));
    }

    /**
     * The item's keyword as it is kept, or an empty text.
     */
    private static function current(ItemSnapshot $draft): string
    {
        $current = $draft->own[Keyword::FIELD] ?? '';

        return is_string($current) ? trim($current) : '';
    }

    private static function short(string $title): string
    {
        return mb_strlen($title) > self::MOST_TITLE ? mb_substr($title, 0, self::MOST_TITLE - 1).'…' : $title;
    }
}

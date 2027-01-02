<?php

/**
 * The read-checks tool: a connected app reads what the editor's checks say
 * of an item's target keyword.
 *
 * @package teme/seo
 * @since   1.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Seo\Tools;

use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Editor\CheckedItem;
use Teme\Contracts\Editor\CheckResult;
use Teme\Contracts\Tools\ToolCall;
use Teme\Contracts\Tools\ToolHandler;
use Teme\Contracts\Tools\ToolResult;
use Teme\Seo\Keywords\Keyword;
use Teme\Seo\Keywords\KeywordChecks;

/**
 * Reads an item's latest draft as the person the app works for, who must be
 * allowed to edit it, and answers the very lines the editor shows, sorted
 * into what is good and what to improve.
 */
final readonly class ReadChecks implements ToolHandler
{
    public const string NAME = 'read-checks';

    public function __construct(private ContentReader $reader, private KeywordChecks $checks) {}

    public function run(ToolCall $call): ToolResult
    {
        $draft = ItemToWorkOn::read($this->reader, $call);

        $results = $this->checks->check(new CheckedItem(
            itemId: $draft->item->id,
            revisionId: $draft->revisionId,
            type: $draft->item->type,
            language: $draft->item->language,
            title: $draft->item->title,
            slug: $draft->slug,
            document: $draft->body,
            text: '', // KeywordChecks reads the document itself.
            fields: $draft->fields,
            terms: $draft->terms,
            own: $draft->own,
            personId: $call->personId,
            locale: app()->getLocale(),
        ));

        $good = [];
        $improve = [];

        foreach ($results as $result) {
            $line = self::line($result);
            $result->state === CheckResult::OK ? $good[] = $line : $improve[] = $line;
        }

        return new ToolResult(self::line($results[0]), [
            'title' => $draft->item->title,
            'keyword' => Keyword::of($draft->own)->words ?? '',
            'good' => $good,
            'improve' => $improve,
        ]);
    }

    /**
     * A check as the editor shows it: its label, then what it found.
     */
    private static function line(CheckResult $result): string
    {
        return ($result->label ?? self::labels()[$result->check] ?? $result->check).': '.$result->message;
    }

    /**
     * Each check's label, as the manifest declares it.
     *
     * @return array<string, string>
     */
    private static function labels(): array
    {
        return [
            'keyword' => __('Target keyword'),
            'keyword-title' => __('Title'),
            'keyword-address' => __('Address'),
            'keyword-first' => __('First paragraph'),
            'keyword-description' => __('Description'),
            'keyword-headings' => __('Subheadings'),
            'keyword-images' => __('Images’ alt text'),
            'keyword-use' => __('Times used'),
            'keyword-others' => __('Other published items'),
        ];
    }
}

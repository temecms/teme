<?php

/**
 * The first words of listed items (issue 1406), for a theme to show where
 * nobody wrote an excerpt. Read only when a template asks for one, and then
 * for every item listed so far in one statement, so a long list costs one
 * query and a theme that never asks costs none. One request's own.
 *
 * @package Teme
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site;

use Illuminate\Support\Facades\DB;

final class OpeningWords
{
    /** The most characters they run to, when no sentence ends sooner. */
    public const int MOST = 200;

    /** The fewest characters a sentence may end at; a shorter one takes the next with it. */
    private const int LEAST = 60;

    /** @var array<string, true> the items listed whose words weren't read yet */
    private array $listed = [];

    /** @var array<string, string|null> */
    private array $words = [];

    /**
     * Notes items a list shows, none of them protected.
     *
     * @param  list<string>  $ids
     */
    public function listed(array $ids): void
    {
        foreach ($ids as $id) {
            if (! array_key_exists($id, $this->words)) {
                $this->listed[$id] = true;
            }
        }
    }

    /**
     * The opening words of a listed item's published text, as plain text; null when it has none.
     */
    public function of(string $id): ?string
    {
        if (isset($this->listed[$id])) {
            $ids = array_map(strval(...), array_keys($this->listed));
            $rows = DB::table('contents')->join('content_revisions', 'content_revisions.id', '=', 'contents.published_revision_id')
                ->whereIn('contents.id', $ids)->whereNotIn('contents.visibility', ['protected', 'private'])
                ->selectRaw('contents.id, left(content_revisions.plain_text, ?) AS words', [self::MOST * 2])
                ->pluck('words', 'id');

            foreach ($ids as $each) {
                $this->words[$each] = self::cut((string) ($rows[$each] ?? ''));
            }

            $this->listed = [];
        }

        return $this->words[$id] ?? null;
    }

    /**
     * A text's opening: whole sentences up to the limit, or whole words and an ellipsis.
     */
    public static function cut(string $text): ?string
    {
        $text = trim($text);

        if ($text === '' || mb_strlen($text) <= self::MOST) {
            return $text === '' ? null : $text;
        }

        $most = mb_substr($text, 0, self::MOST + 1);

        // The last sentence that ends within the limit; closing quotes go with it.
        if (preg_match('/^(.{'.self::LEAST.',}[.!?…][”’"\')\]]*)(?=\s)/us', $most, $found) === 1) {
            return $found[1];
        }

        $words = preg_replace('/\s+\S*$/u', '', $most);

        return rtrim(mb_substr((string) $words, 0, self::MOST), ' ,;:–—-').'…';
    }
}

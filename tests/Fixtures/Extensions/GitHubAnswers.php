<?php

declare(strict_types=1);

namespace Tests\Fixtures\Extensions;

/**
 * What GitHub answers Git about a repository, for tests that fake it.
 */
final class GitHubAnswers
{
    /** Where Git asks for a repository's tags. */
    public static function address(string $path): string
    {
        return "https://github.com/{$path}.git/git-upload-pack";
    }

    /** The commit a tag stands for: made from the tag's name. */
    public static function commit(string $tag): string
    {
        return sha1($tag);
    }

    /**
     * The answer that lists these tags: every second one annotated, so its
     * own ID comes before its commit's.
     *
     * @param  list<string>  $tags
     */
    public static function tags(array $tags): string
    {
        $lines = '';

        foreach ($tags as $index => $tag) {
            $line = ($index % 2 === 0 ? self::commit($tag) : sha1('object '.$tag))." refs/tags/{$tag}".($index % 2 === 0 ? '' : ' peeled:'.self::commit($tag))."\n";
            $lines .= sprintf('%04x', strlen($line) + 4).$line;
        }

        return $lines.'0000';
    }
}

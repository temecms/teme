<?php

/**
 * A public GitHub repository's tags and the files at one of them, read as
 * Git itself reads them and never through GitHub's API, which answers 60
 * questions an hour without a token (issue 1835). Only github.com and its
 * own file host are asked.
 *
 * @package Teme
 * @since   4.12.5
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Sources;

use App\Domain\Updates\GitHubReleases;
use Composer\Semver\Semver;
use Composer\Semver\VersionParser;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final readonly class GitHubTags
{
    /** The most of an answer that is read, in bytes. */
    private const int MOST_BYTES = 4 * 1024 * 1024;

    /** The most of one file that is read, in bytes. */
    private const int MOST_FILE_BYTES = 262144;

    /** Git's question, protocol 2, for the tags alone and the commit each stands for: every line after its length in hexadecimal. */
    private const string QUESTION = "0014command=ls-refs\n00010009peel\n001aref-prefix refs/tags/\n0000";

    /**
     * The repository's tags, each with its commit; under its old name too
     * after a rename.
     *
     * @param  string  $path  owner/name
     *
     * @return array<string, string>
     *
     * @throws GitHubRefused
     */
    public function of(string $path): array
    {
        try {
            $response = Http::withUserAgent(GitHubReleases::USER_AGENT)->withoutRedirecting()->timeout(15)
                ->withHeaders(['Git-Protocol' => 'version=2'])
                ->withBody(self::QUESTION, 'application/x-git-upload-pack-request')
                ->post("https://github.com/{$path}.git/git-upload-pack");
        } catch (ConnectionException) {
            throw GitHubRefused::unreachable();
        }

        self::refuse($response, "https://github.com/{$path}");
        $body = $response->body();

        if (! $response->successful() || strlen($body) > self::MOST_BYTES) {
            throw GitHubRefused::unreachable();
        }

        preg_match_all('{^[0-9a-f]{4}([0-9a-f]{40}) refs/tags/(\S+?)(?: peeled:([0-9a-f]{40}))?$}m', $body, $found, PREG_SET_ORDER);
        $tags = [];

        foreach ($found as $line) {
            $tags[$line[2]] = $line[3] ?? $line[1];
        }

        return $tags;
    }

    /**
     * The name a renamed repository has now, or the one given. Its files are
     * only under the new one, though its tags answer to both.
     *
     * @throws GitHubRefused
     */
    public function nameNow(string $path): string
    {
        try {
            $response = Http::withUserAgent(GitHubReleases::USER_AGENT)->withoutRedirecting()->timeout(8)->head("https://github.com/{$path}");
        } catch (ConnectionException) {
            throw GitHubRefused::unreachable();
        }

        return $response->redirect() && preg_match('{^https://github\.com/([A-Za-z0-9-]+/[A-Za-z0-9._-]+)$}', $response->header('Location'), $now) === 1 ? $now[1] : $path;
    }

    /**
     * A JSON file of the repository at a commit or a tag, or null when it has none there.
     *
     * @return array<mixed>|null
     *
     * @throws GitHubRefused
     */
    public function file(string $path, string $at, string $file): ?array
    {
        try {
            $response = Http::withUserAgent(GitHubReleases::USER_AGENT)->withoutRedirecting()->timeout(8)
                ->get("https://raw.githubusercontent.com/{$path}/".rawurlencode($at)."/{$file}");
        } catch (ConnectionException) {
            throw GitHubRefused::unreachable();
        }

        if ($response->notFound()) {
            return null;
        }

        self::refuse($response, "https://github.com/{$path}");
        $json = $response->successful() && strlen($response->body()) <= self::MOST_FILE_BYTES ? json_decode($response->body(), true) : null;

        return is_array($json) ? $json : null;
    }

    /**
     * The newest versions among these tags, newest first, as the tags are
     * written: the stable ones, or, for a constraint that names a less stable
     * one, those as well. A tag that is no version, such as a word, is left out.
     *
     * @param  list<string>  $tags
     * @param  string|null  $constraint  only the versions this allows
     *
     * @return list<string>
     */
    public static function newest(array $tags, int $most = 1, ?string $constraint = null): array
    {
        $parser = new VersionParser;
        $stable = $constraint === null || VersionParser::parseStability($constraint) === 'stable';
        $versions = [];

        foreach ($tags as $tag) {
            if ($stable && VersionParser::parseStability($tag) !== 'stable') {
                continue;
            }

            try {
                $parser->normalize($tag);
                $versions[] = $tag;
            } catch (UnexpectedValueException) {
                // No version.
            }
        }

        if ($constraint !== null) {
            $versions = Semver::satisfiedBy($versions, $constraint);
        }

        return array_slice(Semver::rsort($versions), 0, $most);
    }

    /**
     * @throws GitHubRefused when GitHub says there is no such repository, or no more answers for now
     */
    private static function refuse(Response $response, string $address): void
    {
        if ($response->status() === 429 || $response->status() === 403) {
            $wait = $response->header('Retry-After');

            throw GitHubRefused::busy(ctype_digit($wait) ? (int) $wait : null);
        }

        // Without a sign-in, Git is asked for one where nothing public is.
        if ($response->status() === 401 || $response->notFound()) {
            throw GitHubRefused::missing($address);
        }
    }
}

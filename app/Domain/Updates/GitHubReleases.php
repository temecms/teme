<?php

/**
 * What the update check asks GitHub (I-?? draft): Teme's release list from
 * its API, with the read-only token while the repository is private, sending
 * nothing about this site; what the answer means; and, once for each newer
 * release, the file with what it says of itself (issue 1918).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates;

use App\Domain\Updates\WhatsNew\WordsFormat;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final readonly class GitHubReleases
{
    public const string API = 'https://api.github.com';

    /** A fixed word: no version and no address (I-407). */
    public const string USER_AGENT = 'Teme';

    public const string AGAIN = 'Teme asks again within the hour.';

    /**
     * Asks for the release list, sending the last answer's ETag when there is one.
     */
    public function ask(?string $etag): ReleaseCheck
    {
        $repository = (string) config('teme.updates.repository');
        $token = config('teme.updates.token');
        $hasToken = is_string($token) && $token !== '';
        $request = Http::withUserAgent(self::USER_AGENT)
            ->accept('application/vnd.github+json')
            ->withHeaders(array_filter(['X-GitHub-Api-Version' => '2022-11-28', 'If-None-Match' => $etag], fn (?string $value): bool => $value !== null && $value !== ''))
            // A 3xx is recorded as GitHub's answer, never followed to an address it names.
            ->withoutRedirecting()
            ->connectTimeout(5)
            ->timeout(15);

        if ($hasToken) {
            $request = $request->withToken($token);
        }

        try {
            $response = $request->get(self::API."/repos/{$repository}/releases", ['per_page' => 100]);
        } catch (ConnectionException) {
            return ReleaseCheck::failed('Teme couldn’t reach GitHub. It asks again within the hour.');
        }

        $status = $response->status();
        $limited = $status === 429 || ($status === 403 && $response->header('X-RateLimit-Remaining') === '0');

        return match (true) {
            $status === 304 => ReleaseCheck::unchanged(),
            $status === 200 => $this->found($response->json(), $repository, $response->header('ETag')),
            $limited => ReleaseCheck::failed('GitHub’s limit on requests was reached. '.self::AGAIN),
            $status === 401 => ReleaseCheck::failed('GitHub refused the token in TEME_GITHUB_TOKEN. Make a new read-only token for the repository and set it.'),
            $status === 403 => ReleaseCheck::failed('GitHub refused the request (403). '.self::AGAIN),
            $status === 404 => ReleaseCheck::failed($hasToken
                ? "GitHub can’t find {$repository}, or the token in TEME_GITHUB_TOKEN can’t read it."
                : "GitHub can’t find {$repository}. ".self::AGAIN),
            default => ReleaseCheck::failed("GitHub answered {$status}. ".self::AGAIN),
        };
    }

    /**
     * What a release says of itself (issue 1918), from the address the list
     * gave: the file, or null when it couldn't be had or is larger than a
     * site reads. GitHub sends a file on to its own storage once, which is
     * followed there alone and never with the token.
     */
    public function words(string $address): ?string
    {
        $token = config('teme.updates.token');

        try {
            $response = $this->file($address, is_string($token) && $token !== '' ? $token : null);

            if ($response->redirect()) {
                $storage = $response->header('Location');

                if (preg_match('{^https://[a-z0-9-]+\.githubusercontent\.com/}', $storage) !== 1) {
                    return null;
                }

                $response = $this->file($storage, null);
            }

            if ($response->status() !== 200) {
                return null;
            }

            $body = $response->toPsrResponse()->getBody();
            $contents = '';

            while (! $body->eof() && strlen($contents) <= WordsFormat::MOST_BYTES) {
                $contents .= $body->read(65_536);
            }
        } catch (ConnectionException|RuntimeException) {
            return null;
        }

        return strlen($contents) > WordsFormat::MOST_BYTES ? null : $contents;
    }

    private function file(string $address, ?string $token): Response
    {
        $request = Http::withUserAgent(self::USER_AGENT)
            ->accept('application/octet-stream')
            ->withoutRedirecting()
            // Read as it comes, so one too large is left there.
            ->withOptions(['stream' => true])
            ->connectTimeout(5)
            ->timeout(30);

        return ($token === null ? $request : $request->withToken($token))->get($address);
    }

    private function found(mixed $items, string $repository, string $etag): ReleaseCheck
    {
        if (! is_array($items) || ! array_is_list($items)) {
            return ReleaseCheck::failed('GitHub’s answer couldn’t be read. '.self::AGAIN);
        }

        $releases = [];

        foreach ($items as $item) {
            $release = is_array($item) ? Release::fromGitHub($item, $repository) : null;

            // GitHub lists newest first; a version seen already keeps its first item.
            if ($release !== null && ! isset($releases[$release->version])) {
                $releases[$release->version] = $release;
            }
        }

        return ReleaseCheck::found(array_values($releases), $etag === '' ? null : $etag);
    }
}

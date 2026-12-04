<?php

/**
 * Calls Stackstead's deploy API with the deploy group's token.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\UpdaterStackstead;

use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Teme\Contracts\Settings\SecretReader;
use Teme\Contracts\Updates\PlatformRefused;
use Throwable;

/**
 * Sends one request to `<TEME_STACKSTEAD_URL>/api/v1/...` with the deploy token as a bearer token, and hands the
 * answer back for the driver to read by its status and code. A request that never gets an answer is a PlatformRefused
 * in Teme's own words, since the transport's message may carry the request and its token.
 *
 * @since 1.0.0
 */
final class StacksteadApi
{
    /** The sentence when Stackstead can't be reached at its address. */
    public const string UNREACHABLE = 'Teme can’t reach Stackstead at that address. Check TEME_STACKSTEAD_URL.';

    public function __construct(private readonly SecretReader $secrets) {}

    /**
     * Teme's own sentence when the address or the token is missing or unusable, or null when both are there.
     */
    public function unready(): ?string
    {
        if ($this->address() === null) {
            return 'TEME_STACKSTEAD_URL must be set to your Stackstead’s address, starting with https://, or http:// to a name without a dot on Docker’s own network.';
        }

        if ($this->token() === null) {
            return 'Teme has no Stackstead deploy token. Paste one in Settings › Updates.';
        }

        return null;
    }

    /**
     * Asks who the token is for.
     *
     * @throws PlatformRefused when Stackstead can't be reached, or the address or the token is missing
     */
    public function whoami(): Response
    {
        return $this->send('GET', 'whoami');
    }

    /**
     * Asks Stackstead to deploy a tag, without waiting for the deployment: the answer comes as soon as it is queued.
     *
     * @param  string  $title  a short line for Stackstead's own list of deploys
     *
     * @throws PlatformRefused when Stackstead can't be reached or doesn't answer in time, or the address or the token is missing
     */
    public function deploy(string $tag, string $title): Response
    {
        return $this->send('POST', 'deploy?wait=false', ['tag' => $tag], ['X-Stackstead-CI-Run' => $title]);
    }

    /**
     * Reads one deployment by its id.
     *
     * @throws PlatformRefused when Stackstead can't be reached, or the address or the token is missing
     */
    public function deployment(string $id): Response
    {
        return $this->send('GET', 'deploy/'.rawurlencode($id));
    }

    /**
     * @param  array<string, string>  $json
     * @param  array<string, string>  $headers
     *
     * @throws PlatformRefused
     */
    private function send(string $method, string $path, array $json = [], array $headers = []): Response
    {
        $refusal = $this->unready();

        if ($refusal !== null) {
            throw new PlatformRefused($refusal);
        }

        try {
            return Http::withToken((string) $this->token())
                ->withHeaders($headers)
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(5)
                ->timeout(30)
                ->send($method, $this->address().'/api/v1/'.$path, $method === 'GET' ? [] : ['json' => $json]);
        } catch (ConnectionException|TransferException) {
            // TransferException is Guzzle's root: whatever the transport throws, its message may carry the request.
            throw new PlatformRefused(self::UNREACHABLE);
        }
    }

    /**
     * Returns the deploy token: the server's TEME_STACKSTEAD_TOKEN, else the one saved in Settings › Updates; null
     * when neither is set. It is read when a call is made and never kept.
     */
    private function token(): ?string
    {
        try {
            $token = $this->secrets->secret(StacksteadSettings::GROUP, StacksteadSettings::TOKEN);
        } catch (Throwable) {
            return null;
        }

        return is_string($token) && trim($token) !== '' ? trim($token) : null;
    }

    /**
     * Returns the panel's address without a trailing slash: https, or http to a name without a dot on Docker's own
     * network, and no login in it. Null when it is unset or anything else.
     */
    private function address(): ?string
    {
        $url = config('teme.updater.stackstead.url');
        $parts = is_string($url) && $url !== '' ? parse_url($url) : false;

        if (! is_string($url) || ! is_array($parts)) {
            return null;
        }

        $host = $parts['host'] ?? '';
        $scheme = $parts['scheme'] ?? '';
        $secure = $scheme === 'https' || ($scheme === 'http' && $host !== '' && ! str_contains($host, '.'));

        return $host === '' || ! $secure || isset($parts['user']) || isset($parts['pass']) ? null : rtrim($url, '/');
    }
}

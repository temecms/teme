<?php

/**
 * The updater's driver for Stackstead: deploys a release's tag to the site's deploy group and follows that deployment.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\UpdaterStackstead;

use Illuminate\Http\Client\Response;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Updates\CancelledByAPerson;
use Teme\Contracts\Updates\Deployment;
use Teme\Contracts\Updates\PlatformRefused;
use Teme\Contracts\Updates\PlatformUnreadable;
use Teme\Contracts\Updates\Start;
use Teme\Contracts\Updates\UpdaterPlatform;

/**
 * A simple first driver for Stackstead's deploy API. A release, or a switch back, is one deploy of its tag; the
 * deployment Stackstead returns is remembered, and that one is read, since a deploy token can't list a group's
 * deployments. It reads no part's health. Every sentence is built from the status and Stackstead's code, never from
 * Stackstead's own text. Stackstead cancels a deployment only when a person does, and one cancelled before its
 * release step changed no part.
 *
 * @since 1.0.0
 */
final class StacksteadDriver implements CancelledByAPerson, UpdaterPlatform
{
    public function __construct(
        private readonly StacksteadApi $api,
        private readonly DeploymentMemory $memory,
    ) {}

    public function name(): string
    {
        return 'Stackstead';
    }

    /**
     * @return list<Setting>
     */
    public function settings(): array
    {
        return StacksteadSettings::declared();
    }

    public function start(Start $start): void
    {
        // The driver's own checks first: a refusal here changes nothing and records nothing.
        $refusal = $this->api->unready();

        if ($refusal !== null) {
            throw new PlatformRefused($refusal);
        }

        if (! $start->again) {
            // Nothing to keep: a switch back is a deploy of the old tag.
            $start->began(null);
        }

        [$response, $unheard] = $this->ask($start);

        if ($response->serverError()) {
            throw PlatformRefused::afterAsking("Stackstead answered {$response->status()} to the ask to deploy Teme {$start->version}, so it may have started it.");
        }

        $running = $response->status() === 409 && $response->json('error.code') === 'deploy_running';

        // The ask that got no answer had been heard: the deploy running now is this one, and it is followed.
        if (! $response->successful() && ! ($running && $unheard)) {
            throw new PlatformRefused($running && $start->again
                ? "Stackstead is still running another deploy, so Teme {$start->version} wasn’t put back. The update may still go live: check Deployments in Stackstead."
                : $this->refusal($response, $start->version));
        }

        $id = $response->json('deploymentId');

        if (! is_string($id) && ! is_int($id)) {
            throw PlatformRefused::afterAsking("Stackstead accepted the deploy of Teme {$start->version} but gave no deployment for Teme to follow.");
        }

        // Written before returning, so a restarted updater follows the same deployment.
        $this->memory->remember((string) $id, $start->version);
    }

    public function deployment(): ?Deployment
    {
        $remembered = $this->memory->newest();

        if ($remembered === null) {
            return null;
        }

        try {
            $response = $this->api->deployment($remembered['id']);
        } catch (PlatformRefused $refused) {
            throw PlatformUnreadable::from($refused);
        }

        if (! $response->successful()) {
            throw new PlatformUnreadable(match ($response->status()) {
                401 => 'Stackstead refused the deploy token while Teme read the deployment.',
                404 => 'Stackstead no longer has the deployment Teme started.',
                default => "Stackstead answered {$response->status()} when Teme read the deployment.",
            });
        }

        return StacksteadDeployment::read($response->json(), $remembered['id'], $remembered['startedAt'])
            ?? throw new PlatformUnreadable('Stackstead gave the deployment a status Teme doesn’t know.');
    }

    public function check(): ?string
    {
        $refusal = $this->api->unready();

        if ($refusal !== null) {
            return $refusal;
        }

        try {
            $response = $this->api->whoami();
        } catch (PlatformRefused) {
            return StacksteadApi::UNREACHABLE;
        }

        if ($response->status() === 401) {
            return 'Stackstead refused the deploy token: the token is wrong or was removed. Paste a new one in Settings › Updates.';
        }

        if (! $response->successful()) {
            return "Stackstead answered {$response->status()} when Teme checked the deploy token.";
        }

        $target = $response->json('targetId');

        if ($response->json('scope') !== 'deploy' || ! ((is_string($target) && $target !== '') || is_int($target))) {
            return 'This token can’t deploy. Paste a deploy token made for the deploy group in Settings › Updates.';
        }

        return null;
    }

    /**
     * Asks for the deploy, and once more when nothing answers. Stackstead may have queued the first ask all the same;
     * it then answers the second with the deployment that is running, so Teme follows it instead of reporting a
     * failure while the release goes live (issue 904).
     *
     * @return array{0: Response, 1: bool} the answer, and whether an ask before it went unanswered
     *
     * @throws PlatformRefused when neither ask is answered
     */
    private function ask(Start $start): array
    {
        try {
            return [$this->api->deploy($start->version, $start->title), false];
        } catch (PlatformRefused) {
            // Asked again below.
        }

        try {
            return [$this->api->deploy($start->version, $start->title), true];
        } catch (PlatformRefused) {
            // Stackstead may have queued either: the site is switched back.
            throw PlatformRefused::afterAsking("Stackstead didn’t answer the ask to deploy Teme {$start->version}, so it may have started it.");
        }
    }

    /**
     * Teme's own sentence for a deploy Stackstead refused, from its status and the code alone: Stackstead answers an
     * error as `{"error": {"code": …, "message": …}}`, and its message is never repeated.
     */
    private function refusal(Response $response, string $version): string
    {
        $code = $response->json('error.code');

        return match (true) {
            $response->status() === 401 => 'Stackstead refused the deploy token: the token is wrong or was removed. Paste a new one in Settings › Updates.',
            $response->status() === 403 => 'Stackstead says this token may not deploy. Paste a deploy token made for the deploy group in Settings › Updates.',
            $response->status() === 404 => 'Stackstead can’t find the deploy group this token was made for.',
            $response->status() === 409 && $code === 'builds_from_git' => 'A part of this site builds from Git on Stackstead, so the update can’t change it.',
            $response->status() === 409 && $code === 'image_missing' => "Stackstead can’t find Teme {$version}’s image, so nothing was changed.",
            $response->status() === 409 && $code === 'needs_approval' => 'Stackstead needs someone to approve deploys of this group in its dashboard, so nothing was changed.',
            $response->status() === 409 && $code === 'deploy_running' => 'Stackstead is already running a deploy of this site. Wait for it to end, then update again.',
            // A deploy already running answered this too, before Stackstead 1.7.
            $response->status() === 422 => "Stackstead refused to deploy Teme {$version}. Another deploy of the group may still be running: wait for it to end, then update again.",
            default => "Stackstead refused to deploy Teme {$version}; it answered {$response->status()}.",
        };
    }
}

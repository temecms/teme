<?php

/**
 * The door through which a plugin that inserts markup suggests an outside
 * website for it (issue 872); it can only suggest, never allow.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Websites;

use App\Domain\Plugins\Doors\CurrentJobActor;
use App\Domain\Site\Insertions\Operations\Input\SuggestPluginWebsiteInput;
use App\Domain\Site\Insertions\Operations\SuggestPluginWebsite;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Insertions\WebsiteSuggestions;

/**
 * One plugin's door to suggest websites: each suggestion waits for a person
 * who may change site code, recorded for the person the work runs for, or
 * for Teme when nobody does.
 */
final readonly class PluginWebsiteSuggestions implements WebsiteSuggestions
{
    public function __construct(private string $code) {}

    public function suggest(string $kind, string $host, string $note = ''): void
    {
        try {
            app(SuggestPluginWebsite::class)->execute(new SuggestPluginWebsiteInput($this->code, $kind, $host, PluginWebsite::BY_PLUGIN, $this->person(), null, $note));
        } catch (ValidationException $refused) {
            throw new WriteRefused((string) collect($refused->errors())->flatten()->first());
        } catch (AuthorizationException $refused) {
            throw new WriteRefused($refused->getMessage());
        }
    }

    /** The job's person while a job runs, else the signed-in person; null for the operator or nobody. */
    private function person(): ?string
    {
        $job = app(CurrentJobActor::class)->get();

        if ($job !== null) {
            return $job->isOperator() ? null : $job->userId;
        }

        $id = Auth::id();

        return $id === null ? null : (string) $id;
    }
}

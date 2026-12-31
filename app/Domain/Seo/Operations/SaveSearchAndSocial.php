<?php

/**
 * Saves Settings › Search and social in one step: the settings, and what the
 * home page says in each other language (issue 2014). UpdateSettings and
 * TranslateSettings write them, inside this transaction, so a refusal in one
 * language saves nothing in any; it is named by its language.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Seo\Operations;

use App\Domain\Seo\Operations\Input\SaveSearchAndSocialInput;
use App\Domain\Seo\SearchAndSocial;
use App\Domain\Seo\TitlesAndListing;
use App\Domain\Settings\Operations\Input\TranslateSettingsInput;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\TranslateSettings;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Domain\Support\Operations\BaseOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class SaveSearchAndSocial extends BaseOperation
{
    public function __construct(
        private readonly UpdateSettings $update,
        private readonly TranslateSettings $translate,
        private readonly TitlesAndListing $titles,
    ) {}

    protected function authorize(OperationInput $input): void
    {
        $actor = $input->actorId() === null ? null : User::query()->find($input->actorId());

        if ($actor === null || ! $actor->can(SearchAndSocial::ABILITY)) {
            throw new AuthorizationException('Not permitted to change these settings.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var SaveSearchAndSocialInput $input */
        $problems = [];

        // A template's tokens; the rest is each Operation's own to check, inside the transaction.
        foreach ($input->words as $language => $values) {
            $problems += self::named($language, $this->titles->problems($values));
        }

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    /**
     * @return int the group's version after the save
     */
    protected function perform(OperationInput $input): int
    {
        /** @var SaveSearchAndSocialInput $input */
        $version = $this->update->execute(new UpdateSettingsInput(SearchAndSocial::KEY, $input->values, [], [], $input->expectedVersion, $input->actorId))['version'];

        foreach ($input->words as $language => $values) {
            try {
                $version = $this->translate->execute(new TranslateSettingsInput(SearchAndSocial::KEY, $language, $values, [], $version, $input->actorId))['version'];
            } catch (ValidationException $refused) {
                throw ValidationException::withMessages(self::named($language, $refused->errors()));
            }
        }

        return $version;
    }

    /**
     * Problems under `values.{key}` moved under `words.{language}.{key}`.
     *
     * @template TProblem
     *
     * @param  array<string, TProblem>  $problems
     *
     * @return array<string, TProblem>
     */
    private static function named(string $language, array $problems): array
    {
        $named = [];

        foreach ($problems as $key => $problem) {
            $named["words.{$language}.".(str_starts_with($key, 'values.') ? substr($key, strlen('values.')) : $key)] = $problem;
        }

        return $named;
    }
}

<?php

/**
 * Asks for a look at Teme's releases within the minute, not at the hourly one
 * (issue 1920): Check now on Tools › Updates. The scheduler does the asking,
 * as the operator, so the web container needs neither the token nor the right
 * to record an answer. Changes nothing but the asking.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\Operations;

use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Updates\Operations\Concerns\AuthorizesUpdateRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class AskForReleaseCheck extends BaseOperation
{
    use AuthorizesUpdateRequests;

    private const string KEY = 'teme.updates.check-asked';

    /** How long an asking nobody answers is kept, in minutes: a scheduler that has stopped is not waited for. */
    private const int MINUTES = 5;

    /** Whether someone waits for a look. */
    public static function waiting(): bool
    {
        return Cache::has(self::KEY);
    }

    /** Forgets the asking, as the look it asked for begins. */
    public static function answered(): void
    {
        Cache::forget(self::KEY);
    }

    protected function validate(OperationInput $input): void
    {
        if (config('teme.updates.check') !== true) {
            throw ValidationException::withMessages(['check' => __('Update checks are off on this server.')]);
        }
    }

    protected function perform(OperationInput $input): null
    {
        Cache::put(self::KEY, true, now()->addMinutes(self::MINUTES));

        return null;
    }
}

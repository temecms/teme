<?php

/**
 * Whether the updater can reach its host with the address and token it holds, tried by the updater every two minutes
 * through the driver's own check and kept in the cache, a telemetry sink: Settings › Updates shows the sentence the
 * driver gave, and nothing decides from it. The token itself is never kept here.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\Updater;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Teme\Contracts\Updates\PlatformRefused;
use Teme\Contracts\Updates\PlatformUnreadable;
use Teme\Contracts\Updates\UpdaterPlatform;
use Throwable;

final readonly class PlatformCheck
{
    public const string KEY = 'teme.updater.platform-check';

    /** How often the updater tries the key, in seconds. */
    public const int EVERY = 120;

    public function __construct(private UpdaterPlatform $platform) {}

    /**
     * Tries the platform once, if the last try is two minutes old and a driver is set up.
     */
    public function runIfDue(): void
    {
        if ($this->platform instanceof NoPlatform) {
            return;
        }

        $last = $this->last();

        if ($last !== null && $last['checkedAt']->diffInSeconds(CarbonImmutable::now()) < self::EVERY) {
            return;
        }

        try {
            // Teme's own words: a driver builds every sentence itself, never from its host's answer.
            $refusal = $this->platform->check();
        } catch (PlatformRefused|PlatformUnreadable $refused) {
            $refusal = $refused->getMessage();
        }

        try {
            Cache::put(self::KEY, ['refusal' => $refusal, 'checkedAt' => CarbonImmutable::now()->toIso8601String()], CarbonImmutable::now()->addDay());
        } catch (Throwable) {
            // Dropped, as a sink's line is.
        }
    }

    /**
     * The sentence saying why the updater can't use its host now, or null when it can or hasn't tried.
     */
    public function sentence(): ?string
    {
        return $this->last()['refusal'] ?? null;
    }

    /**
     * @return array{refusal: ?string, checkedAt: CarbonImmutable}|null
     */
    private function last(): ?array
    {
        try {
            $last = Cache::get(self::KEY);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($last) || ! is_string($last['checkedAt'] ?? null)) {
            return null;
        }

        return ['refusal' => is_string($last['refusal'] ?? null) ? $last['refusal'] : null, 'checkedAt' => CarbonImmutable::parse($last['checkedAt'])];
    }
}

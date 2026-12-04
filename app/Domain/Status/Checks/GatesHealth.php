<?php

/**
 * Warns administrators who manage plugins when a security plugin's rules
 * can't do all they say: a speed limit with no fast counter to keep it, or
 * TEME_GATE_ALLOW entries that are not an address or a range, or rules kept
 * with no readable file compiled from them (issue 357).
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Status\Checks;

use App\Domain\Plugins\PluginAccess;
use App\Domain\Security\Gates\AddressRanges;
use App\Domain\Security\Gates\GateCompiler;
use App\Domain\Security\Gates\GateFile;
use App\Domain\Security\Gates\GateRates;
use App\Domain\Security\Gates\RequestGate;
use App\Domain\Status\StatusBanner;
use App\Domain\Status\StatusCheck;
use InvalidArgumentException;

/**
 * The first thing wrong with the request gates, while they are on.
 */
final readonly class GatesHealth implements StatusCheck
{
    /**
     * The check's stable key, matched by Home's summary rows.
     */
    public function key(): string
    {
        return 'request-gates-health';
    }

    public function ability(): string
    {
        return PluginAccess::MANAGE;
    }

    public function label(): string
    {
        return __('Request gates');
    }

    public function banner(): ?StatusBanner
    {
        if (! RequestGate::on()) {
            return null;
        }

        $read = array_keys(GateFile::sets());

        if (array_diff(app(GateCompiler::class)->codes(), $read) !== []) {
            return new StatusBanner('warning', __('A security plugin has rules, but Teme can’t read the file they are compiled into, so they refuse nobody. Run php artisan teme:gates:compile, and check that the page cache’s folder can be written.'), null, null, 70);
        }

        $mistyped = $this->mistyped();

        if ($mistyped !== []) {
            return new StatusBanner('warning', __('Some entries of TEME_GATE_ALLOW are not an address or a range, so Teme ignores them: :entries.', ['entries' => implode(', ', $mistyped)]), null, null, 60);
        }

        if (GateRates::counter() === null && $this->limitsSpeed()) {
            return new StatusBanner('warning', __('A security plugin sets a speed limit, but this site has no fast counter, so speed limits are off.'), null, null, 60);
        }

        return null;
    }

    /**
     * The TEME_GATE_ALLOW entries that are not an address or a range.
     *
     * @return list<string>
     */
    private function mistyped(): array
    {
        $mistyped = [];

        foreach ((array) config('teme.gates.allow') as $entry) {
            try {
                AddressRanges::parse((string) $entry);
            } catch (InvalidArgumentException) {
                $mistyped[] = mb_substr((string) $entry, 0, 60);
            }
        }

        return $mistyped;
    }

    /**
     * Whether a compiled rule set sets a rate.
     */
    private function limitsSpeed(): bool
    {
        foreach (GateFile::sets() as $set) {
            if (is_int($set['perMinute'] ?? null)) {
                return true;
            }
        }

        return false;
    }
}

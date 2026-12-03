<?php

/**
 * One entry of site code (I-288): a name, the placement it goes in, the code
 * exactly as an administrator wrote it, whether it is on, and the hosts it
 * also connects to (I-3375). Only the site code Operations write it.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\SiteCode\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $name
 * @property string $placement
 * @property string $code
 * @property bool $enabled
 * @property list<string> $origins
 * @property array<string, list<string>> $websites
 * @property int|null $updated_by
 */
final class SiteCodeEntry extends Model
{
    use HasUlids;

    /** A script whose type is JSON-LD, in any case, its type quoted or not. */
    private const string STRUCTURED_DATA = '~<script\b[^>]*\btype\s*=\s*["\']?\s*application/ld\+json~i';

    protected $table = 'site_code_entries';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'origins' => 'array'];
    }

    /**
     * The websites by kind (issue 872); an empty map is written as {}, which the column's check needs.
     *
     * @return Attribute<array<string, list<string>>, array<string, list<string>>>
     */
    protected function websites(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): array => $value === null ? [] : (array) json_decode($value, true),
            set: fn (array $value): string => $value === [] ? '{}' : (string) json_encode($value, JSON_UNESCAPED_SLASHES),
        );
    }

    /**
     * Whether the code holds structured data, which would make a second
     * graph beside the one Teme writes: flagged on the screen, never removed
     * (I-865).
     */
    public function holdsStructuredData(): bool
    {
        return preg_match(self::STRUCTURED_DATA, $this->code) === 1;
    }

    /**
     * The entry as the security log keeps it, before or after a change.
     *
     * @return array{name: string, placement: string, on: bool, code: string, origins: string, websites: string}
     */
    public function snapshot(): array
    {
        $websites = [];

        foreach ($this->websites as $kind => $hosts) {
            foreach ($hosts as $host) {
                $websites[] = "{$kind}:{$host}";
            }
        }

        return ['name' => $this->name, 'placement' => $this->placement, 'on' => $this->enabled, 'code' => $this->code, 'origins' => implode(' ', $this->origins ?? []), 'websites' => implode(' ', $websites)];
    }
}

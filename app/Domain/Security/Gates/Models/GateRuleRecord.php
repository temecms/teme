<?php

/**
 * One security plugin's rule set as Teme keeps it: one JSONB row a plugin,
 * written only by PublishGateRules and WithdrawGateRules, and gone with the
 * plugin's own row.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Gates\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $plugin_id
 * @property array<string, mixed> $rules
 * @property int|null $published_by
 * @property CarbonImmutable $published_at
 */
final class GateRuleRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'plugin_gate_rules';

    protected $primaryKey = 'plugin_id';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'rules' => 'array',
            'published_by' => 'integer',
            'published_at' => 'immutable_datetime',
        ];
    }
}

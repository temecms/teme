<?php

/**
 * One thing a run with tools proposed for a person to approve: a change to
 * an item or a new draft. Its text is kept only while it waits.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Proposals\Models;

use App\Domain\Ai\Proposals\ProposalState;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $activity_id
 * @property int $user_id
 * @property string $plugin
 * @property string $kind draft or change
 * @property string $content_type
 * @property string|null $content_id
 * @property string|null $base_revision_id
 * @property array<string, mixed>|null $changes
 * @property array<string, mixed> $summary
 * @property ProposalState $state
 * @property string|null $revision_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $settled_at
 * @property CarbonImmutable|null $undone_at
 * @property CarbonImmutable $expires_at
 */
final class AiProposal extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'ai_proposals';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'changes' => 'array',
            'summary' => 'array',
            'state' => ProposalState::class,
            'created_at' => 'immutable_datetime',
            'settled_at' => 'immutable_datetime',
            'undone_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }
}

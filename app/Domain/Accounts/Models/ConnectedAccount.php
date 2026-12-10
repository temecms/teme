<?php

/**
 * One account on another service that plugins may post to or send through
 * (issue 455): its keys encrypted at rest, its state and who connected it.
 * Only the account Operations write it; the keys are never serialised out.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $provider
 * @property string $label
 * @property string $handle
 * @property string|null $server
 * @property string|null $token
 * @property string|null $refresh_token
 * @property CarbonImmutable|null $expires_at
 * @property string $state
 * @property int|null $connected_by
 * @property CarbonImmutable $connected_at
 * @property CarbonImmutable|null $last_used_at
 * @property array<string, mixed> $meta
 */
final class ConnectedAccount extends Model
{
    use HasUlids;

    /** The account works. */
    public const string CONNECTED = 'connected';

    /** The person must sign in again. */
    public const string RECONNECT = 'reconnect';

    /** The account was disconnected. */
    public const string REVOKED = 'revoked';

    protected $table = 'connected_accounts';

    protected $guarded = [];

    protected $hidden = ['token', 'refresh_token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'expires_at' => 'immutable_datetime',
            'connected_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
            'meta' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}

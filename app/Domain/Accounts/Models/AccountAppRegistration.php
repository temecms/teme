<?php

/**
 * Teme's own app on one server of a service that registers apps on request:
 * the client id and a secret that is encrypted at rest and never shown or
 * handed to a plugin.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $provider
 * @property string $server
 * @property string $client_id
 * @property string $client_secret
 * @property CarbonImmutable $registered_at
 */
final class AccountAppRegistration extends Model
{
    protected $table = 'account_app_registrations';

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['client_secret'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'client_secret' => 'encrypted',
            'registered_at' => 'immutable_datetime',
        ];
    }
}

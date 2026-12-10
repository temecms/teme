<?php

/**
 * The site owner's own app for one provider: a client id and a secret that
 * is encrypted at rest and never shown or handed to a plugin.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $provider
 * @property string $client_id
 * @property string $client_secret
 */
final class AccountAppKey extends Model
{
    protected $table = 'account_app_keys';

    protected $primaryKey = 'provider';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['client_secret'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'client_secret' => 'encrypted',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}

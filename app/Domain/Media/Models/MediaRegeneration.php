<?php

/**
 * One run of Regenerate copies (issue 1012): the copies of every image
 * cleared and remade on demand, how far it got and the tracked job that shows
 * it. Only the regeneration Operations write it.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int|null $requested_by
 * @property string $format
 * @property string $state running | stopped | finished
 * @property int $done
 * @property int $total
 * @property string|null $cursor
 * @property string|null $tracked_job_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 */
final class MediaRegeneration extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $table = 'media_regenerations';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'requested_by' => 'integer',
            'done' => 'integer',
            'total' => 'integer',
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }
}

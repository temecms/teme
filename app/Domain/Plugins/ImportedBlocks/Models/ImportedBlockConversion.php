<?php

/**
 * One run of Convert all for imported plugin blocks (issue 970): which
 * plugin takes over which block or shortcode, how far the run got, and the
 * tracked job that shows it. Only the conversion Operations write it.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\ImportedBlocks\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $plugin the plugin's code
 * @property string $kind block | shortcode
 * @property string $name
 * @property int|null $requested_by
 * @property string $state running | stopped | finished
 * @property int $done blocks looked at, converted or not
 * @property int $total blocks the articles held when the run began
 * @property int $failed blocks the plugin couldn't convert, left as they were
 * @property string|null $after the last article reached
 * @property string|null $tracked_job_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 */
final class ImportedBlockConversion extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $table = 'imported_block_conversions';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'requested_by' => 'integer',
            'done' => 'integer',
            'total' => 'integer',
            'failed' => 'integer',
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }
}

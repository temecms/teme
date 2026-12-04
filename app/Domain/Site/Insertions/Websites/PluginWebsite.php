<?php

/**
 * One outside website a plugin's markup may load from, of one kind, and
 * what was decided about it: waiting, allowed or refused (issue 872). Only
 * the plugin website Operations write it.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Websites;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * One outside website a plugin's markup may load from, of one kind: a
 * person allowed it, a plugin or a page suggested it, or the update kept it
 * because the plugin's markup already loaded from it.
 *
 * @property string $id
 * @property string $plugin_code
 * @property string $kind
 * @property string $host
 * @property string $state
 * @property string $source
 * @property string|null $place
 * @property string|null $note
 * @property int|null $requested_by
 * @property CarbonImmutable $requested_at
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 */
final class PluginWebsite extends Model
{
    use HasUlids;

    public const string WAITING = 'waiting';

    public const string ALLOWED = 'allowed';

    public const string REFUSED = 'refused';

    /** Entered by a person who may change site code. */
    public const string BY_PERSON = 'person';

    /** Suggested by the plugin, through its door. */
    public const string BY_PLUGIN = 'plugin';

    /** Found in the plugin's markup as a page was drawn, or as a person saved it. */
    public const string FROM_PAGE = 'page';

    /** Kept by the update's one snapshot, because ad code saved before it already loaded from it. */
    public const string KEPT = 'kept';

    /**
     * Each kind a person names, and the page policy's directive it joins.
     *
     * @var array<string, string>
     */
    public const array KINDS = ['script' => 'script-src', 'frame' => 'frame-src', 'img' => 'img-src', 'connect' => 'connect-src'];

    /** The most websites that may wait for one plugin at once. */
    public const int MOST_WAITING = 20;

    public $timestamps = false;

    protected $table = 'plugin_websites';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['requested_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime', 'requested_by' => 'integer', 'decided_by' => 'integer'];
    }

    /**
     * The website as the security log keeps it, before or after a decision.
     *
     * @return array{plugin: string, kind: string, host: string, state: string, source: string}
     */
    public function snapshot(): array
    {
        return ['plugin' => $this->plugin_code, 'kind' => $this->kind, 'host' => $this->host, 'state' => $this->state, 'source' => $this->source];
    }
}

<?php

/**
 * The security log's reading door a plugin is given when it asks for
 * security.read: its own lines, and what its own rule set refused and
 * watched. It never reads another plugin's lines, or any line Teme wrote
 * itself such as who signed in, and it never writes.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Security\SecurityEventType;
use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Teme\Contracts\Security\GateCount;
use Teme\Contracts\Security\SecurityLine;
use Teme\Contracts\Security\SecurityReader;

final readonly class PluginSecurityReader implements SecurityReader
{
    /**
     * @param  string  $plugin  the plugin's code, which names its lines and its rule set
     */
    public function __construct(private string $plugin) {}

    public function ownLines(?string $kind, DateTimeImmutable $since, int $limit = 100): array
    {
        if ($limit < 1 || $limit > self::MOST_LINES) {
            throw new InvalidArgumentException('A security log read returns 1 to '.self::MOST_LINES.' lines.');
        }

        $query = DB::table('security_events')
            ->where('type', PluginSecurityLines::TYPE)
            ->whereRaw("context->>'plugin' = ?", [$this->plugin])
            ->where('first_at', '>=', Carbon::instance($since));

        if ($kind !== null) {
            $query->whereRaw("context->>'kind' = ?", [$kind]);
        }

        $lines = [];

        foreach ($query->orderByDesc('first_at')->orderByDesc('id')->limit($limit)->get(['context', 'ip', 'user_id', 'first_at']) as $row) {
            $context = json_decode((string) $row->context, true, 8, JSON_THROW_ON_ERROR);

            $lines[] = new SecurityLine(
                kind: (string) ($context['kind'] ?? ''),
                text: (string) ($context['text'] ?? ''),
                address: is_string($row->ip) && $row->ip !== '' ? $row->ip : null,
                personId: $row->user_id === null ? null : (string) $row->user_id,
                at: Carbon::parse($row->first_at)->toDateTimeImmutable(),
            );
        }

        return $lines;
    }

    public function gateCounts(DateTimeImmutable $since): array
    {
        $refused = SecurityEventType::RequestRefused->value;
        $watched = SecurityEventType::RequestWatched->value;

        $rows = DB::table('security_events')
            ->whereIn('type', [$refused, $watched])
            ->whereRaw("context->>'plugin' = ?", [$this->plugin])
            ->where('hour', '>=', Carbon::instance($since)->startOfHour())
            ->groupBy('ip')
            ->orderByRaw('sum(count) desc')
            ->orderBy('ip')
            ->limit(self::MOST_COUNTS)
            ->get([
                'ip',
                DB::raw('coalesce(sum(count) filter (where type = \''.$refused.'\'), 0) as refused'),
                DB::raw('coalesce(sum(count) filter (where type = \''.$watched.'\'), 0) as watched'),
            ]);

        return $rows->map(fn (object $row): GateCount => new GateCount((string) $row->ip, (int) $row->refused, (int) $row->watched))->all();
    }
}

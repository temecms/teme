<?php

/**
 * The security event log: a telemetry sink, read by people, never by code
 * that decides anything (docs/architecture/operations.md). Typed addresses
 * are never stored — only a keyed hash, so two failures on one made-up
 * address still count together.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class SecurityLog
{
    /**
     * @param  array<string, scalar|list<scalar>|null>  $context
     */
    public function record(SecurityEventType $type, int|string|null $userId = null, ?string $email = null, array $context = []): void
    {
        $now = Date::now();
        $bindings = [
            'type' => $type->value,
            'subject' => self::subject($userId, $email),
            'user_id' => $userId === null ? null : (int) $userId,
            'ip' => (string) (request()->ip() ?? ''),
            'hour' => $now->startOfHour(),
            'context' => json_encode($context === [] ? new stdClass : $context, JSON_THROW_ON_ERROR),
            'first_at' => $now,
            'last_at' => $now,
        ];

        if (! $type->isCounted()) {
            DB::table('security_events')->insert([...$bindings, 'counted' => false, 'count' => 1]);

            return;
        }

        DB::statement(<<<'SQL'
            INSERT INTO security_events (type, subject, user_id, ip, hour, context, first_at, last_at, counted, count)
            VALUES (:type, :subject, :user_id, :ip, :hour, CAST(:context AS jsonb), :first_at, :last_at, true, 1)
            ON CONFLICT (type, subject, ip, hour) WHERE counted
            DO UPDATE SET count = security_events.count + 1, last_at = EXCLUDED.last_at
            SQL, $bindings);
    }

    /**
     * Writes one line of a named type, never counted and never grouped. The
     * person is named by account ID only when that account exists, so a bad
     * or deleted ID never breaks the transaction around the write; the address
     * is an IP address the caller passes, never read from the request.
     *
     * @param  array<string, scalar|list<scalar>|null>  $context
     */
    public function recordNamed(string $type, int|string|null $userId, ?string $address, array $context): void
    {
        $now = Date::now();
        $person = null;

        if ($userId !== null && ctype_digit((string) $userId) && DB::table('users')->where('id', (int) $userId)->exists()) {
            $person = (int) $userId;
        }

        DB::table('security_events')->insert([
            'type' => $type,
            'subject' => self::subject($person, null),
            'user_id' => $person,
            'ip' => $address ?? '',
            'hour' => $now->startOfHour(),
            'context' => json_encode($context, JSON_THROW_ON_ERROR),
            'first_at' => $now,
            'last_at' => $now,
            'counted' => false,
            'count' => 1,
        ]);
    }

    /**
     * Counts one refused request from this address this hour, under the
     * request gates' type (issue 357): one row an address an hour, the first
     * refusal's context kept, and no new row once the hour has $cap of them,
     * though the rows it has go on counting. A request a watch-only rule set
     * matched is counted the same way, under its own type, one row an
     * address and rule set an hour.
     *
     * @param  array<string, scalar|null>  $context
     */
    public function countRefusal(string $address, array $context, int $cap, SecurityEventType $kind = SecurityEventType::RequestRefused): void
    {
        $now = Date::now();
        $type = $kind->value;
        // Per rule set, so a count read back for one plugin is its own.
        $subject = 'gate:'.(is_string($context['plugin'] ?? null) ? $context['plugin'] : '');
        $hour = $now->copy()->startOfHour();

        $counted = DB::table('security_events')
            ->where(['type' => $type, 'subject' => $subject, 'ip' => $address, 'hour' => $hour, 'counted' => true])
            ->update(['count' => DB::raw('count + 1'), 'last_at' => $now]);

        if ($counted > 0) {
            return;
        }

        DB::statement(<<<'SQL'
            INSERT INTO security_events (type, subject, user_id, ip, hour, context, first_at, last_at, counted, count)
            SELECT :type, :subject, NULL, :ip, :hour, CAST(:context AS jsonb), :first_at, :last_at, true, 1
            WHERE (SELECT count(*) FROM security_events WHERE type = :type_again AND hour = :hour_again AND counted) < :cap
            ON CONFLICT (type, subject, ip, hour) WHERE counted
            DO UPDATE SET count = security_events.count + 1, last_at = EXCLUDED.last_at
            SQL, [
            'type' => $type,
            'subject' => $subject,
            'ip' => $address,
            'hour' => $hour,
            'context' => json_encode($context, JSON_THROW_ON_ERROR),
            'first_at' => $now,
            'last_at' => $now,
            'type_again' => $type,
            'hour_again' => $hour,
            'cap' => $cap,
        ]);
    }

    public static function subject(int|string|null $userId, ?string $email): string
    {
        if ($userId !== null) {
            return 'user:'.$userId;
        }

        if ($email !== null && trim($email) !== '') {
            return 'email:'.substr(hash_hmac('sha256', Str::lower(trim($email)), (string) config('app.key')), 0, 32);
        }

        return 'none';
    }

    public function prune(int $days): int
    {
        return DB::table('security_events')->where('last_at', '<', Date::now()->subDays($days))->delete();
    }
}

<?php

/**
 * Keeps setup moves in private files outside the database a restore replaces.
 * A browser gets a time-limited token whose digest is the only value retained.
 *
 * @package Teme
 * @since   2.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Backups;

use App\Domain\Backups\Restore\MaintenanceWindow;
use App\Domain\Extensions\RestoredExtensionQueue;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use RuntimeException;
use SensitiveParameter;

final class SiteMoves
{
    public const string COOKIE = 'teme_move';

    public const int COOKIE_MINUTES = 120;

    /** How long the browser keeps the token from each visit while its move runs or is half done (issue 1483). */
    public const int RENEWED_MINUTES = 1440;

    /** The states of a move that is being carried out. */
    private const array ACTIVE = ['queued', 'running', 'installing'];

    /** Makes a move record and returns the token to give to this browser once. */
    public function open(bool $promotion = false): string
    {
        $id = (string) Str::uuid();
        $secret = bin2hex(random_bytes(32));
        $this->usingExpiryIndex(function (array &$index) use ($id, $secret, $promotion): void {
            $this->save($id, [
                'promotion' => $promotion,
                'token_hash' => hash('sha256', $secret),
                'expires_at' => now()->addMinutes(self::COOKIE_MINUTES)->timestamp,
            ]);
            $index[$id] = ['record' => now()->addDay()->timestamp];
        });

        return "{$id}.{$secret}";
    }

    /** Returns this browser's move ID, if the token belongs to a current move. */
    public function authorizedId(#[SensitiveParameter] ?string $token): ?string
    {
        if ($token === null || preg_match('/^([a-f0-9-]{36})\.([a-f0-9]{64})$/D', $token, $parts) !== 1 || ! Str::isUuid($parts[1])) {
            return null;
        }

        [, $id, $secret] = $parts;
        $record = $this->read($id);
        $digest = $record['token_hash'] ?? null;
        $expires = $record['expires_at'] ?? null;

        return is_string($digest) && is_int($expires) && (self::needed($record) || $expires > now()->timestamp)
            && hash_equals($digest, hash('sha256', $secret)) ? $id : null;
    }

    /** Whether the browser that owns this move still has to follow or finish it. */
    public function mustStayOpen(string $id): bool
    {
        return self::needed($this->read($id));
    }

    /**
     * Whether a move is being carried out, or left the site half restored:
     * only its own browser can finish it, however long that takes (issue 1483).
     *
     * @param  array<string, mixed>  $record
     */
    private static function needed(array $record): bool
    {
        return in_array($record['state'] ?? null, self::ACTIVE, true) || isset($record['unfinished']);
    }

    /**
     * Reads the current state by its ID. Callers serving a browser must check its token first.
     *
     * @return array<string, mixed>
     */
    public function read(string $id): array
    {
        $source = Str::isUuid($id) ? Storage::disk('local')->get("moves/{$id}.json") : null;
        $record = $source === null ? null : json_decode($source, true);

        return is_array($record) ? $record : [];
    }

    /**
     * Writes the complete record atomically so a reader never sees half an update.
     *
     * @param  array<string, mixed>  $record
     */
    public function save(string $id, array $record): void
    {
        if (! Str::isUuid($id)) {
            throw new RuntimeException('The site move has no valid ID.');
        }

        $disk = Storage::disk('local');
        $disk->makeDirectory('moves');
        File::replace($disk->path("moves/{$id}.json"), json_encode($record, JSON_THROW_ON_ERROR), 0600);
    }

    /**
     * Keeps credentials and their discovery together so a restart cannot pair
     * the results of one search with another search's S3 keys.
     *
     * @param  array<string, string|null>  $source
     * @param  list<array<string, mixed>>  $backups
     */
    public function saveDiscovery(string $id, #[SensitiveParameter] array $source, array $backups): void
    {
        $expires = now()->addHour()->timestamp;
        $payload = Crypt::encryptString(json_encode([
            'expires_at' => $expires,
            'source' => $source,
            'backups' => $backups,
        ], JSON_THROW_ON_ERROR));

        $this->usingExpiryIndex(function (array &$index) use ($id, $expires, $payload): void {
            if (in_array($this->read($id)['state'] ?? null, self::ACTIVE, true)) {
                throw ValidationException::withMessages(['place' => __('This site move is already running.')]);
            }
            if (! isset($index[$id])) {
                throw new RuntimeException('The move expired while Teme was finding backups.');
            }

            $disk = Storage::disk('local');
            File::replace($disk->path("moves/{$id}.secrets"), $payload, 0600);
            $index[$id]['secrets'] = $expires;
        });
    }

    /**
     * The backup summaries the current search found, without its access keys.
     *
     * @return list<array<string, mixed>>
     */
    public function backups(string $id): array
    {
        return $this->discovery($id)['backups'] ?? [];
    }

    /**
     * @return array{source: array<string, string|null>, backups: list<array<string, mixed>>, expires_at: int}|null
     */
    private function discovery(string $id): ?array
    {
        $file = Str::isUuid($id) ? Storage::disk('local')->get("moves/{$id}.secrets") : null;

        if ($file === null) {
            return null;
        }

        try {
            /** @var array{source: array<string, string|null>, backups: list<array<string, mixed>>, expires_at: int} $search */
            $search = json_decode(Crypt::decryptString($file), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }

        return $search['expires_at'] > now()->timestamp ? $search : null;
    }

    /**
     * Returns the source only to the runner, never to an HTTP response.
     *
     * @return array<string, string|null>|null
     */
    public function source(string $id): ?array
    {
        /** @var array<string, string|null>|null $source */
        $source = $this->discovery($id)['source'] ?? null;

        return $source;
    }

    /**
     * Claims the selected backup for the worker and saves only the public
     * parts of its location for a possible retry.
     */
    public function queue(string $id, string $backup, bool $copy): void
    {
        $this->usingExpiryIndex(function (array &$index) use ($id, $backup, $copy): void {
            $disk = Storage::disk('local');
            $other = trim((string) $disk->get('moves/active'));
            $ongoing = $this->read($other);

            if (in_array($ongoing['state'] ?? null, self::ACTIVE, true)
                || ($other !== $id && isset($ongoing['unfinished']))) {
                throw ValidationException::withMessages(['backup' => __('Another site move is already running.')]);
            }

            $record = $this->read($id);
            $discovery = $this->discovery($id);
            $source = $discovery['source'] ?? null;

            if (! isset($index[$id]) || ! is_array($source) || ($record['state'] ?? null) === 'done') {
                throw ValidationException::withMessages(['backup' => __('Enter the storage keys again to bring this backup here.')]);
            }

            if (($record['promotion'] ?? false) === true) {
                $retryingTheSameBackup = ($record['state'] ?? null) === 'failed' && ($record['backup'] ?? null) === $backup;

                if (($discovery['backups'][0]['id'] ?? null) !== $backup && ! $retryingTheSameBackup) {
                    throw ValidationException::withMessages(['backup' => __('Use the newest backup to make this the real site.')]);
                }

                $copy = false;
            }

            foreach ($discovery['backups'] as $choice) {
                if ($choice['id'] === $backup && $choice['problems'] === []) {
                    $this->save($id, [
                        ...$record,
                        'state' => 'queued',
                        'state_since' => now()->timestamp,
                        'backup' => $backup,
                        'copy' => $copy,
                        'step' => 0,
                        'message' => null,
                        'location' => array_intersect_key($source, array_flip(['endpoint', 'bucket', 'folder', 'region'])),
                        // What the chosen backup holds, counts and names only, for the progress page's steps (issue 1250).
                        'summary' => array_intersect_key($choice, array_flip(['content', 'files', 'bytes', 'people', 'theme', 'plugins'])),
                    ]);
                    $disk->put('moves/active', $id);

                    return;
                }
            }

            throw ValidationException::withMessages(['backup' => __('Teme can’t bring that backup here. Choose another one.')]);
        });
    }

    /**
     * Claims a queued move once.
     *
     * @return array{backup: string, copy: bool, unfinished?: array{run: string, safety: string|null, safety_place: array{name: string, kind: string, location: array<string, string|int>, repository_id: string}|null, safety_missing?: int, since: string}|null}|null
     */
    public function begin(string $id): ?array
    {
        $result = null;
        $this->usingExpiryIndex(function (array &$index) use ($id, &$result): void {
            $record = $this->read($id);

            if (! isset($index[$id]) || ($record['state'] ?? null) !== 'queued') {
                return;
            }

            $this->save($id, [...$record, 'state' => 'running', 'state_since' => now()->timestamp]);
            $result = $record;
        });

        /** @var array{backup: string, copy: bool, unfinished?: array{run: string, safety: string|null, safety_place: array{name: string, kind: string, location: array<string, string|int>, repository_id: string}|null, safety_missing?: int, since: string}|null}|null $result */
        return $result;
    }

    /** Saves the current restore step before the separate installer takes over. */
    public function advance(string $id, int $step): void
    {
        $record = $this->read($id);
        $this->save($id, [...$record, 'step' => min($step, 3)]);
    }

    /**
     * Saves the result, retaining only the location and original choice for retry.
     *
     * @param  array{run: string, safety: string|null, safety_place: array{name: string, kind: string, location: array<string, string|int>, repository_id: string}|null, safety_missing?: int, since: string}|null  $unfinished
     */
    public function finish(string $id, bool $succeeded, ?string $message, ?array $unfinished, bool $installing = false): void
    {
        $this->usingExpiryIndex(function (array &$index) use ($id, $succeeded, $message, $unfinished, $installing): void {
            $record = $this->read($id);
            Storage::disk('local')->delete("moves/{$id}.secrets");
            $index[$id] = ['record' => now()->addDay()->timestamp];
            $this->save($id, [
                ...$record,
                'state' => $installing ? 'installing' : ($succeeded ? 'done' : 'failed'),
                'state_since' => now()->timestamp,
                'step' => $installing ? 3 : ($succeeded ? 4 : ($record['step'] ?? 0)),
                'message' => $message,
                'unfinished' => $unfinished,
            ]);
        });
    }

    /** Returns whether an administrator opened this move to replace their copy. */
    public function isPromotion(string $id): bool
    {
        return ($this->read($id)['promotion'] ?? false) === true;
    }

    /** Whether a half-restored database is still owned by this setup move. */
    public function isRetry(string $id): bool
    {
        $record = $this->read($id);

        return isset($record['unfinished']) && ($record['state'] ?? null) === 'failed';
    }

    /** Whether visitors should keep seeing the holding page between attempts. */
    public function holdsSite(): bool
    {
        $record = $this->read(trim((string) Storage::disk('local')->get('moves/active')));

        return self::needed($record);
    }

    /** Lets go of a site whose half-done move another restore has finished, as one from the terminal does (issue 1482). */
    public function settle(): void
    {
        $id = trim((string) Storage::disk('local')->get('moves/active'));

        if ($this->isRetry($id)) {
            $this->finish($id, true, null, null);
        }
    }

    /** Deletes expired files by their recorded names, without listing storage. */
    public function prune(): void
    {
        $this->usingExpiryIndex(function (array &$index): void {
            $disk = Storage::disk('local');
            $now = now()->timestamp;
            $this->recoverActive($index, trim((string) $disk->get('moves/active')), $now);

            foreach ($index as $id => $expires) {
                // A move that left the site half restored is kept, and the site held, until it is finished (issue 1482).
                if ($expires['record'] <= $now && ! isset($this->read($id)['unfinished'])) {
                    $disk->delete(["moves/{$id}.json", "moves/{$id}.secrets"]);
                    unset($index[$id]);

                    continue;
                }

                if (isset($expires['secrets']) && $expires['secrets'] <= $now) {
                    $disk->delete("moves/{$id}.secrets");
                    unset($index[$id]['secrets']);
                }
            }
        });
    }

    /** @param  array<string, array{record: int, secrets?: int}>  $index */
    private function recoverActive(array &$index, string $id, int $now): void
    {
        $record = $this->read($id);
        $state = $record['state'] ?? null;
        $since = (int) ($record['state_since'] ?? $now);

        if ($state === 'installing' && (! RestoredExtensionQueue::installing() || $since < $now - 1800)) {
            $this->save($id, [...$record, 'state' => 'done', 'step' => 4]);
            $index[$id] = ['record' => $now + 86400];

            return;
        }

        if (! in_array($state, ['queued', 'running'], true) || $since >= $now - 2400) {
            return;
        }

        $unfinished = $record['unfinished'] ?? null;
        $marker = MaintenanceWindow::unfinished();
        if ($marker !== null && $marker['run'] === ($record['backup'] ?? null)) {
            $unfinished = $marker;
        }

        Storage::disk('local')->delete("moves/{$id}.secrets");
        $this->save($id, [
            ...$record,
            'state' => 'failed',
            'message' => __('The server stopped before it finished the move. Try again.'),
            'unfinished' => $unfinished,
        ]);
        $index[$id] = ['record' => $now + 86400];

        if ($marker !== null && $marker === $unfinished) {
            app()->maintenanceMode()->deactivate();
        }
    }

    /**
     * The expiry index as it should be: entries for move IDs, each with its
     * record's expiry and, while they are kept, its keys'. Anything else in
     * the file, such as a hand edit, is dropped.
     *
     * @return array<string, array{record: int, secrets?: int}>
     */
    private static function wellFormed(mixed $read): array
    {
        $index = [];

        foreach (is_array($read) ? $read : [] as $id => $expires) {
            if (! is_string($id) || ! Str::isUuid($id) || ! is_array($expires) || ! is_int($expires['record'] ?? null)) {
                continue;
            }

            $index[$id] = is_int($expires['secrets'] ?? null)
                ? ['record' => $expires['record'], 'secrets' => $expires['secrets']]
                : ['record' => $expires['record']];
        }

        return $index;
    }

    /**
     * The expiry index lives beside the records to survive the same restore.
     * Separate lock and data files let readers replace the index atomically.
     *
     * @param  Closure(array<string, array{record: int, secrets?: int}> &$index): void  $write
     */
    private function usingExpiryIndex(Closure $write): void
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory('moves');
        $lock = fopen($disk->path('moves/expiry.lock'), 'c');

        if ($lock === false) {
            throw new RuntimeException('Teme couldn’t lock the site move expiry index.');
        }

        try {
            if (! flock($lock, LOCK_EX)) {
                throw new RuntimeException('Teme couldn’t lock the site move expiry index.');
            }

            $raw = $disk->get('moves/expiry.json');
            $index = self::wellFormed($raw === null ? [] : json_decode($raw, true, flags: JSON_THROW_ON_ERROR));
            $write($index);
            File::replace($disk->path('moves/expiry.json'), json_encode($index, JSON_THROW_ON_ERROR), 0600);
        } finally {
            fclose($lock);
        }
    }
}

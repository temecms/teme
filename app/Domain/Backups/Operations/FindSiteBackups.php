<?php

/**
 * Lists complete backups at the S3 place a setup-code holder supplies.
 * The result and the credentials it needs are kept in a private encrypted
 * file for the move, separately from its progress record.
 *
 * @package Teme
 * @since   2.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Backups\Operations;

use App\Domain\Backups\ExtensionsList;
use App\Domain\Backups\Manifest;
use App\Domain\Backups\NewPlace;
use App\Domain\Backups\Operations\Input\FindSiteBackupsInput;
use App\Domain\Backups\RecoveryKey;
use App\Domain\Backups\Restore\RestoreCompatibility;
use App\Domain\Backups\SiteMoves;
use App\Domain\Backups\Tools\BackupSnapshots;
use App\Domain\Backups\Tools\PlaceRepositories;
use App\Domain\Backups\Tools\Restic;
use App\Domain\Backups\Tools\ResticOutcome;
use App\Domain\Backups\Tools\ResticRepository;
use App\Domain\Backups\Tools\ResticResult;
use App\Domain\Backups\Tools\SnapshotRun;
use App\Domain\Extensions\Operations\AskForRestoredExtensions;
use App\Domain\Site\SiteCopy;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Queries\FirstRun;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use SensitiveParameter;
use Teme\Contracts\Operations\OperationInput;

final class FindSiteBackups extends BaseOperation
{
    public function __construct(
        private readonly FirstRun $firstRun,
        private readonly SiteMoves $moves,
        private readonly BackupSnapshots $snapshots,
        private readonly Restic $restic,
        private readonly AskForRestoredExtensions $extensions,
    ) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var FindSiteBackupsInput $input */
        $this->moveId($input->token);
    }

    protected function prepare(OperationInput $input): OperationInput
    {
        /** @var FindSiteBackupsInput $input */
        $source = $input->source;
        $place = self::place($source);

        if (($problems = $place->problems()) !== []) {
            throw ValidationException::withMessages($problems);
        }

        $key = RecoveryKey::fromTyped((string) $source['recovery_key'])->value();
        $backups = PlaceRepositories::during(function (PlaceRepositories $open) use ($place, $key): array {
            $repository = $open->repository($place, $key, readOnly: true);
            $runs = $this->snapshots->runs($repository, PlaceRepositories::ANSWER_SECONDS);

            if ($runs instanceof ResticResult) {
                throw self::refusal($runs->outcome, $runs->detail());
            }

            $backups = [];

            foreach ($runs as $run) {
                if ($run->runId !== '' && $run->complete()) {
                    $summary = $this->summary($repository, $run);

                    if ($summary !== null) {
                        $backups[] = $summary;
                    }
                }
            }

            return $backups;
        });

        if ($backups === []) {
            throw self::refusal(ResticOutcome::NoRepository);
        }

        return new FindSiteBackupsInput($input->token, [...$source, 'recovery_key' => $key], $backups);
    }

    protected function validate(OperationInput $input): void {}

    protected function perform(OperationInput $input): null
    {
        /** @var FindSiteBackupsInput $input */
        $this->moves->saveDiscovery($this->moveId($input->token), $input->source, $input->backups);

        return null;
    }

    private function moveId(#[SensitiveParameter] string $token): string
    {
        $id = $this->moves->authorizedId($token);

        if ($id === null || in_array($this->moves->read($id)['state'] ?? null, ['queued', 'running', 'installing', 'done'], true)
            || (! $this->moves->isRetry($id) && ! ($this->moves->isPromotion($id) ? SiteCopy::active() : $this->firstRun->needed()))) {
            throw new AuthorizationException('The site move is no longer open.');
        }

        return $id;
    }

    /**
     * @param  array<string, string|null>  $source
     */
    private static function place(#[SensitiveParameter] array $source): NewPlace
    {
        return NewPlace::s3(
            __('Old site’s backups'),
            (string) $source['endpoint'],
            (string) $source['bucket'],
            $source['folder'] ?? null,
            $source['region'] ?? null,
            (string) $source['access_key_id'],
            (string) $source['secret_access_key'],
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function summary(ResticRepository $repository, SnapshotRun $run): ?array
    {
        $read = $this->restic->run($repository, ['dump', $run->parts[BackupSnapshots::MANIFEST], BackupSnapshots::MANIFEST_FILE], timeout: PlaceRepositories::ANSWER_SECONDS);
        $data = $read->succeeded() ? $read->json() : null;

        if (! is_array($data)) {
            return null;
        }

        try {
            $manifest = Manifest::fromJson(json_encode($data, JSON_THROW_ON_ERROR));
        } catch (InvalidArgumentException) {
            return null;
        }

        $data = $manifest->toArray();
        $counts = $data['database']['tables'] ?? [];
        $media = $data['media'] ?? [];
        $theme = $data['theme']['code'] ?? null;
        [$extensions, $plugins, $missing] = $this->plugins($repository, $run);

        return [
            'id' => $run->runId,
            'made_at' => $run->time->toIso8601String(),
            'problems' => RestoreCompatibility::check($manifest, $extensions)['problems'],
            'content' => (int) ($counts['contents'] ?? 0),
            'files' => (int) ($media['files'] ?? 0),
            'bytes' => (int) ($media['bytes'] ?? 0),
            'people' => (int) ($counts['users'] ?? 0),
            'theme' => is_string($theme) ? $theme : null,
            'plugins' => $plugins,
            'missing' => $missing,
            'saved_keys' => true,
        ];
    }

    /**
     * @return array{array{project: array<string, mixed>, lock: array<string, mixed>}|null, list<string>, list<string>}
     */
    private function plugins(ResticRepository $repository, SnapshotRun $run): array
    {
        $snapshot = $run->parts[BackupSnapshots::EXTENSIONS] ?? null;

        if ($snapshot === null) {
            return [null, [], []];
        }

        $read = $this->restic->run($repository, ['dump', $snapshot, BackupSnapshots::EXTENSIONS_FILE], timeout: PlaceRepositories::ANSWER_SECONDS);
        $data = $read->succeeded() ? $read->json() : null;
        $list = is_array($data) ? ExtensionsList::read($data) : null;

        if ($list === null) {
            return [null, [], []];
        }

        $listed = $this->extensions->listed($list['project'], $list['lock']);

        return [$list, array_keys($listed), array_keys(array_filter($listed, fn (array $wanted): bool => $wanted['source'] === null))];
    }

    /**
     * The approved words for why the backups couldn't be listed. restic gives
     * one exit code for every other failure, so the storage's own refusal of
     * the key is told apart by its words, and anything else, such as an
     * address that doesn't answer, says what to check (issue 1224).
     */
    private static function refusal(ResticOutcome $outcome, string $detail = ''): ValidationException
    {
        $refusedKey = preg_match('/access ?denied|forbidden|\b403\b|InvalidAccessKeyId|SignatureDoesNotMatch|unauthori[sz]ed|\b401\b/i', $detail) === 1;

        return ValidationException::withMessages(match (true) {
            $outcome === ResticOutcome::WrongKey => ['recovery_key' => __('This recovery key doesn’t open these backups. Check for a missing or swapped character.')],
            $outcome === ResticOutcome::NoRepository => ['place' => __('The storage answered, but there’s no Teme backup there. Check the bucket and the folder: on the old site, they’re under Tools › Backups.')],
            $refusedKey => ['place' => __('The storage refused the access key. Check both parts of it, and that it may read this bucket.')],
            default => ['place' => __('Teme couldn’t read the backups at that address. Check the storage address, the bucket and the region, then try again.')],
        });
    }
}

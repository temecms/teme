<?php

/**
 * What StartJob needs: which kind of work, its label, its total if known, the run it belongs to, who is starting it and which part owns it.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Jobs\Operations\Input;

use App\Domain\Jobs\JobCause;
use Teme\Contracts\Operations\OperationInput;

final readonly class StartJobInput implements OperationInput
{
    /**
     * @param  array<string, mixed>  $payload  JSON-ready data kept on the tracked job (I-3445)
     * @param  string|null  $uniqueKey  a plugin job's key, held by one waiting run at a time (docs/plans/plugin-sockets-1.md)
     */
    public function __construct(
        public string $kind,
        public string $label,
        public ?int $total = null,
        public ?string $runType = null,
        public ?string $runId = null,
        public ?string $actorId = null,
        public string $owner = 'core',
        public array $payload = [],
        public ?string $uniqueKey = null,
        public JobCause $cause = JobCause::Asked,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}

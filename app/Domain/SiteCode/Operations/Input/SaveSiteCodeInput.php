<?php

/**
 * What `SaveSiteCode` needs: the entry to change (null adds one), its name, placement and code, whether it is on, who is asking, and the hosts the code also connects to, one or more a line.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\SiteCode\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class SaveSiteCodeInput implements OperationInput
{
    public function __construct(
        public ?string $entryId,
        public string $name,
        public string $placement,
        public string $code,
        public bool $on,
        public string $actorId,
        /** @var list<string> */
        public array $origins = [],
        /** @var array<string, list<string>> each kind's websites, one or more a line, as SiteCodePolicy::KINDS names the kinds (issue 872) */
        public array $websites = [],
    ) {}

    public function actorId(): string
    {
        return $this->actorId;
    }
}

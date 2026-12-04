<?php

/**
 * The request gate's door a plugin is given when it was granted
 * requests.gate: it publishes, reads and withdraws the plugin's one rule set
 * through their Operations, for the person or job using the plugin, and
 * Teme enforces the rules itself (issue 357).
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Security\Gates\GateRuleSets;
use App\Domain\Security\Gates\Models\GateRuleRecord;
use App\Domain\Security\Gates\RequestGate;
use App\Domain\Security\Operations\Input\PublishGateRulesInput;
use App\Domain\Security\Operations\Input\WithdrawGateRulesInput;
use App\Domain\Security\Operations\PublishGateRules;
use App\Domain\Security\Operations\WithdrawGateRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Security\GateRules;
use Teme\Contracts\Security\GateRuleSet;

final readonly class PluginGateRules implements GateRules
{
    public function __construct(private string $code) {}

    public function publish(GateRuleSet $rules): void
    {
        ReadingWindow::refuseWrites();

        $request = app()->runningInConsole() ? null : request();

        $this->refusing(fn () => app(PublishGateRules::class)->execute(new PublishGateRulesInput(
            plugin: $this->code,
            rules: $rules,
            address: $request?->ip(),
            country: $request === null ? null : RequestGate::country($request),
            agent: (string) $request?->userAgent(),
            actorId: ActingPerson::currentId(),
        )));
    }

    public function current(): ?GateRuleSet
    {
        $id = PluginRecord::query()->where('code', $this->code)->value('id');
        $kept = is_string($id) ? GateRuleRecord::query()->find($id) : null;

        return $kept instanceof GateRuleRecord ? GateRuleSets::toContract($kept->rules) : null;
    }

    public function withdraw(): void
    {
        ReadingWindow::refuseWrites();

        $this->refusing(fn () => app(WithdrawGateRules::class)->execute(new WithdrawGateRulesInput($this->code, ActingPerson::currentId())));
    }

    /**
     * Runs the write, its refusals turned into the contract's.
     *
     * @param  callable(): mixed  $write
     *
     * @throws WriteRefused
     */
    private function refusing(callable $write): void
    {
        try {
            $write();
        } catch (AuthorizationException $refused) {
            throw new WriteRefused($refused->getMessage() !== '' ? $refused->getMessage() : __('Not permitted.'), previous: $refused);
        } catch (ValidationException $refused) {
            $first = collect($refused->errors())->flatten()->first();

            throw new WriteRefused(is_string($first) && $first !== '' ? $first : __('The rules were refused.'), previous: $refused);
        }
    }
}

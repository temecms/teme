<?php

/**
 * Keeps a security plugin's rule set, the one row it has, for an enabled
 * plugin granted requests.gate (issue 357). Refuses rules that are malformed
 * or too wide, a pass route the plugin doesn't declare, and rules that would
 * refuse the request publishing them or any address the publishing person is
 * signed in from. Logged in the security log; the gates file is compiled
 * again after commit.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Operations;

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Security\Gates\AddressRanges;
use App\Domain\Security\Gates\GateCompiler;
use App\Domain\Security\Gates\GateGrant;
use App\Domain\Security\Gates\GatePaths;
use App\Domain\Security\Gates\GateRuleSets;
use App\Domain\Security\Gates\Models\GateRuleRecord;
use App\Domain\Security\Gates\RequestGate;
use App\Domain\Security\Operations\Input\PublishGateRulesInput;
use App\Domain\Security\SecurityEventType;
use App\Domain\Security\SecurityLog;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Teme\Contracts\Operations\OperationInput;

final class PublishGateRules extends BaseOperation
{
    /** A path of each scope, which the publisher's addresses are checked on. */
    private const array PATHS = ['/', '/api', '/admin', '/admin/login'];

    public function __construct(
        private readonly PluginRegistry $plugins,
        private readonly SecurityLog $log,
    ) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var PublishGateRulesInput $input */
        GateGrant::require($input->plugin);
    }

    protected function validate(OperationInput $input): void
    {
        /** @var PublishGateRulesInput $input */
        $this->kept($input);
    }

    /**
     * @return array{plugin: string}
     */
    protected function perform(OperationInput $input): array
    {
        /** @var PublishGateRulesInput $input */
        $record = PluginRecord::query()->where('code', $input->plugin)->lockForUpdate()->firstOrFail();
        $kept = $this->kept($input);

        GateRuleRecord::query()->updateOrCreate(
            ['plugin_id' => $record->id],
            ['rules' => $kept, 'published_by' => $input->actorId() === null ? null : (int) $input->actorId(), 'published_at' => Date::now()],
        );

        $this->log->record(SecurityEventType::GateRulesPublished, $input->actorId(), null, [
            'plugin' => $input->plugin,
            'scopes' => implode(', ', $kept['scopes']),
            'ranges' => count($kept['deny']),
            'countries' => count($kept['countries']),
        ]);

        return ['plugin' => $input->plugin];
    }

    protected function afterCommit(mixed $result): void
    {
        app(GateCompiler::class)->compileQuietly();
    }

    /**
     * The rule set as Teme keeps it, or the refusal.
     *
     * @return array{scopes: list<string>, deny: list<string>, allow: list<string>, countries: list<string>, agents: list<string>, paths: list<string>, perMinute: int|null, message: string, status: int, passes: bool, passRoute: string|null, passGeneration: int, watchOnly: bool, passSignedIn: bool}
     *
     * @throws ValidationException
     */
    private function kept(PublishGateRulesInput $input): array
    {
        try {
            $kept = GateRuleSets::read($input->rules);
        } catch (InvalidArgumentException $refused) {
            throw ValidationException::withMessages(['rules' => $refused->getMessage()]);
        }

        if ($kept['passRoute'] !== null && ! $this->declares($input->plugin, $kept['passRoute'])) {
            throw ValidationException::withMessages(['rules' => __('The pass route must be one of the plugin’s own GET routes under /:code/, with no condition.', ['code' => $input->plugin])]);
        }

        // A watch-only set refuses no one, the person publishing it included.
        foreach ($kept['watchOnly'] ? [] : $this->publishers($input) as [$address, $country, $agent]) {
            if ($this->refuses($kept, $address, $country, $agent)) {
                throw ValidationException::withMessages(['rules' => __('These rules would refuse :address, which is publishing them.', ['address' => $address])]);
            }
        }

        return $kept;
    }

    /**
     * Whether the plugin's manifest declares this route, as one a pass may
     * come from: an unconditional GET route under its own /<code>/.
     */
    private function declares(string $code, string $id): bool
    {
        foreach ($this->plugins->all() as $plugin) {
            if ($plugin->code === $code && $plugin->manifest !== null) {
                return GateCompiler::passPrefix($plugin->manifest, $id) !== null;
            }
        }

        return false;
    }

    /**
     * Where the rules are published from: the request's address, country and
     * browser, and the address and browser of each session the publishing
     * person is signed in with now.
     *
     * @return list<array{0: string, 1: string|null, 2: string}>
     */
    private function publishers(PublishGateRulesInput $input): array
    {
        $publishers = $input->address === null ? [] : [[$input->address, $input->country, $input->agent]];

        if ($input->actorId() === null || config('session.driver') !== 'database' || ! ctype_digit($input->actorId())) {
            return $publishers;
        }

        $sessions = DB::table((string) config('session.table', 'sessions'))
            ->where('user_id', (int) $input->actorId())
            ->where('last_activity', '>=', Date::now()->getTimestamp() - 60 * (int) config('session.lifetime', 120))
            ->get(['ip_address', 'user_agent']);

        foreach ($sessions as $session) {
            if (is_string($session->ip_address) && $session->ip_address !== '') {
                $publishers[] = [$session->ip_address, null, (string) $session->user_agent];
            }
        }

        return $publishers;
    }

    /**
     * Whether the kept rules, rate aside, refuse this address on a page of
     * any scope they cover.
     *
     * @param  array<string, mixed>  $kept
     */
    private function refuses(array $kept, string $address, ?string $country, string $agent): bool
    {
        $bytes = AddressRanges::bytes($address);

        if ($bytes === null || RequestGate::alwaysPasses($bytes)) {
            return false;
        }

        $set = GateRuleSets::compile($kept, null);
        $family = strlen($bytes) === 4 ? '4' : '6';

        if (AddressRanges::has($bytes, $set['allow'.$family])) {
            return false;
        }

        foreach (self::PATHS as $path) {
            if (isset($set['scopes'][GatePaths::scope($path)]) && RequestGate::refused($set, $bytes, $family, $country, strtolower($agent), $path)) {
                return true;
            }
        }

        return false;
    }
}

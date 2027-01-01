<?php

/**
 * Finishes an updated plugin in a process that runs its new version (issue
 * 1373): keeps the agreement given while the installer waited, as the person
 * who gave it, or runs its waiting database changes, as the person who asked.
 * The installer kept the yes already, as the new version began
 * (KeepAgreedAccess, issue 2040); this does the rest of enabling. Only the
 * operator. Done once: what is refused is logged, the yes goes back, and the
 * plugin's row says why, where its own button deals with it.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations;

use App\Domain\Extensions\ExtensionAction;
use App\Domain\Extensions\ExtensionKind;
use App\Domain\Extensions\Operations\Input\KeepAgreedAccessInput;
use App\Domain\Extensions\Operations\Input\SettleExtensionRequestInput;
use App\Domain\Extensions\RequestStatus;
use App\Domain\Extensions\Sources\ExtensionRequest;
use App\Domain\Plugins\Consent;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Operations\Input\MigratePluginInput;
use App\Domain\Plugins\Operations\MigratePlugin;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\Operator;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;
use Throwable;

final class SettleExtensionRequest extends BaseOperation
{
    /** The key of the request's report that says why the yes couldn't be kept. */
    private const string REFUSED = 'refused';

    public function __construct(private readonly PluginRegistry $registry) {}

    protected function authorize(OperationInput $input): void
    {
        if ($input->actorId() !== null || ! Operator::isPresent()) {
            throw new AuthorizationException('Only the operator settles a finished request.');
        }
    }

    protected function validate(OperationInput $input): void {}

    /** Whether it carried something out. */
    protected function perform(OperationInput $input): bool
    {
        /** @var SettleExtensionRequestInput $input */
        $row = DB::table('extension_requests')->where('id', $input->requestId)->lockForUpdate()->first();

        if ($row === null || $row->settled_at !== null || $row->status !== RequestStatus::Done->value) {
            return false;
        }

        DB::table('extension_requests')->where('id', $input->requestId)->update(['settled_at' => CarbonImmutable::now()]);
        $request = ExtensionRequest::fromRow($row);

        if ($request->action !== ExtensionAction::Update || $request->kind !== ExtensionKind::Plugin || $request->package === null) {
            return false;
        }

        try {
            // Its own savepoint, so a refusal undoes only what it began.
            return DB::transaction(fn (): bool => $this->settle($request, $request->package));
        } catch (Throwable $refused) {
            report($refused);
            $this->takeBack($request, $refused);

            return false;
        }
    }

    /** The yes goes back to what it was, so the plugin waits for one, and why is kept for its row. */
    private function takeBack(ExtensionRequest $request, Throwable $refused): void
    {
        if (app(KeepAgreedAccess::class)->execute(new KeepAgreedAccessInput($request, null)) !== true) {
            return;
        }

        $why = $refused instanceof ValidationException ? $refused->getMessage() : __('Teme couldn’t finish the update; the server’s log has the details.');
        DB::table('extension_requests')->where('id', $request->id)->update(['report' => json_encode([...$request->report, self::REFUSED => $why], JSON_THROW_ON_ERROR)]);
    }

    /** Why the yes to this version of the plugin couldn't be kept, or null when nothing refused it. */
    public static function refusal(string $package, string $version): ?string
    {
        $row = DB::table('extension_requests')->where('package', $package)->where('kind', ExtensionKind::Plugin->value)->where('status', RequestStatus::Done->value)->orderByDesc('finished_at')->first();
        $request = $row === null ? null : ExtensionRequest::fromRow($row);
        $why = $request->report[self::REFUSED] ?? null;

        return is_string($why) && ($request->agreed['access']['version'] ?? null) === $version ? $why : null;
    }

    private function settle(ExtensionRequest $request, string $package): bool
    {
        $record = PluginRecord::query()->where('name', $package)->where('state', PluginRecord::ENABLED)->first();
        $manifest = $this->registry->find($package)?->manifest;

        if ($record === null || $manifest === null) {
            return false;
        }

        $agreed = $request->agreed['access'] ?? null;

        if (isset($record->consent['before']) || ! Consent::covers($record->consent, $manifest)) {
            // Only what was read and agreed to: EnablePlugin refuses anything else.
            if (! is_array($agreed) || $request->agreedBy === null) {
                return false;
            }

            app(EnablePlugin::class)->execute(new EnablePluginInput(
                name: $package,
                version: (string) ($agreed['version'] ?? ''),
                capabilities: self::strings($agreed['capabilities'] ?? []),
                hosts: self::strings($agreed['hosts'] ?? []),
                hooks: self::strings($agreed['hooks'] ?? []),
                actorId: (string) $request->agreedBy,
            ));

            return true;
        }

        app(MigratePlugin::class)->execute(new MigratePluginInput($package, $request->requestedBy === null ? null : (string) $request->requestedBy));

        return true;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $values): array
    {
        return is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
    }
}

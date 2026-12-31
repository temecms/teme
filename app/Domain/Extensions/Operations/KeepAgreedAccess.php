<?php

/**
 * Keeps with a plugin what a person agreed to for its new version, just
 * before the installer puts that version in use, so one yes counts from its
 * first moment and nobody is asked again (issue 2040). What was agreed before
 * stays beside it, under `before`: the old version goes on until the switch,
 * a switch that fails takes the yes back, and SettleExtensionRequest does the
 * rest of enabling from it. Only the operator, and only exactly what was read
 * and agreed to. It runs none of the plugin's code, as the installer may not.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations;

use App\Domain\Extensions\ExtensionAction;
use App\Domain\Extensions\ExtensionKind;
use App\Domain\Extensions\Operations\Input\KeepAgreedAccessInput;
use App\Domain\Extensions\Sources\ExtensionRequest;
use App\Domain\Plugins\Consent;
use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\Operator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Operations\OperationInput;

final class KeepAgreedAccess extends BaseOperation
{
    public function __construct(private readonly PluginRecords $records) {}

    protected function authorize(OperationInput $input): void
    {
        if (! Operator::isPresent()) {
            throw new AuthorizationException('Only the installer, as the operator, keeps what was agreed to.');
        }
    }

    protected function validate(OperationInput $input): void {}

    /** Whether the plugin's agreement changed. */
    protected function perform(OperationInput $input): bool
    {
        /** @var KeepAgreedAccessInput $input */
        $request = $input->request;
        $agreed = $request->agreed['access'] ?? null;

        // Someone agreed to it, by name, for this plugin's update.
        if ($request->action !== ExtensionAction::Update || $request->kind !== ExtensionKind::Plugin || $request->package === null || $request->agreedBy === null || ! is_array($agreed)) {
            return false;
        }

        $record = PluginRecord::query()->where('name', $request->package)->where('state', PluginRecord::ENABLED)->lockForUpdate()->first();

        if ($record === null) {
            return false;
        }

        $before = $record->consent['before'] ?? null;

        if ($input->manifest === null) {
            if (! is_array($before)) {
                return false;
            }

            $record->fill(['consent' => $before])->save();
        } else {
            if (! self::same($agreed, $input->manifest) || Consent::covers($record->consent, $input->manifest)) {
                return false;
            }

            $before = is_array($before) ? $before : $record->consent;
            $record->fill(['consent' => [...Consent::widened($before, $input->manifest), 'before' => $before]])->save();
        }

        DB::afterCommit(fn () => $this->records->changed());

        return true;
    }

    /**
     * Whether this version asks exactly what was read and agreed to.
     *
     * @param  array<array-key, mixed>  $agreed
     */
    private static function same(array $agreed, Manifest $manifest): bool
    {
        $sorted = function (mixed $values): array {
            $values = is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
            sort($values);

            return $values;
        };

        return ($agreed['version'] ?? null) === $manifest->version()
            && $sorted($agreed['capabilities'] ?? []) === $sorted($manifest->capabilities())
            && $sorted($agreed['hosts'] ?? []) === $sorted($manifest->hosts())
            && $sorted($agreed['hooks'] ?? []) === $sorted($manifest->hooks());
    }

    /** What the release's copy of the plugin asks for, or null when it has none. */
    public static function manifestIn(string $release, ExtensionRequest $request): ?Manifest
    {
        $file = "{$release}/vendor/{$request->package}/teme-plugin.json";
        $raw = $request->package === null || ! is_file($file) ? null : json_decode((string) file_get_contents($file), true);

        return is_array($raw) ? new Manifest($raw) : null;
    }
}

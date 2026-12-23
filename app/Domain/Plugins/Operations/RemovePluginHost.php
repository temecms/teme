<?php

/**
 * Takes back the yes to a host people named in a plugin's records (issue
 * 469), for someone who manages plugins. Asks for no password: the plugin
 * only reaches less.
 *
 * @package Teme
 * @since   2.9.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\Input\RemovePluginHostInput;
use App\Domain\Plugins\PluginAccess;
use App\Domain\Plugins\PluginSentences;
use App\Domain\Plugins\RecordHosts;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class RemovePluginHost extends BaseOperation
{
    public function __construct(private readonly RecordHosts $hosts) {}

    protected function authorize(OperationInput $input): void
    {
        $actorId = $input->actorId();

        if ($actorId === null || app(Actors::class)->find($actorId)?->can(PluginAccess::MANAGE) !== true) {
            throw new AuthorizationException;
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var RemovePluginHostInput $input */
        $consent = PluginRecord::query()->where('name', $input->name)->first()->consent ?? [];

        if (! in_array($input->host, RecordHosts::agreed($consent), true)) {
            throw ValidationException::withMessages(['host' => [app(PluginSentences::class)->coreOnly(fn (): string => __('No one has agreed to :host for this plugin.', ['host' => $input->host]))]]);
        }
    }

    protected function perform(OperationInput $input): null
    {
        /** @var RemovePluginHostInput $input */
        $this->hosts->remove($input->name, $input->host);

        return null;
    }
}

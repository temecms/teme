<?php

/**
 * Puts the parts plugins add to one place of the admin in a new order, for
 * everyone (issue 1362). A person who holds plugins.manage, or the operator.
 * Refused for a place parts can't share, and for a part that isn't there. The
 * parts given change places among themselves; the rest, and those of a plugin
 * that is turned off, stay where they were. No public page draws these, so
 * none is purged. Returns the place's whole order.
 *
 * @package Teme
 * @since   2.14.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Plugins\Operations\Concerns\AuthorizesPluginChanges;
use App\Domain\Plugins\Operations\Input\OrderPluginPartsInput;
use App\Domain\Plugins\Pages\PartOrder;
use App\Domain\Plugins\Pages\PluginPageEntries;
use App\Domain\Support\Operations\BaseOperation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class OrderPluginParts extends BaseOperation
{
    use AuthorizesPluginChanges;

    public function __construct(private readonly PartOrder $order, private readonly PluginPageEntries $entries) {}

    protected function validate(OperationInput $input): void
    {
        /** @var OrderPluginPartsInput $input */
        $there = isset(PartOrder::places()[$input->place]) ? $this->entries->partsAt($input->place) : [];

        if ($input->parts === [] || count(array_unique($input->parts)) !== count($input->parts) || array_diff($input->parts, $there) !== []) {
            throw ValidationException::withMessages(['parts' => [__('What plugins add here has changed. Look again, then move it.')]]);
        }
    }

    /**
     * @return list<string>
     */
    protected function perform(OperationInput $input): array
    {
        /** @var OrderPluginPartsInput $input */
        // Made first and then locked, so two people's moves follow one another.
        DB::table('plugin_part_orders')->insertOrIgnore(['place' => $input->place, 'parts' => '[]', 'ordered_at' => CarbonImmutable::now()]);
        DB::table('plugin_part_orders')->where('place', $input->place)->lockForUpdate()->first();

        $order = array_values(array_unique([...$this->order->saved($input->place), ...$this->entries->partsAt($input->place)]));
        $next = $input->parts;

        foreach ($order as $index => $part) {
            if (in_array($part, $input->parts, true)) {
                $order[$index] = array_shift($next);
            }
        }

        DB::table('plugin_part_orders')->where('place', $input->place)->update([
            'parts' => json_encode($order, JSON_THROW_ON_ERROR),
            'ordered_by' => $input->actorId === null ? null : (int) $input->actorId,
            'ordered_at' => CarbonImmutable::now(),
        ]);

        return $order;
    }
}

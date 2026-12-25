<?php

/**
 * Manage › Plugins › Provider choices (docs/guides/developers/plugins/provider-slots.md):
 * the screen where an administrator picks which enabled plugin fills each
 * provider slot, or none, and what comes first where plugins' parts share a
 * place. Each change goes through ChooseSlotProvider or OrderPluginParts.
 *
 * @package Teme
 * @since   1.8.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin;

use App\Domain\Figures\Operations\Input\SyncFiguresInput;
use App\Domain\Figures\Operations\SyncFigures;
use App\Domain\Plugins\Operations\ChooseSlotProvider;
use App\Domain\Plugins\Operations\Input\ChooseSlotProviderInput;
use App\Domain\Plugins\Operations\Input\OrderPluginPartsInput;
use App\Domain\Plugins\Operations\OrderPluginParts;
use App\Domain\Plugins\Pages\PluginPageEntries;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Slots\PluginSlots;
use App\Domain\Plugins\Slots\ScreenSlots;
use App\Domain\Plugins\Slots\SlotProviders;
use App\Domain\Search\Operations\Input\ReindexSearchEngineInput;
use App\Domain\Search\Operations\ReindexSearchEngine;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class PluginSlotsController extends Controller
{
    /**
     * Every fillable slot, with the plugins that can fill it and the one chosen now.
     */
    public function index(SlotProviders $providers, PluginRegistry $registry, ScreenSlots $screens, PluginPageEntries $entries): Response
    {
        $slots = [];

        foreach (PluginSlots::all() as $id => $slot) {
            if ($slot['contract'] === null) {
                continue;
            }

            $names = $providers->providers($id);

            $slots[] = [
                'id' => $id,
                'label' => __($slot['label']),
                'chosen' => $providers->chosenFor($id),
                'notice' => $providers->noticeFor($id),
                'providers' => $names->map(fn (string $name): array => [
                    'name' => $name,
                    'label' => $registry->find($name)?->manifest?->label() ?? $name,
                ])->values()->all(),
            ];
        }

        return Inertia::render('plugins/slots', [
            'screens' => array_map(fn (string $screen, string $label): array => [
                'id' => ScreenSlots::PREFIX.$screen,
                'label' => $label,
                'chosen' => $screens->chosenFor($screen),
                'notice' => $providers->noticeFor(ScreenSlots::PREFIX.$screen),
                'providers' => array_map(fn (string $name, string $plugin): array => ['name' => $name, 'label' => $plugin], array_keys($screens->offers($screen)), array_values($screens->offers($screen))),
            ], array_keys($screens->screens()), array_values($screens->screens())),
            'slots' => $slots,
            'orders' => $entries->shared(),
        ]);
    }

    /**
     * Puts the parts of one place in a new order, from here or from the screen they are on, and stays there.
     */
    public function order(Request $request, OrderPluginParts $order): RedirectResponse
    {
        $given = $request->validate([
            'place' => ['required', 'string', 'max:40'],
            'parts' => ['required', 'array', 'list', 'max:500'],
            'parts.*' => ['string', 'max:100'],
            'before' => ['sometimes', 'array', 'list', 'max:500'],
            'before.*' => ['string', 'max:100'],
        ]);

        try {
            $order->execute(new OrderPluginPartsInput($given['place'], $given['parts'], (string) $request->user()?->getAuthIdentifier()));
        } catch (ValidationException $refused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

            return back();
        }

        $toast = ['type' => 'success', 'message' => isset($given['before']) ? __('Order saved for everyone.') : __('Undone.')];

        if (isset($given['before'])) {
            $toast['undo'] = ['href' => route('plugins.slots.order', [], false), 'data' => ['place' => $given['place'], 'parts' => $given['before']]];
        }

        Inertia::flash('toast', $toast);

        return back();
    }

    /**
     * Asks the chosen search engine to take every published item again.
     */
    public function reindex(Request $request, ReindexSearchEngine $reindex): RedirectResponse
    {
        try {
            $reindex->execute(new ReindexSearchEngineInput(
                actorId: $request->user()?->getAuthIdentifier() === null ? null : (string) $request->user()->getAuthIdentifier(),
            ));
        } catch (ValidationException $refused) {
            return $this->refused($refused);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The search engine is being sent every published item.')]);

        return to_route('plugins.slots');
    }

    /**
     * Asks the figures source for the last days' numbers now, from Home's Try again, and goes back to Home.
     */
    public function syncFigures(Request $request, SyncFigures $sync): RedirectResponse
    {
        $result = $sync->execute(new SyncFiguresInput(actorId: (string) $request->user()?->getAuthIdentifier()));

        Inertia::flash('toast', $result === null || $result['failed']
            ? ['type' => 'error', 'message' => __('The figures source didn’t answer.')]
            : ['type' => 'success', 'message' => __('The figures are up to date.')]);

        return to_route('dashboard');
    }

    /**
     * Chooses the plugin for a slot, or none (an empty plugin), through ChooseSlotProvider.
     */
    public function choose(Request $request, string $slot, ChooseSlotProvider $choose): RedirectResponse
    {
        $plugin = $request->input('plugin');

        try {
            $choose->execute(new ChooseSlotProviderInput(
                slot: $slot,
                plugin: is_string($plugin) && $plugin !== '' ? $plugin : null,
                actorId: $request->user()?->getAuthIdentifier() === null ? null : (string) $request->user()->getAuthIdentifier(),
            ));
        } catch (ValidationException $refused) {
            return $this->refused($refused);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        // From the screen itself, which is then drawn by whoever was chosen.
        return $request->boolean('stay') ? back() : to_route('plugins.slots');
    }

    /**
     * Goes back to the screen with the first refusal as an error toast.
     */
    private function refused(ValidationException $refused): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

        return to_route('plugins.slots');
    }
}

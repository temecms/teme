<?php

/**
 * Settings › AI's Meaning section's buttons (issue 948): Start, Pause, and
 * the switch's off, each through its own Operation. Start and off ask for
 * the password in place, as the page's Save does.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Settings;

use App\Domain\Ai\AiAvailability;
use App\Domain\Meaning\Operations\Input\MeaningActorInput;
use App\Domain\Meaning\Operations\Input\StartMeaningInput;
use App\Domain\Meaning\Operations\Input\SwitchMeaningOffInput;
use App\Domain\Meaning\Operations\PauseMeaning;
use App\Domain\Meaning\Operations\StartMeaning;
use App\Domain\Meaning\Operations\SwitchMeaningOff;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Turns each button into its Operation's input; changes nothing itself.
 */
final class MeaningController extends Controller
{
    public function start(Request $request, StartMeaning $start, AiAvailability $availability): RedirectResponse
    {
        abort_unless($availability->enabled(), 403);

        $start->execute(new StartMeaningInput((string) $request->input('model', ''), (string) $request->user()?->getAuthIdentifier()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Started. It carries on in the background.')]);

        return to_route('settings.ai');
    }

    public function pause(Request $request, PauseMeaning $pause, AiAvailability $availability): RedirectResponse
    {
        abort_unless($availability->enabled(), 403);

        $pause->execute(new MeaningActorInput((string) $request->user()?->getAuthIdentifier()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Paused. What is done is kept.')]);

        return to_route('settings.ai');
    }

    public function off(Request $request, SwitchMeaningOff $off, AiAvailability $availability): RedirectResponse
    {
        abort_unless($availability->enabled(), 403);

        $request->validate(['keep' => ['required', 'boolean']]);
        $keep = $request->boolean('keep');

        $off->execute(new SwitchMeaningOffInput($keep, (string) $request->user()?->getAuthIdentifier()));

        Inertia::flash('toast', ['type' => 'success', 'message' => $keep
            ? __('Switched off. What Teme learned is kept.')
            : __('Switched off. What Teme learned is removed.')]);

        return to_route('settings.ai');
    }
}

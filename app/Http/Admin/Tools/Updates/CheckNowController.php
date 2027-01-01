<?php

/**
 * Check now on Tools › Updates (issue 1920): asks the scheduler to look at Teme's releases within the minute.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Tools\Updates;

use App\Domain\Updates\Operations\AskForReleaseCheck;
use App\Domain\Updates\Operations\Input\AskForReleaseCheckInput;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class CheckNowController extends Controller
{
    public function __invoke(Request $request, AskForReleaseCheck $ask): RedirectResponse
    {
        try {
            $ask->execute(new AskForReleaseCheckInput((string) $request->user()?->getAuthIdentifier()));
        } catch (ValidationException $refused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);
        }

        return to_route('tools.updates.index');
    }
}

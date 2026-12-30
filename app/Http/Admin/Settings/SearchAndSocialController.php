<?php

/**
 * Settings › Search and social (I-874): a screen of its own, drawn from the
 * group's sections, and saved by SaveSearchAndSocial, its values and the
 * home page's words in every language at once; it changes nothing itself.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Settings;

use App\Domain\Seo\Operations\Input\SaveSearchAndSocialInput;
use App\Domain\Seo\Operations\SaveSearchAndSocial;
use App\Domain\Seo\Queries\SearchAndSocialScreen;
use App\Domain\Seo\WholeSite;
use App\Domain\Settings\Exceptions\StaleSettingsException;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class SearchAndSocialController extends Controller
{
    public function show(Request $request, SearchAndSocialScreen $screen): Response
    {
        $user = $request->user();
        abort_if($user === null, 403);

        return Inertia::render('settings/search-and-social', $screen->data($user));
    }

    public function update(Request $request, SaveSearchAndSocial $save): RedirectResponse
    {
        /** @var array<string, mixed> $values */
        $values = (array) $request->input('values', []);
        $words = [];
        $wasDiscouraged = WholeSite::discouraged();

        // The home page's words in the other languages, as SettingsController::words() reads a group's.
        foreach ((array) $request->input('words', []) as $language => $own) {
            if (is_string($language) && is_array($own)) {
                $words[$language] = array_map(fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '', $own);
            }
        }

        try {
            $save->execute(new SaveSearchAndSocialInput($values, $words, $request->integer('expected_version'), (string) $request->user()?->getAuthIdentifier()));
        } catch (StaleSettingsException) {
            throw ValidationException::withMessages([
                'expected_version' => __('These settings were changed by someone else while you had them open. Reload the page and try again.'),
            ]);
        }

        // Read again: the change has committed and the group's cache is forgotten.
        $discouraged = WholeSite::discouraged();

        Inertia::flash('toast', ['type' => 'success', 'message' => match (true) {
            $discouraged === $wasDiscouraged => __('Search and social settings saved.'),
            $discouraged => __('Search and social settings saved. Search engines are asked to stay away from every page, and the sitemap is off.'),
            default => __('Search and social settings saved. Search engines may list the site again, and the sitemap is back.'),
        }]);

        return to_route('settings.seo');
    }
}

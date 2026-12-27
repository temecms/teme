<?php

/**
 * Allows, refuses and removes the outside websites a plugin's markup may
 * load from (issue 872), from the line under a plugin's code field or from
 * its "What it may do" (issue 1879); each through its Operation, which asks
 * who may change site code, and for the password to allow one.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Settings;

use App\Domain\Site\Insertions\Operations\AllowPluginWebsite;
use App\Domain\Site\Insertions\Operations\Input\AllowPluginWebsiteInput;
use App\Domain\Site\Insertions\Operations\Input\RefusePluginWebsiteInput;
use App\Domain\Site\Insertions\Operations\Input\RemovePluginWebsiteInput;
use App\Domain\Site\Insertions\Operations\RefusePluginWebsite;
use App\Domain\Site\Insertions\Operations\RemovePluginWebsite;
use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * The websites for ads and plugins: each decision answered on the page it
 * was made from, in a toast.
 */
final class PluginWebsitesController extends Controller
{
    public function allow(Request $request, AllowPluginWebsite $allow): RedirectResponse
    {
        $place = $request->input('place');

        try {
            /** @var array{host: string, changed: bool} $result */
            $result = $allow->execute(new AllowPluginWebsiteInput(
                (string) $request->input('plugin'),
                (string) $request->input('kind'),
                (string) $request->input('host'),
                (string) $request->user()?->getAuthIdentifier(),
                is_string($place) && $place !== '' ? $place : null,
            ));
        } catch (ValidationException $refused) {
            // Said in a toast: the box sits inside another form, whose fields' errors this must not take the place of.
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

            return back();
        }

        return self::told($result['changed']
            ? __('Allowed. Pages that show the ad may load from :host now.', ['host' => $result['host']])
            : __(':host was already allowed.', ['host' => $result['host']]));
    }

    public function refuse(Request $request, RefusePluginWebsite $refuse, string $website): RedirectResponse
    {
        return self::decided(
            fn (): array => $refuse->execute(new RefusePluginWebsiteInput($website, (string) $request->user()?->getAuthIdentifier())),
            'Refused. Pages don’t load from :host.',
        );
    }

    public function remove(Request $request, RemovePluginWebsite $remove, string $website): RedirectResponse
    {
        return self::decided(
            fn (): array => $remove->execute(new RemovePluginWebsiteInput($website, (string) $request->user()?->getAuthIdentifier())),
            'Removed. Pages no longer load from :host.',
        );
    }

    /**
     * A decision on a website, said in a toast; one refused because someone
     * else decided first is said as an error.
     *
     * @param  Closure(): array{host: string, kind: string, plugin: string}  $decide
     */
    private static function decided(Closure $decide, string $message): RedirectResponse
    {
        try {
            $result = $decide();
        } catch (ValidationException $refused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

            return back();
        }

        return self::told(__($message, ['host' => $result['host']]));
    }

    private static function told(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}

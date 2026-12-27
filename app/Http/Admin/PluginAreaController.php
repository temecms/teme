<?php

/**
 * A plugin's own area (docs/plans/plugin-sockets-2.md, A6): its pages, each
 * block's data deferred so one slow block never holds the page, a record's
 * form, and the writes, each through its Operation as the signed-in person.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin;

use App\Domain\Extensions\PackagePictures;
use App\Domain\Plugins\Area\AreaContexts;
use App\Domain\Plugins\Area\AreaParts;
use App\Domain\Plugins\Area\AreaPeriods;
use App\Domain\Plugins\Area\AreaPlugin;
use App\Domain\Plugins\Area\AreaReads;
use App\Domain\Plugins\Area\AreaWords;
use App\Domain\Plugins\Area\CodeScripts;
use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\Area\RowActionWords;
use App\Domain\Plugins\FoundPlugin;
use App\Domain\Plugins\Lists\PluginActions;
use App\Domain\Plugins\Operations\ActOnPluginRecords;
use App\Domain\Plugins\Operations\Input\ActOnPluginRecordsInput;
use App\Domain\Plugins\Operations\Input\PressPartButtonInput;
use App\Domain\Plugins\Operations\Input\RunPluginActionInput;
use App\Domain\Plugins\Operations\Input\SavePluginRecordInput;
use App\Domain\Plugins\Operations\PressPartButton;
use App\Domain\Plugins\Operations\RunPluginAction;
use App\Domain\Plugins\Operations\SavePluginRecord;
use App\Domain\Plugins\Pages\PluginHomes;
use App\Domain\Plugins\PluginAccess;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Queries\PluginAreaScreen;
use App\Domain\Plugins\Queries\PluginRecordForm;
use App\Domain\Plugins\Queries\PluginSettingsScreen;
use App\Domain\Plugins\RecordHosts;
use App\Domain\Site\Insertions\Operations\DecidePluginCode;
use App\Domain\Site\Insertions\Operations\Input\DecidePluginCodeInput;
use App\Domain\Site\Insertions\Scripts\PluginScript;
use App\Domain\Site\Insertions\Scripts\ScriptRequests;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Domain\SiteCode\SiteCode;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Teme\Contracts\Admin\AreaPeriod;
use Teme\Contracts\Admin\FieldAnswer;
use Teme\Contracts\Admin\HasAreaCounts;
use Teme\Contracts\Settings\SettingsReader;

final class PluginAreaController extends Controller
{
    /**
     * The plugin's one page (issue 1758), at its area's page. A plugin whose
     * area this person can't open, or with none, opens on its first tab.
     */
    public function show(Request $request, string $code, PluginAreaScreen $screen, PluginHomes $homes, ?string $page = null): Response|RedirectResponse
    {
        $user = $request->user();

        abort_if($user === null, 403);

        $home = $homes->find($code, $user);

        // Its new version runs once somebody agrees to what it asks: Plugins says so, with the button (issue 1859).
        if (app(PluginAreas::class)->awaitsConsent($code) && ($home !== null || $screen->plugin($code, $user) !== null)) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __(':plugin’s new version asks for more access. It opens again once someone who manages plugins agrees.', ['plugin' => app(PluginAreas::class)->find($code)->label ?? $code])]);

            return redirect()->route('plugins.index');
        }

        if ($page === null && $home !== null && ! $home['tabs'][0]['area']) {
            return redirect($home['tabs'][0]['href']);
        }

        $plugin = $this->plugin($request, $code, $screen);
        $frame = $screen->frame($plugin, $page);

        abort_if($frame === null, 404);

        $personId = (string) $user->getAuthIdentifier();
        // A page the plugin draws from parts holds only the blocks it placed; one block asking again needs no parts.
        $parts = ($plugin->area->page($frame['current']['id'])['drawn'] ?? false) && ! $request->hasHeader('X-Inertia-Partial-Data')
            ? app(AreaParts::class)->for($plugin, $frame['current']['id'], $user, AreaContexts::for($code, $personId))
            : null;

        if ($parts !== null) {
            $frame['blocks'] = array_values(array_filter($frame['blocks'], fn (array $block): bool => in_array($block['id'], $parts['blocks'], true)));
        }

        $periodId = $request->query('period');
        $periodId = is_string($periodId) ? $periodId : null;
        [$from, $to] = $this->customRange($request, $periodId);
        $compares = $screen->compares($personId);
        // Nothing on a page the plugin draws may follow a period; then there is none to choose.
        $period = $parts !== null && ! array_any($frame['blocks'], fn (array $block): bool => PluginAreaScreen::followsPeriod($block))
            ? null
            : $screen->period($plugin, $frame['current']['id'], $personId, $periodId, $from, $to, $compares);
        $asks = PluginAreaScreen::asks($frame['blocks'], $request->query('t'));
        $data = [];

        foreach ($frame['blocks'] as $block) {
            $id = (string) $block['id'];

            if (in_array($block['type'], ['figures', 'chart', 'table'], true)) {
                $ask = $asks[$id] ?? [];
                // Each block in a group of its own, so each loads on its own (A6).
                $data["block_{$id}"] = Inertia::defer(fn (): ?array => $screen->data($plugin, $frame['current']['id'], $id, $personId, $ask, $period['id'] ?? null, $from, $to, $compares), "block_{$id}");
            }
        }

        $noun = $this->waitingNoun($plugin, $frame['blocks']);
        $listPage = collect($frame['blocks'])->contains(fn (array $block): bool => ($block['type'] ?? null) === 'table');
        $hasCounts = $plugin->data instanceof HasAreaCounts;

        return Inertia::render('plugins/area', [
            ...$frame,
            // Every tab of the plugin's page: the area's, then its own pages, shortcuts and settings.
            'tabs' => $homes->frame($code, $user, $frame['current']['id'])['tabs'] ?? $frame['tabs'],
            ...($parts === null ? [] : ['parts' => ['list' => $parts['parts'], 'failed' => $parts['failed']]]),
            'asks' => $asks,
            'period' => $period,
            'counts' => $hasCounts
                ? Inertia::defer(fn (): ?array => $screen->counts($plugin, $personId), 'counts')
                : null,
            'waitingScripts' => $listPage ? ScriptRequests::waiting($plugin->code) : 0,
            'waitingNoun' => $noun['singular'],
            'waitingNouns' => $noun['plural'],
            'reviewScripts' => $user->can(SiteCode::ABILITY) && $user->can(PluginAccess::MANAGE)
                ? route('plugins.index', ['may' => $plugin->code], false)
                : null,
            ...$data,
        ]);
    }

    /**
     * The icon the plugin declares, served to whoever may open its page. An
     * SVG is sent so that, opened on its own, it can run and fetch nothing.
     */
    public function icon(Request $request, string $code, PluginHomes $homes, PluginRegistry $registry): BinaryFileResponse
    {
        $user = $request->user();

        abort_if($user === null || $homes->find($code, $user) === null, 403);

        $found = array_find($registry->all(), fn (FoundPlugin $plugin): bool => $plugin->code === $code);
        $icon = $found?->manifest === null ? null : PackagePictures::find($found->path, $found->manifest->icon());

        if ($icon === null) {
            abort(404);
        }

        return response()->file($icon['path'], PackagePictures::headers($icon['type']));
    }

    /**
     * A plugin's settings, the last tab of its page, for whoever may manage
     * plugins or see settings.
     */
    public function settings(Request $request, string $code, PluginHomes $homes, PluginSettingsScreen $settings, PluginAreas $areas): Response
    {
        $user = $request->user();

        abort_if($user === null || ! $areas->hasSettingsTab($code), 404);
        abort_unless($settings->maySee($user), 403);

        $props = $settings->for($code, $user, $request);
        $frame = $homes->frame($code, $user, PluginHomes::SETTINGS);

        abort_if($props === null || $frame === null, 404);

        return Inertia::render('plugins/settings', [
            ...$frame,
            ...$props,
            // Keep the frame's plugin object; settings props must not replace it.
            'plugin' => $frame['plugin'],
        ]);
    }

    /**
     * What a plugin points to beside its own pages: another site, or its
     * settings as a file.
     *
     * @since 4.0.0
     */
    public function shortcuts(Request $request, string $code, PluginHomes $homes): Response
    {
        $user = $request->user();
        $home = $user === null ? null : $homes->find($code, $user);
        $frame = $user === null ? null : $homes->frame($code, $user, PluginHomes::SHORTCUTS);

        abort_if($home === null || $frame === null, 404);

        return Inertia::render('plugins/shortcuts', [...$frame, 'shortcuts' => $home['shortcuts']]);
    }

    /**
     * A button on a page the plugin draws from parts; the page then asks for its parts again (issue 1787).
     *
     * @since 4.3.0
     */
    public function press(Request $request, string $code, string $page, PressPartButton $press): RedirectResponse
    {
        try {
            /** @var FieldAnswer $answer */
            $answer = $press->execute(new PressPartButtonInput($code, $page, $request->string('action')->toString(), $request->string('value')->toString(), (string) $request->user()?->getAuthIdentifier()));
        } catch (ValidationException $refused) {
            $answer = FieldAnswer::bad((string) collect($refused->errors())->flatten()->first());
        }

        if ($answer->text !== '') {
            Inertia::flash('toast', ['type' => $answer->good ? 'success' : 'error', 'message' => $answer->text]);
        }

        return to_route('plugins.area.show', [$code, $page]);
    }

    public function create(Request $request, string $code, string $record, PluginAreaScreen $screen, PluginRecordForm $form): Response
    {
        return $this->form($request, $code, $record, null, $screen, $form);
    }

    public function edit(Request $request, string $code, string $record, string $id, PluginAreaScreen $screen, PluginRecordForm $form): Response
    {
        return $this->form($request, $code, $record, $id, $screen, $form);
    }

    public function save(Request $request, string $code, string $record, SavePluginRecord $save, PluginAreas $areas, ?string $id = null): RedirectResponse
    {
        // A record no table offers to add can't be started from its address either.
        abort_if($id === null && $areas->find($code)?->area->adds($record) === false, 404);

        /** @var array<array-key, mixed> $values */
        $values = (array) $request->input('values', []);

        $saved = $save->execute(new SavePluginRecordInput($code, $record, $id, $values, (string) $request->user()?->getAuthIdentifier(), approves: true));

        Inertia::flash('toast', ['type' => 'success', 'message' => self::savedWords($saved, $areas->find($code)->label ?? $code)]);

        // A key the save generated is shown once, on the form it leads to.
        if ($saved['generated'] !== []) {
            Inertia::flash('generatedSecrets', $saved['generated']);
        }

        return to_route('plugins.area.edit', ['code' => $code, 'record' => $record, 'id' => $saved['id']]);
    }

    public function act(Request $request, string $code, string $record, ActOnPluginRecords $act): RedirectResponse
    {
        $done = $act->execute(new ActOnPluginRecordsInput(
            code: $code,
            record: $record,
            action: $request->string('action')->toString(),
            ids: array_values((array) $request->input('ids', [])),
            confirmed: $request->boolean('confirmed'),
            actorId: (string) $request->user()?->getAuthIdentifier(),
        ));

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('Done for :count record.|Done for :count records.', $done['count'], ['count' => $done['count']])]);

        // A delete from the record's own form leaves for the page listing it.
        return $request->boolean('leave') ? redirect($this->listing($code, $record)) : back();
    }

    public function action(Request $request, string $code, string $action, PluginAreas $areas, PluginActions $actions, RunPluginAction $run, AreaReads $reads): RedirectResponse
    {
        $plugin = $areas->find($code);
        // The area's permission answers only for an action its own pages offer (A6).
        $offered = $plugin !== null && in_array($action, $plugin->area->offeredActions(), true);
        $recordId = $request->filled('record') ? $request->string('record')->toString() : null;
        $kind = $request->filled('kind') ? $request->string('kind')->toString() : null;
        $personId = (string) $request->user()?->getAuthIdentifier();

        try {
            $queued = $run->execute(new RunPluginActionInput(
                $code,
                $action,
                $personId,
                $offered ? $plugin->ability() : null,
                $recordId,
                $kind,
                $request->boolean('confirmed'),
                $request->filled('choice') ? $request->string('choice')->toString() : null,
            ));
        } catch (AuthorizationException|ValidationException $refused) {
            $message = $refused instanceof ValidationException ? (string) collect($refused->errors())->flatten()->first() : $refused->getMessage();
            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return back();
        }

        $label = $queued['label'];
        $name = $plugin !== null && $recordId !== null
            ? $this->recordTitle($plugin, $kind, $recordId, $personId, $reads)
            : null;

        if ($recordId !== null && $name !== null) {
            $declared = $actions->find($code, $action);
            $pluginName = $plugin->label;
            $toast = RowActionWords::fill(
                $declared['toast'] ?? RowActionWords::toast($label, null, static fn (string $english): string => $english),
                ['name' => $name, 'plugin' => $pluginName, 'action' => $label],
            );
        } else {
            $toast = __(':label queued.', ['label' => $label]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $toast]);

        return back();
    }

    /**
     * The record's title from the plugin's stored values, never the client's
     * posted name. Null when the kind or record is missing.
     */
    private function recordTitle(AreaPlugin $plugin, ?string $kind, string $recordId, string $personId, AreaReads $reads): ?string
    {
        $declared = is_string($kind) ? $plugin->area->record($kind) : null;

        if ($declared === null) {
            foreach ($plugin->area->records as $one) {
                if ($one['id'] !== '') {
                    $declared = $one;
                    $kind = $one['id'];
                    break;
                }
            }
        }

        if ($declared === null || $declared['titleField'] === '') {
            return null;
        }

        $failed = null;
        $values = $reads->values(
            $plugin,
            $kind,
            $recordId,
            $plugin->area->fields($kind),
            AreaContexts::for($plugin->code, $personId),
            $failed,
        );

        if (! is_array($values)) {
            return null;
        }

        $title = $values[$declared['titleField']] ?? null;

        return is_string($title) && $title !== '' ? mb_substr($title, 0, 200) : null;
    }

    /**
     * Approves or refuses what one code field waits for, where it was
     * written: its scripts and websites together (issue 1875). The operation
     * asks who may change site code, and for the password to approve, which
     * a form asking in place gets as a 423.
     */
    public function decideCode(Request $request, string $code, DecidePluginCode $decide): RedirectResponse
    {
        $given = $request->validate([
            'approve' => ['required', 'boolean'],
            'scripts' => ['array', 'max:'.PluginScript::MOST_WAITING],
            'scripts.*' => ['string', 'max:26'],
            'websites' => ['array', 'max:'.PluginWebsite::MOST_WAITING],
            'websites.*' => ['string', 'max:26'],
        ]);
        $approve = (bool) $given['approve'];

        try {
            $decide->execute(new DecidePluginCodeInput($code, $approve, array_values($given['scripts'] ?? []), array_values($given['websites'] ?? []), (string) $request->user()?->getAuthIdentifier()));
        } catch (AuthorizationException|ValidationException $refused) {
            $message = $refused instanceof ValidationException ? (string) collect($refused->errors())->flatten()->first() : __('You can’t decide on this site’s code.');
            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $approve ? __('Approved. It shows in full now.') : __('Refused. It stays blocked.')]);

        return back();
    }

    /**
     * What a save says it did: that it approved the scripts and websites it brought, and any host still to be agreed to.
     *
     * @param  array{waiting: list<string>, approved: array{scripts: int, websites: int}}  $saved
     */
    private static function savedWords(array $saved, string $plugin): string
    {
        ['scripts' => $scripts, 'websites' => $websites] = $saved['approved'];

        if ($saved['waiting'] !== []) {
            return __('Saved. :plugin can’t reach :hosts yet: it waits for someone who manages plugins to agree.', ['plugin' => $plugin, 'hosts' => implode(', ', $saved['waiting'])]);
        }

        return match (true) {
            $scripts > 0 && $websites > 0 => __('Saved. Its scripts and the websites it names are allowed.'),
            $scripts > 0 => __('Saved. Its scripts are allowed.'),
            $websites > 0 => __('Saved. The websites it names are allowed.'),
            default => __('Saved.'),
        };
    }

    private function form(Request $request, string $code, string $record, ?string $id, PluginAreaScreen $screen, PluginRecordForm $form): Response
    {
        $plugin = $this->plugin($request, $code, $screen);
        $user = $request->user();
        $personId = (string) $user?->getAuthIdentifier();
        $found = $form->find($plugin, $record, $id, $personId);

        abort_if($found === null || ($id === null && ! $plugin->area->adds($record)), 404);

        $frame = $user === null ? null : app(PluginHomes::class)->frame($code, $user, $plugin->area->listingPage($record)['id'] ?? $plugin->area->pages[0]['id'] ?? '');
        $manifest = app(PluginRegistry::class)->find($plugin->name)?->manifest;
        $header = $id === null ? null : $screen->header($plugin, $record, $id, $personId);
        $fields = CodeScripts::inArea($found['record']['label'], $plugin->area->fields($record), $found['values']);
        // A saved record of a kind with statistics gets its Statistics tab, each block deferred (issue 892).
        $statistics = $id === null ? null : $screen->recordFrame($plugin, $record);
        $period = null;
        $blocks = [];

        if ($statistics !== null) {
            $periodId = $request->query('period');
            $periodId = is_string($periodId) ? $periodId : null;
            [$from, $to] = $this->customRange($request, $periodId);
            $compares = $screen->compares($personId);
            $period = $screen->periodProps($plugin, $personId, $periodId, $from, $to, $compares);

            // The plugin is asked only once the Statistics tab opens: deferred on `?tab=statistics`, otherwise optional and fetched by the tab.
            $statisticsOpen = $request->query('tab') === 'statistics';

            foreach ($statistics as $block) {
                $blockId = (string) $block['id'];
                $read = fn (): ?array => $screen->recordData($plugin, $record, $id, $blockId, $personId, $period['id'], $from, $to, $compares);
                $blocks["block_{$blockId}"] = $statisticsOpen ? Inertia::defer($read, "block_{$blockId}") : Inertia::optional($read);
            }
        }

        return Inertia::render('plugins/record', [
            'plugin' => ['code' => $plugin->code, 'name' => $plugin->label, 'icon' => $screen->iconUrl($plugin)],
            // Where the form's top bar leads: the page listing these records.
            'back' => $this->listing($code, $record),
            'area' => $frame['area'] ?? ['label' => $plugin->label, 'description' => '', 'navigation' => 'tabs'],
            // The area's pages: the trail above the record, and the list at the side when the area has one.
            'tabs' => $frame['tabs'] ?? [],
            'counts' => $plugin->area->navigation === 'sidebar' && $plugin->data instanceof HasAreaCounts
                ? Inertia::defer(fn (): ?array => $screen->counts($plugin, $personId), 'counts')
                : null,
            ...$found,
            'adds' => $plugin->area->adds($record),
            'header' => $header,
            // The plugin's own buttons on a saved record's page.
            'actions' => $id === null ? [] : $screen->recordActions($plugin, $record, $id, $personId),
            // The code fields' scripts that aren't approved, and whether this person may approve them here (the decided Q2).
            'scripts' => [
                'waiting' => CodeScripts::waiting($plugin->code, $fields),
                'approver' => CodeScripts::approver($user),
                'websites' => CodeScripts::websites($plugin->code, $fields),
            ],
            // The hosts this record names that no one agreed to yet, by field, and whether this person may agree (issue 469).
            'hosts' => [
                'waiting' => $id === null || $manifest === null ? (object) [] : (object) app(RecordHosts::class)->waitingIn($plugin->name, $manifest, $record, $found['values']),
                'manager' => $user?->can(PluginAccess::MANAGE) === true,
            ],
            'statistics' => $statistics,
            'period' => $period,
            'tab' => $statistics !== null && $request->query('tab') === 'statistics' ? 'statistics' : 'details',
            ...$blocks,
        ]);
    }

    /**
     * A custom range's two dates from the address, or nulls for any other
     * period. A range core refuses goes back where the person was, with
     * the plain sentence under `period`; a link opened with no referrer goes
     * to the same address without `period`, `from` and `to`, never to Home
     * (issue 891).
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function customRange(Request $request, ?string $periodId): array
    {
        if ($periodId !== AreaPeriod::CUSTOM) {
            return [null, null];
        }

        $from = $request->query('from');
        $to = $request->query('to');
        $from = is_string($from) ? $from : null;
        $to = is_string($to) ? $to : null;
        $refused = AreaPeriods::customError($from, $to, app(SettingsReader::class)->string('general', 'timezone'));

        if ($refused !== null) {
            throw ValidationException::withMessages(['period' => $refused])
                ->redirectTo($request->headers->get('referer') ?: $request->fullUrlWithoutQuery(['period', 'from', 'to']));
        }

        return [$from, $to];
    }

    /**
     * The waiting-script banner's noun from the page's first table record,
     * else the area's first declared record, else "item" / "items".
     *
     * @param  list<array<string, mixed>>  $blocks
     *
     * @return array{singular: string, plural: string}
     */
    private function waitingNoun(AreaPlugin $plugin, array $blocks): array
    {
        foreach ($blocks as $block) {
            if (($block['type'] ?? null) !== 'table' || ! is_array($block['record'] ?? null)) {
                continue;
            }

            $singular = is_string($block['record']['label'] ?? null) ? mb_strtolower($block['record']['label']) : '';
            $plural = is_string($block['record']['plural'] ?? null) ? mb_strtolower($block['record']['plural']) : '';

            if ($singular !== '' && $plural !== '') {
                return ['singular' => $singular, 'plural' => $plural];
            }
        }

        $record = $plugin->area->records[0] ?? null;

        if (is_array($record)) {
            $singular = mb_strtolower(AreaWords::text($plugin->code, $record['label']));
            $plural = mb_strtolower(AreaWords::text($plugin->code, $record['plural']));

            if ($singular !== '' && $plural !== '') {
                return ['singular' => $singular, 'plural' => $plural];
            }
        }

        return ['singular' => __('item'), 'plural' => __('items')];
    }

    /**
     * The address of the area's page whose table lists this record, or the
     * area's first page.
     */
    private function listing(string $code, string $record): string
    {
        $page = app(PluginAreas::class)->find($code)?->area->listingPage($record);

        return route('plugins.area.show', [$code, $page['id'] ?? null], false);
    }

    /**
     * The plugin's area, when the person may open it: 404 for a plugin with
     * no area, 403 for one whose permission they don't hold. The plugin is
     * never called for a refused person.
     */
    private function plugin(Request $request, string $code, PluginAreaScreen $screen): AreaPlugin
    {
        $user = $request->user();

        abort_if($user === null, 403);

        $plugin = $screen->plugin($code, $user);

        if ($plugin === null) {
            abort(app(PluginAreas::class)->find($code) === null ? 404 : 403);
        }

        return $plugin;
    }
}

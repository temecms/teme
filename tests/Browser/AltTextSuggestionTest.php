<?php

declare(strict_types=1);

use App\Domain\Ai\AiFailure;
use App\Domain\Ai\AiOutcome;
use App\Domain\Ai\Models\AiActivity;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');

    // The warm-up below signs in through actingAs(), and the browser must not inherit it.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->author = User::factory()->create(['name' => 'Ada Author'])->assignRole('author');
    $this->media = altImage($this->author);
    $this->fake = altReady();
    $this->field = fn (string $name): string => '#attachment-'.$this->media->id.'-'.$name;

    // Warm the library before the browser's first visit (I-638).
    $this->actingAs($this->author)->get('/admin/media')->assertOk();

    // Opens the image's details beside the library and waits for them to settle before anything clicks inside them.
    // Each click and wait allows the plugin's whole timeout, not its one-second attempts (issues 964, 1115).
    $this->open = function (mixed $page): mixed {
        cmClick($page, '[role="option"]');
        cmWaitUntil($page, "document.body.innerText.includes('Suggest alt text')");

        return shellSettled($page, '[data-test="media-detail"]');
    };

    // axe on the suggestion's own block, target sizes included: the drawer around it is swept with the rest of Media (I-440).
    $this->axe = fn (mixed $page): array => cmScriptArray($page, <<<'JS'
        async () => {
            const run = await window.axe.run(document.querySelector('[data-test="alt-text-suggestion"]'), { rules: { 'target-size': { enabled: true } } });

            return run.violations.map((violation) => violation.id);
        }
        JS);
});

it('suggests alt text in the library’s drawer, shows it beside what the field holds, and Use saves it there and then (I-321, I-317)', function (string $scheme): void {
    lscrPrefer($this->author, ['appearance.mode' => $scheme]);
    $this->fake->answer(altAnswer('Fishing boats moored at dawn.'));

    $page = ($this->open)(cmNavigate(cmSignIn($this->author), '/admin/media'))
        ->assertSee('The image is sent to Fake AI.')
        ->type(($this->field)('caption'), 'Saved on leaving');
    cmClick($page, '[data-test="alt-text-suggest"]');
    $page->assertSeeIn('[data-test="alt-text-card"]', 'Sent to Fake AI')
        ->assertSeeIn('[data-test="alt-text-card"] ins', 'Fishing');

    expect(($this->axe)($page))->toBe([]);

    // Changed by someone else after the caption was saved on leaving: Use must not write it back.
    $this->media->update(['caption' => 'Changed elsewhere']);

    cmClick($page, '[data-test="ai-use"]');
    $page->assertSee('Suggested alt text saved.')
        ->assertNotPresent('[data-test="alt-text-card"]')
        ->assertValue(($this->field)('alt'), 'Fishing boats moored at dawn.')
        ->assertValue(($this->field)('caption'), 'Saved on leaving');

    // Use saved the alt text and nothing else: the caption is as it was changed elsewhere.
    expect($this->media->refresh()->only(['alt', 'caption']))->toBe(['alt' => 'Fishing boats moored at dawn.', 'caption' => 'Changed elsewhere'])
        ->and(AiActivity::query()->sole()->outcome)->toBe(AiOutcome::Applied);
})->with(['light', 'dark']);

it('asks from the palette’s AI section for the image whose details are open, and offers nothing with none open (I-1318)', function (): void {
    $this->fake->answer(altAnswer('Fishing boats moored at dawn.'));

    $page = cmNavigate(cmSignIn($this->author), '/admin/media')->keys('[aria-label="Search media"]', 'Control+k');
    shellSettled($page, '[data-slot="dialog-content"]')
        ->assertSee('Go to')
        ->assertDontSee('Suggest alt text for this image')
        ->keys('[aria-label="Search, go to, or do"]', 'Escape')
        ->assertNotPresent('[data-slot="dialog-content"]');

    ($this->open)($page)->keys(($this->field)('title'), 'Control+k');
    shellSettled($page, '[data-slot="dialog-content"]');
    cmClick($page, 'text=Suggest alt text for this image');
    $page->assertSeeIn('[data-test="alt-text-card"]', 'Sent to Fake AI')
        ->assertSeeIn('[data-test="alt-text-card"] ins', 'Fishing');
});

it('says plainly when AI fails, and Discard leaves the alt text and the form as they were', function (): void {
    $this->fake->fail(AiFailure::refused())->answer(altAnswer('Fishing boats moored at dawn.'));

    $page = ($this->open)(cmNavigate(cmSignIn($this->author), '/admin/media'))
        ->type(($this->field)('caption'), 'Saved on leaving');
    cmClick($page, '[data-test="alt-text-suggest"]');
    cmWaitUntil($page, "document.body.innerText.includes('The AI service declined to answer.')");
    cmClick($page, '[data-test="ai-dismiss"]');
    $page->assertNotPresent('[data-test="alt-text-card"]');
    cmClick($page, '[data-test="alt-text-suggest"]');
    $page->assertSeeIn('[data-test="alt-text-card"]', 'Sent to Fake AI')
        ->assertSeeIn('[data-test="alt-text-card"] ins', 'Fishing');
    cmClick($page, '[data-test="ai-discard"]');
    $page->assertNotPresent('[data-test="alt-text-card"]')
        ->assertValue(($this->field)('alt'), '')
        ->assertValue(($this->field)('caption'), 'Saved on leaving');

    // Discard wrote nothing: the caption holds what leaving its field saved.
    expect($this->media->refresh()->only(['alt', 'caption']))->toBe(['alt' => null, 'caption' => 'Saved on leaving'])
        ->and(AiActivity::query()->pluck('outcome')->map(fn (AiOutcome $outcome): string => $outcome->value)->sort()->values()->all())->toBe(['discarded', 'refused']);
});

it('suggests alt text in the editor’s media window too, and a field saved afterwards keeps it', function (): void {
    $this->fake->answer(altAnswer('Fishing boats moored at dawn.'));
    $edit = '/admin/content/'.lifecycleDraft($this->author, 'Harbour news')->id.'/edit';
    $this->actingAs($this->author)->get($edit)->assertOk();

    $page = cmNavigate(cmSignIn($this->author), $edit);
    cmClick($page, '#editor-featured-choose');
    shellSettled($page, '[data-slot="dialog-content"]');
    cmClick($page, '[data-slot="dialog-content"] [role="option"]');
    cmWaitUntil($page, "document.body.innerText.includes('Suggest alt text')");
    cmClick($page, '[data-test="alt-text-suggest"]');
    $page->assertSeeIn('[data-test="alt-text-card"]', 'Sent to Fake AI');
    cmClick($page, '[data-test="ai-use"]');
    $page->assertSee('Suggested alt text saved.')
        ->assertValue(($this->field)('alt'), 'Fishing boats moored at dawn.')
        // The window saves a field when it's left, from its own copy of the image's details.
        ->type(($this->field)('caption'), 'Boats at dawn');
    cmClick($page, ($this->field)('title'));

    // The save runs as the field is left: wait for it to land, never a fixed pause.
    retry(20, fn () => expect($this->media->refresh()->only(['alt', 'caption']))->toBe(['alt' => 'Fishing boats moored at dawn.', 'caption' => 'Boats at dawn']), 250);
});

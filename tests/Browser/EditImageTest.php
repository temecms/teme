<?php

/**
 * Tests Edit image in a browser (issue 79): a picture cropped by dragging and from the
 * keyboard, turned, flipped, saved and brought back, its focal point kept on the subject, and
 * the question before leaving with it unsaved.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Media\Models\Media;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    // The test server answers on its own host and port, not APP_URL's: a picture is asked for from wherever the page is.
    config(['filesystems.disks.media.url' => '/storage/media']);
    Storage::forgetDisk('media');

    if (! file_exists(public_path('storage'))) {
        File::link(storage_path('app/public'), public_path('storage'));
    }

    $this->admin = User::factory()->create(['name' => 'Rowan Hale'])->assignRole('administrator');

    // Red and green over blue and white, twice as wide as tall.
    $image = imagecreatetruecolor(1200, 600);

    foreach ([[0, 0, 200, 60, 40], [600, 0, 50, 140, 70], [0, 300, 40, 70, 160], [600, 300, 240, 235, 225]] as [$x, $y, $red, $green, $blue]) {
        imagefilledrectangle($image, $x, $y, $x + 599, $y + 299, (int) imagecolorallocate($image, $red, $green, $blue));
    }

    $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'teme-'.Str::random(12).'.jpg';
    imagejpeg($image, $path, 95);
    $this->media = mediaUpload($this->admin, $path, 'harbour.jpg')->refresh();
    DB::table('media')->where('id', $this->media->id)->update(['published_uses' => 3]);

    $this->open = function (int $width = 1440, int $height = 900): mixed {
        $page = cmNavigate(cmSignIn($this->admin)->resize($width, $height), "/admin/media/{$this->media->id}/image");
        cmWaitUntil($page, "document.querySelector('[data-test=\"media-focal-point\"] svg') !== null");

        return $page;
    };
    $this->note = fn (mixed $page, string $words): mixed => cmWaitUntil($page, 'document.querySelector(\'[data-test="image-note"]\').innerText.includes('.json_encode($words, JSON_THROW_ON_ERROR).')');
    $this->focal = "document.getElementById('image-across').value + ' ' + document.getElementById('image-down').value";
    $this->said = fn (mixed $page, string $words): mixed => cmWaitUntil($page, 'document.body.innerText.includes('.json_encode($words, JSON_THROW_ON_ERROR).')');

    // The frame, or a corner of it, dragged by this much of the picture.
    $this->drag = fn (mixed $page, string $what, float $across, float $down): mixed => $page->script(<<<JS
        async () => {
            const stage = document.querySelector('[data-test="crop-stage"]').getBoundingClientRect(), frame = document.querySelector('.ReactCrop__crop-selection');
            const held = '{$what}' === 'frame' ? frame : ('{$what}' === 'new' ? document.querySelector('.ReactCrop__child-wrapper') : frame.querySelector('.ReactCrop__drag-handle[data-ord="{$what}"]')), box = held.getBoundingClientRect();
            // A new frame begins at the picture's own top left corner.
            const [x, y] = '{$what}' === 'new' ? [box.x + 2, box.y + 2] : [box.x + box.width / 2, box.y + box.height / 2];
            const at = (part) => ({ bubbles: true, cancelable: true, isPrimary: true, pointerId: 1, button: 0, buttons: 1, clientX: x + stage.width * {$across} * part, clientY: y + stage.height * {$down} * part });
            held.dispatchEvent(new PointerEvent('pointerdown', at(0)));

            for (let step = 1; step <= 5; step += 1) {
                await new Promise(requestAnimationFrame);
                frame.dispatchEvent(new PointerEvent('pointermove', at(step / 5)));
            }

            await new Promise(requestAnimationFrame);
            frame.dispatchEvent(new PointerEvent('pointerup', at(1)));
        }
        JS);
});

it('crops a picture by its corners and its frame, saves it wherever it is used, and brings the original back', function (int $width, int $height): void {
    $page = ($this->open)($width, $height);
    ($this->note)($page, 'The site shows this picture in 3 places. What you change here changes in all of them.');

    $page->click('button:text-is("Crop")');
    cmWaitUntil($page, "document.activeElement?.classList.contains('ReactCrop__crop-selection')");
    $page->assertScript("document.querySelector('[data-test=\"image-save\"]').disabled", true);
    ($this->note)($page, '1080 × 540 pixels. Drag the frame or its corners.');

    // Its right half: the left corners in, then the frame to the edge.
    ($this->drag)($page, 'nw', 0.45, -0.2);
    ($this->drag)($page, 'se', 0.2, 0.2);
    ($this->note)($page, '600 × 600 pixels.');
    $page->click('button:text-is("Use this crop")');
    ($this->note)($page, '600 × 600 pixels. The original is kept.');
    // What was in the middle of the whole is at the left edge now.
    $page->assertScript($this->focal, '0 50')->click('[data-test="image-save"]');
    ($this->said)($page, 'Saved. The new picture shows in the 3 places that use it.');

    $media = $this->media->refresh();
    expect([$media->width, $media->height, $media->focal_x])->toBe([600, 600, 0])->and($media->edits['crop']['x'])->toBe(0.5);

    // Opened again, it is drawn from the original, so it can be cropped wider; and the original comes back.
    $page = ($this->open)($width, $height);
    ($this->note)($page, '600 × 600 pixels. The original is kept.');
    $page->click('button:text-is("Back to the original")');
    ($this->said)($page, 'Back to the original. Save to use it.');
    $page->assertScript($this->focal, '50 50')->click('[data-test="flash-toast"] >> text="Undo"');
    ($this->note)($page, 'The original is kept.');
    $page->click('button:text-is("Back to the original")')->click('[data-test="image-save"]');
    ($this->said)($page, 'Saved. The new picture shows in the 3 places that use it.');
    expect(Media::query()->findOrFail($media->id)->only(['width', 'height', 'edits']))->toBe(['width' => 1200, 'height' => 600, 'edits' => null]);
})->with(['a computer' => [1440, 900], 'a phone' => [375, 812]]);

it('crops from the keyboard and to a shape, and gives it up with Escape', function (): void {
    $page = ($this->open)();
    $page->click('button:text-is("Crop")')->click('button:text-is("1 : 1")');
    ($this->note)($page, '540 × 540 pixels.');

    // A shape is kept as a corner moves, by hand and from the keyboard.
    $frame = '.ReactCrop__crop-selection';
    $size = fn (): array => cmScriptArray($page, "(() => { const box = document.querySelector('{$frame}').getBoundingClientRect(); return { x: Math.round(box.x), w: Math.round(box.width), h: Math.round(box.height) }; })()");
    $whole = $size();
    ($this->drag)($page, 'se', -0.1, -0.2);
    cmWaitUntil($page, "document.querySelector('{$frame}').getBoundingClientRect().width < {$whole['w']} - 20");
    $dragged = $size();
    $page->keys('.ReactCrop__drag-handle[data-ord="se"]', 'Shift+ArrowLeft');
    cmWaitUntil($page, "document.querySelector('{$frame}').getBoundingClientRect().width < {$dragged['w']} - 5");
    $keyed = $size();
    expect(abs($dragged['w'] - $dragged['h']))->toBeLessThanOrEqual(1)->and(abs($keyed['w'] - $keyed['h']))->toBeLessThanOrEqual(1);

    $page->keys($frame, 'Shift+ArrowRight');
    cmWaitUntil($page, "document.querySelector('{$frame}').getBoundingClientRect().x > {$keyed['x']} + 5");

    // A side moves by itself once any shape will do, and a click beside the frame leaves it where it is.
    $page->click('button:text-is("Any shape")');
    ($this->drag)($page, 'e', -0.1, 0);
    $side = $size();
    expect($side['h'])->toBe($keyed['h'])->and($side['w'])->toBeLessThan($keyed['w'] - 20);
    ($this->drag)($page, 'new', 0, 0);
    expect($size())->toBe($side);

    // Drawn afresh, a quarter of the picture.
    ($this->drag)($page, 'new', 0.5, 0.5);
    ($this->note)($page, '600 × ');
    $drawn = $size();
    expect($drawn['h'])->toBeGreaterThan($drawn['w'] / 2 - 6)->toBeLessThan($drawn['w'] / 2 + 6);

    $page->keys($frame, 'Escape');
    ($this->note)($page, 'The site shows this picture in 3 places.');
    cmWaitUntil($page, "document.activeElement?.textContent.trim() === 'Crop'");
    expect($this->media->refresh()->edits)->toBeNull();
});

it('turns and flips a picture as it is seen, its focal point on the same subject, and asks before leaving it unsaved', function (): void {
    $page = ($this->open)();
    $page->type('#image-across', '25')->type('#image-down', '10');

    $page->click('button:text-is("Rotate")');
    ($this->note)($page, '600 × 1200 pixels. The original is kept.');
    $page->assertScript($this->focal, '90 25')->click('button:text-is("Flip")')->assertScript($this->focal, '10 25')
        // To the right again, as it is seen, though it is flipped.
        ->click('button:text-is("Rotate")')->assertScript($this->focal, '75 10');
    ($this->note)($page, '1200 × 600 pixels. The original is kept.');

    $page->click('text="Back to media"');
    cmWaitUntil($page, "document.querySelector('[data-test=\"leave-guard\"]') !== null");
    shellSettled($page, '[data-test="leave-guard"]')->click('[data-test="leave-guard-stay"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"leave-guard\"]') === null");

    $page->click('[data-test="image-save"]');
    ($this->said)($page, 'Saved. The new picture shows in the 3 places that use it.');
    // Beneath the flip the second turn goes back the way of the first, which leaves the flip alone.
    expect($this->media->refresh()->edits)->toMatchArray(['turn' => 0, 'flip' => true, 'crop' => null])
        ->and([$this->media->focal_x, $this->media->focal_y])->toBe([75, 10]);

    $page->click('text="Back to media"');
    cmWaitUntil($page, "location.pathname === '/admin/media'");
});

it('fits a computer and a phone, passing axe with every target 24 pixels or more, while cropping too', function (int $width, int $height, string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    $page = ($this->open)($width, $height);

    foreach ([null, 'Crop'] as $press) {
        if ($press !== null) {
            $page->click('button:text-is("Crop")');
            cmWaitUntil($page, "document.querySelector('.ReactCrop__crop-selection') !== null");
            // The picture stays within its column, as wide as it was before Crop.
            $page->assertScript("(() => { const stage = document.querySelector('[data-test=\"crop-stage\"]'); return stage.getBoundingClientRect().right <= stage.parentElement.parentElement.getBoundingClientRect().right + 0.5; })()");
        }

        $page->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth');
        cmNoAccessibilityIssues($page, 3);
        expect(cmSmallTargets($page)['small'])->toBe([]);
    }
})->with([
    'a computer, light' => [1440, 900, 'light'],
    'a computer, dark' => [1440, 900, 'dark'],
    'a phone, light' => [375, 812, 'light'],
    'a phone, dark' => [375, 812, 'dark'],
]);

<?php

declare(strict_types=1);

use App\Domain\Ai\Tasks\AltText\AltTextImage;
use App\Domain\Fields\BuiltInFields;
use App\Domain\Media\MediaCopies;
use App\Domain\Media\MediaDisks;
use App\Domain\Media\Operations\EditImage;
use App\Domain\Media\Operations\Input\EditImageInput;
use App\Domain\Media\Operations\Input\ReplaceMediaFileInput;
use App\Domain\Media\Operations\ReplaceMediaFile;
use App\Domain\Media\SvgCleaner;
use App\Domain\Seo\SearchAndSocial;
use App\Domain\Seo\SocialCards;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Deployment\ImageFiles;

uses(RefreshDatabase::class);

// SVG in the media library (issue 926): cleaned, and only what is clean is
// ever stored or served.

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->cleaned = fn (string $inside, string $on = 'width="120" height="40"'): string => (string) (SvgCleaner::clean('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" '.$on.'>'.$inside.'</svg>')['contents'] ?? '');
});

it('takes out everything that could run or fetch', function (string $inside, string $gone): void {
    $clean = ($this->cleaned)($inside.'<circle r="4"/>');

    expect($clean)->toContain('<circle r="4"/>')->and(stripos($clean, $gone))->toBeFalse();
})->with([
    'a script' => ['<script>alert(1)</script>', 'alert'],
    'a script by another prefix' => ['<x:script xmlns:x="http://www.w3.org/2000/svg">alert(1)</x:script>', 'alert'],
    'an XHTML script' => ['<script xmlns="http://www.w3.org/1999/xhtml">alert(1)</script>', 'alert'],
    'an event handler' => ['<rect width="1" height="1" onload="alert(1)" onclick="alert(2)"/>', 'alert'],
    'a page inside' => ['<foreignObject><body xmlns="http://www.w3.org/1999/xhtml"><iframe src="https://evil.example"/></body></foreignObject>', 'evil'],
    'where a link leads' => ['<a href="javascript:alert(1)" xlink:href="https://evil.example"><rect width="1" height="1"/></a>', 'href'],
    'an animation that sets a link' => ['<set attributeName="href" to="javascript:alert(1)"/><animate attributeName="x" values="https://evil.example"/>', 'attributeName'],
    'a picture elsewhere' => ['<image href="https://evil.example/a.png" width="1" height="1"/>', '<image'],
    'a picture elsewhere, the old way' => ['<image xlink:href="//evil.example/a.png" width="1" height="1"/>', '<image'],
    'an SVG held inside' => ['<image href="data:image/svg+xml;base64,PHN2Zy8+" width="1" height="1"/>', '<image'],
    'a page held inside' => ['<use href="data:text/html,&lt;script&gt;"/>', '<use'],
    'a drawing elsewhere' => ['<use xlink:href="https://evil.example/a.svg#x"/>', '<use'],
    'a picture by feImage' => ['<filter id="f"><feImage href="https://evil.example/a.png"/></filter>', 'evil'],
    'a fill elsewhere' => ['<rect width="1" height="1" fill="url(https://evil.example/a.svg#x)"/>', 'evil'],
    'a fill elsewhere beside one here' => ['<rect width="1" height="1" fill="url(#a) url( \'https://evil.example\' )"/>', 'evil'],
    'a style that fetches' => ['<rect width="1" height="1" style="background:url(//evil.example)"/>', 'evil'],
    'a style that hides it' => ['<rect width="1" height="1" style="fill:u\\72l(//evil.example)"/>', 'evil'],
    'a sheet that fetches' => ['<style>@import "https://evil.example/a.css";</style>', 'evil'],
    'a font that fetches' => ['<style>@font-face{font-family:x;src:url(https://evil.example/f)}</style>', 'evil'],
    'an image set' => ['<style>rect{background:image-set("https://evil.example/a.png" 1x)}</style>', 'evil'],
    'an instruction to the browser' => ['<?xml-stylesheet href="https://evil.example/a.css"?><!-- evil -->', 'evil'],
    'an editor’s own notes' => ['<metadata>evil</metadata><i:pgf xmlns:i="http://ns.adobe.com/i/">evil</i:pgf>', 'evil'],
]);

it('keeps the drawing', function (string $inside): void {
    expect(($this->cleaned)($inside))->toContain($inside);
})->with([
    'shapes and groups' => ['<g id="mark" class="a" fill="#0a6273" transform="rotate(4)"><path d="M0 0h4v4z" fill-rule="evenodd"/></g>'],
    'a gradient by its own ID' => ['<defs><linearGradient id="a" x1="0" x2="1"><stop offset="0" stop-color="red"/></linearGradient></defs><rect width="1" height="1" fill="url(#a)"/>'],
    'a style sheet' => ['<style>.a{fill:#0a6273}@media (prefers-color-scheme: dark){.a{fill:url(#b)}}</style>'],
    'words' => ['<text x="1" y="2" font-family="Georgia, serif">Harbour <tspan font-weight="700">news</tspan></text>'],
    'a part used again' => ['<symbol id="s"><circle r="2"/></symbol><use x="3" href="#s"/>'],
    'a picture it holds itself' => ['<image width="1" height="1" href="data:image/png;base64,iVBORw0KGgo="/>'],
    'a title for screen readers' => ['<title>Harbour news</title>'],
]);

it('draws what a link held, and points the new way', function (): void {
    expect(($this->cleaned)('<a href="https://evil.example"><circle r="2"/></a><symbol id="s"/><use xlink:href="#s"/>'))
        ->toContain('<g><circle r="2"/></g>')->toContain('<use href="#s"/>');
});

it('reads the size from what the drawing says of itself', function (string $on, array $size, string $box): void {
    $clean = SvgCleaner::clean('<svg xmlns="http://www.w3.org/2000/svg" '.$on.'/>');

    expect([$clean['width'] ?? null, $clean['height'] ?? null])->toBe($size)
        ->and($clean['contents'] ?? '')->toContain('viewBox="'.$box.'"');
})->with([
    'its width and height' => ['width="120" height="40"', [120, 40], '0 0 120 40'],
    'its viewBox' => ['viewBox="0 0 24 12"', [24, 12], '0 0 24 12'],
    'the whole page wide' => ['width="100%" height="100%" viewBox="0,0,24,12"', [24, 12], '0 0 24 12'],
    'one side, the other by its shape' => ['width="48px" viewBox="0 0 24 12"', [48, 24], '0 0 24 12'],
    'points' => ['width="72pt" height="36pt" viewBox="0 0 24 12"', [96, 48], '0 0 24 12'],
    'a drawing smaller than a pixel' => ['viewBox="0 0 0.5 0.25"', [1, 1], '0 0 0.5 0.25'],
    'one too big to record' => ['viewBox="0 0 80000 40000"', [20000, 10000], '0 0 80000 40000'],
]);

it('refuses what it can’t read as a drawing', function (string $svg): void {
    expect(SvgCleaner::clean($svg))->toBeNull();
})->with([
    'nothing' => [''],
    'a web page' => ['<html xmlns="http://www.w3.org/1999/xhtml"><body/></html>'],
    'broken markup' => ['<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><g></svg>'],
    'an svg that isn’t one' => ['<svg width="1" height="1"/>'],
    'no size' => ['<svg xmlns="http://www.w3.org/2000/svg"><circle r="1"/></svg>'],
    'entities' => ['<!DOCTYPE svg [<!ENTITY a "aaaa"><!ENTITY b "&a;&a;">]><svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><text>&b;</text></svg>'],
    'a file of the server' => ['<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><text>&x;</text></svg>'],
    'more than 2 MB' => [fn (): string => '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><title>'.str_repeat('a', 2 * 1024 * 1024).'</title></svg>'],
    'more than 20,000 elements' => [fn (): string => '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1">'.str_repeat('<g/>', 20_001).'</svg>'],
]);

it('stores only the clean drawing, whatever it was uploaded as', function (string $head, string $name): void {
    $path = mediaSvg('<script>alert(1)</script><circle r="4"/>', $head);
    $media = mediaUpload($this->editor, $path, $name);
    $stored = (string) MediaDisks::originals()->get($media->original_path);

    expect($media->kind)->toBe('image')->and($media->mime_type)->toBe('image/svg+xml')->and($media->extension)->toBe('svg')
        ->and([$media->width, $media->height])->toBe([120, 40])
        ->and($stored)->toStartWith('<svg')->toContain('<circle r="4"/>')->not->toContain('alert')
        ->and($media->sha256)->toBe(hash('sha256', $stored))
        ->and($media->size_bytes)->toBe(strlen($stored))
        // The person's own file is left as it is.
        ->and((string) file_get_contents($path))->toContain('alert');
})->with([
    'as a drawing program writes it' => ['<?xml version="1.0" encoding="UTF-8"?>'."\n".'<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">', 'Logo.svg'],
    'with a long note first' => ['<!-- '.str_repeat('Made by hand. ', 400).' -->', 'Logo.svg'],
    'under another name' => ['', 'Logo.png'],
]);

it('says what to do with an SVG it can’t read', function (): void {
    $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'teme-'.Str::random(12).'.svg';
    file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg"><circle r="1"/></svg>');

    expect(fn () => mediaUpload($this->editor, $path, 'logo.svg'))->toThrow(ValidationException::class, 'This SVG can’t be read.');
});

it('serves the drawing under each of its names, so that it can run and fetch nothing', function (): void {
    $media = mediaUpload($this->editor, mediaSvg('<circle r="4"/>'), 'Logo.svg');
    $copies = MediaCopies::forModel($media->refresh());

    expect(array_keys($copies))->toBe(['w120', 'thumb'])->and($copies['w120']['path'])->toBe("{$media->id}/v1/logo-w120.svg");
    MediaDisks::public()->delete(array_column($copies, 'path'));

    foreach (['w120', 'thumb'] as $key) {
        $this->get("/storage/media/{$media->id}/v1/logo-{$key}.svg")->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', SvgCleaner::POLICY)
            ->assertSee('<circle r="4"/>', false);
    }

    $this->get("/storage/media/{$media->id}/v1/logo-w120.webp")->assertNotFound();
    $photo = mediaUpload($this->editor, mediaJpeg(), 'Dock.jpg');
    $this->get("/storage/media/{$photo->id}/v1/dock-w640.svg")->assertNotFound();
});

it('has nginx send the same policy with a file it serves itself', function (): void {
    expect(ImageFiles::text('docker/nginx/conf.d/teme-edge.conf'))->toContain('~*\.svg$ "'.SvgCleaner::POLICY.'";')
        ->and(ImageFiles::text('docker/nginx/server-opts.d/performance.conf'))->toContain('add_header Content-Security-Policy $teme_media_policy;');
});

it('replaces a picture with a drawing, and a drawing with a picture', function (): void {
    $media = mediaUpload($this->editor, mediaJpeg(), 'Dock.jpg');
    $replace = fn (string $path, string $name) => app(ReplaceMediaFile::class)->execute(new ReplaceMediaFileInput($media->id, $path, $name, (string) $this->editor->id));

    $svg = $replace(mediaSvg('<script>alert(1)</script><circle r="4"/>'), 'logo.svg');
    expect($svg->extension)->toBe('svg')->and((string) MediaDisks::originals()->get($svg->original_path))->not->toContain('alert')
        ->and(array_keys(MediaCopies::forModel($svg->refresh())))->toBe(['w120', 'thumb']);

    $photo = $replace(mediaJpeg(700, 500), 'dock.jpg');
    expect(MediaCopies::forModel($photo->refresh()))->toHaveKey('w640');
});

it('isn’t cropped or turned, and isn’t sent to an AI service', function (): void {
    $media = mediaUpload($this->editor, mediaSvg('<circle r="4"/>'), 'logo.svg')->refresh();

    expect(fn () => app(EditImage::class)->execute(new EditImageInput($media->id, (string) $this->editor->id, 1, false, null, 50, 50)))->toThrow(ValidationException::class, 'An SVG can’t be cropped')
        ->and(AltTextImage::variantOf($media))->toBeNull();
});

it('gives a page whose featured image is an SVG the site’s own social picture, and makes no share images of it', function (): void {
    $svg = mediaUpload($this->editor, mediaSvg('<circle r="4"/>'), 'logo.svg');
    $own = mediaUpload($this->editor, mediaJpeg(1300, 700), 'Dock.jpg');
    $post = lifecycleDraft($this->editor, 'Harbour');
    listsPublish(docSave($post, $this->editor, docWith(docText('Boats.')), [...(array) $post->fields, BuiltInFields::FEATURED_IMAGE => ['id' => $svg->id, 'alt' => 'Our mark', 'decorative' => false]]), $this->editor);
    $picture = fn (): string => preg_match('~<meta property="og:image" content="([^"]+)"~', (string) addrGet('/harbour/')->assertOk()->getContent(), $found) === 1 ? $found[1] : '';

    expect($picture())->toBe('')->and($svg->refresh()->variants)->not->toHaveKey('social');

    cmSettings([SocialCards::DEFAULT_IMAGE => $own->id], SearchAndSocial::KEY);
    expect($picture())->toContain($own->id);
});

<?php

declare(strict_types=1);

use App\Domain\Site\SiteCopy;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// The banner on a copy brought from a backup (issue 1251): use the copy as
// the real site in place, or bring the newest backup over it.

beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->seen = fn ($page, string $text) => cmWaitUntil($page, 'document.body.innerText.includes('.json_encode($text).')');
    cmSettings([SiteCopy::KEY => true], SiteCopy::GROUP);
});

it('offers both ways on a copy, asks for the password in Teme’s words, and uses the copy as the real site', function (int $width, int $height): void {
    $page = cmSignIn($this->admin)->resize($width, $height);
    ($this->seen)($page, 'This site is a copy.');

    $page->assertSeeIn('[data-test="site-copy-banner"]', 'Use this copy as the real site')
        ->assertSeeIn('[data-test="site-copy-banner"]', 'Bring the newest backup')
        ->assertDontSee('Make this the real site')
        ->click('[data-test="use-this-copy"]');

    ($this->seen)($page, 'Use this copy as the real site?');
    $page->assertSee('Nothing on it changes.')
        ->assertSee('in a folder of its own')
        ->click('[data-test="use-copy-confirm"]');

    // No browser bubble: Teme answers under the field.
    ($this->seen)($page, 'Type your password.');
    expect(SiteCopy::active())->toBeTrue();

    $page->type('#use-copy-password', 'password')->click('[data-test="use-copy-confirm"]');
    ($this->seen)($page, 'This is the real site now.');
    $page->assertPathIs('/admin/tools/backups')
        ->assertNotPresent('[data-test="site-copy-banner"]');

    expect(SiteCopy::active())->toBeFalse();
})->with([[390, 844], [1440, 900]]);

it('passes axe with the banner and its dialog open, with nothing small, in the light and the dark scheme', function (string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    $page = cmSignIn($this->admin);
    ($this->seen)($page, 'This site is a copy.');

    $banner = [cmAxeViolations($page), cmSmallTargets($page)['small']];

    $page->click('[data-test="use-this-copy"]');
    ($this->seen)($page, 'Use this copy as the real site?');

    expect($banner)->toBe([[], []])
        ->and(cmAxeViolations($page))->toBe([])
        ->and(cmSmallTargets($page)['small'])->toBe([]);
})->with(['light', 'dark']);

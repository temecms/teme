<?php

declare(strict_types=1);

use App\Domain\Settings\SettingsRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

it('names a real route as the screen of every group that has one (issue 150)', function (): void {
    $checked = 0;

    foreach (app(SettingsRegistry::class)->all() as $group) {
        if ($group->screen !== null) {
            $checked++;
            expect(Route::has($group->screen))->toBeTrue("{$group->key} names a missing route {$group->screen}");
        }
    }

    expect($checked)->toBeGreaterThan(0);
});

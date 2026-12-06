<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Teme\Testing\TemeTestCase;

uses(TemeTestCase::class);

it('hears an item being published', function (): void {
    $this->plugin(__DIR__.'/..')->enable();

    $item = $this->publish('Hello from a test');
    $lines = DB::table('security_events')->where('context->plugin', 'first-plugin')->pluck('context');

    expect($lines)->toHaveCount(1)
        ->and($lines[0])->toContain($item->id);
});

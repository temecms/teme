<?php

declare(strict_types=1);

use App\Domain\Settings\SettingRules;
use Teme\Contracts\Settings\Setting;

it('returns an emptied number to its default, never to 0 (issue 1459)', function (): void {
    $setting = Setting::number('hours', 'Hours', 'How long.', '0.1.0')->default(12)->min(1);

    expect(SettingRules::normalise($setting, null))->toBe(12)
        ->and(SettingRules::normalise($setting, ''))->toBe(12)
        ->and(SettingRules::normalise($setting, '0'))->toBe(0)
        ->and(SettingRules::normalise($setting, '7'))->toBe(7);
});

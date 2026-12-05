<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Reviews;

use Teme\Contracts\Content\BeforeSave;
use Teme\Contracts\Content\BeforeSaveChange;
use Teme\Contracts\Content\FieldVeto;
use Teme\Contracts\Content\SaveDraftValues;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A fixture plugin that gives each new post a rating before it is saved, and
 * refuses a save without one, beside the Rating field the test registers
 * under RATING. The browser tests enable it to see both in the admin.
 */
final class Reviews implements Plugin
{
    /** The key of the Rating field the tests register on posts. */
    public const string RATING = '01K6A0P1CE000000000000BC03';

    public function register(Hooks $hooks): void
    {
        $hooks->on(BeforeSaveChange::class, fn (SaveDraftValues $values, BeforeSaveChange $save): SaveDraftValues => $save->kind === 'create' && ($values->fields[self::RATING] ?? null) === null
            ? $values->withField(self::RATING, 3)
            : $values);

        $hooks->on(BeforeSave::class, fn (BeforeSave $save): ?FieldVeto => ($save->fields[self::RATING] ?? null) === null
            ? new FieldVeto(self::RATING, 'Give the review a rating.')
            : null);
    }
}

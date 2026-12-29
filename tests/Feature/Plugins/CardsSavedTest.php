<?php

declare(strict_types=1);

use App\Domain\Regions\Operations\DiscardRegionChanges;
use App\Domain\Regions\Operations\Input\DiscardRegionChangesInput;
use App\Domain\Themes\ThemeRegistry;
use App\Domain\Updates\TemeVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Teme\Contracts\Cards\CardsSaved;
use Teme\Contracts\Cards\SavedCard;
use Teme\Testing\InteractsWithTeme;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class, InteractsWithTeme::class);

beforeEach(function (): void {
    config(['teme.version' => PluginFixtures::TEME]);
    $this->administrator = $this->person('administrator');
    $this->editor = User::query()->findOrFail($this->person('editor')->id);
    $this->plugin(PluginFixtures::path('cardwatch'))->enable($this->administrator);
    // The fixture theme asks for an earlier Teme than the plugins do; a development copy takes both.
    config(['teme.version' => TemeVersion::UNTAGGED, 'teme.theme_paths' => [base_path('tests/Fixtures/themes/open')]]);
    app(ThemeRegistry::class)->flush();
    themeActivate('open');
    $this->heard = new ArrayObject;
    app()->instance('cardwatch.heard', $this->heard);
    $this->card = fn (string $link, ?string $id = null): array => ['type' => 'plugin-card', 'attrs' => ['id' => $id ?? (string) Str::ulid(), 'card' => 'cardwatch:listing', 'values' => ['link' => $link]]];
    $this->said = fn (CardsSaved $saved): array => array_map(fn (SavedCard $card): array => [$card->id, $card->card, $card->values['link']], $saved->cards);
});

afterEach(fn () => PluginFixtures::forget());

it('tells a plugin which of its cards a region holds, when one is placed, changed or removed (issue 1116)', function (): void {
    $region = regionCreate($this->editor, 'open', 'sidebar');
    $one = ($this->card)('one');
    $two = ($this->card)('two');

    regionSave($region, $this->editor, [$one, $two]);
    regionSave($region, $this->editor, [($this->card)('changed', $two['attrs']['id'])]);

    expect($this->heard)->toHaveCount(2)
        ->and([$this->heard[0]->itemId, $this->heard[0]->region, $this->heard[0]->theme, $this->heard[0]->removed])->toBe([(string) $region->id, 'sidebar', 'open', []])
        ->and(($this->said)($this->heard[0]))->toBe([[$one['attrs']['id'], 'listing', 'one'], [$two['attrs']['id'], 'listing', 'two']])
        ->and(($this->said)($this->heard[1]))->toBe([[$two['attrs']['id'], 'listing', 'changed']])
        ->and($this->heard[1]->removed)->toBe([$one['attrs']['id']])
        ->and($this->heard[1]->revisionId)->toBe((string) $region->refresh()->working_revision_id);
});

it('tells it of an article’s cards while the article is a draft, and only when they differ from the save before', function (): void {
    $one = ($this->card)('one');
    $draft = lifecycleDraft($this->editor, 'A review');

    expect($this->heard)->toHaveCount(0);

    docSave($draft, $this->editor, docWith(docText('Intro.'), $one));
    docSave($draft, $this->editor, docWith(docText('Another intro.'), $one));
    docSave($draft, $this->editor, docWith(docText('Another intro.')));

    expect($this->heard)->toHaveCount(2)
        ->and([$this->heard[0]->itemId, $this->heard[0]->region, $this->heard[0]->theme])->toBe([(string) $draft->id, null, null])
        ->and(($this->said)($this->heard[0]))->toBe([[$one['attrs']['id'], 'listing', 'one']])
        ->and($this->heard[1]->cards)->toBe([])
        ->and($this->heard[1]->removed)->toBe([$one['attrs']['id']]);
});

it('tells it of a value changed between two texts PHP counts as one number (issue 1730)', function (): void {
    $card = ($this->card)('0012');
    $draft = lifecycleDraft($this->editor, 'A review');

    docSave($draft, $this->editor, docWith($card));
    docSave($draft, $this->editor, docWith(($this->card)('12', $card['attrs']['id'])));

    expect($this->heard)->toHaveCount(2)
        ->and(($this->said)($this->heard[1]))->toBe([[$card['attrs']['id'], 'listing', '12']]);
});

it('tells no one but the plugin whose cards they are', function (): void {
    $core = hkHear(CardsSaved::class);

    docSave(lifecycleDraft($this->editor, 'A review'), $this->editor, docWith(($this->card)('one')));

    expect($this->heard)->toHaveCount(1)->and($core)->toHaveCount(0);
});

it('tells it what is left once a region’s changes are discarded', function (): void {
    $region = regionCreate($this->editor, 'open', 'sidebar');
    $card = ($this->card)('one');
    regionSave($region, $this->editor, [$card]);

    app(DiscardRegionChanges::class)->execute(new DiscardRegionChangesInput((string) $region->id, (string) $region->refresh()->working_revision_id, (string) $this->editor->id));

    expect($this->heard)->toHaveCount(2)
        ->and($this->heard[1]->cards)->toBe([])
        ->and($this->heard[1]->removed)->toBe([$card['attrs']['id']]);
});

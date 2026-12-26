<?php

declare(strict_types=1);

use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\SaveDraft;
use App\Domain\Plugins\Seo\PluginSearchFields;
use App\Domain\Plugins\Seo\SeoValidator;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;
use Teme\Testing\InteractsWithTeme;
use Tests\Fixtures\Plugins\Newsstand\Newsstand;
use Tests\Fixtures\Plugins\PluginFixtures;

// A field on an article whose choices the plugin lists itself (issue 1764).

uses(RefreshDatabase::class, InteractsWithTeme::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['teme.version' => PluginFixtures::TEME]);
    $this->plugin(PluginFixtures::path('newsstand'))->enable();
    Newsstand::reset();
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->item = lifecycleDraft($this->editor, 'Harbour news');
    $this->save = function (?string $section): mixed {
        $revision = ContentRevision::query()->findOrFail($this->item->refresh()->working_revision_id);
        app(SaveDraft::class)->execute(new SaveDraftInput($this->item->id, 'Harbour news', (array) $revision->document, ['plugin_newsstand' => ['section' => $section]], $this->item->working_revision_id, (string) $this->editor->id));

        return ContentRevision::query()->findOrFail($this->item->refresh()->working_revision_id)->fields['plugin_newsstand']['section'] ?? null;
    };
    $this->field = fn (): array => app(PluginSearchFields::class)->tabsFor('post')[0]['fields'][0];
});

afterEach(function (): void {
    Newsstand::reset();
    PluginFixtures::forget();
});

it('offers what the plugin lists as the editor opens, and keeps the one picked', function (): void {
    expect(($this->field)())->toMatchArray(['choices' => 'plugin', 'options' => [['value' => 'sports', 'label' => 'Sports'], ['value' => 'local', 'label' => 'Local news']]])
        ->and(Newsstand::$asked)->toBe(['searchSection.section'])
        ->and(($this->save)('local'))->toBe('local');
});

it('refuses a value the plugin doesn’t list', function (): void {
    expect(fn () => ($this->save)('weather'))->toThrow(ValidationException::class, '“Section” doesn’t take that value.');
});

it('keeps a saved value the plugin no longer lists, and asks nothing for one that didn’t change', function (): void {
    ($this->save)('local');
    Newsstand::$sections = ['sports' => 'Sports'];
    Newsstand::$asked = [];

    expect(($this->save)('local'))->toBe('local')
        ->and(Newsstand::$asked)->toBe([]);
});

it('loses no save while the plugin can’t list its choices', function (): void {
    Newsstand::$sections = null;

    expect(($this->field)()['options'])->toBe([])
        ->and(($this->save)('sports'))->toBe('sports');
});

it('takes choices only on a select, never beside options, and only from a class that offers them', function (): void {
    $section = PluginFixtures::manifest('newsstand')['contributes']['searchSection'];
    $with = fn (array $field): array => app(SeoValidator::class)->errors(['searchSection' => [...$section, 'fields' => [[...$section['fields'][0], ...$field]]]], []);
    $silent = new class implements Plugin
    {
        public function register(Hooks $hooks): void {}
    };

    expect($with([]))->toBe([])
        ->and($with(['type' => 'text']))->toContain('Only a select field takes choices, and it must be "plugin".')
        ->and($with(['choices' => 'theme']))->toContain('Only a select field takes choices, and it must be "plugin".')
        ->and($with(['options' => ['a' => 'A']]))->toContain('A select whose choices come from the plugin takes no options.')
        ->and(app(SeoValidator::class)->startErrors(['searchSection' => $section], $silent)[0])->toContain('OffersFieldChoices')
        ->and(app(SeoValidator::class)->startErrors(['searchSection' => $section], new Newsstand))->toBe([]);
});

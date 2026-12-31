<?php

declare(strict_types=1);

use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Queries\RevisionComparison;
use App\Domain\Fields\BuiltInFields;
use App\Domain\Fields\Types\BlocksField;
use App\Domain\Support\Security\ElevationRequiredException;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/*
 * A region's cards that are kept, with their settings, and not shown on the
 * site (issue 1905).
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->region = regionCreate($this->admin);
    $this->text = fn (string $words, string $id): array => ['type' => 'paragraph', 'attrs' => ['id' => $id], 'content' => [['type' => 'text', 'text' => $words]]];
    $this->ids = [(string) Str::ulid(), (string) Str::ulid()];

    // Saves the region with these blocks, these of them hidden, and publishes it.
    $this->save = fn (array $blocks, array $hidden, ?User $by = null) => docSave($this->region, $by ?? $this->admin, docWith(...$blocks), $hidden === [] ? [] : [BuiltInFields::HIDDEN_CARDS => $hidden]);
    $this->publish = fn (?User $by = null) => listsPublish($this->region, $by ?? $this->admin);
    $this->page = function (): string {
        app()->forgetScopedInstances();

        return (string) addrGet('/a-story/')->assertOk()->getContent();
    };
    pageArticle($this->editor, 'A story');
});

it('draws every card but the hidden ones, and draws one again when it is shown', function (): void {
    $blocks = [($this->text)('Summer offers', $this->ids[0]), ($this->text)('Christmas row', $this->ids[1])];
    ($this->save)($blocks, [$this->ids[1]]);
    ($this->publish)();

    expect(($this->page)())->toContain('Summer offers')->not->toContain('Christmas row')
        // Kept whole: its words and its place are in the revision still.
        ->and(json_encode($this->region->fresh()->publishedRevision->document))->toContain('Christmas row');

    ($this->save)($blocks, []);
    expect(($this->page)())->not->toContain('Christmas row');

    ($this->publish)();
    expect(($this->page)())->toContain('Christmas row');
});

it('draws nothing where every card is hidden, as an empty region does', function (): void {
    ($this->save)([($this->text)('Christmas row', $this->ids[0])], [$this->ids[0]]);
    ($this->publish)();

    expect(($this->page)())->not->toContain('data-region="after-content"')->not->toContain('Christmas row');
});

it('loads no style for a hidden card', function (): void {
    $button = regionCardNode('button');
    ($this->save)([$button], [$button['attrs']['id']]);
    ($this->publish)();

    expect(($this->page)())->not->toContain('data-teme-card="button"');
});

it('takes only IDs a block can have, and each once', function (mixed $value): void {
    $before = $this->region->fresh()->working_revision_id;

    expect(fn () => docSave($this->region, $this->admin, docWith(($this->text)('Words', $this->ids[0])), [BuiltInFields::HIDDEN_CARDS => $value]))->toThrow(ValidationException::class)
        ->and($this->region->fresh()->working_revision_id)->toBe($before);
})->with(['words' => ['the first card'], 'no list' => [['a' => '01K5Z9P2QH7N3X4C8V6B0M1T3D']], 'not an ID' => [['card-1']], 'a number' => [[7]], 'too many' => [array_fill(0, BlocksField::MOST + 1, '01K5Z9P2QH7N3X4C8V6B0M1T3D')]]);

it('keeps the same ID once', function (): void {
    ($this->save)([($this->text)('Words', $this->ids[0])], [$this->ids[0], $this->ids[0]]);

    expect(ContentRevision::query()->find($this->region->fresh()->working_revision_id)->fields[BuiltInFields::HIDDEN_CARDS])->toBe([$this->ids[0]]);
});

it('says in the history how many cards are hidden', function (): void {
    $blocks = [($this->text)('Summer offers', $this->ids[0]), ($this->text)('Christmas row', $this->ids[1])];
    ($this->save)($blocks, []);
    ($this->publish)();
    ($this->save)($blocks, $this->ids);

    expect(RevisionComparison::between($this->region->id, $this->admin, null, null)['fields'])
        ->toBe([['key' => BuiltInFields::HIDDEN_CARDS, 'label' => 'Hidden cards', 'before' => null, 'after' => '2 cards']]);
});

describe('a Custom HTML card', function (): void {
    beforeEach(function (): void {
        // The default theme, whose region takes every card.
        config(['teme.theme_paths' => []]);
        themeActivate('default');
        $this->region = regionCreate($this->admin, 'default');
        $this->ad = ['type' => 'site-code', 'attrs' => ['id' => $this->ids[0], 'code' => '<b>ad</b>', 'origins' => []]];
        // As an editor's screen has it: with its code withheld.
        $this->withheld = ['type' => 'site-code', 'attrs' => ['id' => $this->ids[0], 'code' => null, 'origins' => []]];
    });

    it('puts no code on the site while it is hidden, and shows it only by someone who may manage site code, with the password', function (): void {
        scElevated(fn () => ($this->save)([$this->ad], [$this->ids[0]]));
        // Hidden from the start, publishing puts no code on the site.
        ($this->publish)($this->editor);
        expect(($this->page)())->not->toContain('<b>ad</b>');

        ($this->save)([$this->withheld], [], $this->editor);
        $live = $this->region->fresh()->published_revision_id;

        expect(fn () => ($this->publish)($this->editor))->toThrow(AuthorizationException::class)
            ->and(fn () => ($this->publish)($this->admin))->toThrow(ElevationRequiredException::class)
            ->and(fn () => schedFor($this->region, $this->admin, now()->addHour()->toIso8601String()))->toThrow(ValidationException::class)
            ->and($this->region->fresh()->published_revision_id)->toBe($live);

        scElevated(fn () => ($this->publish)($this->admin));
        expect(($this->page)())->toContain('<b>ad</b>')
            ->and(collect(scLog())->last()['type'])->toBe('site_code.card_published');
    });

    it('is taken off the site by an editor who hides it, with the password, its code kept', function (): void {
        scElevated(function (): void {
            ($this->save)([$this->ad], []);
            ($this->publish)();
        });
        ($this->save)([$this->withheld], [$this->ids[0]], $this->editor);

        expect(fn () => ($this->publish)($this->editor))->toThrow(ElevationRequiredException::class);

        scElevated(fn () => ($this->publish)($this->editor));
        expect(($this->page)())->not->toContain('<b>ad</b>')
            ->and(json_encode($this->region->fresh()->publishedRevision->document))->toContain('<b>ad<\/b>');
    });
});

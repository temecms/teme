<?php

/**
 * Settings a plugin adds to the image, gallery, video and embed cards: what its
 * manifest may declare, what a saved document may hold, and what a page and the
 * editor are told (issue 472).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Cards\Attributes\CardAttributeDeclarations;
use App\Domain\Cards\Attributes\PluginCardAttributes;
use App\Domain\Cards\CardManifest;
use App\Domain\Cards\CardRegistry;
use App\Domain\Cards\DocumentRenderer;
use App\Domain\Cards\Exceptions\InvalidDocumentException;
use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Site\Insertions\InsertionPoints;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Teme\Contracts\Insertions\ArticleFacts;
use Teme\Contracts\Insertions\InsertionContributor;
use Teme\Contracts\Plugins\Capability;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

/** An image card whose plugin settings are `$plugins`. */
function cardMarksImage(array $plugins): array
{
    return ['type' => 'doc', 'content' => [['type' => 'image', 'attrs' => ['id' => '01K5Z9P2QH7N3X4C8V6B0M1T3B', 'mediaId' => '01K5Z9P2QH7N3X4C8V6B0M1T2A', 'plugins' => $plugins]]]];
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->author = User::factory()->create()->assignRole('editor');
    edFixtureMedia($this->author);
    PluginFixtures::use('cardmarks');
    $manifest = app(PluginRegistry::class)->find('tests/cardmarks')->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/cardmarks', $manifest->version(), $manifest->capabilities(), [], [], null));
});

afterEach(fn () => PluginFixtures::forget());

it('accepts a card whose plugin settings are declared, of the declared kind', function (): void {
    docValidate(cardMarksImage(['cardmarks' => ['nopin' => true, 'note' => 'Hello', 'ads' => 'none']]));
    docValidate(cardMarksImage([]));
    docValidate(cardMarksImage(['cardmarks' => ['nopin' => null]]));
})->throwsNoExceptions();

it('refuses a setting the plugin never declared, one of the wrong kind, and a choice it does not offer', function (string $label, array $plugins): void {
    expect(fn () => docValidate(cardMarksImage($plugins)))->toThrow(InvalidDocumentException::class);
})->with([
    'an undeclared key' => ['undeclared', ['cardmarks' => ['pinning' => true]]],
    'text for a switch' => ['kind', ['cardmarks' => ['nopin' => 'yes']]],
    'a choice it does not offer' => ['choice', ['cardmarks' => ['ads' => 'always']]],
    'a note longer than 200 characters' => ['long', ['cardmarks' => ['note' => str_repeat('a', 201)]]],
    'a list instead of an object' => ['list', ['cardmarks' => ['x', 'y']]],
]);

it('refuses a setting declared for another card', function (): void {
    $gallery = ['type' => 'doc', 'content' => [['type' => 'gallery', 'attrs' => ['id' => '01K5Z9P2QH7N3X4C8V6B0M1T3C', 'mediaIds' => ['01K5Z9P2QH7N3X4C8V6B0M1T2A', '01K5Z9P2QH7N3X4C8V6B0M1T2B'], 'plugins' => ['cardmarks' => ['note' => 'Only images have a note']]]]]];

    expect(fn () => docValidate($gallery))->toThrow(InvalidDocumentException::class);
});

it('keeps the values of a plugin that is off or gone through a save, and draws none of them', function (): void {
    $document = cardMarksImage(['cardmarks' => ['nopin' => true], 'sharely' => ['nopin' => true], 'gone' => ['note' => 'kept']]);
    $item = lifecycleDraft($this->author, 'Harbour');

    PluginRecord::query()->where('code', 'cardmarks')->update(['state' => PluginRecord::DISABLED]);
    app(PluginRecords::class)->changed();

    // Nothing declares cardmarks' settings now, so its entry is held as it is, not checked against a declaration.
    $saved = docSave($item, $this->author, cardMarksImage(['cardmarks' => ['nopin' => true, 'pinning' => 'whatever'], 'sharely' => ['nopin' => true], 'gone' => ['note' => 'kept']]));
    $stored = (array) $saved->workingRevision->document;

    expect($stored['content'][0]['attrs']['plugins'])->toEqual(['cardmarks' => ['nopin' => true, 'pinning' => 'whatever'], 'sharely' => ['nopin' => true], 'gone' => ['note' => 'kept']])
        ->and(app(DocumentRenderer::class)->html($stored))->not->toContain('data-cardmarks');

    app(PluginRecords::class)->changed();
    expect($document)->not->toBe([]);
});

it('puts the settings in the editor’s manifest, each under its plugin’s name', function (): void {
    $settings = CardManifest::forBrowser(app(CardRegistry::class))['cardAttributes'];

    expect(array_map(fn (array $setting): string => $setting['card'].'.'.$setting['key'], $settings))->toBe(['image.nopin', 'image.note', 'image.ads', 'gallery.nopin'])
        ->and($settings[0])->toMatchArray(['code' => 'cardmarks', 'plugin' => 'Card marks', 'type' => 'boolean', 'label' => 'Don\'t offer for pinning', 'default' => false])
        ->and($settings[2]['options'])->toBe([['value' => 'auto', 'label' => 'Automatic'], ['value' => 'none', 'label' => 'None']]);
});

it('gives a plugin its values from the card’s data, only for settings it declares', function (): void {
    $values = app(PluginCardAttributes::class)->valuesOf('image', ['plugins' => ['cardmarks' => ['nopin' => true, 'ads' => 'bad', 'note' => 'Hi'], 'sharely' => ['nopin' => true]]]);

    expect($values)->toBe(['cardmarks' => ['nopin' => true, 'note' => 'Hi']]);
});

it('writes a note with a backslash or a dollar sign as it was typed (issue 1731)', function (string $note): void {
    $html = app(PluginCardAttributes::class)->mark('<figure class="image"><img src="a.jpg"></figure>', 'image', ['plugins' => ['cardmarks' => ['note' => $note]]]);

    expect($html)->toBe('<figure data-cardmarks-note="'.e($note).'" class="image"><img src="a.jpg"></figure>');
})->with(['C:\1', 'one\\\\two', 'costs $1 or ${2}']);

it('checks the declarations: card, key, kind, options and the capability', function (): void {
    $validator = app(ContributionsValidator::class);
    $entry = fn (array $changes = []): array => array_replace(['card' => 'image', 'key' => 'nopin', 'type' => 'boolean', 'label' => 'No pin'], $changes);
    $errors = fn (array $entries, array $capabilities = [Capability::CardsAttributes->value]): array => $validator->errors(['cardAttributes' => $entries], '1.0.0', $capabilities);

    expect($errors([$entry()]))->toBe([])
        ->and($errors([$entry()], [Capability::ContentRead->value]))->toBe(['It declares card settings, but the plugin doesn’t ask for cards.attributes.'])
        ->and($errors([$entry(['card' => 'paragraph'])]))->toContain('A card setting’s card must be image, gallery, video or embed.')
        ->and($errors([$entry(['type' => 'number'])]))->toContain('A card setting’s type must be boolean, text or select.')
        ->and($errors([$entry(), $entry()]))->toBe(['Two settings of one card can’t share the key nopin.'])
        ->and($errors([$entry(['type' => 'select'])]))->toContain('A select card setting needs 2 to 20 options.')
        ->and($errors([$entry(['type' => 'select', 'options' => [['value' => 'a', 'label' => 'A'], ['value' => 'b', 'label' => 'B']], 'default' => 'c'])]))->toContain('A select card setting’s default must be one of its options.')
        ->and($errors([$entry(['options' => [['value' => 'a', 'label' => 'A']]])]))->toContain('Only a select card setting has options.');
});

it('states the declaration limits as the schema does', function (): void {
    $schema = json_decode((string) file_get_contents(base_path('packages/teme-contracts/schema/teme-plugin.schema.json')), true, 512, JSON_THROW_ON_ERROR);
    $attributes = $schema['properties']['contributes']['properties']['cardAttributes'];
    $between = fn (string $pattern): string => substr($pattern, 1, -2);

    expect($attributes['maxItems'])->toBe(CardAttributeDeclarations::MOST)
        ->and($attributes['items']['properties']['card']['enum'])->toBe(CardAttributeDeclarations::CARDS)
        ->and($attributes['items']['properties']['type']['enum'])->toBe(CardAttributeDeclarations::TYPES)
        ->and($attributes['items']['properties']['key']['pattern'])->toBe($between(CardAttributeDeclarations::KEY))
        ->and($attributes['items']['properties']['options']['maxItems'])->toBe(CardAttributeDeclarations::MOST_OPTIONS)
        ->and($schema['properties']['capabilities']['items']['enum'])->toContain('cards.attributes');
});

it('reads the declared settings as the consent records them', function (): void {
    $declared = CardAttributeDeclarations::declared(new Manifest(['contributes' => ['cardAttributes' => [
        ['card' => 'embed', 'key' => 'lazy', 'type' => 'boolean', 'label' => 'Lazy'],
    ]]]));

    expect($declared)->toBe([['card' => 'embed', 'key' => 'lazy', 'type' => 'boolean', 'label' => 'Lazy', 'default' => false, 'options' => []]]);
});

it('gives article contributors the plugin settings of the cards in the article', function (): void {
    $item = pageArticle($this->author, 'Marked story', words: 20);
    docSave($item, $this->author, cardMarksImage(['cardmarks' => ['nopin' => true, 'note' => 'Hi']]));
    listsPublish($item, $this->author);

    $seen = (object) ['cards' => null];
    app()->instance('test.cardmarks.facts', new readonly class($seen) implements InsertionContributor
    {
        public function __construct(private object $seen) {}

        public function precedence(): string
        {
            return 'core';
        }

        public function insertions(ArticleFacts $article): array
        {
            $this->seen->cards = $article->cards;

            return [];
        }
    });
    app()->tag(['test.cardmarks.facts'], InsertionPoints::CONTRIBUTORS);

    addrGet('/marked-story/')->assertOk();

    expect($seen->cards)->toBe([['card' => 'image', 'plugins' => ['cardmarks' => ['nopin' => true, 'note' => 'Hi']]]]);
});

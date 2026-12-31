<?php

/**
 * Tests a theme's own words in each of the site's languages (issue 1940): which words a page
 * shows, the theme's by language and the site's over them, drafted, previewed and published
 * with the rest of the design, and what a manifest may bring.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Design\Operations\DiscardDesignDraft;
use App\Domain\Design\Operations\Input\DiscardDesignDraftInput;
use App\Domain\Design\Operations\Input\PublishDesignInput;
use App\Domain\Design\Operations\Input\SaveDesignDraftInput;
use App\Domain\Design\Operations\PublishDesign;
use App\Domain\Design\Operations\SaveDesignDraft;
use App\Domain\Design\Queries\DesignScreen;
use App\Domain\Themes\ManifestValidator;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Languages\Languages;
use Tests\Fixtures\Languages\LanguageSite;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    // English (en-GB) is the default; French is shown and Spanish hidden.
    $this->site = LanguageSite::build();
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/worded')]]);
    themeActivate('worded');
    $this->actor = (string) $this->site->admin->id;
    $this->save = fn (array $values): array => app(SaveDesignDraft::class)->execute(new SaveDesignDraftInput(['theme.worded' => $values], $this->actor));
    $this->publish = fn (array $values): array => [($this->save)($values), app(PublishDesign::class)->execute(new PublishDesignInput($this->actor))][1];
    // The header line, the button's words and address, and the footer note, as a page shows them.
    $this->shown = function (string $address): array {
        preg_match('~<p id="words">(.*?)</p>~s', (string) addrGet($address)->assertOk()->getContent(), $found);

        return explode('|', html_entity_decode($found[1] ?? ''));
    };
});

it('shows the theme’s words in the page’s language, and its own default where it brings none', function (): void {
    expect(($this->shown)('/'))->toBe(['', 'Subscribe', '', 'Made with care.'])
        ->and(($this->shown)('/fr/'))->toBe(['', 'S’abonner', '', 'Made with care.']);

    Languages::set(['fr', 'es']);
    expect(($this->shown)('/es/')[1])->toBe('Subscribe');
});

it('shows the first that isn’t empty: the site’s in the language, the theme’s in it, the site’s default, the theme’s own', function (): void {
    ($this->publish)(['header_line' => 'News from the quay', 'button_words' => 'Join us', 'button_link' => 'https://example.org/en', 'footer_note' => 'Write to us.']);
    Languages::set(['fr', 'es']);

    // French has the theme's words for the button; Spanish has none, so the site's English shows.
    expect(($this->shown)('/fr/'))->toBe(['News from the quay', 'S’abonner', 'https://example.org/en', 'Write to us.'])
        ->and(($this->shown)('/es/'))->toBe(['News from the quay', 'Join us', 'https://example.org/en', 'Write to us.']);

    ($this->publish)(['header_line@fr' => 'Nouvelles du quai', 'button_words@fr' => 'Rejoignez-nous', 'button_link@fr' => 'https://example.org/fr', 'footer_note@es' => 'Escríbanos.']);

    expect(($this->shown)('/fr/'))->toBe(['Nouvelles du quai', 'Rejoignez-nous', 'https://example.org/fr', 'Write to us.'])
        ->and(($this->shown)('/es/')[3])->toBe('Escríbanos.')
        ->and(($this->shown)('/'))->toBe(['News from the quay', 'Join us', 'https://example.org/en', 'Write to us.']);

    // Emptied, each goes back to what is under it.
    ($this->publish)(['button_words@fr' => '', 'header_line@fr' => '', 'button_words' => '']);
    expect(($this->shown)('/fr/'))->toBe(['News from the quay', 'S’abonner', 'https://example.org/fr', 'Write to us.'])
        ->and(($this->shown)('/es/')[1])->toBe('Subscribe')->and(($this->shown)('/')[1])->toBe('Subscribe');
});

it('keeps a word in a language that is the default’s, when the theme would bring its own there', function (): void {
    ($this->publish)(['button_words' => 'Newsletter']);
    ($this->publish)(['button_words@fr' => 'Newsletter']);

    expect(($this->shown)('/fr/')[1])->toBe('Newsletter');
});

it('leaves an emptied box empty when the theme’s default is one text, as before', function (): void {
    ($this->publish)(['footer_note' => '']);
    expect(($this->shown)('/')[3])->toBe('')->and(($this->shown)('/fr/')[3])->toBe('');
});

it('drafts words beside the rest: previewed, counted, discarded and recorded when published', function (): void {
    ($this->save)(['header_line@fr' => 'Nouvelles du quai']);
    $link = $this->actingAs($this->site->admin)->postJson('/admin/themes/preview-link', ['path' => '/fr/', 'embed' => true])->assertOk()->json('url');

    expect(($this->shown)($link)[0])->toBe('Nouvelles du quai')->and(($this->shown)('/fr/')[0])->toBe('');

    $data = app(DesignScreen::class)->data();
    expect($data['draft']['count'])->toBe(1)->and($data['words']['values']['fr'])->toBe(['header_line' => 'Nouvelles du quai']);

    // Put back to what is live, it leaves the draft.
    expect(($this->save)(['header_line@fr' => '']))->toBe(['theme.worded' => []]);
    ($this->save)(['header_line@fr' => 'Nouvelles du quai']);
    app(DiscardDesignDraft::class)->execute(new DiscardDesignDraftInput($this->actor));
    expect(app(DesignScreen::class)->data()['draft'])->toBeNull();

    expect(($this->publish)(['header_line@fr' => 'Nouvelles du quai']))->toBe(['theme.worded'])
        ->and(json_decode((string) DB::table('settings_changes')->where('group_key', 'theme.worded')->latest('id')->value('changed_keys'), true))->toBe(['fr.header_line']);
});

it('drops a drafted word whose language the site no longer has', function (): void {
    ($this->save)(['header_line@es' => 'Noticias', 'wide' => true]);
    Languages::set(['fr']);

    expect(app(PublishDesign::class)->execute(new PublishDesignInput($this->actor)))->toBe(['theme.worded'])
        ->and(DB::table('settings')->where('group_key', 'theme.worded')->value('translations'))->toBeNull();
});

it('refuses words for a setting that holds none, a language the site doesn’t have, and an address that isn’t one', function (string $key, string $value): void {
    expect(fn () => ($this->save)([$key => $value]))->toThrow(fn (ValidationException $refused) => expect(array_keys($refused->errors()))->toBe(["groups.theme.worded.{$key}"]));
})->with([
    'a switch' => ['wide@fr', '1'],
    'a menu' => ['side_menu@fr', ''],
    'nothing' => ['nowhere@fr', 'x'],
    'another language' => ['header_line@de', 'x'],
    'the default language' => ['header_line@en-GB', 'x'],
    'an address' => ['button_link@fr', 'not an address'],
]);

it('gives the screen each language, its pages, the site’s words and the theme’s', function (): void {
    ($this->publish)(['footer_note@fr' => 'Écrivez-nous.']);

    $words = app(DesignScreen::class)->data()['words'];
    expect($words['keys'])->toBe(['header_line', 'button_words', 'button_link', 'footer_note'])
        ->and(array_column($words['languages'], 'name', 'tag'))->toBe(['en-GB' => 'English (United Kingdom)', 'fr' => 'Français', 'es' => 'Español'])
        ->and($words['languages'][1]['paths'])->toBe(['site' => '/fr/', 'content' => '/fr/bonjour/', 'archive' => '/fr/category/actualites/'])
        ->and($words['values'])->toBe(['fr' => ['footer_note' => 'Écrivez-nous.'], 'es' => []])
        ->and($words['brought'])->toBe(['button_words' => ['en-GB' => 'Subscribe', 'fr' => 'S’abonner']])
        ->and($words['own'])->toBe(['button_words' => ['words' => 'Subscribe', 'language' => 'English']]);
});

it('takes a text’s default as words by language, and nothing else’s', function (string $type, mixed $default, bool $valid): void {
    $manifest = pageManifest(['settings' => [['key' => 'note', 'type' => $type, 'label' => 'Note', 'fieldset' => 'site', 'default' => $default]]]);
    $errors = array_filter(app(ManifestValidator::class)->errors($manifest, base_path('tests/Fixtures/themes/plain')), fn (string $error): bool => str_contains($error, '"note"'));

    expect($errors === [])->toBe($valid);
})->with([
    'text' => ['text', ['en' => 'Subscribe', 'pt-BR' => 'Assine'], true],
    'long text' => ['textarea', ['fr' => 'Bonjour'], true],
    'one text' => ['text', 'Subscribe', true],
    'an address' => ['url', ['en' => 'https://example.org'], false],
    'no language' => ['text', [], false],
    'a list with no languages' => ['text', ['Subscribe'], false],
    'a language Teme doesn’t know' => ['text', ['xx' => 'Subscribe'], false],
    'empty words' => ['text', ['en' => ' '], false],
]);

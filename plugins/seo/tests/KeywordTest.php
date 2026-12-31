<?php

declare(strict_types=1);

namespace Teme\Seo\Tests;

use App\Domain\Contents\Models\Content;
use App\Domain\Plugins\LoadedPlugins;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Component\HttpFoundation\Response;
use Teme\Contracts\Editor\CheckedItem;
use Teme\Contracts\Editor\CheckResult;
use Teme\Contracts\Plugins\ActionAnswer;
use Teme\Contracts\Plugins\ActionRequest;
use Teme\Contracts\Plugins\HandlesActions;
use Teme\Seo\Keywords\Keyword;
use Teme\Seo\Keywords\KeywordChecks;
use Teme\Seo\Storage\ItemIndex;
use Teme\Seo\Tests\Support\SeoTestCase;
use Teme\Testing\Person;

require_once __DIR__.'/Support/SeoTestCase.php';

/**
 * The target keyword: its matching, its checks in the editor, and its column, filter and bulk editor.
 */
final class KeywordTest extends SeoTestCase
{
    /**
     * @return array<string, array{string, string, int}>
     */
    public static function uses(): array
    {
        return [
            'letter case' => ['nest wifi', 'Nest WiFi is here.', 1],
            'a hyphen in the text' => ['wifi', 'Is Wi-Fi 7 worth it? WiFi 6 is fine.', 2],
            'a hyphen in the keyword' => ['wi-fi router', 'The best wifi router, or a wi-fi router', 2],
            'words joined by a hyphen' => ['nest wifi', 'A Nest-WiFi point', 1],
            'accents' => ['café', 'The CAFE by the river, a café', 2],
            'an apostrophe' => ['women’s shoes', "Women's shoes on sale", 1],
            'punctuation between' => ['nest wifi', 'Nest, WiFi', 1],
            'whole words only' => ['art', 'Start the party with art', 1],
            'twice side by side' => ['tea', 'tea tea', 2],
            'a script without spaces' => ['東京', '美しい東京の夜、東京駅', 2],
            'Hindi vowel signs' => ['हिन्दी', 'यह हिन्दी है', 1],
            'not there' => ['roses', 'Tulips only', 0],
        ];
    }

    #[DataProvider('uses')]
    #[TestDox('counts a keyword as readers would: $_dataName')]
    public function test_it_counts_a_keyword_as_readers_would(string $keyword, string $text, int $times): void
    {
        expect(Keyword::from($keyword)?->count($text))->toBe($times);
    }

    #[TestDox('takes words with no letter or digit as no keyword, and tells what an address can’t')]
    public function test_it_takes_words_with_no_letter_as_no_keyword_and_tells_what_an_address_cant(): void
    {
        expect(Keyword::from('  – '))->toBeNull()
            ->and(Keyword::from(null))->toBeNull()
            ->and(Keyword::from('Wi-Fi  Router')?->words)->toBe('Wi-Fi Router')
            ->and(Keyword::from('Wi-Fi Router')?->key())->toBe(Keyword::from('wifi router')?->key())
            ->and(Keyword::from('nest wifi')?->inSlug('google-nest-wifi-review'))->toBeTrue()
            ->and(Keyword::from('review of nest')?->inSlug('nest-of-review'))->toBeTrue()
            ->and(Keyword::from('mesh')?->inSlug('google-nest'))->toBeFalse()
            ->and(Keyword::from('東京')?->inSlug('tokyo'))->toBeNull()
            ->and(Keyword::from('mesh')?->inSlug(''))->toBeNull();
    }

    #[TestDox('says each place that uses the keyword and each that doesn’t, leading to the field that can fix it')]
    public function test_it_says_each_place_that_uses_the_keyword_and_each_that_doesnt(): void
    {
        $results = $this->check('nest wifi', [
            seoParagraph('Nest WiFi covers a large home.'),
            seoHeading('Setting it up'),
            ['type' => 'image', 'attrs' => ['alt' => 'A Nest Wifi point on a shelf']],
            ['type' => 'image', 'attrs' => ['alt' => '', 'decorative' => true]],
        ], ['seo_title' => 'Nest Wifi reviewed', 'meta_description' => 'Our verdict.']);

        expect(array_map(fn (CheckResult $result): array => [$result->check, $result->state, $result->field], $results))->toBe([
            ['keyword', 'ok', null],
            ['keyword-title', 'ok', null],
            ['keyword-address', 'ok', null],
            ['keyword-first', 'ok', null],
            ['keyword-description', 'improve', 'meta_description'],
            ['keyword-headings', 'improve', null],
            ['keyword-images', 'ok', null],
            ['keyword-use', 'ok', null],
            ['keyword-others', 'ok', null],
        ])->and($results[7]->message)->toBe('1 in 9 words.')
            // The first line is the one Teme shows under the field on the Search tab.
            ->and($results[0]->message)->toBe('Used in 4 of 6 places.')
            ->and($results[0]->ownField)->toBe('keyword')
            ->and($this->check('mango', [])[0]->state)->toBe('improve')
            ->and($this->check('mango', [])[0]->message)->toBe('Used in 0 of 3 places.');
    }

    #[TestDox('has its keyword on the Search tab and in Quick edit, on posts and pages')]
    public function test_it_has_its_keyword_on_the_search_tab_and_in_quick_edit(): void
    {
        $item = seoWrite($this->editor, 'Feeding roses', fields: ['keyword' => 'rose care']);
        $this->signIn($this->editor);
        $props = fn (string $address): array => (array) $this->get($address)->assertOk()->viewData('page')['props'];

        expect(array_column($props(route('content.edit', $item->id))['searchTabs'], 'placement'))->toBe(['search'])
            ->and(array_column($props('/admin/posts')['quickEditFields'][0]['fields'], 'key'))->toBe(['keyword'])
            ->and($props('/admin/posts?type=page')['quickEditFields'])->not->toBe([]);
    }

    #[TestDox('asks only for a keyword while there is none, and says nothing of parts the item doesn’t have')]
    public function test_it_asks_only_for_a_keyword_while_there_is_none(): void
    {
        $none = $this->check('', [seoParagraph('Words.')]);

        expect($none)->toHaveCount(1)
            ->and($none[0]->message)->toBe('None yet.')
            ->and($none[0]->ownField)->toBe('keyword')
            ->and(array_column($this->check('tea', []), 'check'))->toBe(['keyword', 'keyword-title', 'keyword-address', 'keyword-description', 'keyword-others']);
    }

    #[TestDox('warns when a long text repeats the keyword far too often')]
    public function test_it_warns_when_a_long_text_repeats_the_keyword_far_too_often(): void
    {
        $use = fn (int $times): string => array_column($this->check('tea', [seoParagraph(str_repeat('tea ', $times).str_repeat('word ', 200 - $times))]), 'state', 'check')['keyword-use'];

        expect($use(5))->toBe('ok')->and($use(12))->toBe('improve');
    }

    #[TestDox('names a published item with the same keyword in the same language, and never a draft')]
    public function test_it_names_a_published_item_with_the_same_keyword_and_never_a_draft(): void
    {
        seoWrite($this->editor, 'A secret draft', fields: ['keyword' => 'mesh wifi'], publish: false);
        $other = fn (): CheckResult => array_column($this->check('Mesh Wi-Fi', []), null, 'check')['keyword-others'];

        expect($other()->state)->toBe('ok');

        seoWrite($this->editor, 'Best mesh systems', fields: ['keyword' => 'mesh wifi']);

        expect($other()->state)->toBe('improve')
            ->and($other()->message)->toBe('“Best mesh systems” has it too, so the two compete in search.');
    }

    #[TestDox('keeps the keyword an item is saved with in the index, and drops it when it is cleared')]
    public function test_it_keeps_the_keyword_an_item_is_saved_with_in_the_index(): void
    {
        $item = seoWrite($this->editor, 'Feeding roses', fields: ['keyword' => 'Rose care']);
        $row = fn (): array => (array) DB::table('seo_items')->where('id', $item->id)->first(['keyword', 'keyword_key', 'keyword_state']);

        expect($row())->toBe(['keyword' => 'Rose care', 'keyword_key' => 'rose care', 'keyword_state' => 'set']);

        $this->saveInBulk($item->id, ['title' => 'Feeding roses', 'keyword' => ''])->assertSessionHasNoErrors();

        expect($row())->toBe(['keyword' => '', 'keyword_key' => '', 'keyword_state' => 'none']);
    }

    #[TestDox('sets a keyword from Titles and descriptions as a revision of the draft, and finds the items without one')]
    public function test_it_sets_a_keyword_from_titles_and_descriptions(): void
    {
        $item = seoWrite($this->editor, 'Planting tulips');
        $rows = fn (array $ask, callable $assert) => $this->get(route('plugins.area.show', ['code' => 'seo', 'page' => 'titles', 't' => ['titles' => $ask]]))
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps('block_titles', $assert));

        $this->signIn($this->editor);
        $rows(['filters' => ['missing' => 'keyword']], fn (Assert $reload) => $reload->where('block_titles.total', 1));

        $this->saveInBulk($item->id, ['title' => 'Planting tulips', 'keyword' => 'when to plant tulips'])->assertSessionHasNoErrors();

        $rows(['filters' => ['missing' => 'keyword']], fn (Assert $reload) => $reload->where('block_titles.total', 0));
        $rows(['search' => 'when to plant'], fn (Assert $reload) => $reload->where('block_titles.rows.0.cells.keyword.value', 'when to plant tulips'));

        $revision = DB::table('contents')->where('id', $item->id)->value('working_revision_id');

        expect(json_decode((string) DB::table('content_revisions')->where('id', $revision)->value('fields'), true)['plugin_seo'])->toBe(['keyword' => 'when to plant tulips']);
    }

    #[TestDox('filters the posts by whether they have a keyword, and shows it in its column')]
    public function test_it_filters_the_posts_by_whether_they_have_a_keyword(): void
    {
        $with = seoWrite($this->editor, 'Feeding roses', fields: ['keyword' => 'rose care']);
        $without = seoWrite($this->editor, 'Planting tulips');
        $shown = fn (string $value): array => array_column((array) $this->get('/admin/posts?'.http_build_query([$this->filterKey() => $value]))->assertOk()->viewData('page')['props']['rows'], 'id');

        $this->signIn($this->editor);

        expect($shown('set'))->toBe([$with->id])
            ->and($shown('none'))->toBe([$without->id])
            ->and((new ItemIndex)->keywords([$with->id, $without->id]))->toEqual([$with->id => 'rose care', $without->id => '']);
    }

    /**
     * The key the posts list gives Teme SEO's filter in its address.
     */
    private function filterKey(): string
    {
        $filters = (array) $this->get('/admin/posts')->assertOk()->viewData('page')['props']['listFilters'];

        expect(array_column($filters, 'label'))->toBe(['Keyword']);

        return (string) $filters[0]['key'];
    }

    /**
     * What the checks say of an item with this keyword and body.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, mixed>  $fields
     *
     * @return list<CheckResult>
     */
    private function check(string $keyword, array $blocks, array $fields = []): array
    {
        return (new KeywordChecks(new ItemIndex))->check(new CheckedItem(
            '01kbbbbbbbbbbbbbbbbbbbbbbb', '01kaaaaaaaaaaaaaaaaaaaaaaa', 'post', 'en', 'A title', 'google-nest-wifi',
            ['type' => 'doc', 'content' => $blocks], '', $fields, [], $keyword === '' ? [] : ['keyword' => $keyword], '1', 'en',
        ));
    }

    /**
     * Saves an item's form on Teme SEO's pages, as the editor.
     *
     * @param  array<string, mixed>  $values
     *
     * @return TestResponse<Response>
     */
    private function saveInBulk(string $itemId, array $values): TestResponse
    {
        $this->signIn($this->editor);

        return $this->post(route('plugins.area.save', ['code' => 'seo', 'record' => 'entry', 'id' => $itemId]), ['values' => $values]);
    }

    #[TestDox('sets a target keyword another plugin gives, and never replaces one the item has (issue 1303)')]
    public function test_it_sets_a_keyword_another_plugin_gives_and_never_replaces_one(): void
    {
        $item = $this->draft('Ferry guide');
        $this->signIn($this->editor);
        $plugin = app(LoadedPlugins::class)->running()['teme/seo'];
        assert($plugin instanceof HandlesActions);
        $ask = fn (string $keyword, ?Person $as = null): ActionAnswer => $plugin->handle(new ActionRequest('writer', 'set-keyword', ['itemId' => $item->id, 'keyword' => $keyword], (string) ($as ?? $this->editor)->id));
        $keyword = fn (): mixed => (array) Content::query()->findOrFail($item->id)->workingRevision->fields['plugin_seo'];

        expect($ask('  ferry times ')->accepted)->toBeTrue()
            ->and($keyword())->toBe(['keyword' => 'ferry times'])
            ->and($ask('ferry times')->accepted)->toBeTrue()
            ->and($ask('boat fares')->accepted)->toBeFalse()
            ->and($ask(' ')->accepted)->toBeFalse()
            ->and($keyword())->toBe(['keyword' => 'ferry times']);

        $contributor = $this->person('contributor');
        $this->signIn($contributor);

        expect($ask('mine', $contributor)->accepted)->toBeFalse();
    }
}

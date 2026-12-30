<?php

declare(strict_types=1);

use App\Domain\Addresses\PathProjection;
use App\Domain\Plugins\Doors\PluginDoors;
use App\Domain\Taxonomy\Operations\CreateTerm;
use App\Domain\Taxonomy\Operations\Input\SaveTermInput;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\LinkAddresses;
use Teme\Contracts\Site\AddressAnswer;
use Teme\Contracts\Site\AddressAnswers;
use Teme\Contracts\Taxonomy\TermReader;
use Teme\Contracts\Taxonomy\TermRef;

uses(RefreshDatabase::class);

/*
 * The readers a plugin granted content.read is given beside ContentReader:
 * terms, where links by ID lead, and what the site answers at an address.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['app.url' => 'http://localhost']);
    $this->editor = User::factory()->create(['name' => 'Eddie Editor'])->assignRole('editor');
    $this->doors = fn (array $capabilities = ['content.read']): array => app(PluginDoors::class)->for('tests/librarian', 'librarian', $capabilities, []);
    $this->term = fn (string $name, string $taxonomy = 'category'): string => (string) app(CreateTerm::class)->execute(new SaveTermInput($taxonomy, $name, null, null, null, (string) $this->editor->id))->id;
});

it('reads terms by ID, and a taxonomy’s a page at a time (issue 1766)', function (): void {
    $harbour = ($this->term)('Harbour');
    $ferries = ($this->term)('Ferries');
    $tag = ($this->term)('Night', 'tag');
    $terms = ($this->doors)()[TermReader::class];
    $names = fn (array $given): array => array_map(fn (TermRef $term): string => $term->name, $given);

    expect($names($terms->byId([$harbour, $tag, '01jvm0000000000000000000aa'])))->toBe([$harbour => 'Harbour', $tag => 'Night'])
        ->and($terms->byId([$harbour])[$harbour]->slug)->toBe('harbour');

    $all = [];
    $after = null;

    do {
        $page = $terms->in('category', $after, 1);
        $all = [...$all, ...$names($page)];
        $after = $page === [] ? null : $page[0]->id;
    } while ($after !== null);

    expect($all)->toContain('Harbour', 'Ferries')->not->toContain('Night')
        ->and($all)->toBe(array_values(array_unique($all)))
        ->and($ferries)->toBeString();
});

it('refuses a taxonomy the site doesn’t have, and values outside its bounds', function (Closure $ask): void {
    expect(fn () => $ask(($this->doors)()[TermReader::class]))->toThrow(InvalidArgumentException::class);
})->with([
    'an unknown taxonomy' => [fn (TermReader $terms) => $terms->in('planet')],
    'no terms' => [fn (TermReader $terms) => $terms->in('category', limit: 0)],
    'too many terms' => [fn (TermReader $terms) => $terms->in('category', limit: 501)],
    'too many IDs' => [fn (TermReader $terms) => $terms->byId(array_fill(0, 501, 'x'))],
]);

it('gives the address a link by ID leads to, and null for one no reader may follow (issue 1773)', function (): void {
    $live = addrPublished($this->editor, 'Ferry fares');
    $draft = lifecycleDraft($this->editor, 'Not yet');
    $private = addrPublished($this->editor, 'Members only');
    DB::table('contents')->where('id', $private->id)->update(['visibility' => 'private']);
    $term = ($this->term)('Harbour');
    $links = ["teme:content/{$live->id}", "teme:content/{$live->id}#prices", "teme:content/{$draft->id}", "teme:content/{$private->id}", "teme:term/{$term}", 'https://elsewhere.example/', 'teme:nonsense/1'];

    expect(($this->doors)()[LinkAddresses::class]->of($links))->toBe([
        $links[0] => 'http://localhost/ferry-fares/',
        $links[1] => 'http://localhost/ferry-fares/#prices',
        $links[2] => null,
        $links[3] => null,
        $links[4] => 'http://localhost/category/harbour/',
        $links[5] => null,
        $links[6] => null,
    ])
        ->and(fn () => ($this->doors)()[LinkAddresses::class]->of(array_fill(0, 501, 'x')))->toThrow(InvalidArgumentException::class);
});

it('says what the site answers at its own addresses, and that it can’t say for a file, a feed or Teme’s own (issue 1771)', function (): void {
    $item = addrPublished($this->editor, 'Ferry fares');
    addrRename($item, 'ferry-fares-2026', $this->editor);
    rdSaved('/old-fares', item: $item->id);
    rdSaved('/withdrawn', status: 410);
    $asked = ['/ferry-fares-2026/', 'http://localhost/ferry-fares/', '/old-fares', '/withdrawn/', '/never-was/', '/files/map.pdf', '/feed/', '/admin/content', '/.well-known/security.txt'];

    $answers = array_map(fn (AddressAnswer $answer): array => [$answer->by, $answer->status, $answer->location], ($this->doors)()[AddressAnswers::class]->at($asked));

    expect($answers)->toBe([
        $asked[0] => ['page', 200, null],
        $asked[1] => ['redirect', 301, 'http://localhost/ferry-fares-2026/'],
        $asked[2] => ['redirect', 301, 'http://localhost/ferry-fares-2026/'],
        $asked[3] => ['nothing', 410, null],
        $asked[4] => ['nothing', 404, null],
        $asked[5] => ['unknown', null, null],
        $asked[6] => ['unknown', null, null],
        $asked[7] => ['unknown', null, null],
        $asked[8] => ['unknown', null, null],
    ]);
});

it('answers as for a visitor who isn’t signed in, whoever asks', function (): void {
    lifecycleDraft($this->editor, 'Not yet');
    $this->actingAs($this->editor);

    expect(($this->doors)()[AddressAnswers::class]->at(['/not-yet/'])['/not-yet/']->by)->toBe(AddressAnswer::NOTHING);
});

it('refuses another site’s address, and more than 200 at once', function (array $addresses): void {
    expect(fn () => ($this->doors)()[AddressAnswers::class]->at($addresses))->toThrow(InvalidArgumentException::class);
})->with([
    'another site' => [['https://elsewhere.example/']],
    'too many' => [array_map(fn (int $n): string => "/p{$n}/", range(1, 201))],
]);

it('gives a published item’s terms and credits as its page shows them, not a later draft’s (issue 1766)', function (): void {
    $harbour = ($this->term)('Harbour');
    $night = ($this->term)('Night', 'tag');
    $later = ($this->term)('Later');
    app(PathProjection::class)->syncUser($this->editor);
    $item = pagePublish($this->editor, 'Ferry fares', [docText()], [], [$harbour, $night], null);
    docSave($item, $this->editor, docWith(docText()), terms: [$later]);

    $body = ($this->doors)()[ItemBodyReader::class]->body((string) $item->id);

    expect(array_map(fn (array $terms): array => array_map(fn (TermRef $term): string => $term->name, $terms), $body->terms))->toEqual(['category' => ['Harbour'], 'tag' => ['Night']])
        ->and($body->credits)->toHaveCount(1)
        ->and($body->credits[0]->name)->toBe('Eddie Editor')
        ->and($body->credits[0]->address)->toStartWith('http://localhost/author/')
        ->and(json_encode($body->credits))->not->toContain($this->editor->email);
});

it('is offered with content.read only', function (): void {
    expect(array_intersect([TermReader::class, LinkAddresses::class, AddressAnswers::class], array_keys(($this->doors)(['media.read', 'people.read']))))->toBe([]);
});

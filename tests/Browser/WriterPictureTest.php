<?php

declare(strict_types=1);

use App\Domain\People\Credit;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\People\Credited;

uses(RefreshDatabase::class);

/*
 * The writers' pictures beside a byline (issue 1944), as drawn: up to
 * three, overlapping, their initials where they have no picture, on one
 * line with the words and never wider than a phone.
 */
beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; a real browser needs core's built styles.
    $this->withVite();
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => []]);
    themeActivate('default');
    [$ada, $ben, $zoe] = array_map(fn (string $name): User => User::factory()->create(['name' => $name])->assignRole('editor'), ['Ada Bello', 'Ben Okoro', 'Zoe Adams-Fitzgerald']);
    $article = pageArticle($ada, 'Three of us', excerpt: 'Written together.');
    Credited::set($article->id, array_map(fn (User $user): Credit => Credit::account((int) $user->id), [$ada, $ben, $zoe]));
    designPublish(['theme.default' => ['show_writer_picture' => true, 'show_writer_picture_on_cards' => true]]);
});

it('stands the pictures beside the byline’s words, at each size, in both schemes', function (int $width, string $path, int $size, string $scheme): void {
    $page = ($scheme === 'dark' ? visit($path)->inDarkMode() : visit($path)->inLightMode())->resize($width, 900);
    $drawn = $page->script(<<<'JS'
        () => {
            const faces = [...document.querySelectorAll('.teme-faces')[0].children].map((face) => face.getBoundingClientRect());
            const words = document.querySelector('.with-faces > :last-child').getBoundingClientRect();

            return {
                sizes: faces.map((face) => [Math.round(face.width), Math.round(face.height)]),
                overlap: faces.length > 1 && faces[1].left < faces[0].right,
                // Two pixels of ring around the next one stand clear of the letters.
                covered: [...document.querySelectorAll('.teme-faces')[0].children].slice(0, 2).some((face, index) => {
                    const letters = document.createRange();
                    letters.selectNodeContents(face);

                    return letters.getBoundingClientRect().right > faces[index + 1].left - 2;
                }),
                beside: words.left > faces[faces.length - 1].right && words.top < faces[0].bottom && words.bottom > faces[0].top,
                wide: document.documentElement.scrollWidth - document.documentElement.clientWidth,
                round: getComputedStyle(document.querySelector('.teme-face')).borderRadius,
            };
        }
        JS);

    expect($drawn)->toMatchArray(['sizes' => array_fill(0, 3, [$size, $size]), 'overlap' => true, 'covered' => false, 'beside' => true, 'wide' => 0, 'round' => '50%']);
    cmNoAccessibilityIssues($page, 3);
})->with([
    'an article on a computer' => [1280, '/three-of-us/', 40],
    'an article on a phone' => [375, '/three-of-us/', 40],
    'a card on a phone' => [375, '/', 26],
])->with(['light', 'dark']);

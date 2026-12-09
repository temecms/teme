<?php

/**
 * The words of the demo site: people, categories, tags, titles and paragraphs, written once here so a demo
 * site reads like a real publication and is the same every time it is made.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Demo;

final class DemoContent
{
    /** @var list<array{name: string, bio: string}> */
    private const array PEOPLE = [
        ['name' => 'Maren Holt', 'bio' => 'Maren writes about travel and the places in between. She has edited the desk for six years.'],
        ['name' => 'Idris Okafor', 'bio' => 'Idris covers food and the people who grow it, and keeps a small garden he does not talk about.'],
        ['name' => 'Soledad Vargas', 'bio' => 'Soledad reports on design, buildings and the cities that hold them.'],
        ['name' => 'Tobias Lindqvist', 'bio' => 'Tobias writes about technology for people who would rather be outside.'],
        ['name' => 'Anjali Rao', 'bio' => 'Anjali edits the culture pages and reads more than she should admit.'],
        ['name' => 'Callum Reid', 'bio' => 'Callum is a former sailor who now writes about the sea from dry land.'],
        ['name' => 'Yuki Tanabe', 'bio' => 'Yuki photographs and writes about quiet corners of busy places.'],
        ['name' => 'Odile Marchetti', 'bio' => 'Odile writes about health, sleep and the habits that stay.'],
    ];

    /** @var array<string, list<string>> category => its children */
    private const array CATEGORIES = [
        'Travel' => ['Coast', 'City breaks'],
        'Food' => ['Recipes'],
        'Design' => [],
        'Technology' => ['Reviews'],
        'Culture' => [],
        'Health' => [],
    ];

    /** @var list<string> */
    private const array TAGS = [
        'Slow living', 'Weekend', 'Winter', 'Summer', 'Local', 'Craft', 'Seasonal', 'Interview', 'Guide', 'Essay',
        'Photography', 'Sustainable', 'Budget', 'Family', 'Classic', 'New', 'Quiet', 'Walks', 'Markets', 'Home',
    ];

    /** @var list<string> */
    private const array SUBJECTS = [
        'the harbour at dawn', 'a market worth the early start', 'the case for slower mornings', 'a small kitchen done well',
        'the bridge nobody notices', 'winter light in a northern town', 'a bakery that opens at four', 'the ferry you should take',
        'a house built around one window', 'the long way home', 'what a good chair is made of', 'a week without a phone',
        'the oldest café in the city', 'a garden in a car park', 'how a village keeps its shop', 'a route through the hills',
        'the sound of a quiet library', 'a recipe that fits on a postcard', 'the tram that outlived its plans', 'a field guide to the neighbours',
    ];

    /** @var list<string> */
    private const array FORMS = [
        'In praise of %s', 'Notes on %s', 'A visit to %s', 'Why we keep going back to %s', 'Field notes: %s', 'Looking closely at %s',
    ];

    /** @var list<string> */
    private const array SENTENCES = [
        'It started, as these things do, with a small decision that seemed to matter very little at the time.',
        'The light was low and the street was almost empty, which is the best way to see any place.',
        'Nobody we spoke to could say exactly when it began, only that it had always been there.',
        'There is a particular kind of patience in people who make things by hand, and it shows in what they make.',
        'We came away with fewer answers than we had hoped for and a much better set of questions.',
        'It is easy to overlook, which is part of its charm, and part of why it has lasted.',
        'The morning crowd had gone by nine, leaving the tables to anyone willing to sit still for a while.',
        'Ask three locals and you will get three routes, each of them certain and none of them quite the same.',
        'What looks like simplicity is usually a great many small choices made carefully and then hidden.',
        'By the end of the afternoon the whole place had changed colour, as if someone had turned a dial.',
        'It costs less than you would expect, and it rewards the kind of attention most of us rarely spare.',
        'The old ones will tell you it was better before, and the young ones will tell you to look again.',
    ];

    /** @var list<string> */
    private const array COMMENTS = [
        'This is exactly the kind of piece I come here to read. Thank you.',
        'I went last spring and it was every bit as good as you describe.',
        'Lovely photographs. Do you know whether it is open in winter?',
        'I would add that the early train makes all the difference.',
        'Beautifully written, and a useful reminder to slow down.',
        'We disagree on the second point, but I enjoyed the argument.',
        'Saving this for our next trip. Any other recommendations nearby?',
        'My grandmother used to talk about this place. Thank you for the memory.',
    ];

    /**
     * Returns the people to make: name and bio.
     *
     * @return list<array{name: string, bio: string}>
     */
    public static function people(int $count): array
    {
        return array_slice(self::PEOPLE, 0, $count);
    }

    /**
     * Returns the categories, each with its children's names.
     *
     * @return array<string, list<string>>
     */
    public static function categories(int $count): array
    {
        return array_slice(self::CATEGORIES, 0, $count, true);
    }

    /**
     * Returns the first tags, by name.
     *
     * @return list<string>
     */
    public static function tags(int $count): array
    {
        return array_slice(self::TAGS, 0, $count);
    }

    /**
     * Returns the title of the post at this place: the same each time, and not the same as another's for the first
     * 120 posts.
     */
    public static function title(int $index): string
    {
        $subject = self::SUBJECTS[$index % count(self::SUBJECTS)];
        $form = self::FORMS[intdiv($index, count(self::SUBJECTS)) % count(self::FORMS)];

        return ucfirst(sprintf($form, $subject));
    }

    /**
     * Returns the paragraphs of the post at this place, from three to five.
     *
     * @return list<string>
     */
    public static function paragraphs(int $index): array
    {
        $paragraphs = [];

        for ($paragraph = 0; $paragraph < 3 + $index % 3; $paragraph++) {
            $sentences = [];

            for ($sentence = 0; $sentence < 3; $sentence++) {
                $sentences[] = self::SENTENCES[($index * 5 + $paragraph * 3 + $sentence) % count(self::SENTENCES)];
            }

            $paragraphs[] = implode(' ', $sentences);
        }

        return $paragraphs;
    }

    /**
     * Returns two headings for a post's sections.
     *
     * @return list<string>
     */
    public static function headings(int $index): array
    {
        $all = ['Where it begins', 'What to look for', 'Getting there', 'Worth knowing', 'The people behind it', 'Before you go'];

        return [$all[$index % 6], $all[($index + 3) % 6]];
    }

    /**
     * Returns a short summary of the post at this place.
     */
    public static function excerpt(int $index): string
    {
        return self::SENTENCES[$index % count(self::SENTENCES)];
    }

    /**
     * Returns a comment's words.
     */
    public static function comment(int $index): string
    {
        return self::COMMENTS[$index % count(self::COMMENTS)];
    }

    /**
     * The pages a site keeps: title => paragraphs.
     *
     * @return array<string, list<string>>
     */
    public static function pages(int $count): array
    {
        $all = [
            'About' => ['We are a small independent publication. We write about the places, food and ideas we find worth the trouble.', 'Everything here is written by people, edited by people and read, we hope, by people.'],
            'Contact' => ['The best way to reach us is by email. We read everything, and answer what we can.', 'For corrections, tell us which article and which line, and we will look at it the same day.'],
            'Privacy' => ['We keep only what we need to run the site, and we say here what that is.', 'You can ask us at any time what we hold about you, and to erase it.'],
            'Write for us' => ['We commission a few pieces each month and read every pitch.', 'A good pitch is two paragraphs, a reason it matters now, and an idea of who you would talk to.'],
            'Advertising' => ['We sell a small number of sponsorships, each clearly marked as one.', 'We never sell placement inside an article.'],
            'Colophon' => ['This site runs on Teme. The text is set in the theme’s own fonts and drawn with no tracking scripts.'],
        ];

        return array_slice($all, 0, $count, true);
    }
}

<?php

/**
 * The site's writers as a plugin granted people.read lists them (issue 1404):
 * only what their author pages show every reader.
 *
 * @package Teme
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Addresses\Addresses;
use App\Domain\People\Credit;
use App\Domain\People\Pictures\PeoplePictures;
use App\Domain\People\PublicProfile;
use App\Domain\People\Queries\Writers;
use App\Domain\Site\ViewModels\ProfileLink;
use InvalidArgumentException;
use Teme\Contracts\People\WriterProfile;
use Teme\Contracts\People\WriterProfilePage;
use Teme\Contracts\People\WriterProfiles;

final readonly class PluginWriterProfiles implements WriterProfiles
{
    public function __construct(private Writers $writers, private PeoplePictures $pictures) {}

    public function profiles(?string $after = null, int $limit = 100): WriterProfilePage
    {
        if ($limit < 1 || $limit > Writers::MOST) {
            throw new InvalidArgumentException('A page lists 1 to '.Writers::MOST.' people.');
        }

        $found = $this->writers->after($after === null ? null : self::decode($after), $limit + 1);
        $page = array_slice($found, 0, $limit);
        $names = [];

        foreach ($page as $one) {
            $names[$one['shown']->kind === Credit::ACCOUNT ? (int) $one['shown']->id : $one['shown']->id] = $one['shown']->name;
        }

        $pictures = $this->pictures->for($names);
        $last = $page === [] ? null : $page[count($page) - 1]['shown'];

        return new WriterProfilePage(array_map(function (array $one) use ($pictures): WriterProfile {
            $shown = $one['shown'];
            $account = $shown->kind === Credit::ACCOUNT;
            $profile = PublicProfile::shown($shown->profile ?? []);
            $picture = $pictures[$account ? (int) $shown->id : $shown->id] ?? null;

            return new WriterProfile(
                id: $account ? $shown->id : null,
                name: $shown->name,
                url: $shown->path === null ? null : url(Addresses::toUrl($shown->path)),
                bio: $shown->bio,
                picture: $picture === null ? null : url($picture['url']),
                role: $profile['role'],
                coverage: $profile['coverage'],
                links: array_map(fn (ProfileLink $link): array => ['label' => $link->label, 'url' => $link->url], $profile['links']),
                published: $one['published'],
            );
        }, $page), count($found) > $limit && $last !== null ? self::encode($last->kind, $last->id) : null);
    }

    private static function encode(string $kind, string $id): string
    {
        return rtrim(strtr(base64_encode("writers:{$kind}:{$id}"), '+/', '-_'), '=');
    }

    /**
     * @throws InvalidArgumentException for anything this reader couldn't have given
     */
    private static function decode(string $cursor): Credit
    {
        $plain = strlen($cursor) > 96 ? false : base64_decode(strtr($cursor, '-_', '+/'), true);

        if ($plain === false || preg_match('/^writers:('.Credit::ACCOUNT.':([1-9][0-9]{0,18})|'.Credit::PERSON.':([0-9a-hjkmnp-tv-z]{26}))$/', $plain, $match) !== 1) {
            throw new InvalidArgumentException('That cursor wasn’t given by this list.');
        }

        return ($match[3] ?? '') !== '' ? Credit::person($match[3]) : Credit::account((int) $match[2]);
    }
}

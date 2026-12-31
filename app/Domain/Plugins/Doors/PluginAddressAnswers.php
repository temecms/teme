<?php

/**
 * A plugin's door to what the site answers at its own addresses, with
 * content.read (issue 1912): SiteAnswers' word for pages and redirects. What
 * something else answers, such as a file, a feed or a plugin's own route, is
 * said to be unknown, so a working address is never called broken.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Addresses\Paths;
use App\Domain\Feeds\FeedPath;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Redirects\Queries\SiteAnswers;
use App\Domain\Redirects\RedirectSource;
use InvalidArgumentException;
use Teme\Contracts\Site\AddressAnswer;
use Teme\Contracts\Site\AddressAnswers;

final readonly class PluginAddressAnswers implements AddressAnswers
{
    public const int MOST = 200;

    public function __construct(private SiteAnswers $answers, private PluginRecords $plugins) {}

    public function at(array $addresses): array
    {
        if (count($addresses) > self::MOST) {
            throw new InvalidArgumentException('At most '.self::MOST.' addresses are asked at once.');
        }

        $given = [];

        foreach ($addresses as $address) {
            $given[$address] = $this->one($address);
        }

        return $given;
    }

    private function one(string $address): AddressAnswer
    {
        $answer = $this->answers->at($address);

        if ($answer->location !== null) {
            return new AddressAnswer(AddressAnswer::REDIRECT, $answer->status, $answer->location);
        }

        // With nowhere to go on to, only a page answers with 200.
        if ($answer->status === 200) {
            return new AddressAnswer(AddressAnswer::PAGE, $answer->status);
        }

        // A redirect rule that says an address is gone for good.
        if ($answer->by === 'redirect') {
            return new AddressAnswer(AddressAnswer::NOTHING, $answer->status);
        }

        return $this->elsewhere($address) ? new AddressAnswer(AddressAnswer::UNKNOWN) : new AddressAnswer(AddressAnswer::NOTHING, $answer->status);
    }

    /**
     * Whether something other than the site's pages and redirects may answer
     * there: the server's files, Teme's own addresses, feeds and plugins' routes.
     */
    private function elsewhere(string $address): bool
    {
        $own = str_starts_with($address, '/') ? $address : (string) RedirectSource::onThisSite($address);
        $path = trim(rawurldecode(explode('?', explode('#', $own, 2)[0], 2)[0]), '/');
        $first = strtolower(explode('/', $path, 2)[0]);

        return Paths::reserved($first)
            || str_starts_with($first, '.well-known')
            || preg_match('~\.[a-z0-9]{1,12}$~i', $path) === 1
            || preg_match('~^'.FeedPath::ROUTE.'$~', $path) === 1
            || in_array($first, array_map(fn (PluginRecord $plugin): string => (string) $plugin->code, $this->plugins->enabled()), true);
    }
}

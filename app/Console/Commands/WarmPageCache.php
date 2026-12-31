<?php

/**
 * `teme:cache:warm`: draws the pages readers ask for most, so they are
 * stored before anyone asks (docs/studies/page-cache.md §3.11): the home
 * page, then every term's and every author's archive, then live items,
 * newest first, from `paths`. One page at a time, never all at once, and
 * never a list's later pages. Run it after teme:cache:clear, as a deploy
 * does.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Cache\PageCache;
use App\Domain\Cache\PageWarmer;
use App\Domain\Cache\WarmAddresses;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class WarmPageCache extends Command
{
    /** @var string */
    protected $signature = 'teme:cache:warm
        {--limit=1000 : The most pages to draw; 0 for every current address}';

    /** @var string */
    protected $description = 'Draw and store the home page, the archives and the newest items';

    public function handle(PageWarmer $warmer, WarmAddresses $addresses): int
    {
        if (! PageCache::enabled()) {
            $this->components->warn('The page cache is off, so nothing would be stored: nothing was warmed.');

            return self::SUCCESS;
        }

        $limit = max(0, (int) $this->option('limit'));
        $warmed = 0;
        $drawn = 0;
        $already = 0;

        foreach ($addresses->all() as $url) {
            if ($limit > 0 && $warmed >= $limit) {
                break;
            }

            $said = $warmer->warm($url);
            $warmed++;
            $drawn += $said === 'MISS' ? 1 : 0;
            $already += $said === 'HIT' ? 1 : 0;
        }

        $this->components->info(sprintf(
            'Warmed %d %s: %d drawn and stored, %d already stored, %d not stored.',
            $warmed,
            Str::plural('page', $warmed),
            $drawn,
            $already,
            $warmed - $drawn - $already,
        ));

        return self::SUCCESS;
    }
}

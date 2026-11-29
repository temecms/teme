<?php

/**
 * Before the switch (I-339): every address the old site answers, from the
 * companion's urls, asked of this site in-process through SiteAnswers, as a
 * reader's request would meet it; each one that doesn't answer listed, an
 * error that holds up "Ready to switch". Fifty seconds a job, carried on
 * after the last address done; started again, it starts its messages again.
 * Each job reports how far it has come on the run's tracked job when one is
 * live, so the import screen's bar moves within the phase.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Phases\Check;

use App\Domain\Addresses\Paths;
use App\Domain\Import\File\ItemRows;
use App\Domain\Import\ImportRunKind;
use App\Domain\Import\Models\ImportMessageRecord;
use App\Domain\Import\Operations\ClearRunMessages;
use App\Domain\Import\Operations\Input\ClearRunMessagesInput;
use App\Domain\Import\Phases\Addresses\OldSiteUrls;
use App\Domain\Import\Phases\Addresses\WordPressAddresses;
use App\Domain\Import\Phases\ImportContext;
use App\Domain\Import\Phases\ImportMessage;
use App\Domain\Import\Phases\StepPhase;
use App\Domain\Import\Phases\StepResult;
use App\Domain\Import\Source\SourceReader;
use App\Domain\Import\Tracking\ImportRunJobs;
use App\Domain\Import\WordPressRecords;
use App\Domain\Redirects\Queries\SiteAnswers;
use App\Domain\Redirects\RedirectLookup;
use App\Domain\Redirects\RedirectSource;
use App\Domain\Types\ContentTypeRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class CheckStep implements StepPhase
{
    /** Seconds a job checks for before it hands on to the next. */
    public const int BUDGET = 50;

    /** How many more steps a redirect on this site is followed: its canonical form, then an old address's own. */
    public const int HOPS = 2;

    /** The statuses that send readers on. */
    private const array ONWARD = [301, 302, 307, 308];

    /** The kinds of the old site's addresses that are its media's: left on the old site when a file's media are kept there as links. */
    private const array MEDIA_KINDS = ['attachment_page', 'attachment_file'];

    /**
     * @param  int  $budget  seconds a job checks for; tests pass 0 so one address fills a job
     */
    public function __construct(
        private OldSiteUrls $urls,
        private SiteAnswers $answers,
        private ContentTypeRegistry $types,
        private RedirectLookup $redirects,
        private ImportRunJobs $tracking,
        private int $budget = self::BUDGET,
    ) {}

    public function key(): string
    {
        return 'check';
    }

    public function order(): int
    {
        return 1100;
    }

    public function label(): string
    {
        return 'Address check';
    }

    public function runsIn(ImportRunKind $kind): bool
    {
        return true;
    }

    public function run(ImportContext $context, SourceReader $reader, ?string $cursor): StepResult
    {
        if ($cursor === null) {
            app(ClearRunMessages::class)->execute(new ClearRunMessagesInput($context->runId, 'check.', $context->actorId()));
        }

        $host = OldSiteUrls::hostOf($context->sourceId);
        $started = microtime(true);
        $messages = [];
        $others = [];
        // The old file addresses the uploads rule answers, and the address totals and count, across jobs after the cursor's |.
        [$position, $files, $known, $doneBefore] = self::counted($cursor);
        // Media kept on the old site, as links or until the picture pass, as the person chose: their addresses aren't Teme's to answer yet.
        $kept = $context->keepsOldSiteMedia();
        $kinds = $kept ? array_values(array_diff(OldSiteUrls::KINDS, self::MEDIA_KINDS)) : OldSiteUrls::KINDS;
        // Only when the run has a live job: count addresses once so each job can report how far it has come.
        $track = $this->tracking->liveJob($context->runId) !== null;
        $totals = $track ? ($known ?? $this->totals($reader, $kinds)) : null;
        $checked = 0;
        $group = 'article';

        while (true) {
            $page = $this->urls->page($reader, $kinds, $position);
            $position = $page['cursor'];
            $group = in_array($page['kind'], self::MEDIA_KINDS, true) ? 'media' : 'article';

            foreach ($page['items'] as $item) {
                $n = self::itemAddresses($page['kind'], $item);
                $messages = [...$messages, ...$this->item($page['kind'], $item, $host, $others, $files, $kept)];
                $checked += $n;

                // Out of time inside a page: carry on after this item. The home page and the archives come whole.
                if (microtime(true) - $started >= $this->budget && $page['kind'] !== 'archive') {
                    $position = $page['kind'].':'.(int) ($item['id'] ?? 0);

                    break 2;
                }
            }

            if ($position === null || microtime(true) - $started >= $this->budget) {
                break;
            }
        }

        $messages = [...$messages, ...$this->otherHosts($context->runId, $others)];
        $done = $doneBefore + $checked;

        if ($totals !== null) {
            $total = max($totals['all'], $done);
            $articleTotal = $totals['article'];
            $inMedia = $group === 'media';
            $groupDone = $inMedia ? max(0, $done - $articleTotal) : min($done, $articleTotal);
            $groupTotal = $inMedia ? max(0, $total - $articleTotal) : $articleTotal;
            $this->tracking->within(
                $context->runId,
                min($done, $total),
                $total,
                self::progressWords($group, $groupDone, max($groupTotal, $groupDone)),
                $context->actor,
            );
        }

        if ($position !== null) {
            $mark = $position.'|'.$files;

            return StepResult::continueAt(
                $totals === null ? $mark : $mark.'|'.$totals['all'].'|'.$done.'|'.$totals['article'],
                $messages,
            );
        }

        if ($files > 0) {
            $messages[] = new ImportMessage('check.old-files', $files === 1
                ? '1 old file address now redirects to the media library.'
                : number_format($files).' old file addresses now redirect to the media library.', ['count' => $files]);
        }

        if ($context->bringsMediaLater()) {
            $messages[] = new ImportMessage('check.media-later', "The media files come after the articles, in the background: until each one is copied here, posts show it from {$host}. Keep that site up until the pictures are done.", ['host' => $host]);
        } elseif ($kept && $context->fileId !== null) {
            $messages = [...$messages, ...self::keptMedia($context->fileId, $context->sourceId, $host)];
        }

        return StepResult::done($messages);
    }

    /**
     * The position a cursor holds, how many old file addresses the jobs
     * before counted, the address totals when an earlier job learned them,
     * and how many addresses those jobs already checked.
     *
     * @return array{0: string|null, 1: int, 2: array{all: int, article: int, media: int}|null, 3: int}
     */
    private static function counted(?string $cursor): array
    {
        if ($cursor === null) {
            return [null, 0, null, 0];
        }

        // Legacy cursors were `kind:id` or `kind:id|files` before progress began storing the totals and count.
        if (! str_contains($cursor, '|')) {
            return [$cursor, 0, null, 0];
        }

        $parts = explode('|', $cursor, 5);
        $all = isset($parts[2]) && $parts[2] !== '' ? max(0, (int) $parts[2]) : null;
        $article = isset($parts[4]) ? max(0, (int) $parts[4]) : $all;
        $known = $all === null ? null : [
            'all' => $all,
            'article' => (int) $article,
            'media' => max(0, $all - (int) $article),
        ];

        return [
            $parts[0] === '' ? null : $parts[0],
            max(0, (int) ($parts[1] ?? 0)),
            $known,
            isset($parts[3]) ? max(0, (int) $parts[3]) : 0,
        ];
    }

    /**
     * How many addresses of these kinds the companion lists, split into
     * article addresses and media addresses.
     *
     * @param  list<string>  $kinds
     *
     * @return array{all: int, article: int, media: int}
     */
    private function totals(SourceReader $reader, array $kinds): array
    {
        $article = 0;
        $media = 0;
        $position = null;

        while (true) {
            $page = $this->urls->page($reader, $kinds, $position);
            $position = $page['cursor'];
            $into = in_array($page['kind'], self::MEDIA_KINDS, true) ? 'media' : 'article';

            foreach ($page['items'] as $item) {
                $n = self::itemAddresses($page['kind'], $item);
                $into === 'media' ? $media += $n : $article += $n;
            }

            if ($position === null) {
                return ['all' => $article + $media, 'article' => $article, 'media' => $media];
            }
        }
    }

    /**
     * How many addresses one companion item holds.
     *
     * @param  array<string, mixed>  $item
     */
    private static function itemAddresses(string $kind, array $item): int
    {
        if (WordPressRecords::internal(is_string($item['type'] ?? null) ? $item['type'] : '', is_string($item['status'] ?? null) ? $item['status'] : '')) {
            return 0;
        }

        if ($kind === 'attachment_file') {
            return count(array_values(array_unique(array_filter((array) ($item['files'] ?? []), is_string(...)))));
        }

        return is_string($item['url'] ?? null) && $item['url'] !== '' ? 1 : 0;
    }

    /**
     * The job's words for how far this group of addresses has come.
     */
    private static function progressWords(string $group, int $done, int $total): string
    {
        $what = $group === 'media' ? 'media addresses' : 'article addresses';

        return 'Checked '.number_format($done).' of '.number_format($total).' '.$what;
    }

    /**
     * The one line for a file's media kept on the old site as links: how
     * many files stay there, and how many brought posts' featured images
     * with them, in place of a warning for each post. None for a file
     * without media.
     *
     * @return list<ImportMessage>
     */
    private static function keptMedia(string $fileId, string $sourceId, string $host): array
    {
        $files = DB::table('import_file_rows')->where('file_id', $fileId)->where('list', ItemRows::MEDIA)->count();

        if ($files === 0) {
            return [];
        }

        $featured = DB::table('import_file_rows as row')
            ->where('row.file_id', $fileId)
            ->where('row.list', ItemRows::CONTENT)
            ->whereRaw("(row.payload->>'featured_media') IS NOT NULL")
            ->whereExists(fn ($brought) => $brought->from('import_map as map')
                ->where('map.source_id', $sourceId)
                ->where('map.object_type', 'post')
                ->whereNotNull('map.teme_id')
                ->whereRaw('map.object_id = row.object_id::text'))
            ->count();

        $words = ($files === 1 ? '1 media file stays' : number_format($files).' media files stay')." on {$host}, as chosen"
            .($featured === 0 ? '' : ($featured === 1 ? ', and 1 post’s featured image' : ', and '.number_format($featured).' posts’ featured images'))
            .': their old addresses and the posts’ images point there, and stop working when that site closes. Import the file again and choose Download to bring them.';

        return [new ImportMessage('check.media-kept', $words, ['files' => $files, 'featured' => $featured, 'host' => $host])];
    }

    /**
     * One item's addresses checked: its own, or each file of an attachment.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, string>  $others  another host, and the first of its addresses met
     * @param  int  $files  the old file addresses the uploads rule answers, counted on
     * @param  bool  $kept  whether a file's media stay on the old site as links
     *
     * @return list<ImportMessage>
     */
    private function item(string $kind, array $item, string $host, array &$others, int &$files, bool $kept): array
    {
        // WordPress's own records, such as a theme's custom CSS, are no page of the site's; only an item's address names their type.
        if (WordPressRecords::internal(is_string($item['type'] ?? null) ? $item['type'] : '', is_string($item['status'] ?? null) ? $item['status'] : '')) {
            return [];
        }

        $addresses = $kind === 'attachment_file'
            ? array_values(array_unique(array_filter((array) ($item['files'] ?? []), is_string(...))))
            : [is_string($item['url'] ?? null) ? $item['url'] : ''];
        [$what, $brought] = $this->what($kind, $item);
        $messages = [];

        foreach ($addresses as $address) {
            if ($address === '') {
                continue;
            }

            $own = OldSiteUrls::own($address, $host);

            if ($own === null) {
                $other = parse_url(str_starts_with($address, '//') ? 'https:'.$address : $address, PHP_URL_HOST);

                if (is_string($other) && $other !== '') {
                    $others[OldSiteUrls::bare($other)] ??= $address;
                }

                continue;
            }

            // A media address left on the old site as chosen: an attachment's own, or a file in its uploads folder.
            if ($kept && self::media($own)) {
                continue;
            }

            $message = $this->check($own, $kind, (int) ($item['id'] ?? 0), $what, $brought);

            // An old file address the uploads rule answers, or will once its item's variants are made: counted in one line, not listed.
            if ($message === true) {
                $files++;

                continue;
            }

            if ($message !== null) {
                $messages[] = $message;
            }
        }

        return $messages;
    }

    /**
     * What this site answers at one old address, as a message when it is
     * neither a page nor a redirect that reaches one, another site or the
     * site's own files; true for an old file address the uploads rule
     * answers.
     *
     * @param  array{path: string, query: string}  $own
     */
    private function check(array $own, string $kind, int $id, string $what, bool $brought): ImportMessage|true|null
    {
        $address = $own['path'].($own['query'] === '' ? '' : '?'.$own['query']);
        $context = ['address' => mb_substr($address, 0, 500), 'kind' => $kind, 'id' => $id];
        // Cut short in words: a message holds at most 1,000 characters.
        $shown = Str::limit($address, 300);

        if ($own['query'] !== '') {
            return ImportMessage::error('check.query', "{$shown}, {$what} on the old site, differs from other addresses only by what follows the ?, which Teme doesn’t tell apart, so readers following it reach the home page.", $context);
        }

        $answer = RedirectSource::readable(rawurldecode($own['path'])) ? $this->answers->at($own['path']) : null;
        $location = null;

        if ($answer !== null && ($answer->by === 'old file' || ($answer->status === 404 && $this->redirects->oldFileItem($own['path']) !== null))) {
            return true;
        }

        for ($hop = 0; $answer !== null && $hop < self::HOPS && in_array($answer->status, self::ONWARD, true); $hop++) {
            $next = $answer->location === null ? null : RedirectSource::onThisSite($answer->location);

            // Another site's, or the site's own files: nothing more to ask here.
            if ($next === null || ! str_starts_with($next, '/') || Paths::taken(explode('/', trim($next, '/'))[0])) {
                return null;
            }

            $location = Str::limit((string) $answer->location, 300);
            $answer = $this->answers->at($next);
        }

        if ($answer !== null && ($answer->status === 200 || in_array($answer->status, self::ONWARD, true))) {
            return null;
        }

        if ($answer === null || $answer->status === 404) {
            if ($location !== null) {
                return ImportMessage::error('check.redirect-not-found', "{$shown}, {$what} on the old site, is sent on to {$location}, which answers “not found”. Change where it leads in Tools › Redirects.", $context);
            }

            if ($brought) {
                return ImportMessage::error('check.not-found', "{$shown}, {$what} on the old site, answers “not found” here. Bring what it showed, or add a redirect for it in Tools › Redirects.", $context);
            }

            $part = Str::limit(explode('/', trim($own['path'], '/'))[0], 100);

            return ImportMessage::error('check.not-brought', "{$shown}, {$what} on the old site, answers “not found” here, because Teme doesn’t bring that kind of thing. Add a redirect for it in Tools › Redirects: one pattern, such as /{$part}/[...rest], covers every address under one part.", $context);
        }

        return new ImportMessage('check.other-status', "{$shown}, {$what} on the old site, answers {$answer->status} here.", $context);
    }

    /**
     * Whether an old address is one of the old site's media's: below its
     * uploads folder, or an attachment asked for by its ID.
     *
     * @param  array{path: string, query: string}  $own
     */
    private static function media(array $own): bool
    {
        parse_str($own['query'], $query);

        return isset($query['attachment_id']) || strncasecmp(ltrim($own['path'], '/'), RedirectLookup::UPLOADS, strlen(RedirectLookup::UPLOADS)) === 0;
    }

    /**
     * What the address was on the old site, in words, and whether the
     * import brings that kind of thing.
     *
     * @param  array<string, mixed>  $item
     *
     * @return array{0: string, 1: bool}
     */
    private function what(string $kind, array $item): array
    {
        $type = is_string($item['type'] ?? null) ? $item['type'] : '';

        if ($kind === 'term') {
            $named = is_string($item['taxonomy'] ?? null) ? $item['taxonomy'] : '';
            $taxonomy = WordPressAddresses::temeTaxonomy($named);

            return $taxonomy === null ? ["a term of {$named}", false] : ['the '.mb_strtolower($taxonomy->singular), true];
        }

        if ($kind === 'author') {
            return ['an author’s page', true];
        }

        if ($kind === 'attachment_page') {
            return ['an attachment page', true];
        }

        if ($kind === 'attachment_file') {
            return ['a file of the media library', true];
        }

        if ($kind === 'archive') {
            return ($item['kind'] ?? null) === 'home' ? ['the home page', true] : ["the archive of {$type}", false];
        }

        $teme = WordPressAddresses::temeType($type);

        if ($teme === null) {
            return ["an item of {$type}", false];
        }

        $noun = mb_strtolower($this->types->get($teme)->singular);

        return [(preg_match('/^[aeiou]/', $noun) === 1 ? 'an ' : 'a ').$noun, true];
    }

    /**
     * One warning for each other host met, unless this run has said it.
     *
     * @param  array<string, string>  $others
     *
     * @return list<ImportMessage>
     */
    private function otherHosts(string $runId, array $others): array
    {
        $messages = [];

        foreach ($others as $host => $address) {
            $host = (string) $host;
            $said = ImportMessageRecord::query()->where('run_id', $runId)->where('code', 'check.other-host')->whereRaw("context->>'host' = ?", [$host])->exists();

            if (! $said) {
                $shown = Str::limit($address, 300);
                $messages[] = new ImportMessage('check.other-host', "Addresses on {$host}, such as {$shown}, belong to another site, so Teme didn’t check them.", ['host' => $host, 'address' => mb_substr($address, 0, 500)]);
            }
        }

        return $messages;
    }
}

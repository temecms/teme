<?php

/**
 * Before the switch (I-339): every address the old site answers, from the
 * companion's urls, asked of this site in-process through SiteAnswers, as a
 * reader's request would meet it; each one that doesn't answer listed, an
 * error that holds up "Ready to switch". Fifty seconds a job, carried on
 * after the last address done; started again, it starts its messages again.
 * Each job reports how far it has come on the run's tracked job when one is
 * live, as a share of this phase on the phase scale, so the import screen's
 * bar moves within the phase without replacing the whole-run total.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Phases\Check;

use App\Domain\Addresses\Paths;
use App\Domain\Addresses\PublicRequestPath;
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
use App\Domain\Import\Planning\LeftBehind;
use App\Domain\Import\Queries\ChosenPosts;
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

    /** What check() answers for an old attachment page that sends readers on to a file or a post that answers. */
    private const string PAGE_SENT_ON = 'sent-on';

    /** The old site's address kind for its posts and pages: an import map kind, not a Teme content type. */
    private const string POST_KIND = 'post';

    /**
     * @param  int  $budget  seconds a job checks for; tests pass 0 so one address fills a job
     */
    public function __construct(
        private OldSiteUrls $urls,
        private SiteAnswers $answers,
        private ContentTypeRegistry $types,
        private RedirectLookup $redirects,
        private ImportRunJobs $tracking,
        private ChosenPosts $chosen,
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
        $left = LeftBehind::of($context->choices);
        // The old file addresses the uploads rule answers, the attachment pages sent on, and the address totals and count, across jobs after the cursor's |.
        [$position, $files, $known, $doneBefore, $pages] = self::counted($cursor);
        // Media kept on the old site, as links or until the picture pass, as the person chose: their addresses aren't Teme's to answer yet.
        $kept = $context->keepsOldSiteMedia();
        // Kinds the person left behind on Choose are never asked of the old site, whatever they were.
        $kinds = OldSiteUrls::kindsFor($context);
        // Only when the run has a live job: estimate from what was imported, never a full old-site walk.
        $track = $this->tracking->liveJob($context->runId) !== null;
        $totals = $track ? ($known ?? $this->totals($context->sourceId, $kinds)) : null;
        $checked = 0;
        $kind = $kinds[0];

        while (true) {
            $page = $this->urls->page($reader, $kinds, $position);
            $position = $page['cursor'];
            $kind = $page['kind'];

            foreach ($page['items'] as $item) {
                // Posts of categories left out, and what only they use, aren't Teme's to answer (issue 1325).
                if ($this->chosen->leavesAddress($context->choices, $context->sourceId, $page['kind'], $item)) {
                    continue;
                }

                $n = self::itemAddresses($page['kind'], $item);
                $messages = [...$messages, ...$this->item($page['kind'], $item, $host, $others, $files, $pages, $kept, $left)];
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
            // Grow the estimate when this job checked more than the map foresaw (count as entered).
            $total = max($totals['all'], $done);
            // The phase's last job fills the share so the bar reaches the next phase; before it, the share
            // stays below full, since media files outnumber the pictures the estimate counts.
            $reported = $position === null ? $total : min($done, max(0, $total - 1));
            $beforeKind = self::beforeKind($totals['byKind'], $kinds, $kind);
            $kindProgress = max(0, $done - $beforeKind);
            $kindTotal = max($totals['byKind'][$kind] ?? 0, $kindProgress);
            $this->tracking->within(
                $context->runId,
                $reported,
                $total,
                self::progressWords($kind, $kindProgress, $kindTotal),
                $context->actor,
            );
        }

        if ($position !== null) {
            $mark = $position.'|'.$files;

            // The pages come last, after the totals' three parts: left empty when no job has learned them.
            $totalsMark = $totals === null ? ($pages === 0 ? '' : '|||') : '|'.max($totals['all'], $done).'|'.$done.'|'.self::encodeKinds($totals['byKind']);

            return StepResult::continueAt($mark.$totalsMark.($pages === 0 ? '' : '|'.$pages), $messages);
        }

        if ($files > 0) {
            $messages[] = new ImportMessage('check.old-files', $files === 1
                ? '1 old file address now redirects to the media library.'
                : number_format($files).' old file addresses now redirect to the media library.', ['count' => $files]);
        }

        if ($pages > 0) {
            $file = $context->choice('attachment_pages') === 'file';
            $words = $pages === 1
                ? ($file ? '1 old attachment page now redirects to its file in the media library.' : '1 old attachment page now redirects to its post, or to the file when it has none.')
                : number_format($pages).' old attachment pages now redirect '.($file ? 'to their files in the media library.' : 'to their posts, or to the file when a page has none.');
            $messages[] = new ImportMessage('check.attachment-pages', $words, ['count' => $pages]);
        }

        if ($context->bringsMediaLater()) {
            $messages[] = new ImportMessage('check.media-later', "The media files come after the articles, in the background: until each one is copied here, posts show it from {$host}. Keep that site up until the pictures are done.", ['host' => $host]);
        } elseif ($kept && $context->fileId !== null && ! $left->has(LeftBehind::MEDIA)) {
            // Media left behind on Choose are listed on the report as left, never as a warning (issue 656).
            $messages = [...$messages, ...self::keptMedia($context->fileId, $context->sourceId, $host)];
        }

        return StepResult::done($messages);
    }

    /**
     * The position a cursor holds, how many old file addresses the jobs
     * before counted, the address totals when an earlier job learned them,
     * how many addresses those jobs already checked, and how many old
     * attachment pages they saw sent on.
     *
     * @return array{0: string|null, 1: int, 2: array{all: int, byKind: array<string, int>}|null, 3: int, 4: int}
     */
    private static function counted(?string $cursor): array
    {
        if ($cursor === null) {
            return [null, 0, null, 0, 0];
        }

        // Legacy cursors were `kind:id` or `kind:id|files` before progress began storing the totals and count.
        if (! str_contains($cursor, '|')) {
            return [$cursor, 0, null, 0, 0];
        }

        $parts = explode('|', $cursor, 6);
        $all = isset($parts[2]) && $parts[2] !== '' ? max(0, (int) $parts[2]) : null;
        $byKind = isset($parts[4]) ? self::decodeKinds($parts[4]) : null;
        $known = $all === null || $byKind === null ? null : [
            'all' => $all,
            'byKind' => $byKind,
        ];

        return [
            $parts[0] === '' ? null : $parts[0],
            max(0, (int) ($parts[1] ?? 0)),
            $known,
            isset($parts[3]) ? max(0, (int) $parts[3]) : 0,
            isset($parts[5]) ? max(0, (int) $parts[5]) : 0,
        ];
    }

    /**
     * How many addresses of these kinds the import already brought, from the
     * map — never a walk of the old site's url pages.
     *
     * @param  list<string>  $kinds
     *
     * @return array{all: int, byKind: array<string, int>}
     */
    private function totals(string $sourceId, array $kinds): array
    {
        $counts = DB::table('import_map')
            ->where('source_id', $sourceId)
            ->whereNotNull('teme_id')
            ->selectRaw('object_type, count(*)::int as n')
            ->groupBy('object_type')
            ->pluck('n', 'object_type');

        $byKind = [];

        foreach ($kinds as $kind) {
            $byKind[$kind] = match ($kind) {
                self::POST_KIND => (int) ($counts[self::POST_KIND] ?? 0),
                'term' => (int) ($counts['term'] ?? 0),
                'author' => (int) ($counts['user'] ?? 0),
                'attachment_page', 'attachment_file' => (int) ($counts['attachment'] ?? 0),
                // The home page, and any type archives the companion lists: at least one.
                'archive' => 1,
                default => 0,
            };
        }

        return ['all' => array_sum($byKind), 'byKind' => $byKind];
    }

    /**
     * How many addresses the kinds before $kind hold, in read order.
     *
     * @param  array<string, int>  $byKind
     * @param  list<string>  $kinds
     */
    private static function beforeKind(array $byKind, array $kinds, string $kind): int
    {
        $before = 0;

        foreach ($kinds as $each) {
            if ($each === $kind) {
                return $before;
            }

            $before += $byKind[$each] ?? 0;
        }

        return $before;
    }

    /**
     * Per-kind totals for the cursor, as `kind:n,kind:n`.
     *
     * @param  array<string, int>  $byKind
     */
    private static function encodeKinds(array $byKind): string
    {
        $parts = [];

        foreach ($byKind as $kind => $count) {
            $parts[] = $kind.':'.max(0, $count);
        }

        return implode(',', $parts);
    }

    /**
     * @return array<string, int>|null
     */
    private static function decodeKinds(string $encoded): ?array
    {
        if ($encoded === '' || ! str_contains($encoded, ':')) {
            return null;
        }

        $byKind = [];

        foreach (explode(',', $encoded) as $part) {
            [$kind, $count] = array_pad(explode(':', $part, 2), 2, null);

            if (! is_string($kind) || $kind === '' || $count === null || ! ctype_digit((string) $count)) {
                return null;
            }

            $byKind[$kind] = (int) $count;
        }

        return $byKind;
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
     * The job's words for how far this kind of addresses has come.
     */
    private static function progressWords(string $kind, int $done, int $total): string
    {
        $done = number_format($done);
        $total = number_format($total);

        return match ($kind) {
            self::POST_KIND => __('Checked :done of :total post addresses', ['done' => $done, 'total' => $total]),
            'term' => __('Checked :done of :total term addresses', ['done' => $done, 'total' => $total]),
            'author' => __('Checked :done of :total author addresses', ['done' => $done, 'total' => $total]),
            'attachment_page' => __('Checked :done of :total attachment page addresses', ['done' => $done, 'total' => $total]),
            // A picture has a file address for each of its sizes, and archives come after them: no total to promise.
            'attachment_file' => __('Checked :done media file addresses', ['done' => $done]),
            'archive' => __('Checked :done archive addresses', ['done' => $done]),
            default => __('Checked :done of :total addresses', ['done' => $done, 'total' => $total]),
        };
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
     * @param  int  $pages  the old attachment pages sent on, counted on
     * @param  bool  $kept  whether a file's media stay on the old site as links
     * @param  LeftBehind  $left  the kinds left behind on Choose
     *
     * @return list<ImportMessage>
     */
    private function item(string $kind, array $item, string $host, array &$others, int &$files, int &$pages, bool $kept, LeftBehind $left): array
    {
        if (OldSiteUrls::leftItem($kind, $item, $left)) {
            return [];
        }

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

            // An old attachment page that now sends readers on, to its file or its post: counted in one line, not listed.
            if ($message === self::PAGE_SENT_ON) {
                $pages++;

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
     * answers, and PAGE_SENT_ON for an attachment page that sends readers on.
     *
     * @param  array{path: string, query: string}  $own
     */
    private function check(array $own, string $kind, int $id, string $what, bool $brought): ImportMessage|string|true|null
    {
        $address = $own['path'].($own['query'] === '' ? '' : '?'.$own['query']);
        $context = ['address' => mb_substr($address, 0, 500), 'kind' => $kind, 'id' => $id];
        // Cut short in words: a message holds at most 1,000 characters.
        $shown = Str::limit($address, 300);

        if ($own['query'] !== '') {
            // An address of something the import left out on purpose, such as a term of a taxonomy Teme doesn't have
            // (an editorial plugin's statuses): nothing to act on, so not listed as a failure (issue 997).
            if (! $brought) {
                return null;
            }

            return ImportMessage::error('check.query', "{$shown}, {$what} on the old site, differs from other addresses only by what follows the ?, which Teme doesn’t tell apart, so readers following it reach the home page.", $context);
        }

        $answer = RedirectSource::readable(rawurldecode($own['path'])) ? $this->answers->at($own['path']) : null;
        $location = null;

        if ($answer !== null && ($answer->by === 'old file' || ($answer->status === 404 && $this->redirects->oldFileItem($own['path']) !== null))) {
            return true;
        }

        // An attachment page the import sends on, by its rule or by a redirect it made, is handled once what it leads to answers: counted, not listed.
        $sentOn = $kind === 'attachment_page' && $answer !== null && in_array($answer->status, self::ONWARD, true)
            && ($answer->by === 'old attachment page' || ($answer->by === 'redirect' && $this->importMade($own['path']))) ? self::PAGE_SENT_ON : null;

        for ($hop = 0; $answer !== null && $hop < self::HOPS && in_array($answer->status, self::ONWARD, true); $hop++) {
            $next = $answer->location === null ? null : RedirectSource::onThisSite($answer->location);

            // Another site's, or the site's own files: nothing more to ask here.
            if ($next === null || ! str_starts_with($next, '/') || Paths::taken(explode('/', trim($next, '/'))[0])) {
                return $sentOn;
            }

            $location = Str::limit((string) $answer->location, 300);
            $answer = $this->answers->at($next);
        }

        if ($answer !== null && ($answer->status === 200 || in_array($answer->status, self::ONWARD, true))) {
            return $sentOn;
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
     * Whether a redirect an import made sits at this path.
     */
    private function importMade(string $path): bool
    {
        $source = PublicRequestPath::normalise($path);

        return $source !== '' && RedirectSource::readable($source) && DB::table('redirects')->where('source', $source)->where('origin', 'import')->exists();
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

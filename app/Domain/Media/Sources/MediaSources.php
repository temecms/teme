<?php

/**
 * The media sources enabled plugins offer as tabs in the media picker: what
 * is on offer, a search in one (3 seconds), the file behind a chosen item
 * (10 seconds) brought into the library for the person choosing, and the
 * thumbnails Teme fetches itself, so the editor's browser never contacts the
 * plugin's host.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Sources;

use App\Domain\Hooks\Payloads;
use App\Domain\Media\Operations\Input\RecordMediaSourceItemInput;
use App\Domain\Media\Operations\RecordMediaSourceItem;
use App\Domain\Media\Queries\MediaSourceItems;
use App\Domain\Plugins\Consent;
use App\Domain\Plugins\Doors\HostResolver;
use App\Domain\Plugins\Doors\PluginHttp;
use App\Domain\Plugins\Doors\PluginMediaWriter;
use App\Domain\Plugins\HostPattern;
use App\Domain\Plugins\Seo\SeoPlugin;
use App\Domain\Plugins\Seo\SeoPlugins;
use App\Domain\Plugins\SettingHosts;
use Closure;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Http\AnswerTooLarge;
use Teme\Contracts\Http\HostRefused;
use Teme\Contracts\Http\RequestFailed;
use Teme\Contracts\Media\FiltersMediaSource;
use Teme\Contracts\Media\HasMediaSources;
use Teme\Contracts\Media\MediaRef;
use Teme\Contracts\Media\MediaSource;
use Teme\Contracts\Media\MediaSourcePage;
use Teme\Contracts\Media\MediaSourcePick;
use Teme\Contracts\Media\MediaSourceUnavailable;
use Teme\Contracts\Plugins\Capability;

final class MediaSources
{
    /** The socket's name in a recorded fault. */
    public const string SOCKET = 'media-source';

    /** The time a search has, in milliseconds: the person waits for it alone, and large free sources need about 3 seconds (issue 1937). */
    public const int SEARCH_BUDGET_MS = 8000;

    /** The time a pick has, in milliseconds. */
    public const int PICK_BUDGET_MS = 10_000;

    /** The largest thumbnail Teme fetches, in bytes. */
    public const int THUMB_BYTES = 524_288;

    public function __construct(
        private readonly SeoPlugins $plugins,
        private readonly HostResolver $resolver,
        private readonly SettingHosts $settingHosts,
        private readonly MediaSourceItems $inLibrary,
    ) {}

    /**
     * Every source on offer, in the order the plugins were enabled.
     *
     * @return list<MediaSourceOffer>
     */
    public function all(): array
    {
        $offers = [];

        foreach ($this->plugins->all() as $plugin) {
            if (! $plugin->grants(Capability::MediaSources->value) || ! $plugin->running instanceof HasMediaSources) {
                continue;
            }

            foreach (MediaSourceDeclaration::of($plugin->manifest) as $declared) {
                $offers[] = new MediaSourceOffer($declared['id'], $declared['label'], $declared['icon'], $plugin, $declared['filters']);
            }
        }

        return $offers;
    }

    /** The source with this plugin code and ID, or null when its plugin is off or it names none. */
    public function find(string $code, string $id): ?MediaSourceOffer
    {
        foreach ($this->all() as $offer) {
            if ($offer->plugin->code === $code && $offer->id === $id) {
                return $offer;
            }
        }

        return null;
    }

    /**
     * One page of a source's search. A plugin that fails, or answers late, is
     * recorded as faulted and the person is told in a sentence; one that says
     * why it can't answer is passed on in its own words.
     *
     * @param  array<string, string>  $filters  the chosen values, by filter ID
     *
     * @throws MediaSourceFailed
     */
    public function search(MediaSourceOffer $offer, string $query, int $page, array $filters = []): MediaSourcePage
    {
        $answer = $this->plugins->ask($offer->plugin, self::SOCKET, HasMediaSources::class, self::SEARCH_BUDGET_MS, fn (): mixed => self::orWhy(function () use ($offer, $query, $page, $filters): MediaSourcePage {
            $source = $this->source($offer);

            return $source instanceof FiltersMediaSource ? $source->searchFiltered($query, max(1, $page), $filters) : $source->search($query, max(1, $page));
        }));

        self::refuseUnavailable($answer);

        if (! $answer instanceof MediaSourcePage) {
            throw new MediaSourceFailed(__(':source didn’t answer in time. Try again in a moment.', ['source' => $offer->label]));
        }

        return $answer;
    }

    /**
     * Brings the file behind one item into the library, as the person: asks
     * the source for it, fetches it from a host the plugin's consent covers
     * and stores it with its title, alt text, caption, credit and licence,
     * the person's own words in place of the source's where they gave any
     * (issue 1938). An item brought in before is not fetched again: the file
     * here is given (issue 1291).
     *
     * @throws MediaSourceFailed
     */
    public function bringIn(MediaSourceOffer $offer, string $itemId, string $personId, MediaSourceWords $words = new MediaSourceWords): MediaRef
    {
        $kept = $this->inLibrary->one($offer, $itemId);

        if ($kept !== null) {
            return Payloads::media($kept);
        }

        $pick = $this->plugins->ask($offer->plugin, self::SOCKET, HasMediaSources::class, self::PICK_BUDGET_MS, fn (): mixed => self::orWhy(fn (): MediaSourcePick => $this->source($offer)->pick($itemId)));

        self::refuseUnavailable($pick);

        if (! $pick instanceof MediaSourcePick) {
            throw new MediaSourceFailed(__(':source didn’t answer in time. Try again in a moment.', ['source' => $offer->label]));
        }

        $hosts = $offer->plugin->record === null ? [] : Consent::hosts((array) $offer->plugin->record->consent, $offer->plugin->manifest);
        $writer = new PluginMediaWriter($hosts, $this->resolver, fn (): array => $this->settingHosts->reachable($offer->plugin->name));

        $alt = $words->alt ?? $pick->alt;
        $title = $words->title ?? $pick->title;
        $caption = $words->caption ?? $pick->caption;

        try {
            $media = $writer->fromAddress(
                $pick->url,
                $personId,
                $alt === '' ? null : $alt,
                $title === '' ? null : $title,
                self::named($words->fileName, $pick->fileName),
                $caption === '' ? null : $caption,
                $pick->credit === '' ? null : $pick->credit,
                $pick->licence === '' ? null : $pick->licence,
            );
        } catch (WriteRefused $refused) {
            throw new MediaSourceFailed($refused->getMessage(), previous: $refused);
        }

        app(RecordMediaSourceItem::class)->execute(new RecordMediaSourceItemInput($media->id, $offer->plugin->code, $offer->id, $itemId, $personId));

        return $media;
    }

    /**
     * Whether the plugin's consent covers the host of this thumbnail address
     * and it is https, before anything is fetched.
     */
    public function reaches(SeoPlugin $plugin, string $url): bool
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || ! isset($parts['host'])) {
            return false;
        }

        return HostPattern::anyCovers($this->hostsOf($plugin), strtolower($parts['host']));
    }

    /**
     * The bytes and type of a thumbnail, fetched through the plugin's own
     * outbound rules (its consented hosts, no private address, https only)
     * and kept to 512 KB.
     *
     * @return array{body: string, type: string}
     *
     * @throws MediaSourceFailed
     */
    public function thumbnail(SeoPlugin $plugin, string $url): array
    {
        if (! $this->reaches($plugin, $url)) {
            throw new MediaSourceFailed(__('That picture is not on a host this plugin may reach.'));
        }

        $http = new PluginHttp($this->hostsOf($plugin), $this->resolver, maxBytes: self::THUMB_BYTES, settingHosts: fn (): array => $this->settingHosts->reachable($plugin->name), followsRedirects: true);

        try {
            $answer = $http->get($url);
        } catch (HostRefused|AnswerTooLarge|RequestFailed $failure) {
            throw new MediaSourceFailed($failure->getMessage(), previous: $failure);
        }

        $type = strtolower(trim(explode(';', $answer->headers['content-type'][0] ?? $answer->headers['Content-Type'][0] ?? '')[0]));

        if ($answer->status < 200 || $answer->status >= 300 || ! in_array($type, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'], true)) {
            throw new MediaSourceFailed(__('That picture could not be fetched.'));
        }

        return ['body' => $answer->body, 'type' => $type];
    }

    /**
     * The person's file name with the source's extension, or the source's own
     * name when they gave none that can be kept.
     */
    private static function named(?string $person, ?string $source): ?string
    {
        $name = MediaSourceWords::fileName((string) $person);

        if ($name === '') {
            return $source;
        }

        $extension = pathinfo((string) $source, PATHINFO_EXTENSION);

        return $extension === '' ? $name : $name.'.'.$extension;
    }

    /**
     * The hosts the plugin's consent covers, and those agreed in its settings.
     *
     * @return list<string>
     */
    private function hostsOf(SeoPlugin $plugin): array
    {
        $consented = $plugin->record === null ? [] : Consent::hosts((array) $plugin->record->consent, $plugin->manifest);

        return array_values(array_unique([...$consented, ...$this->settingHosts->reachable($plugin->name)]));
    }

    /**
     * What the call gives, or the plugin's own reason why it can't, which is
     * an answer and no fault (issue 1290).
     *
     * @param  Closure(): mixed  $call
     */
    private static function orWhy(Closure $call): mixed
    {
        try {
            return $call();
        } catch (MediaSourceUnavailable $why) {
            return $why;
        }
    }

    /**
     * @throws MediaSourceFailed
     */
    private static function refuseUnavailable(mixed $answer): void
    {
        if ($answer instanceof MediaSourceUnavailable) {
            // One sentence, however long the plugin made it.
            throw new MediaSourceFailed(mb_substr(trim($answer->getMessage()), 0, 300), previous: $answer, inSettings: $answer->inSettings);
        }
    }

    private function source(MediaSourceOffer $offer): MediaSource
    {
        $running = $offer->plugin->running;

        if (! $running instanceof HasMediaSources) {
            throw new MediaSourceFailed(__(':source is not available.', ['source' => $offer->label]));
        }

        return $running->mediaSource($offer->id);
    }
}

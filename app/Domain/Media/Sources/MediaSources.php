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

use App\Domain\Plugins\Consent;
use App\Domain\Plugins\Doors\HostResolver;
use App\Domain\Plugins\Doors\PluginHttp;
use App\Domain\Plugins\Doors\PluginMediaWriter;
use App\Domain\Plugins\HostPattern;
use App\Domain\Plugins\Seo\SeoPlugin;
use App\Domain\Plugins\Seo\SeoPlugins;
use App\Domain\Plugins\SettingHosts;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Http\AnswerTooLarge;
use Teme\Contracts\Http\HostRefused;
use Teme\Contracts\Http\RequestFailed;
use Teme\Contracts\Media\HasMediaSources;
use Teme\Contracts\Media\MediaRef;
use Teme\Contracts\Media\MediaSource;
use Teme\Contracts\Media\MediaSourcePage;
use Teme\Contracts\Media\MediaSourcePick;
use Teme\Contracts\Plugins\Capability;

final class MediaSources
{
    /** The socket's name in a recorded fault. */
    public const string SOCKET = 'media-source';

    /** The time a search has, in milliseconds. */
    public const int SEARCH_BUDGET_MS = 3000;

    /** The time a pick has, in milliseconds. */
    public const int PICK_BUDGET_MS = 10_000;

    /** The largest thumbnail Teme fetches, in bytes. */
    public const int THUMB_BYTES = 524_288;

    public function __construct(
        private readonly SeoPlugins $plugins,
        private readonly HostResolver $resolver,
        private readonly SettingHosts $settingHosts,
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
                $offers[] = new MediaSourceOffer($declared['id'], $declared['label'], $declared['icon'], $plugin);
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
     * recorded as faulted and the person is told in a sentence.
     *
     * @throws MediaSourceFailed
     */
    public function search(MediaSourceOffer $offer, string $query, int $page): MediaSourcePage
    {
        $answer = $this->plugins->ask($offer->plugin, self::SOCKET, HasMediaSources::class, self::SEARCH_BUDGET_MS, fn (): mixed => $this->source($offer)->search($query, max(1, $page)));

        if (! $answer instanceof MediaSourcePage) {
            throw new MediaSourceFailed(__(':source didn’t answer in time. Try again in a moment.', ['source' => $offer->label]));
        }

        return $answer;
    }

    /**
     * Brings the file behind one item into the library, as the person: asks
     * the source for it, fetches it from a host the plugin's consent covers
     * and stores it with its title, alt text, caption, credit and licence.
     *
     * @throws MediaSourceFailed
     */
    public function bringIn(MediaSourceOffer $offer, string $itemId, string $personId): MediaRef
    {
        $pick = $this->plugins->ask($offer->plugin, self::SOCKET, HasMediaSources::class, self::PICK_BUDGET_MS, fn (): mixed => $this->source($offer)->pick($itemId));

        if (! $pick instanceof MediaSourcePick) {
            throw new MediaSourceFailed(__(':source didn’t answer in time. Try again in a moment.', ['source' => $offer->label]));
        }

        $hosts = $offer->plugin->record === null ? [] : Consent::hosts((array) $offer->plugin->record->consent, $offer->plugin->manifest);
        $writer = new PluginMediaWriter($hosts, $this->resolver);

        try {
            return $writer->fromAddress(
                $pick->url,
                $personId,
                $pick->alt === '' ? null : $pick->alt,
                $pick->title === '' ? null : $pick->title,
                $pick->fileName,
                $pick->caption === '' ? null : $pick->caption,
                $pick->credit === '' ? null : $pick->credit,
                $pick->licence === '' ? null : $pick->licence,
            );
        } catch (WriteRefused $refused) {
            throw new MediaSourceFailed($refused->getMessage(), previous: $refused);
        }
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
     * The hosts the plugin's consent covers, and those agreed in its settings.
     *
     * @return list<string>
     */
    private function hostsOf(SeoPlugin $plugin): array
    {
        $consented = $plugin->record === null ? [] : Consent::hosts((array) $plugin->record->consent, $plugin->manifest);

        return array_values(array_unique([...$consented, ...$this->settingHosts->reachable($plugin->name)]));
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

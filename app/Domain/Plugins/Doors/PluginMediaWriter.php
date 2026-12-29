<?php

/**
 * A plugin's media.write door: fetches a file from an agreed host through
 * the same outbound rules as http, then stores it with UploadMedia
 * (docs/proposals/plugin-content-write.md).
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Hooks\Payloads;
use App\Domain\Media\Operations\Input\UpdateMediaDetailsInput;
use App\Domain\Media\Operations\Input\UploadMediaInput;
use App\Domain\Media\Operations\UpdateMediaDetails;
use App\Domain\Media\Operations\UploadMedia;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Http\AnswerTooLarge;
use Teme\Contracts\Http\HostRefused;
use Teme\Contracts\Http\RequestFailed;
use Teme\Contracts\Media\MediaRef;
use Teme\Contracts\Media\MediaWriter;
use Teme\Contracts\Settings\SettingsReader;
use Throwable;

final readonly class PluginMediaWriter implements MediaWriter
{
    /**
     * @param  list<string>  $hosts  the hosts this plugin's consent covers
     * @param  (Closure(): list<string>)|null  $settingHosts  the hosts agreed in its settings, read at each call as the http door reads them (issue 1505)
     */
    public function __construct(
        private array $hosts,
        private HostResolver $resolver,
        private ?Closure $settingHosts = null,
    ) {}

    public function fromAddress(string $url, string $actingPersonId, ?string $alt = null, ?string $title = null, ?string $fileName = null, ?string $caption = null, ?string $credit = null, ?string $licence = null): MediaRef
    {
        ReadingWindow::refuseWrites();

        ActingPerson::require($actingPersonId);

        if ($alt !== null && mb_strlen($alt) > 1000) {
            throw new WriteRefused(__('Alt text may be at most 1000 characters.'), key: 'alt');
        }

        if ($title !== null && mb_strlen($title) > 255) {
            throw new WriteRefused(__('A title may be at most 255 characters.'), key: 'title');
        }

        if ($caption !== null && mb_strlen($caption) > 2000) {
            throw new WriteRefused(__('A caption may be at most 2000 characters.'), key: 'caption');
        }

        if ($credit !== null && mb_strlen($credit) > 255) {
            throw new WriteRefused(__('A credit may be at most 255 characters.'), key: 'credit');
        }

        if ($licence !== null && mb_strlen($licence) > 255) {
            throw new WriteRefused(__('A licence may be at most 255 characters.'), key: 'licence');
        }

        $maxBytes = app(SettingsReader::class)->int('media', 'max_upload_mb') * 1024 * 1024;
        $http = new PluginHttp($this->hosts, $this->resolver, $maxBytes, settingHosts: $this->settingHosts, followsRedirects: true);
        $temp = tempnam(sys_get_temp_dir(), 'teme-plugin-media-');

        if ($temp === false) {
            throw new WriteRefused(__('Teme couldn’t make a temporary file for a download.'));
        }

        try {
            try {
                $answer = $http->get($url);
            } catch (HostRefused|AnswerTooLarge|RequestFailed $failure) {
                throw new WriteRefused($failure->getMessage(), previous: $failure);
            }

            if ($answer->status < 200 || $answer->status >= 300) {
                throw new WriteRefused(__('The request to fetch that file failed.'));
            }

            if (strlen($answer->body) > $maxBytes) {
                throw new WriteRefused(__('The file is larger than the :size MB limit.', [
                    'size' => intdiv($maxBytes, 1024 * 1024),
                ]));
            }

            if (file_put_contents($temp, $answer->body) === false) {
                throw new WriteRefused(__('Teme couldn’t save the downloaded file.'));
            }

            $name = $fileName === null ? $this->filename($url, $title) : $this->cleanName($fileName, $url);
            $sourceUrl = $this->sourceUrl($url);

            try {
                $media = DB::transaction(function () use ($temp, $name, $actingPersonId, $sourceUrl, $alt, $title, $caption, $credit, $licence) {
                    $media = app(UploadMedia::class)->execute(new UploadMediaInput(
                        path: $temp,
                        originalFilename: $name,
                        actorId: $actingPersonId,
                        allowDuplicate: true,
                        sourceUrl: $sourceUrl,
                    ));

                    if ($alt !== null || $title !== null || $caption !== null || $credit !== null || $licence !== null) {
                        app(UpdateMediaDetails::class)->execute(new UpdateMediaDetailsInput(
                            mediaId: (string) $media->id,
                            actorId: $actingPersonId,
                            title: $title ?? (string) $media->title,
                            alt: $alt,
                            caption: $caption ?? $media->caption,
                            credit: $credit ?? $media->credit,
                            focalX: $media->focal_x,
                            focalY: $media->focal_y,
                            licence: $licence ?? $media->licence,
                        ));
                        $media->refresh();
                    }

                    return $media;
                });
            } catch (Throwable $failure) {
                $this->refuse($failure);
            }

            return Payloads::media($media);
        } finally {
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }

    private function filename(string $url, ?string $title): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        $base = is_string($path) ? basename($path) : '';

        if ($base !== '' && $base !== '/' && $base !== '.') {
            return $base;
        }

        return ($title !== null && trim($title) !== '' ? trim($title) : 'download').'.bin';
    }

    /**
     * The plugin's file name, with any folder parts, spaces and characters
     * outside letters, digits, dots, dashes and underscores replaced, kept
     * to its extension (taken from the address when the name has none).
     */
    private function cleanName(string $fileName, string $url): string
    {
        $base = basename(str_replace('\\', '/', $fileName));
        $stem = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', pathinfo($base, PATHINFO_FILENAME)), '-._');
        $extension = strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', pathinfo($base, PATHINFO_EXTENSION)));

        if ($extension === '') {
            $extension = strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', pathinfo($this->filename($url, null), PATHINFO_EXTENSION)));
        }

        $stem = mb_substr($stem === '' ? 'download' : $stem, 0, 120);

        return $extension === '' ? $stem : $stem.'.'.$extension;
    }

    /** The URL without its query string, for storage. */
    private function sourceUrl(string $url): string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return $url;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '';

        return $parts['scheme'].'://'.$parts['host'].$port.$path;
    }

    /**
     * @throws WriteRefused
     */
    private function refuse(Throwable $failure): never
    {
        if ($failure instanceof WriteRefused) {
            throw $failure;
        }

        if ($failure instanceof AuthorizationException) {
            throw new WriteRefused($failure->getMessage() !== '' ? $failure->getMessage() : __('Not permitted.'), previous: $failure);
        }

        if ($failure instanceof ValidationException) {
            throw RefusedValue::of($failure);
        }

        $message = $failure->getMessage();

        throw new WriteRefused($message !== '' ? $message : __('The change was refused.'), previous: $failure);
    }
}

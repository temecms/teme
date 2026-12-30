<?php

/**
 * The media picker's plugin tabs: a search in one source, its thumbnails
 * fetched by Teme and handed on from here, and the choice of one item, which
 * is brought into the library for the person choosing.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Media;

use App\Domain\Media\Queries\MediaDetails;
use App\Domain\Media\Queries\MediaSourceItems;
use App\Domain\Media\Sources\MediaSourceFailed;
use App\Domain\Media\Sources\MediaSourceOffer;
use App\Domain\Media\Sources\MediaSources;
use App\Domain\Media\Sources\MediaSourceWords;
use App\Domain\Plugins\PluginAccess;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Media\MediaSourceItem;

final class MediaSourcesController extends Controller
{
    public function __construct(private readonly MediaSources $sources) {}

    public function search(Request $request, MediaSourceItems $items, string $plugin, string $source): JsonResponse
    {
        $offer = $this->offer($plugin, $source);

        try {
            $page = $this->sources->search($offer, mb_substr($request->string('q')->toString(), 0, 200), max(1, $request->integer('page', 1)), $offer->chosen($request->array('filters')));
        } catch (MediaSourceFailed $failed) {
            return response()->json([
                'items' => [],
                'more' => false,
                'message' => $failed->getMessage(),
                // Only someone who may manage plugins is sent to the settings that put it right.
                'settingsHref' => $failed->inSettings && $request->user()?->can(PluginAccess::MANAGE) === true ? route('settings.show', ['group' => 'plugin.'.$plugin], false) : null,
            ]);
        }

        $here = $items->of($offer, array_map(fn (MediaSourceItem $item): string => $item->id, $page->items));

        return response()->json([
            'items' => array_map(fn ($item): array => [
                'id' => $item->id,
                'title' => mb_substr($item->title, 0, 255),
                'width' => $item->width,
                'height' => $item->height,
                'credit' => $item->credit,
                'licence' => $item->licence,
                // What the person may change before using it, within the library's limits (issue 1938); null is left to the source.
                'alt' => $item->alt === null ? null : mb_substr($item->alt, 0, 1000),
                'caption' => $item->caption === null ? null : mb_substr($item->caption, 0, 2000),
                'fileName' => MediaSourceWords::fileName($item->fileName === null ? $item->title : pathinfo($item->fileName, PATHINFO_FILENAME)),
                'extension' => strtolower(pathinfo((string) $item->fileName, PATHINFO_EXTENSION)),
                // The file it became when it was brought in before (issue 1291).
                'mediaId' => $here[$item->id] ?? null,
                // Teme fetches the picture; the browser asks Teme for it, by an address signed for an hour.
                'thumbUrl' => $this->sources->reaches($offer->plugin, $item->thumbUrl)
                    ? URL::temporarySignedRoute('media.sources.thumb', now()->addHour(), ['plugin' => $plugin, 'source' => $source, 'u' => $item->thumbUrl])
                    : null,
            ], $page->items),
            'more' => $page->more,
            'message' => null,
            'settingsHref' => null,
        ]);
    }

    public function thumb(Request $request, string $plugin, string $source): Response
    {
        $offer = $this->offer($plugin, $source);

        try {
            $thumb = $this->sources->thumbnail($offer->plugin, $request->string('u')->toString());
        } catch (MediaSourceFailed $failed) {
            abort(404, $failed->getMessage());
        }

        return response($thumb['body'], 200, [
            'Content-Type' => $thumb['type'],
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function pick(Request $request, MediaDetails $details, string $plugin, string $source): JsonResponse
    {
        $offer = $this->offer($plugin, $source);
        // Within the limits the library itself keeps.
        $given = $request->validate([
            'id' => ['required', 'string', 'max:500'],
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'alt' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'caption' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'fileName' => ['sometimes', 'nullable', 'string', 'max:255'],
        ], attributes: ['title' => __('title'), 'alt' => __('alt text'), 'caption' => __('caption'), 'fileName' => __('file name')]);
        $words = new MediaSourceWords(
            title: $given['title'] ?? null,
            // Sent empty, the person took it out; not sent, it is the source's.
            alt: array_key_exists('alt', $given) ? (string) $given['alt'] : null,
            caption: array_key_exists('caption', $given) ? (string) $given['caption'] : null,
            fileName: $given['fileName'] ?? null,
        );

        try {
            $media = $this->sources->bringIn($offer, $given['id'], (string) $request->user()->getAuthIdentifier(), $words);
        } catch (MediaSourceFailed $failed) {
            throw ValidationException::withMessages(['id' => $failed->getMessage()]);
        }

        return response()->json($details->find($media->id, $request->user()));
    }

    private function offer(string $plugin, string $source): MediaSourceOffer
    {
        return $this->sources->find($plugin, $source) ?? abort(404);
    }
}

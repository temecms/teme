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
use App\Domain\Media\Sources\MediaSourceFailed;
use App\Domain\Media\Sources\MediaSourceOffer;
use App\Domain\Media\Sources\MediaSources;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

final class MediaSourcesController extends Controller
{
    public function __construct(private readonly MediaSources $sources) {}

    public function search(Request $request, string $plugin, string $source): JsonResponse
    {
        $offer = $this->offer($plugin, $source);

        try {
            $page = $this->sources->search($offer, mb_substr($request->string('q')->toString(), 0, 200), max(1, $request->integer('page', 1)));
        } catch (MediaSourceFailed $failed) {
            return response()->json(['items' => [], 'more' => false, 'message' => $failed->getMessage()]);
        }

        return response()->json([
            'items' => array_map(fn ($item): array => [
                'id' => $item->id,
                'title' => $item->title,
                'width' => $item->width,
                'height' => $item->height,
                'credit' => $item->credit,
                'licence' => $item->licence,
                // Teme fetches the picture; the browser asks Teme for it, by an address signed for an hour.
                'thumbUrl' => $this->sources->reaches($offer->plugin, $item->thumbUrl)
                    ? URL::temporarySignedRoute('media.sources.thumb', now()->addHour(), ['plugin' => $plugin, 'source' => $source, 'u' => $item->thumbUrl])
                    : null,
            ], $page->items),
            'more' => $page->more,
            'message' => null,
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
        $item = $request->validate(['id' => ['required', 'string', 'max:500']])['id'];

        try {
            $media = $this->sources->bringIn($offer, $item, (string) $request->user()->getAuthIdentifier());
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

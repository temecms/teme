<?php

/**
 * POST /api/manage/v1/media stores a file, sent as multipart (`file`) or
 * as the raw body named by its Content-Disposition, or fetched from the
 * public address JSON names in `url`; PATCH changes its alt text, caption, title and credit. Both need media.write, and the key's
 * person's own permission through the Operations. The rest finds, reads,
 * trashes and deletes them (issue 1880); ApiMedia asks for each ability.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Api\Manage;

use App\Domain\ManageApi\ApiMedia;
use App\Domain\ManageApi\ManageApiProblem;
use App\Domain\Media\Queries\MediaLibraryRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

final class MediaController
{
    /** The details PATCH may change. */
    private const array DETAILS = ['title', 'alt', 'caption', 'credit'];

    public function index(Request $request, ApiMedia $media): JsonResponse
    {
        $refused = [];
        $wanted = [];

        foreach (['search', 'kind', 'after'] as $name) {
            $value = $request->query($name);

            if ($value !== null && ! is_string($value)) {
                $refused[$name] = __(':name must be text.', ['name' => $name]);
            } elseif ($value !== null && $value !== '' && $name !== 'after') {
                $wanted[$name] = $value;
            }
        }

        if (isset($wanted['kind']) && ! in_array($wanted['kind'], MediaLibraryRequest::TYPES, true)) {
            $refused['kind'] = __('kind must be one of :kinds.', ['kinds' => implode(', ', MediaLibraryRequest::TYPES)]);
        }

        $limit = $request->query('limit', '20');

        if (! is_string($limit) || preg_match('/^[1-9]\d{0,2}$/D', $limit) !== 1 || (int) $limit > ApiMedia::MOST) {
            $refused['limit'] = __('limit must be a number from 1 to :most.', ['most' => ApiMedia::MOST]);
        }

        if ($refused !== []) {
            throw ManageApiProblem::invalid($refused);
        }

        $found = $media->find(ManageRequest::caller($request), [...$wanted, 'trashed' => $request->boolean('trashed')], (int) $limit, $request->query('after'));

        return ManageAnswer::data($found['media'], links: $found['next'] === null ? [] : ['next' => $found['next']]);
    }

    public function show(Request $request, string $media, ApiMedia $files): JsonResponse
    {
        return ManageAnswer::data($files->read(ManageRequest::caller($request), $media));
    }

    public function trash(Request $request, string $media, ApiMedia $files): JsonResponse
    {
        return ManageAnswer::data($files->trash(ManageRequest::caller($request), $media));
    }

    public function untrash(Request $request, string $media, ApiMedia $files): JsonResponse
    {
        return ManageAnswer::data($files->untrash(ManageRequest::caller($request), $media));
    }

    public function destroy(Request $request, string $media, ApiMedia $files): JsonResponse
    {
        return ManageAnswer::data($files->delete(ManageRequest::caller($request), $media));
    }

    public function store(Request $request, ApiMedia $media): JsonResponse
    {
        $caller = ManageRequest::caller($request);
        $allowDuplicate = $request->boolean('allow_duplicate');
        $file = $request->file('file');

        if ($file instanceof UploadedFile) {
            if (! $file->isValid()) {
                throw ManageApiProblem::invalid(['file' => __('The file didn’t arrive whole. Send it again.')]);
            }

            return ManageAnswer::data($media->upload($caller, (string) $file->getRealPath(), $file->getClientOriginalName(), $allowDuplicate), 201);
        }

        $filename = self::filename((string) $request->headers->get('Content-Disposition'));

        if ($filename === null && $request->isJson() && is_string($request->input('url'))) {
            return ManageAnswer::data($media->uploadFrom($caller, $request->input('url'), $allowDuplicate), 201);
        }

        if ($filename === null) {
            throw ManageApiProblem::invalid(['file' => __('Send the file as multipart form data in file, as the body with a Content-Disposition header naming it, or its public address as JSON in url.')]);
        }

        if ((int) $request->headers->get('Content-Length') > $media->maxBytes()) {
            throw ManageApiProblem::invalid(['file' => __('The file is larger than the :size MB limit.', ['size' => intdiv($media->maxBytes(), 1024 * 1024)])]);
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'teme-api-media-');

        try {
            $target = fopen($path, 'wb');
            $source = $request->getContent(true);

            if ($target === false || ! is_resource($source)) {
                throw ManageApiProblem::invalid(['file' => __('The file didn’t arrive whole. Send it again.')]);
            }

            stream_copy_to_stream($source, $target, $media->maxBytes() + 1);
            fclose($target);

            return ManageAnswer::data($media->upload($caller, $path, $filename, $allowDuplicate), 201);
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    public function update(Request $request, string $media, ApiMedia $files): JsonResponse
    {
        $changes = [];
        $refused = [];

        foreach (self::DETAILS as $detail) {
            if ($request->exists($detail)) {
                $value = $request->input($detail);

                if ($value !== null && ! is_string($value)) {
                    $refused[$detail] = __(':name must be text.', ['name' => $detail]);
                }

                $changes[$detail] = is_string($value) ? $value : null;
            }
        }

        if ($refused !== []) {
            throw ManageApiProblem::invalid($refused);
        }

        /** @var array{title?: string, alt?: string|null, caption?: string|null, credit?: string|null} $changes */
        return ManageAnswer::data($files->update(ManageRequest::caller($request), $media, $changes));
    }

    /**
     * The file name a Content-Disposition header gives, its RFC 5987 form
     * first; null when it names none.
     */
    private static function filename(string $disposition): ?string
    {
        if (preg_match("/filename\\*\\s*=\\s*UTF-8''([^;]+)/i", $disposition, $match) === 1) {
            $name = rawurldecode(trim($match[1]));
        } elseif (preg_match('/filename\s*=\s*"((?:[^"\\\\]|\\\\.)*)"/i', $disposition, $match) === 1) {
            $name = stripcslashes($match[1]);
        } elseif (preg_match('/filename\s*=\s*([^;\s]+)/i', $disposition, $match) === 1) {
            $name = $match[1];
        } else {
            return null;
        }

        $name = trim(basename(str_replace('\\', '/', $name)));

        return $name === '' || $name === '.' ? null : $name;
    }
}

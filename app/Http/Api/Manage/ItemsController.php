<?php

/**
 * The management API's items (docs/proposals/management-api.md; issues
 * 1878, 1880): finds, reads, creates, changes, publishes, trashes and
 * deletes them. Checks each request's shape here and leaves every ability,
 * permission and write to ApiItems, SiteItems and ItemActions.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Api\Manage;

use App\Domain\ManageApi\ApiItemRequest;
use App\Domain\ManageApi\ApiItems;
use App\Domain\ManageApi\HtmlBodies;
use App\Domain\ManageApi\ItemActions;
use App\Domain\ManageApi\ItemChange;
use App\Domain\ManageApi\ItemParts;
use App\Domain\ManageApi\ManageApiProblem;
use App\Domain\ManageApi\Queries\SiteItems;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ItemsController
{
    public function index(Request $request, SiteItems $items): JsonResponse
    {
        $wanted = [];
        $refused = [];

        foreach (['type', 'search', 'term', 'language', 'status', 'after'] as $name) {
            $value = $request->query($name);

            if ($value !== null && ! is_string($value)) {
                $refused[$name] = __(':name must be text.', ['name' => $name]);
            } elseif ($value !== null && $value !== '' && $name !== 'after') {
                $wanted[$name] = $value;
            }
        }

        if (isset($wanted['status']) && ! in_array($wanted['status'], SiteItems::STATUSES, true)) {
            $refused['status'] = __('status must be one of :statuses.', ['statuses' => implode(', ', SiteItems::STATUSES)]);
        }

        $author = $request->query('author');

        if ($author !== null && (! is_string($author) || preg_match('/^[1-9]\d{0,17}$/D', $author) !== 1)) {
            $refused['author'] = __('author must be the ID of a person from /people.');
        } elseif ($author !== null) {
            $wanted['author'] = (int) $author;
        }

        $limit = $request->query('limit', '20');

        if (! is_string($limit) || preg_match('/^[1-9]\d{0,2}$/D', $limit) !== 1 || (int) $limit > SiteItems::MOST) {
            $refused['limit'] = __('limit must be a number from 1 to :most.', ['most' => SiteItems::MOST]);
        }

        if ($refused !== []) {
            throw ManageApiProblem::invalid($refused);
        }

        $found = $items->find(ManageRequest::caller($request), $wanted, (int) $limit, $request->query('after'));

        return ManageAnswer::data($found['items'], links: $found['next'] === null ? [] : ['next' => $found['next']]);
    }

    public function show(Request $request, SiteItems $items, string $item): JsonResponse
    {
        return ManageAnswer::data($items->read(ManageRequest::caller($request), $item));
    }

    public function revisions(Request $request, SiteItems $items, string $item): JsonResponse
    {
        $after = $request->query('after');
        $found = $items->revisions(ManageRequest::caller($request), $item, is_string($after) ? $after : null);

        return ManageAnswer::data($found['revisions'], links: $found['next'] === null ? [] : ['next' => $found['next']]);
    }

    public function revision(Request $request, SiteItems $items, string $item, string $revision): JsonResponse
    {
        return ManageAnswer::data($items->revision(ManageRequest::caller($request), $item, $revision));
    }

    public function store(Request $request, ApiItems $items, HtmlBodies $html): JsonResponse
    {
        $sent = new ItemRequestParts($request);
        $type = $request->input('type');
        $status = $request->input('status', ApiItems::STATUSES[0]);

        if (! is_string($type) || $type === '') {
            $sent->refuse('type', __('type must name a content type, such as post or page.'));
        }

        if (! is_string($status) || ! in_array($status, ApiItems::STATUSES, true)) {
            $sent->refuse('status', __('status must be draft, published or scheduled.'));
        }

        if (! $sent->hasBody()) {
            $sent->refuse('body', __('body must be a Tiptap document, or send html instead.'));
        }

        $item = new ApiItemRequest(
            type: is_string($type) ? $type : '',
            title: $sent->text('title') ?? '',
            status: is_string($status) ? $status : '',
            slug: $sent->text('slug'),
            terms: $sent->terms(),
            featuredMedia: $sent->featuredMedia(),
            authorId: $sent->author(),
            fields: $sent->fields(),
            publishAt: is_string($status) && ApiItems::needsDate($status) ? $sent->publishAt(required: true) : null,
            language: $sent->text('language'),
            translationOf: $sent->text('translation_of'),
            authorIds: $sent->authors(),
        );
        self::stopWhenRefused($sent);
        $body = $sent->document($html);
        $answer = $items->create(ManageRequest::caller($request), $item, $body['document']);

        return self::noted($answer['data'], $body['notes'], $answer['status']);
    }

    public function update(Request $request, ItemActions $actions, ItemParts $named, HtmlBodies $html, string $item): JsonResponse
    {
        $sent = new ItemRequestParts($request);
        $hasBody = $sent->hasBody();
        $authors = $sent->authors();
        $parts = [
            'basedOn' => $sent->basedOn(),
            'title' => $sent->text('title'),
            'terms' => $sent->terms(),
            'fields' => $sent->fields(),
            'featuredMedia' => $sent->featuredMedia(),
            'slug' => $sent->text('slug'),
            'authorId' => $sent->author(),
        ];
        self::stopWhenRefused($sent);
        $parts['credits'] = $authors === null ? null : $named->credits($authors);
        $body = $hasBody ? $sent->document($html) : ['document' => null, 'notes' => []];

        return self::noted($actions->change(ManageRequest::caller($request), $item, new ItemChange(...[...$parts, 'document' => $body['document']])), $body['notes']);
    }

    public function publish(Request $request, ItemActions $actions, string $item): JsonResponse
    {
        $sent = new ItemRequestParts($request);
        [$basedOn, $at] = [$sent->basedOn(), $sent->publishAt()];
        self::stopWhenRefused($sent);

        return ManageAnswer::data($actions->publish(ManageRequest::caller($request), $item, $basedOn, $at));
    }

    public function unpublish(Request $request, ItemActions $actions, string $item): JsonResponse
    {
        return ManageAnswer::data($actions->unpublish(ManageRequest::caller($request), $item));
    }

    public function unschedule(Request $request, ItemActions $actions, string $item): JsonResponse
    {
        return ManageAnswer::data($actions->cancelSchedule(ManageRequest::caller($request), $item));
    }

    public function restoreRevision(Request $request, ItemActions $actions, string $item, string $revision): JsonResponse
    {
        $sent = new ItemRequestParts($request);
        $basedOn = $sent->basedOn();
        self::stopWhenRefused($sent);

        return ManageAnswer::data($actions->restoreRevision(ManageRequest::caller($request), $item, $revision, $basedOn));
    }

    public function trash(Request $request, ItemActions $actions, string $item): JsonResponse
    {
        return ManageAnswer::data($actions->trash(ManageRequest::caller($request), $item));
    }

    public function untrash(Request $request, ItemActions $actions, string $item): JsonResponse
    {
        return ManageAnswer::data($actions->untrash(ManageRequest::caller($request), $item));
    }

    public function destroy(Request $request, ItemActions $actions, string $item): JsonResponse
    {
        return ManageAnswer::data($actions->delete(ManageRequest::caller($request), $item));
    }

    private static function stopWhenRefused(ItemRequestParts $sent): void
    {
        if ($sent->refused() !== []) {
            throw ManageApiProblem::invalid($sent->refused());
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $notes  what the converter changed in an HTML body
     */
    private static function noted(array $data, array $notes, int $status = 200): JsonResponse
    {
        return ManageAnswer::data($notes === [] ? $data : [...$data, 'notes' => $notes], $status);
    }
}

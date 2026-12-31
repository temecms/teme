<?php

/**
 * The parts of an item's JSON as the management API reads them, for a new
 * item and for a change alike: each checked for its shape, with a reason in
 * words for one that has the wrong one.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Api\Manage;

use App\Domain\ManageApi\HtmlBodies;
use DateTimeImmutable;
use Illuminate\Http\Request;

final class ItemRequestParts
{
    /** The longest html body converted: the import's converter parses all of it at once. */
    private const int LARGEST_HTML = 2 * 1024 * 1024;

    /** @var array<string, string> field => why its shape is wrong */
    private array $refused = [];

    public function __construct(private readonly Request $request) {}

    /** @return array<string, string> */
    public function refused(): array
    {
        return $this->refused;
    }

    public function refuse(string $field, string $why): void
    {
        $this->refused[$field] = $why;
    }

    /** A text, or null when it wasn't sent. */
    public function text(string $name): ?string
    {
        $value = $this->request->input($name);

        if ($value !== null && ! is_string($value)) {
            $this->refuse($name, __(':name must be text.', ['name' => $name]));
        }

        return is_string($value) ? $value : null;
    }

    /**
     * Whether a body was sent, as a document or as HTML; each checked.
     */
    public function hasBody(): bool
    {
        $body = $this->body();
        $markup = $this->request->input('html');

        if ($body !== null && $markup !== null) {
            $this->refuse('body', __('Send body or html, not both.'));
        } elseif ($markup === null && $body !== null && ! is_array($body)) {
            $this->refuse('body', __('body must be a Tiptap document, or send html instead.'));
        } elseif ($markup !== null && (! is_string($markup) || trim($markup) === '')) {
            $this->refuse('html', __('html must be text.'));
        } elseif (is_string($markup) && strlen($markup) > self::LARGEST_HTML) {
            $this->refuse('html', __('html is larger than :size MB. Send a shorter body.', ['size' => intdiv(self::LARGEST_HTML, 1024 * 1024)]));
        }

        return $body !== null || $markup !== null;
    }

    /**
     * The body as a document, with the converter's notes on HTML; call it once nothing was refused.
     *
     * @return array{document: array<string, mixed>, notes: list<string>}
     */
    public function document(HtmlBodies $html): array
    {
        $markup = $this->request->input('html');

        if (is_string($markup)) {
            return $html->convert($markup);
        }

        /** @var array<string, mixed> $document */
        $document = (array) $this->body();

        return ['document' => $document, 'notes' => []];
    }

    /**
     * Term IDs by taxonomy; [] when none were sent.
     *
     * @return array<string, list<string>>
     */
    public function terms(): array
    {
        $terms = $this->request->input('terms') ?? [];

        if (! is_array($terms) || array_filter($terms, fn (mixed $ids, mixed $taxonomy): bool => ! is_string($taxonomy) || ! is_array($ids) || array_filter($ids, fn (mixed $id): bool => ! is_string($id)) !== [], ARRAY_FILTER_USE_BOTH) !== []) {
            $this->refuse('terms', __('terms must list term IDs by taxonomy, such as {"category": ["01…"]}.'));

            return [];
        }

        /** @var array<string, list<string>> $terms */
        return $terms;
    }

    /**
     * Values by field handle; [] when none were sent.
     *
     * @return array<string, mixed>
     */
    public function fields(): array
    {
        $fields = $this->request->input('fields') ?? [];

        if (! is_array($fields) || ($fields !== [] && array_is_list($fields))) {
            $this->refuse('fields', __('fields must give values by field handle, such as {"meta_description": "…"}.'));

            return [];
        }

        /** @var array<string, mixed> $fields */
        return $fields;
    }

    public function featuredMedia(): ?string
    {
        $featured = $this->request->input('featured_media');

        if ($featured !== null && ! is_string($featured)) {
            $this->refuse('featured_media', __('featured_media must be the ID of a media item.'));
        }

        return is_string($featured) ? $featured : null;
    }

    public function author(): ?int
    {
        $author = $this->request->input('author');

        if ($author !== null && (! is_int($author) || $author < 1)) {
            $this->refuse('author', __('author must be the ID of a person from /people.'));
        }

        return is_int($author) ? $author : null;
    }

    /**
     * Everyone the item credits, in order; null when it wasn't sent.
     *
     * @return list<int>|null
     */
    public function authors(): ?array
    {
        $authors = $this->request->input('authors');

        if ($authors === null) {
            return null;
        }

        if ($this->request->input('author') !== null) {
            $this->refuse('authors', __('Send author or authors, not both.'));
        } elseif (! is_array($authors) || ! array_is_list($authors) || array_any($authors, fn (mixed $id): bool => ! is_int($id) || $id < 1)) {
            $this->refuse('authors', __('authors must list the IDs of people from /people.'));
        }

        return is_array($authors) ? array_values(array_filter($authors, is_int(...))) : null;
    }

    /** The revision a change is made from, which every change must name. */
    public function basedOn(): string
    {
        $revision = $this->request->input('based_on');

        if (! is_string($revision) || $revision === '') {
            $this->refuse('based_on', __('based_on must be the revision you read, from the item’s revision.'));
        }

        return is_string($revision) ? $revision : '';
    }

    /**
     * A date and time with its offset, as publish_at's message asks:
     * 2026-11-10T09:30:00Z or 2026-11-10T09:30:00+02:00, and a day that
     * exists; null when it wasn't sent.
     */
    public function publishAt(bool $required = false): ?string
    {
        $value = $this->request->input('publish_at');

        if ($value === null && ! $required) {
            return null;
        }

        $parsed = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $value) : false;
        $problems = DateTimeImmutable::getLastErrors();

        if ($parsed === false || ($problems !== false && ($problems['warning_count'] !== 0 || $problems['error_count'] !== 0))) {
            $this->refuse('publish_at', __('publish_at must be a date and time with its offset, such as 2026-11-10T09:30:00Z.'));

            return null;
        }

        return $value;
    }

    /**
     * The document as the caller sent it: the global TrimStrings cuts the spaces a text node starts and ends with.
     */
    private function body(): mixed
    {
        $body = $this->request->input('body');
        $sent = is_array($body) ? json_decode($this->request->getContent(), true) : null;

        return is_array($sent) && is_array($sent['body'] ?? null) ? $sent['body'] : $body;
    }
}

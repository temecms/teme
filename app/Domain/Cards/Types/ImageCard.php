<?php

/**
 * One image with its caption, credit and the alt text for this use. The
 * image is held by ID; its address and its sizes are worked out at render
 * time (rule 9). While an import brings its file, the card may hold the old
 * site's address instead, an outside picture, which the import swaps for
 * the library item once the file is here. The image may link somewhere:
 * to something on this site by its ID, resolved at render time (rule 9),
 * or to a web address, and the link may be marked sponsored (issue 12).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cards\Types;

use App\Domain\Cards\CardAttribute;
use App\Domain\Cards\CardCaption;
use App\Domain\Cards\CardMenuEntry;
use App\Domain\Cards\CardReference;
use App\Domain\Cards\CardType;
use App\Domain\Cards\ChangeList;
use App\Domain\Cards\DocumentSchema;
use App\Domain\Cards\References;
use App\Domain\Cards\RenderContext;
use App\Domain\Cards\Tiptap\LinkMark;
use App\Domain\Media\ImageMarkup;
use App\Domain\Media\OutsideImage;
use Illuminate\Validation\ValidationException;

final class ImageCard implements CardType
{
    /** What an image's link may start with: a link by ID, a path or a place on this site, or a web address. */
    private const string WEB_LINK = '/^(?:teme:|\/|#|https?:)/i';

    public function name(): string
    {
        return 'image';
    }

    public function label(): string
    {
        return 'Image';
    }

    public function description(): string
    {
        return 'One image, with a caption, a credit, and alt text for this use.';
    }

    public function since(): string
    {
        return '0.1.0';
    }

    public function attributes(): array
    {
        return [
            'id' => new CardAttribute('id', ['required', 'string', 'regex:'.DocumentSchema::NODE_ID]),
            // One of the two: the library item, or the old site's address while an import brings its file (#716).
            'mediaId' => new CardAttribute('mediaId', ['nullable', 'string', 'size:26']),
            'source' => new CardAttribute('source', ['nullable', 'string', 'max:2048', 'url:http,https']),
            'sourceWidth' => new CardAttribute('sourceWidth', ['nullable', 'integer', 'min:1', 'max:100000']),
            'sourceHeight' => new CardAttribute('sourceHeight', ['nullable', 'integer', 'min:1', 'max:100000']),
            'alt' => new CardAttribute('alt', ['nullable', 'string', 'max:1000']),
            'decorative' => new CardAttribute('decorative', ['boolean'], false),
            'caption' => new CardAttribute('caption', ['nullable']),
            'credit' => new CardAttribute('credit', ['nullable', 'string', 'max:255']),
            // No credit for this use, neither its own nor the library's (issue 2013).
            'hideCredit' => new CardAttribute('hideCredit', ['boolean'], false),
            'width' => new CardAttribute('width', ['in:column,wide,full'], 'column'),
            // Where the image links: as a text link stores it, but only on the web.
            'href' => new CardAttribute('href', ['nullable', 'string', 'max:2048', 'regex:'.self::WEB_LINK]),
            'newTab' => new CardAttribute('newTab', ['boolean'], false),
            'sponsored' => new CardAttribute('sponsored', ['boolean'], false),
            // What plugins keep on the card, by plugin code (issue 472); checked by DocumentValidator against what each declared.
            'plugins' => new CardAttribute('plugins', ['nullable', 'array']),
        ];
    }

    public function menu(): CardMenuEntry
    {
        return new CardMenuEntry('Image', 'Cards', ['image', 'photo', 'picture', 'figure'], 'image');
    }

    public function renderHtml(array $attrs, RenderContext $context): string
    {
        $item = $context->media[(string) ($attrs['mediaId'] ?? '')] ?? null;
        $source = self::source($attrs);

        if ($item === null && $source === null) {
            return '';
        }

        // Drawn as every image on the site is, in the body's context, and to
        // load first only when it is the page's lead image (I-245).
        $lead = $context->leadNodeId !== null && ($attrs['id'] ?? null) === $context->leadNodeId;
        $image = $item !== null
            ? app(ImageMarkup::class)->item($item, 'content', $lead, (string) ($attrs['alt'] ?? ''), (bool) ($attrs['decorative'] ?? false))
            : self::outside((string) $source, $attrs);

        if ($image === '') {
            return '';
        }

        $image = self::linked($image, $attrs, $context);
        $classes = 'card-image card-image--'.($attrs['width'] ?? 'column');

        $caption = CardCaption::html($attrs['caption'] ?? null, $context);
        $credit = self::credit($attrs, $item['credit'] ?? null);
        $figcaption = $caption === '' && $credit === '' ? '' : sprintf(
            '<figcaption>%s%s</figcaption>',
            $caption,
            $credit === '' ? '' : '<span class="credit">'.e($credit).'</span>',
        );

        return sprintf('<figure class="%s">%s%s</figure>', e($classes), $image, $figcaption);
    }

    public function plainText(array $attrs): string
    {
        return trim(implode(' ', array_filter([CardCaption::text($attrs['caption'] ?? null), $attrs['alt'] ?? ''])));
    }

    public function references(array $attrs): array
    {
        $link = self::href($attrs);
        $linked = $link === null ? null : References::link($link);

        return [
            ...(isset($attrs['mediaId']) ? [CardReference::media((string) $attrs['mediaId'])] : []),
            ...($linked === null ? [] : [$linked]),
            ...CardCaption::references($attrs['caption'] ?? null),
        ];
    }

    /**
     * A card holds its image one way: from the library, or, while an import
     * brings the file, at the old site's address.
     */
    public function validate(array $attrs): void
    {
        CardCaption::check($attrs['caption'] ?? null);

        $href = $attrs['href'] ?? null;

        if (is_string($href) && $href !== '' && self::href($attrs) === null) {
            throw ValidationException::withMessages(['href' => 'An image can link to something on this site or to a web address.']);
        }

        $held = ($attrs['mediaId'] ?? null) !== null;
        $outside = self::source($attrs) !== null;

        if ($held === $outside) {
            throw ValidationException::withMessages(['mediaId' => $held
                ? 'An image comes from the library or from the old site, not both.'
                : 'Choose an image from the library.']);
        }
    }

    /**
     * The old site's address an outside picture is drawn from, or null for
     * a card that holds a library item.
     *
     * @param  array<string, mixed>  $attrs
     */
    public static function source(array $attrs): ?string
    {
        $source = $attrs['source'] ?? null;

        return is_string($source) && $source !== '' ? $source : null;
    }

    /**
     * The credit readers see: its own for this use, else the library's, as
     * the alt text is; '' for none, or when this use shows none (issue 2013).
     *
     * @param  array<string, mixed>  $attrs
     */
    public static function credit(array $attrs, ?string $library): string
    {
        if (($attrs['hideCredit'] ?? false) === true) {
            return '';
        }

        $own = trim((string) ($attrs['credit'] ?? ''));

        return $own === '' ? trim((string) $library) : $own;
    }

    /**
     * The address the image links to as stored, or null for none or one an
     * image may not link to.
     *
     * @param  array<string, mixed>  $attrs
     */
    public static function href(array $attrs): ?string
    {
        $href = $attrs['href'] ?? null;

        return is_string($href) && $href !== '' && self::onTheWeb($href) ? $href : null;
    }

    /**
     * The image wrapped in its link, drawn by the text links' rules, with
     * rel="sponsored nofollow" added when the link was paid for; the image
     * alone when it links nowhere or its target has no address now.
     *
     * @param  array<string, mixed>  $attrs
     */
    public static function linked(string $image, array $attrs, RenderContext $context): string
    {
        $href = self::href($attrs);
        $anchor = $href === null ? null : (new LinkMark($context))->anchor($href, ($attrs['newTab'] ?? false) === true);

        if ($anchor === null) {
            return $image;
        }

        if (($attrs['sponsored'] ?? false) === true) {
            $rel = isset($anchor['rel']) ? explode(' ', $anchor['rel']) : [];
            $anchor['rel'] = implode(' ', array_values(array_unique([...$rel, 'sponsored', 'nofollow'])));
        }

        $attributes = '';

        foreach ($anchor as $name => $value) {
            $attributes .= sprintf(' %s="%s"', $name, e($value));
        }

        return "<a{$attributes}>{$image}</a>";
    }

    /**
     * Whether an image may link to this address: whatever a text link may
     * lead to, except an email or a phone address.
     */
    private static function onTheWeb(string $href): bool
    {
        if (! DocumentSchema::allowsHref($href)) {
            return false;
        }

        $scheme = parse_url($href, PHP_URL_SCHEME);

        return ! is_string($scheme) || in_array(strtolower($scheme), ['http', 'https', 'teme'], true);
    }

    /**
     * An outside picture: the old site's file at its address, with its alt
     * text and size, until the import swaps in the library item. It sends no
     * referrer, which spares a site that refuses pictures shown elsewhere.
     *
     * @param  array<string, mixed>  $attrs
     */
    private static function outside(string $source, array $attrs): string
    {
        $alt = ($attrs['decorative'] ?? false) ? '' : trim((string) ($attrs['alt'] ?? ''));

        return OutsideImage::markup($source, $alt, is_int($attrs['sourceWidth'] ?? null) ? $attrs['sourceWidth'] : null, is_int($attrs['sourceHeight'] ?? null) ? $attrs['sourceHeight'] : null);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function describeChange(array $before, array $after): string
    {
        $parts = [];

        if (ChangeList::differs($before, $after, 'mediaId') || ChangeList::differs($before, $after, 'source')) {
            $parts[] = 'image replaced';
        }

        if (ChangeList::differs($before, $after, 'alt')) {
            $parts[] = 'alt text changed';
        }

        if ((bool) ($before['decorative'] ?? false) !== (bool) ($after['decorative'] ?? false)) {
            $parts[] = ($after['decorative'] ?? false) ? 'marked decorative' : 'no longer decorative';
        }

        foreach (['caption' => 'caption changed', 'credit' => 'credit changed', 'width' => 'width changed', 'href' => 'link changed'] as $key => $words) {
            if (ChangeList::differs($before, $after, $key)) {
                $parts[] = $words;
            }
        }

        if ((bool) ($before['hideCredit'] ?? false) !== (bool) ($after['hideCredit'] ?? false)) {
            $parts[] = ($after['hideCredit'] ?? false) ? 'credit hidden' : 'credit shown again';
        }

        if ((bool) ($before['sponsored'] ?? false) !== (bool) ($after['sponsored'] ?? false)) {
            $parts[] = ($after['sponsored'] ?? false) ? 'marked sponsored' : 'no longer sponsored';
        }

        return ChangeList::line($this->label(), $parts);
    }
}

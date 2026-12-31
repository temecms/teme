<?php

/**
 * Makes an SVG safe to serve (issue 926): the drawing is written afresh with
 * only the elements and attributes on the lists here. Scripts, event
 * handlers, links, animation, embedded pages and every address outside the
 * file are left behind; a picture held inside the file stays. What isn't on
 * a list is dropped, so something new is unsafe until someone adds it.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media;

use Dom\Element;
use Dom\Node;
use Dom\Text;
use Dom\XMLDocument;
use DOMException;

final class SvgCleaner
{
    /** The media type of an SVG. */
    public const string TYPE = 'image/svg+xml';

    /** The extension of an SVG, as stored. */
    public const string EXTENSION = 'svg';

    /** What a server sends with one, so a file opened on its own can run and fetch nothing. */
    public const string POLICY = "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox";

    private const string SVG = 'http://www.w3.org/2000/svg';

    private const string XLINK = 'http://www.w3.org/1999/xlink';

    /** The largest file read, in bytes, and the most elements in it. */
    private const int MOST_BYTES = 2 * 1024 * 1024;

    private const int MOST_ELEMENTS = 20_000;

    /** The widest and tallest a drawing is recorded as; it scales all the same. */
    private const int MOST_SIDE = 20_000;

    /** What fileinfo may call an SVG whose first lines hide what it is. */
    private const array MISTAKEN = ['text/xml', 'application/xml', 'text/plain', 'text/html'];

    private const array ELEMENTS = [
        'svg', 'g', 'defs', 'symbol', 'use', 'switch', 'title', 'desc', 'style',
        'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'image',
        'text', 'tspan', 'textPath',
        'linearGradient', 'radialGradient', 'stop', 'pattern', 'clipPath', 'mask', 'marker', 'filter',
        'feBlend', 'feColorMatrix', 'feComponentTransfer', 'feComposite', 'feConvolveMatrix', 'feDiffuseLighting',
        'feDisplacementMap', 'feDistantLight', 'feDropShadow', 'feFlood', 'feFuncA', 'feFuncB', 'feFuncG', 'feFuncR',
        'feGaussianBlur', 'feMerge', 'feMergeNode', 'feMorphology', 'feOffset', 'fePointLight', 'feSpecularLighting',
        'feSpotLight', 'feTile', 'feTurbulence',
    ];

    /** The elements whose words are kept. */
    private const array WORDS = ['title', 'desc', 'style', 'text', 'tspan', 'textPath'];

    /** The elements that point at another part of the drawing. */
    private const array POINTERS = ['use', 'image', 'textPath', 'linearGradient', 'radialGradient', 'pattern', 'filter'];

    private const array ATTRIBUTES = [
        'id', 'class', 'style', 'lang', 'role', 'aria-label', 'aria-hidden', 'version',
        // Where and how big.
        'viewBox', 'preserveAspectRatio', 'width', 'height', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'fx', 'fy', 'fr',
        'd', 'points', 'pathLength', 'transform', 'transform-origin', 'overflow', 'clip', 'refX', 'refY', 'orient',
        'markerWidth', 'markerHeight', 'markerUnits', 'gradientUnits', 'gradientTransform', 'spreadMethod', 'offset',
        'patternUnits', 'patternContentUnits', 'patternTransform', 'clipPathUnits', 'maskUnits', 'maskContentUnits',
        // How it looks.
        'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-opacity', 'stroke-linecap', 'stroke-linejoin',
        'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'vector-effect', 'color', 'color-interpolation',
        'color-interpolation-filters', 'opacity', 'visibility', 'display', 'clip-path', 'clip-rule', 'mask', 'mask-type', 'filter',
        'marker-start', 'marker-mid', 'marker-end', 'stop-color', 'stop-opacity', 'paint-order', 'shape-rendering',
        'text-rendering', 'image-rendering', 'mix-blend-mode', 'isolation', 'enable-background',
        // Words.
        'dx', 'dy', 'rotate', 'textLength', 'lengthAdjust', 'startOffset', 'method', 'spacing', 'side', 'text-anchor', 'direction', 'unicode-bidi',
        'writing-mode', 'dominant-baseline', 'alignment-baseline', 'baseline-shift', 'text-decoration', 'letter-spacing', 'word-spacing',
        'font-family', 'font-size', 'font-size-adjust', 'font-stretch', 'font-style', 'font-variant', 'font-weight', 'xml:space',
        // Filters.
        'filterUnits', 'primitiveUnits', 'in', 'in2', 'result', 'mode', 'type', 'values', 'operator', 'k1', 'k2', 'k3', 'k4',
        'order', 'kernelMatrix', 'divisor', 'bias', 'targetX', 'targetY', 'edgeMode', 'kernelUnitLength', 'preserveAlpha',
        'surfaceScale', 'diffuseConstant', 'specularConstant', 'specularExponent', 'lighting-color', 'azimuth', 'elevation', 'z',
        'pointsAtX', 'pointsAtY', 'pointsAtZ', 'limitingConeAngle', 'scale', 'xChannelSelector', 'yChannelSelector',
        'flood-color', 'flood-opacity', 'tableValues', 'slope', 'intercept', 'amplitude', 'exponent', 'stdDeviation', 'radius',
        'baseFrequency', 'numOctaves', 'seed', 'stitchTiles',
    ];

    /** The pixels in one of each unit a size may be given in. */
    private const array UNITS = ['' => 1, 'px' => 1, 'pt' => 96 / 72, 'pc' => 16, 'mm' => 96 / 25.4, 'cm' => 96 / 2.54, 'in' => 96];

    /** A picture held in the file itself, of a type that can't carry code. */
    private const string HELD = '~^data:image/(?:png|jpe?g|gif|webp);base64,[A-Za-z0-9+/=\s]+$~i';

    private int $elements = 0;

    private function __construct(private readonly XMLDocument $clean) {}

    /**
     * Whether a file is to be read as an SVG: by its content, or, where
     * fileinfo sees only text, by its name.
     */
    public static function reads(string $mimeType, string $name): bool
    {
        return $mimeType === self::TYPE || (in_array($mimeType, self::MISTAKEN, true) && strtolower(pathinfo($name, PATHINFO_EXTENSION)) === self::EXTENSION);
    }

    /**
     * The drawing cleaned, with its size in pixels; null for a file that
     * can't be read as an SVG, is too big, declares entities, or doesn't say
     * how big it is.
     *
     * @return array{contents: string, width: int, height: int}|null
     */
    public static function clean(string $svg): ?array
    {
        if ($svg === '' || strlen($svg) > self::MOST_BYTES) {
            return null;
        }

        try {
            // Nothing is fetched, and an entity is never replaced by what it stands for.
            $read = XMLDocument::createFromString($svg, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } catch (DOMException) {
            return null;
        }

        $root = $read->documentElement;

        if ($root === null || $root->namespaceURI !== self::SVG || $root->localName !== 'svg' || ($read->doctype !== null && $read->doctype->entities->length > 0)) {
            return null;
        }

        $size = self::sizeOf($root);

        if ($size === null) {
            return null;
        }

        $cleaner = new self(XMLDocument::createEmpty());
        $drawing = $cleaner->copy($root);

        if ($drawing === null || $cleaner->elements > self::MOST_ELEMENTS) {
            return null;
        }

        [$width, $height, $box] = $size;
        $drawing->setAttribute('width', (string) $width);
        $drawing->setAttribute('height', (string) $height);
        // Without one it couldn't be drawn at any other size.
        $drawing->setAttribute('viewBox', $box);
        $cleaner->clean->appendChild($drawing);
        $contents = $cleaner->clean->saveXml($drawing);

        return $contents === false ? null : ['contents' => $contents, 'width' => $width, 'height' => $height];
    }

    /**
     * The element with what is allowed of it and of what it holds, or null when it isn't allowed itself.
     */
    private function copy(Element $from): ?Element
    {
        $name = (string) $from->localName;
        // What a link holds is drawn; where it leads is not kept.
        $name = $name === 'a' ? 'g' : $name;

        if ($from->namespaceURI !== self::SVG || ! in_array($name, self::ELEMENTS, true) || ++$this->elements > self::MOST_ELEMENTS) {
            return null;
        }

        $element = $this->clean->createElementNS(self::SVG, $name);

        foreach ($from->attributes as $attribute) {
            // xml:space is the one with a prefix that is kept.
            if (in_array($attribute->name, self::ATTRIBUTES, true) && ($attribute->namespaceURI === null || $attribute->name === 'xml:space') && self::isSafe($attribute->value)) {
                $element->setAttributeNS($attribute->namespaceURI, $attribute->name, $attribute->value);
            }
        }

        if (in_array($name, self::POINTERS, true)) {
            $target = trim((string) ($from->getAttribute('href') ?? $from->getAttributeNS(self::XLINK, 'href')));

            if (preg_match($name === 'image' ? self::HELD : '/^#[^\s"\'<>()]+$/D', $target) === 1) {
                $element->setAttribute('href', $target);
            } elseif ($name === 'use' || $name === 'image') {
                return null;
            }
        }

        if ($name === 'style') {
            $css = (string) $from->textContent;

            if (! self::isSafe($css)) {
                return null;
            }

            $element->textContent = $css;

            return $element;
        }

        foreach ($from->childNodes as $child) {
            $kept = $this->child($child, in_array($name, self::WORDS, true));

            if ($kept !== null) {
                $element->appendChild($kept);
            }
        }

        return $element;
    }

    private function child(Node $child, bool $words): ?Node
    {
        if ($child instanceof Element) {
            return $this->copy($child);
        }

        // A CDATA section is a Text too.
        return $words && $child instanceof Text ? $this->clean->createTextNode($child->data) : null;
    }

    /**
     * Whether a value, or a whole style sheet, names nothing outside the
     * drawing: url() only of one of its own parts, no rule that fetches, and
     * no escape that could hide either.
     */
    private static function isSafe(string $value): bool
    {
        if (preg_match('/\\\\|<|javascript\s*:|-moz-binding|behavior\s*:|@(?!media\b|keyframes\b|-webkit-keyframes\b|supports\b)|\b(?:expression|image-set|image|src|element|cross-fade|paint)\s*\(/i', $value) !== 0) {
            return false;
        }

        // Each url( must be followed by a part of this drawing; one with anything else after it is outside.
        return preg_match('/url\s*\((?!\s*(["\']?)#[^\s"\'()<>]+\1\s*\))/i', $value) === 0;
    }

    /**
     * The drawing's width and height in whole pixels, and its viewBox: from
     * what it says of each, one from the other where only one is there. Null
     * when it says neither.
     *
     * @return array{0: int, 1: int, 2: string}|null
     */
    private static function sizeOf(Element $root): ?array
    {
        $box = array_map(floatval(...), preg_split('/[\s,]+/', trim((string) $root->getAttribute('viewBox')), flags: PREG_SPLIT_NO_EMPTY) ?: []);
        $box = count($box) === 4 && $box[2] > 0 && $box[3] > 0 ? $box : null;
        $width = self::pixels((string) $root->getAttribute('width'));
        $height = self::pixels((string) $root->getAttribute('height'));

        if ($box === null) {
            if ($width === null || $height === null) {
                return null;
            }

            $box = [0.0, 0.0, $width, $height];
        }

        $width ??= $height === null ? $box[2] : $height * $box[2] / $box[3];
        $height ??= $width * $box[3] / $box[2];
        $scale = min(1, self::MOST_SIDE / max($width, $height));

        return [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), implode(' ', $box)];
    }

    /** A length in pixels, or null for none, a share of the page or a unit that depends on it. */
    private static function pixels(string $length): ?float
    {
        if (preg_match('/^\s*\+?(\d*\.?\d+(?:e[+-]?\d+)?)\s*([a-z]*)\s*$/iD', $length, $found) !== 1 || ! isset(self::UNITS[strtolower($found[2])])) {
            return null;
        }

        $pixels = (float) $found[1] * self::UNITS[strtolower($found[2])];

        return $pixels > 0 && is_finite($pixels) ? $pixels : null;
    }
}

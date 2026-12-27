<?php

/**
 * What a block mapping may use while one item converts (I-335): the old
 * site's addresses, the report, and the converter's readers for inner
 * blocks, HTML, inline content and images. Made afresh for each item.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Convert;

use App\Domain\Cards\CardCaption;
use App\Domain\Cards\DocumentSchema;
use App\Domain\Cards\Imported\MarkupCleaner;
use App\Domain\Cards\Types\ImageCard;
use App\Domain\Cards\Types\ImportedBlockCard;
use App\Domain\Cards\Types\ImportedContentCard;
use App\Domain\Import\Convert\Blocks\Embeds;
use App\Domain\Import\Convert\Html\Frames;
use App\Domain\Import\Convert\Html\HtmlBlocks;
use App\Domain\Import\Convert\Html\HtmlFragment;
use App\Domain\Import\Convert\Html\InlineContent;
use App\Domain\Import\Convert\Html\Nodes;
use App\Domain\Import\Convert\Html\OembedProviders;
use App\Domain\Import\Convert\Links\SiteLinks;
use App\Domain\Import\Convert\Media\ImageTrace;
use App\Domain\Import\Convert\Media\MediaTargets;
use App\Domain\Import\Convert\Media\PlayerCards;
use App\Domain\Import\Convert\Shortcodes\ShortcodeMappings;
use App\Domain\Import\Convert\Shortcodes\ShortcodePass;
use App\Domain\Import\Phases\SourceRef;
use App\Domain\Media\OutsideImage;
use App\Domain\Plugins\ImportedBlocks\ImportedConverters;
use Dom\Element;
use Dom\Node;
use Dom\Text;
use Illuminate\Support\Str;
use Teme\Contracts\Import\ImportedBlock;

final class BlockContext
{
    /** The longest alt an Image card keeps (ImageCard's rule). */
    private const int ALT = 1000;

    /** The longest caption an Image card keeps; a longer one becomes a paragraph. */
    private const int CAPTION = 2000;

    /** What an address on the old site becomes. */
    public readonly SiteLinks $links;

    /** Keys the held nodes of this conversion, so markup can't name one. */
    private readonly string $nonce;

    /** Does a piece of HTML's shortcodes before it is read. */
    private readonly ShortcodePass $pass;

    /** @var list<list<array<string, mixed>>> */
    private array $held = [];

    /** @var array<string, true> what this conversion's outside pictures wait for (#716) */
    private array $waiting = [];

    /** @var list<array{images: list<string>, caption: string|null}> the galleries whose pictures come later (issue 1455) */
    private array $galleries = [];

    /** @var array<string, true> the other sites' hosts this conversion shows pictures from (issue 1839) */
    private array $pictureHosts = [];

    public function __construct(
        private readonly BlockMappings $mappings,
        private readonly HtmlBlocks $html,
        private readonly InlineContent $inline,
        public readonly ConversionSite $site,
        private readonly MediaTargets $media,
        public readonly ConversionReport $report,
        public readonly SourceTargets $targets,
        public readonly ConversionItem $item,
        private readonly MarkupCleaner $cleaner,
        ShortcodeMappings $shortcodes,
    ) {
        $this->links = new SiteLinks($site, $media, $targets, $report);
        $this->nonce = bin2hex(random_bytes(6));
        $this->pass = new ShortcodePass($shortcodes, $this);
    }

    /**
     * The nodes these blocks make, in order.
     *
     * @param  list<ParsedBlock>  $blocks
     *
     * @return list<array<string, mixed>>
     */
    public function blocks(array $blocks): array
    {
        $nodes = [];

        foreach ($blocks as $block) {
            array_push($nodes, ...$this->block($block));
        }

        return $nodes;
    }

    /**
     * The nodes a block's inner blocks make, in order.
     *
     * @return list<array<string, mixed>>
     */
    public function children(ParsedBlock $block): array
    {
        return $this->blocks($block->innerBlocks);
    }

    /**
     * The blocks a piece of HTML makes.
     *
     * @return list<array<string, mixed>>
     */
    public function html(string $html): array
    {
        return $this->read($this->fragment($html));
    }

    /**
     * The blocks an element's children make.
     *
     * @return list<array<string, mixed>>
     */
    public function read(Element $element): array
    {
        return $this->html->read($element, $this);
    }

    /**
     * A piece of HTML read by the native parser, every element an article
     * never keeps taken out and counted.
     */
    public function fragment(string $html, bool $classic = false): Element
    {
        $body = HtmlFragment::body($this->pass->expand($html));
        $this->prepare($body, $classic);
        HtmlFragment::prune($body, $this->report);

        return $body;
    }

    /**
     * Holds the cards a piece of HTML makes before it is pruned: known
     * players' frames, and video and audio elements; what is inside an
     * element the article never keeps stays there.
     */
    private function prepare(Element $body, bool $classic): void
    {
        $gone = implode(', ', [...HtmlFragment::REMOVED, ...HtmlFragment::SILENT]);

        foreach (iterator_to_array($body->querySelectorAll('iframe, video, audio')) as $element) {
            if ($element->parentElement?->closest($gone) !== null) {
                continue;
            }

            $nodes = $element->localName === 'iframe' ? Frames::embed($element, $this) : PlayerCards::element($element, $this);

            if ($nodes !== null) {
                $this->holdNode($element, $nodes);
            }
        }

        foreach (iterator_to_array($body->querySelectorAll('p')) as $paragraph) {
            $this->ownLines($paragraph, $classic);
        }
    }

    /**
     * Holds an Embed card for an address alone on a line of a classic
     * chunk's paragraph, or alone in any paragraph, when WordPress's provider
     * list knows it (I-336); an address inside a link is never one.
     */
    private function ownLines(Element $paragraph, bool $classic): void
    {
        $lines = [[]];

        foreach (iterator_to_array($paragraph->childNodes) as $child) {
            if ($child instanceof Element && $child->localName === 'br') {
                $lines[] = [];

                continue;
            }

            $lines[array_key_last($lines)][] = $child;
        }

        if (! $classic && count($lines) > 1) {
            return;
        }

        foreach ($lines as $line) {
            $filled = array_values(array_filter($line, fn (Node $node): bool => ! ($node instanceof Text && trim($node->data) === '')));
            $only = count($filled) === 1 && $filled[0] instanceof Text ? $filled[0] : null;
            $url = $only === null ? '' : trim($only->data);

            if ($only !== null && preg_match('~^https?://[^\s<>"]+$~i', $url) === 1 && OembedProviders::matches($url)) {
                $this->holdNode($only, Embeds::card($this, $url));
            }
        }
    }

    /**
     * The first element of a piece of HTML matching the selector, or null.
     */
    public function element(string $html, string $selector): ?Element
    {
        return $this->fragment($html)->querySelector($selector);
    }

    /**
     * Holds these nodes for the place this HTML goes, and gives the element
     * that stands there: what a shortcode makes, put into the HTML it stood
     * in. Nothing for no nodes.
     *
     * @param  list<array<string, mixed>>  $nodes
     */
    public function hold(array $nodes): string
    {
        if ($nodes === []) {
            return '';
        }

        $this->held[] = $nodes;

        return '<'.Nodes::HELD.' data-held="'.$this->nonce.'-'.array_key_last($this->held).'"></'.Nodes::HELD.'>';
    }

    /**
     * Holds these nodes in the node's place: what a frame or a player
     * makes, in the parsed tree.
     *
     * @param  list<array<string, mixed>>  $nodes
     */
    public function holdNode(Node $node, array $nodes): void
    {
        $document = $node->ownerDocument;

        if ($document === null || $node->parentNode === null) {
            return;
        }

        $holder = $document->createElement(Nodes::HELD);
        $this->held[] = $nodes;
        $holder->setAttribute('data-held', $this->nonce.'-'.array_key_last($this->held));
        $node->parentNode->replaceChild($holder, $node);
    }

    /**
     * The nodes held for this element, once: nothing for an element this
     * conversion didn't make, or one already read.
     *
     * @return list<array<string, mixed>>
     */
    public function held(Element $holder): array
    {
        $key = (string) $holder->getAttribute('data-held');
        $index = str_starts_with($key, $this->nonce.'-') ? filter_var(substr($key, strlen($this->nonce) + 1), FILTER_VALIDATE_INT) : false;

        if (! is_int($index) || ! isset($this->held[$index])) {
            return [];
        }

        $nodes = $this->held[$index];
        $this->held[$index] = [];

        return $nodes;
    }

    /**
     * A paragraph or heading of the element's inline content, then an Image
     * card for each image it held; no textblock when it has no words. A
     * held element inside it splits it where it stood.
     *
     * @param  array<string, mixed>  $attrs
     *
     * @return list<array<string, mixed>>
     */
    public function textblock(string $type, Element $element, array $attrs = []): array
    {
        $source = $element->cloneNode(true);

        if (! $source instanceof Element || $source->querySelector(Nodes::HELD) === null) {
            return $this->line($type, $element, $attrs);
        }

        $nodes = [];
        $part = $source->cloneNode(false);

        foreach (iterator_to_array($source->childNodes) as $child) {
            if ($child instanceof Element && $child->localName === Nodes::HELD && $part instanceof Element) {
                array_push($nodes, ...$this->line($type, $part, $attrs), ...$this->held($child));
                $part = $source->cloneNode(false);
                // A heading split in two gets a second ID (I-202).
                $attrs = isset($attrs['id']) ? [...$attrs, 'id' => $this->newId()] : $attrs;

                continue;
            }

            $part->appendChild($child);
        }

        return $part instanceof Element ? [...$nodes, ...$this->line($type, $part, $attrs)] : $nodes;
    }

    /**
     * One textblock of the element's inline content, then an Image card for
     * each image and the held nodes of each held element it held deeper
     * inside; no textblock when it has no words.
     *
     * @param  array<string, mixed>  $attrs
     *
     * @return list<array<string, mixed>>
     */
    private function line(string $type, Element $element, array $attrs): array
    {
        $read = $this->inline->read($element, $this->report, $this->links);
        $nodes = $read['nodes'] === [] ? [] : [Nodes::make($type, $attrs, $read['nodes'])];

        foreach ($read['images'] as $image) {
            array_push($nodes, ...$this->imageCard($image['element'], link: $image['link']));
        }

        foreach ($read['held'] as $holder) {
            array_push($nodes, ...$this->held($holder));
        }

        return $nodes;
    }

    /**
     * An Image card for the image when Teme imported its file, followed by
     * a paragraph for a caption too long for the card; nothing, and a
     * report, when Teme doesn't have it.
     *
     * @param  string|array<string, mixed>|null  $caption
     *
     * @return list<array<string, mixed>>
     */
    public function imageCard(
        Element $img,
        ?int $attachmentId = null,
        string|array|null $caption = null,
        ?string $link = null,
        string $width = 'column',
        bool $decorative = false,
        ?string $linkDestination = null,
        ?int $captionId = null,
    ): array {
        $found = ImageTrace::find($img, $this->site, $this->media, $attachmentId, $captionId);

        if ($found['mediaId'] === null) {
            $found['mediaId'] = $this->targets->outsideImage(ImageTrace::source($img));
        }

        // The pictures come after the articles: shown from the old site until the picture pass brings the file (#716).
        if ($found['mediaId'] === null && $found['own'] && $this->targets->drawsOldSiteImages()) {
            $outside = $this->outsideCard($img, $caption, $width, $decorative, $link, $linkDestination);

            if ($outside !== null) {
                $this->waitFor($img, $attachmentId, $captionId);

                return $outside;
            }
        }

        // Another site's picture stays a picture, shown from there as WordPress showed it (issue 1839).
        if ($found['mediaId'] === null && ! $found['own']) {
            $outside = $this->outsideCard($img, $caption, $width, $decorative, $link, $linkDestination);

            if ($outside !== null) {
                $this->shownFrom(ImageTrace::source($img));

                return $outside;
            }
        }

        if ($found['mediaId'] === null) {
            if ($found['own'] && $this->targets->keepsOldSiteMedia()) {
                $this->report->count('image.outside', '', $this->site->hostOf(ImageTrace::source($img)));

                return $this->outsideLink($img);
            }

            if ($found['own']) {
                $this->report->count('image.missing', '', $found['file']);

                return [];
            }

            $this->report->count('image.outside', '', $found['host']);

            return $this->outsideLink($img);
        }

        $imageHost = $this->site->hostOf(ImageTrace::source($img));

        if ($imageHost !== null && $this->site->hostKind($imageHost) === 'other') {
            $this->report->count('images.other-host', $imageHost);
        }

        $linked = $this->imageLink($img, $link, $linkDestination);
        $alt = $decorative ? '' : mb_substr(HtmlFragment::words((string) $img->getAttribute('alt')), 0, self::ALT);
        $long = self::longCaption($caption);

        $card = ['type' => 'image', 'attrs' => [
            'id' => $this->newId(),
            'mediaId' => $found['mediaId'],
            'alt' => $alt === '' ? null : $alt,
            'decorative' => $decorative,
            'caption' => $long ? null : $caption,
            'credit' => null,
            'width' => $width,
            ...$linked,
        ]];

        return $long && $caption !== null ? [$card, self::captionParagraph($caption)] : [$card];
    }

    /**
     * What the trace finds of a file by its attachment ID and address;
     * nothing is said, the caller says it.
     *
     * @return array{mediaId: string|null, own: bool, file: string, host: string|null}
     */
    public function file(?int $attachmentId, string $address): array
    {
        return ImageTrace::trace($address, $attachmentId === null ? [] : [$attachmentId], $this->site, $this->media);
    }

    /**
     * A caption: its words, or, when they carry links, bold or italic, the
     * words with those marks (issue 986), links to the old site's own
     * pages and files by ID as in the body; null when it has no words.
     *
     * @return string|array<string, mixed>|null
     */
    public function captionOf(Element $caption): string|array|null
    {
        $words = HtmlFragment::text($caption);

        if ($words === '') {
            return null;
        }

        if ($caption->querySelector('a[href], strong, b, em, i') === null) {
            return $words;
        }

        return CardCaption::of($this->inline->read($caption, $this->report, $this->links)['nodes']) ?? $words;
    }

    /**
     * Whether a caption is too long for a card, and goes in a paragraph of
     * its own after it.
     *
     * @param  string|array<string, mixed>|null  $caption
     */
    public static function longCaption(string|array|null $caption): bool
    {
        return $caption !== null && mb_strlen(CardCaption::text($caption)) > self::CAPTION;
    }

    /**
     * A paragraph of a caption too long for its card, its links kept.
     *
     * @param  string|array<string, mixed>  $caption
     *
     * @return array<string, mixed>
     */
    public static function captionParagraph(string|array $caption): array
    {
        return Nodes::paragraph(CardCaption::inline($caption));
    }

    /**
     * What this conversion's outside pictures wait for, by
     * ImageTrace::waitingKeys(), once each (#716).
     *
     * @return list<string>
     */
    public function waitingMedia(): array
    {
        return array_keys($this->waiting);
    }

    /**
     * A gallery whose pictures come after the articles, as its image cards
     * and its caption under them; noted by their IDs, so the picture pass
     * makes it a gallery once every file is here (issue 1455).
     *
     * @param  list<array<string, mixed>>  $images
     * @param  string|array<string, mixed>|null  $caption
     *
     * @return list<array<string, mixed>>
     *
     * @since 4.10.0
     */
    public function waitingGallery(array $images, string|array|null $caption): array
    {
        $under = [];

        if ($caption !== null) {
            $id = $this->newId();
            $under = [[...self::captionParagraph($caption), 'attrs' => ['id' => $id]]];
        }

        $this->galleries[] = ['images' => array_column(array_column($images, 'attrs'), 'id'), 'caption' => $id ?? null];

        return [...$images, ...$under];
    }

    /**
     * The galleries this conversion left as image cards, for the picture
     * pass: the cards' IDs in order, and the caption's paragraph.
     *
     * @return list<array{images: list<string>, caption: string|null}>
     *
     * @since 4.10.0
     */
    public function waitingGalleries(): array
    {
        return $this->galleries;
    }

    /**
     * The hosts of the other sites this conversion shows pictures from, once
     * each, so the editor may show them too (issue 1839).
     *
     * @return list<string>
     *
     * @since 4.10.0
     */
    public function pictureHosts(): array
    {
        return array_keys($this->pictureHosts);
    }

    /**
     * Whether a node is an Image card showing another site's picture, which
     * a gallery, made of library pictures, can't hold.
     *
     * @param  array<string, mixed>  $node
     *
     * @since 4.10.0
     */
    public function showsAnotherSite(array $node): bool
    {
        $source = ($node['type'] ?? null) === 'image' ? ImageCard::source((array) ($node['attrs'] ?? [])) : null;

        return $source !== null && ! $this->site->isOwn($source);
    }

    /**
     * Notes what an outside picture waits for.
     */
    private function waitFor(Element $img, ?int $attachmentId = null, ?int $captionId = null): void
    {
        foreach (ImageTrace::waitingKeys($img, $this->site, $attachmentId, $captionId) as $key) {
            $this->waiting[$key] = true;
        }
    }

    /**
     * Says a picture shows from another site, and notes its host.
     */
    private function shownFrom(string $src): void
    {
        $this->report->count('image.shown-outside', '', $this->site->hostOf($src));
        $host = parse_url((string) $this->site->absolute($src), PHP_URL_HOST);
        $port = parse_url((string) $this->site->absolute($src), PHP_URL_PORT);

        if (is_string($host)) {
            $this->pictureHosts[strtolower($host).(is_int($port) ? ":{$port}" : '')] = true;
        }
    }

    /**
     * An Image card at the picture's own address, an outside picture: the
     * old site's while the picture pass brings the file, or another site's;
     * null for an address no page could draw.
     *
     * @param  string|array<string, mixed>|null  $caption
     *
     * @return list<array<string, mixed>>|null
     */
    private function outsideCard(Element $img, string|array|null $caption, string $width, bool $decorative, ?string $link, ?string $linkDestination): ?array
    {
        $source = $this->site->absolute(ImageTrace::source($img));

        if ($source === null || ! OutsideImage::isWebAddress($source)) {
            return null;
        }

        $linked = $this->imageLink($img, $link, $linkDestination);

        $size = fn (string $name): ?int => ctype_digit(trim((string) $img->getAttribute($name))) && (int) $img->getAttribute($name) > 0 && (int) $img->getAttribute($name) <= 100000 ? (int) $img->getAttribute($name) : null;
        $alt = $decorative ? '' : mb_substr(HtmlFragment::words((string) $img->getAttribute('alt')), 0, self::ALT);
        $long = self::longCaption($caption);
        [$sourceWidth, $sourceHeight] = [$size('width'), $size('height')];

        $card = ['type' => 'image', 'attrs' => [
            'id' => $this->newId(),
            'mediaId' => null,
            'source' => $source,
            'sourceWidth' => $sourceWidth !== null && $sourceHeight !== null ? $sourceWidth : null,
            'sourceHeight' => $sourceWidth !== null && $sourceHeight !== null ? $sourceHeight : null,
            'alt' => $alt === '' ? null : $alt,
            'decorative' => $decorative,
            'caption' => $long ? null : $caption,
            'credit' => null,
            'width' => $width,
            ...$linked,
        ]];

        return $long && $caption !== null ? [$card, self::captionParagraph($caption)] : [$card];
    }

    /**
     * A new node ID, as the editor makes one (I-202).
     */
    public function newId(): string
    {
        return (string) Str::ulid();
    }

    /**
     * A marker where a WordPress object's content goes once the second pass
     * finds it (I-333); DocumentFit turns it into a PendingReference.
     *
     * @return list<array<string, mixed>>
     */
    public function reference(SourceRef $source): array
    {
        return [['type' => Nodes::REFERENCE, 'attrs' => ['type' => $source->type, 'id' => $source->id]]];
    }

    /**
     * Imported content cards (I-329) for a piece of HTML that doesn't
     * convert: cleaned by the card's own cleaner, its links and pictures
     * resolved as the article's are, and what it holds that makes cards of
     * Teme's own put in their places between them. A piece too large for a
     * card becomes Teme's own blocks.
     *
     * @return list<array<string, mixed>>
     */
    public function imported(string $html, string $sourceKind, ?string $sourceName = null): array
    {
        $body = HtmlFragment::body($sourceKind === 'shortcode' ? $html : $this->pass->expand($html));
        $this->prepare($body, false);
        $this->settleImages($body);
        $nodes = [];
        $run = [];
        $kept = false;

        foreach ([...iterator_to_array($body->childNodes), null] as $child) {
            if ($child !== null && ! ($child instanceof Element && $child->localName === Nodes::HELD)) {
                $run[] = $child;

                continue;
            }

            array_push($nodes, ...$this->card($run, $sourceKind, $sourceName, $kept));
            $run = [];

            if ($child instanceof Element) {
                array_push($nodes, ...$this->held($child));
            }
        }

        return $nodes;
    }

    /**
     * One card of a run of the piece's nodes, and the held nodes it held
     * deeper inside after it; one message per piece that made a card.
     *
     * @param  list<Node>  $run
     *
     * @return list<array<string, mixed>>
     */
    private function card(array $run, string $sourceKind, ?string $sourceName, bool &$kept): array
    {
        $document = $run === [] ? null : $run[0]->ownerDocument;

        if ($document === null) {
            return [];
        }

        $box = $document->createElement('div');
        $after = [];
        $shortcode = $sourceKind === 'shortcode';
        $name = $shortcode ? "[{$sourceName}]" : ($sourceName ?? 'core/html');

        foreach ($run as $node) {
            $box->appendChild($node);
        }

        foreach (iterator_to_array($box->querySelectorAll(Nodes::HELD)) as $holder) {
            array_push($after, ...$this->held($holder));
            $holder->remove();
        }

        // Its size first, with no address resolved or picture traced, so nothing is said twice.
        $probe = $this->cleaner->clean($box->innerHTML, picture: fn (string $src, string $class): string => str_repeat('0', 26));

        if ($probe->parts !== [] && ! $probe->fits()) {
            $this->report->count('imported.too-large', $name);
            HtmlFragment::prune($box, $this->report);

            return [...$this->read($box), ...$after];
        }

        $cleaned = $this->cleaner->clean(
            $box->innerHTML,
            fn (string $address): ?string => $this->links->href($address),
            fn (string $src, string $class): ?string => $this->picture($src, $class),
        );

        if ($cleaned->parts !== [] && ! $kept) {
            $this->report->count($shortcode ? 'shortcode.imported' : 'block.imported', $shortcode ? (string) $sourceName : $name);
            $kept = true;
        }

        $this->said($cleaned->removed);

        return $cleaned->parts === [] ? $after : [ImportedContentCard::node($cleaned, $sourceKind, $sourceName), ...$after];
    }

    /**
     * The Image card of an attachment by its ID; nothing, and a report,
     * when Teme doesn't have it.
     *
     * @return list<array<string, mixed>>
     */
    public function attachmentImage(int $id): array
    {
        $document = HtmlFragment::body('<img class="wp-image-'.$id.'">');
        $img = $document->querySelector('img');

        if ($img === null) {
            return [];
        }

        // Named by its ID alone: while its file is on the way, the old site's list says where it is (issue 1470).
        if ($this->targets->drawsOldSiteImages() && $this->media->attachment($id) === null) {
            foreach ($this->targets->attachmentImage($id) ?? [] as $name => $value) {
                $img->setAttribute($name, (string) $value);
            }
        }

        return $this->imageCard($img, attachmentId: $id);
    }

    /**
     * A block whose content Teme can't convert: kept as an Imported content
     * card of its whole HTML, its inner blocks in their places (I-329).
     *
     * @return list<array<string, mixed>>
     */
    public function unconverted(ParsedBlock $block): array
    {
        return $this->imported($block->fullHtml(), 'block', (string) $block->name);
    }

    /**
     * Every image in the piece given its real address, a whole one when it
     * shows from there; one of the old site's, when its media stay there as
     * links, becomes a link to it, and a link holding only images Teme lacks is unwrapped, so its address isn't
     * resolved and said beside the image's own message (I-1703).
     */
    private function settleImages(Element $body): void
    {
        $document = $body->ownerDocument;

        foreach (iterator_to_array($body->querySelectorAll('img')) as $img) {
            $src = ImageTrace::source($img);

            if ($src === '' || $document === null) {
                continue;
            }

            $img->setAttribute('src', $src);
            $found = ImageTrace::find($img, $this->site, $this->media);

            if ($found['mediaId'] !== null || $this->targets->outsideImage($src) !== null) {
                continue;
            }

            if ($found['own'] && ! $this->targets->keepsOldSiteMedia()) {
                continue;
            }

            // Shown from where it is: another site's, or the old site's until its file is here (issues 1469, 1839).
            $source = $found['own'] && ! $this->targets->drawsOldSiteImages() ? null : $this->site->absolute($src);

            if ($source !== null && OutsideImage::isWebAddress($source)) {
                $img->setAttribute('src', $source);

                if ($found['own']) {
                    $this->waitFor($img);
                }

                continue;
            }

            $this->report->count('image.outside', '', $found['host'] ?? $this->site->hostOf($src));
            $words = HtmlFragment::words((string) $img->getAttribute('alt'));
            $words = $words !== '' ? $words : (basename(rawurldecode((string) parse_url($src, PHP_URL_PATH))) ?: $src);

            if ($img->closest('a') !== null) {
                $img->replaceWith($words);

                continue;
            }

            $link = $document->createElement('a');
            $link->setAttribute('href', $src);
            $link->appendChild($document->createTextNode($words));
            $img->replaceWith($link);
        }

        foreach (iterator_to_array($body->querySelectorAll('a')) as $anchor) {
            $images = iterator_to_array($anchor->querySelectorAll('img'));

            if ($images === [] || HtmlFragment::text($anchor) !== '') {
                continue;
            }

            $lost = array_filter($images, function (Element $img): bool {
                $found = ImageTrace::find($img, $this->site, $this->media);

                return $found['mediaId'] === null
                    && $found['own']
                    && ! $this->targets->keepsOldSiteMedia()
                    && $this->targets->outsideImage(ImageTrace::source($img)) === null;
            });

            if (count($lost) === count($images)) {
                $anchor->replaceWith(...iterator_to_array($anchor->childNodes));
            }
        }
    }

    /**
     * The media ID for a picture in an Imported content card: its file in
     * the library, or an outside image the choices step brought in; else the
     * address to show it from, another site's or, while its file is on the
     * way, the old site's; an own image Teme lacks is said, and null.
     */
    private function picture(string $src, string $class): ?string
    {
        $id = preg_match('/(?:^|\s)wp-image-(\d+)(?:\s|$)/', $class, $found) === 1 ? (int) $found[1] : null;
        $traced = ImageTrace::trace($src, $id === null ? [] : [$id], $this->site, $this->media);

        if ($traced['mediaId'] !== null) {
            return $traced['mediaId'];
        }

        $outside = $this->targets->outsideImage($src);

        if ($outside !== null) {
            return $outside;
        }

        if (! $traced['own'] && OutsideImage::isWebAddress($src)) {
            $this->shownFrom($src);

            return $src;
        }

        if (! $traced['own']) {
            return null;
        }

        if ($this->targets->drawsOldSiteImages() && OutsideImage::isWebAddress($src)) {
            return $src;
        }

        if ($this->targets->keepsOldSiteMedia()) {
            $this->report->count('image.outside', '', $this->site->hostOf($src));

            return null;
        }

        $this->report->count('image.missing', '', $traced['file']);

        return null;
    }

    /**
     * What the cleaner removed, said in the report's words (D20): the
     * elements by name, inline styles and event attributes; a link or picture
     * it couldn't keep was already said by the resolver or the trace.
     *
     * @param  array<string, int>  $removed
     */
    private function said(array $removed): void
    {
        foreach ($removed as $name => $count) {
            if ($name === 'style-attribute') {
                $this->report->count('imported.styles', '', null, $count);
            } elseif ($name === 'event-attribute') {
                $this->report->count('html.event-attributes', '', null, $count);
            } elseif ($name !== 'link' && $name !== 'image') {
                $this->report->count('imported.removed', $name, null, $count);
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function block(ParsedBlock $block): array
    {
        if ($block->name === null) {
            $html = $block->autop ?? $block->innerHtml;

            return trim($html) === '' ? [] : $this->read($this->fragment($html, classic: true));
        }

        $mapping = $this->mappings->find($block->name);

        if ($mapping !== null) {
            return $mapping->convert($block, $this);
        }

        if ($block->hasOwnContent()) {
            return $this->unconverted($block);
        }

        if ($block->innerBlocks !== []) {
            $this->report->count('block.flattened', $block->name);

            return $this->children($block);
        }

        // A plugin's block that saved settings and nothing else is kept for a plugin to take over; WordPress's own, which the theme draws, is not (issue 970).
        if ($block->attrs !== [] && ! str_starts_with($block->name, 'core/')) {
            $kept = $this->importedBlock('block', $block->name, $block->attrs, self::blockComment($block));

            if ($kept !== null) {
                return $kept;
            }
        }

        $this->report->count('block.dynamic', $block->name);

        return [];
    }

    /**
     * The block as WordPress wrote it between its comment delimiters, with
     * no content of its own.
     */
    private static function blockComment(ParsedBlock $block): string
    {
        $attrs = json_encode($block->attrs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        return '<!-- wp:'.$block->name.' '.($attrs === false ? '{}' : $attrs).' /-->';
    }

    /**
     * The Imported plugin block card for a block or shortcode that carried
     * settings and drew nothing: the settings with every old-site address
     * stored as an ID or taken out and said, the original text as written,
     * one message by name. Null when it is too large to keep, so the caller
     * leaves it out as it did before (issue 970).
     *
     * @param  array<string, mixed>  $settings
     *
     * @return list<array<string, mixed>>|null
     */
    public function importedBlock(string $kind, string $name, array $settings, string $original): ?array
    {
        if (! ImportedBlockCard::fits($settings, $original)) {
            return null;
        }

        $settings = $this->withoutAddresses($settings, $name, 0);

        if (! ImportedBlockCard::fits($settings, $original)) {
            return null;
        }

        // A running plugin that takes this block over makes its card at once; one that can't leaves the placeholder, and says so.
        $converters = app(ImportedConverters::class);
        $converter = $converters->find($kind, $name);

        if ($converter !== null) {
            $values = $converters->convert($converter, new ImportedBlock($kind, $name, $settings, $original));

            if ($values !== null) {
                $this->report->count('imported-block.converted', $name, $kind);
                $this->report->count('imported-block.converted', $name, 'plugin:'.$converter->pluginLabel, 0);
                $this->report->count('imported-block.converted', $name, 'card:'.$converter->card->label, 0);

                return [['type' => 'plugin-card', 'attrs' => ['id' => (string) Str::ulid(), 'card' => $converter->card->key(), 'values' => $values]]];
            }

            $this->report->count('imported-block.not-converted', $name, $kind);
            $this->report->count('imported-block.not-converted', $name, 'plugin:'.$converter->pluginLabel, 0);

            return [ImportedBlockCard::node($kind, $name, $settings, $original, $converter->code)];
        }

        $this->report->count('imported-block.kept', $name, $kind);

        return [ImportedBlockCard::node($kind, $name, $settings, $original)];
    }

    /**
     * The settings with each string that is an address on the old site
     * replaced by the link by ID it became, or taken out and said when it
     * became nothing: a stored address would break when the site moves
     * (rule 9).
     *
     * @param  array<mixed>  $values
     *
     * @return array<mixed>
     */
    private function withoutAddresses(array $values, string $name, int $depth): array
    {
        $list = array_is_list($values);

        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = $depth >= 8 ? null : $this->withoutAddresses($value, $name, $depth + 1);

                if ($depth >= 8) {
                    unset($values[$key]);
                    $this->report->count('imported-block.address-missing', $name);
                }

                continue;
            }

            if (! is_string($value) || preg_match('~^(?:https?:)?//\S+$|^/\S*$~i', $value) !== 1 || ! $this->site->isOwn($value)) {
                continue;
            }

            $link = $this->links->href($value);

            if ($link !== null && DocumentSchema::linkTarget($link) !== null) {
                $values[$key] = $link;
            } else {
                unset($values[$key]);
                $this->report->count('imported-block.address-missing', $name);
            }
        }

        return $list ? array_values($values) : $values;
    }

    /**
     * An image from another site the choices step didn't bring in, as a
     * paragraph linking to it: its alt text, else its file name, else its
     * address, as the words (I-1703).
     *
     * @return list<array<string, mixed>>
     */
    private function outsideLink(Element $img): array
    {
        $src = ImageTrace::source($img);

        if ($src === '') {
            return [];
        }

        $words = HtmlFragment::words((string) $img->getAttribute('alt'));
        $words = $words !== '' ? $words : basename(rawurldecode((string) parse_url($src, PHP_URL_PATH)));
        $words = $words !== '' ? $words : $src;
        $href = InlineContent::href($src);

        return [Nodes::paragraph([['type' => 'text', 'text' => $words, ...($href === null ? [] : ['marks' => [['type' => 'link', 'attrs' => ['href' => $href]]]])]])];
    }

    /**
     * An Image card's link attributes for the link around the image, kept as
     * a text link's address is (issue 12): a page of the old site becomes a
     * link by ID to what the import made of it, or its path for the second
     * pass; the link's rel and target say whether it was sponsored and
     * opened a new tab. None for no link, or a link to the image itself;
     * none, said, for an address an image can't link to, such as an email.
     *
     * @return array{href?: string, newTab?: bool, sponsored?: bool}
     */
    private function imageLink(Element $img, ?string $link, ?string $destination): array
    {
        if ($link === null || trim($link) === '' || $this->linksToItself($link, $img, $destination)) {
            return [];
        }

        $href = $this->links->href($link);

        if ($href === null) {
            return [];
        }

        if (ImageCard::href(['href' => $href]) === null) {
            $this->report->count('image.link');

            return [];
        }

        $anchor = $img->closest('a');
        $rel = $anchor === null ? [] : preg_split('/\s+/', strtolower(trim((string) $anchor->getAttribute('rel'))));

        return [
            'href' => $href,
            'newTab' => $anchor !== null && strtolower(trim((string) $anchor->getAttribute('target'))) === '_blank',
            'sponsored' => in_array('sponsored', (array) $rel, true),
        ];
    }

    /**
     * Whether an image's link goes to its own file, a size of it, or its
     * attachment page: nothing Teme needs a link for.
     */
    private function linksToItself(string $link, Element $img, ?string $destination): bool
    {
        if (in_array($destination, ['media', 'attachment'], true) || preg_match('#[?&]attachment_id=\d+|/attachment/#', $link) === 1) {
            return true;
        }

        $linked = $this->site->uploadsKey($link);
        $shown = $this->site->uploadsKey(ImageTrace::source($img));

        return $linked !== null && $shown !== null && ImageTrace::original($linked) === ImageTrace::original($shown);
    }
}

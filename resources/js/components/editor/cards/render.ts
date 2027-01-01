import { variant } from '@/lib/media-urls';
import type { CardManifest, CardMedia } from '@/types/editor';
import {
    allowsHref,
    imageLinkAllowed,
    isFragment,
    isSitePath,
    linkTarget,
} from '../link-address';
import type { LinkTarget } from '../link-address';
import { imageCredit } from './image-credit';
import type { PlayableMedia } from './media-file';

type Attrs = Record<string, unknown>;
type Mark = { type: string; attrs?: Attrs };
type DocNode = {
    type?: string;
    attrs?: Attrs;
    content?: DocNode[];
    marks?: Mark[];
    text?: string;
};

/** What the browser knows while rendering: nothing it would have to fetch. */
type Context = {
    media: Record<string, CardMedia>;
    manifest: CardManifest;
    /** An article's address by its ID; a term's or a person's by `term:{id}` or `user:{id}`. */
    links: Record<string, string>;
    /** The ids the document's headings have taken so far, as HeadingIds does for a page. */
    headings: Set<string>;
};

/**
 * The ids a heading must not take: the landmarks core and the default theme
 * write. Keep in step with HeadingIds::RESERVED.
 */
const RESERVED_IDS = [
    'main',
    'content',
    'comments',
    'comments-h',
    'respond',
    'respond-h',
    'respond-errors',
    'page-h',
    'related-title',
    'echo-h',
    'c-keep',
    'c-subject',
    'search-results',
    'c-text',
    'c-text-hint',
    'c-text-error',
    'c-name',
    'c-name-hint',
    'c-name-error',
    'c-email',
    'c-email-hint',
    'c-email-error',
    'c-url',
    'c-url-hint',
    'c-url-error',
    'search-wide',
    'search-narrow',
    'search-notfound',
    'teme-password',
    'teme-password-error',
];

/** A fresh set of taken heading ids, seeded with the landmarks. */
function newHeadingIds(): Set<string> {
    return new Set(RESERVED_IDS);
}

/** A node id as DocumentSchema::NODE_ID spells it: 26 Crockford base-32 characters. */
const NODE_ID = /^[0-9A-HJKMNP-TV-Z]{26}$/;

/** A heading's plain text, marks left out. */
function textOf(node: DocNode): string {
    if (typeof node.text === 'string') {
        return node.text;
    }

    return (node.content ?? []).map(textOf).join('');
}

/**
 * A slug from a heading's words as Laravel's Str::slug() makes it: accents
 * dropped, lower case, anything but letters, numbers and spaces removed,
 * words joined by single hyphens. Str::slug() also transliterates other
 * scripts to Latin, which the browser cannot, so a heading in one differs
 * here from the site's id.
 */
function headingSlug(words: string): string {
    return words
        .normalize('NFKD')
        .replace(/\p{M}+/gu, '')
        .replace(/_+/g, '-')
        .replaceAll('@', '-at-')
        .toLowerCase()
        .replace(/[^-\p{L}\p{N}\s]+/gu, '')
        .replace(/[-\s]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

/**
 * The id the site writes on a heading: its permanent node id when it has
 * one, else one from its words, made unique with -2, -3 as HeadingIds does.
 */
function headingId(node: DocNode, taken: Set<string>): string {
    const permanent = node.attrs?.id;
    const slug = headingSlug(textOf(node));
    const base =
        typeof permanent === 'string' && NODE_ID.test(permanent)
            ? permanent
            : slug !== ''
              ? slug
              : 'heading';
    let id = base;
    let n = 2;

    // comment-<n> and author-<n> are the anchors the comments list writes.
    while (taken.has(id) || /^(?:comment|author)-\d+$/.test(id)) {
        id = `${base}-${n}`;
        n++;
    }

    taken.add(id);

    return id;
}

/**
 * Escapes as PHP's e() and htmlspecialchars(ENT_QUOTES) do: these five
 * characters, the apostrophe as `&#039;`, and nothing else.
 */
export function escape(value: string): string {
    return value
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

// ---------------------------------------------------------------------------
// Prose, as tiptap-php's DOMSerializer writes it
// ---------------------------------------------------------------------------

/**
 * An element's attributes as tiptap-php's HTML::renderAttributes() writes
 * them: nulls and empty strings left out, booleans as `true` or `false`.
 * PHP escapes attributes with htmlentities(), which also turns non-ASCII
 * letters into named entities; this escapes only the five, so an attribute
 * with an accented letter (an unencoded link address) differs (B-140).
 */
function attributes(attrs: [string, unknown][]): string {
    return attrs
        .map(([name, value]) => {
            if (
                value === null ||
                value === undefined ||
                typeof value === 'object'
            ) {
                return '';
            }

            const text =
                typeof value === 'boolean'
                    ? value
                        ? 'true'
                        : 'false'
                    : String(value as string | number);

            return text === '' ? '' : ` ${name}="${escape(text)}"`;
        })
        .join('');
}

/** A paragraph's or heading's alignment, when it is not the default left. */
function alignment(node: DocNode): [string, unknown][] {
    const align = node.attrs?.textAlign;

    // tiptap-php's mergeAttributes() ends every style with a semicolon.
    return typeof align === 'string' && align !== '' && align !== 'left'
        ? [['style', `text-align: ${align};`]]
        : [];
}

const HEADING_LEVELS = [1, 2, 3, 4, 5, 6];

/**
 * The opening and closing tags of each prose node, exactly as tiptap-php's
 * extensions render them. A node not listed renders nothing but its content.
 */
function nodeTags(node: DocNode, context: Context): [string, string] | null {
    const attrs = node.attrs ?? {};

    switch (node.type) {
        case 'paragraph':
            return [`<p${attributes(alignment(node))}>`, '</p>'];
        case 'heading': {
            const level = HEADING_LEVELS.includes(Number(attrs.level))
                ? Number(attrs.level)
                : 1;

            return [
                `<h${level}${attributes([...alignment(node), ['id', headingId(node, context.headings)]])}>`,
                `</h${level}>`,
            ];
        }
        case 'blockquote':
            return ['<blockquote>', '</blockquote>'];
        case 'bulletList':
            return ['<ul>', '</ul>'];
        case 'orderedList':
            return [
                `<ol${attributes([['start', attrs.start ? attrs.start : null]])}>`,
                '</ol>',
            ];
        case 'listItem':
            return ['<li>', '</li>'];
        case 'taskList':
            return ['<ul data-type="taskList">', '</ul>'];
        case 'taskItem': {
            const checked = attrs.checked ?? false;

            return [
                `<li${attributes([
                    ['data-checked', checked],
                    ['data-type', 'taskItem'],
                ])}><label><input${attributes([
                    ['type', 'checkbox'],
                    ['checked', checked ? 'checked' : null],
                ])}><span></span></label><div>`,
                '</div></li>',
            ];
        }
        case 'codeBlock': {
            const language =
                typeof attrs.language === 'string' && attrs.language !== ''
                    ? `language-${attrs.language}`
                    : null;

            return [
                `<pre><code${attributes([['class', language]])}>`,
                '</code></pre>',
            ];
        }
        case 'horizontalRule':
            return ['<hr>', ''];
        case 'hardBreak':
            return ['<br>', ''];
        case 'table':
            // In a sideways-scroll region, as DocumentRenderer wraps a table for the site; its label is English here.
            return [
                '<div class="table-scroll" tabindex="0" role="region" aria-label="Table"><table><tbody>',
                '</tbody></table></div>',
            ];
        case 'tableRow':
            return ['<tr>', '</tr>'];
        case 'tableHeader':
        case 'tableCell': {
            const tag = node.type === 'tableHeader' ? 'th' : 'td';
            const widths = Array.isArray(attrs.colwidth)
                ? attrs.colwidth.join(',')
                : null;
            // TableCellNode's alignment, with mergeAttributes()' semicolon.
            const align =
                typeof attrs.align === 'string' &&
                ['left', 'center', 'right'].includes(attrs.align)
                    ? `text-align: ${attrs.align};`
                    : null;

            return [
                `<${tag}${attributes([
                    ['rowspan', attrs.rowspan],
                    ['colspan', attrs.colspan],
                    ['data-colwidth', widths],
                    ['style', align],
                ])}>`,
                `</${tag}>`,
            ];
        }
        default:
            return null;
    }
}

/**
 * Where a link by ID leads now, as LinkResolver::target() says: an
 * article's, a term's or a person's address from `links`; a library file's
 * from the media map, an image at its widest size; undefined for none.
 */
function targetUrl(link: LinkTarget, context: Context): string | undefined {
    if (link.kind === 'media') {
        const item = context.media[link.id] as PlayableMedia | undefined;

        if (item === undefined) {
            return undefined;
        }

        const widest = Object.entries(item.variants)
            .filter(([key]) => /^w\d+$/.test(key))
            .sort(([, a], [, b]) => b.width - a.width)[0];

        return item.fileUrl ?? widest?.[1].url;
    }

    return context.links[
        link.kind === 'content' ? link.id : `${link.kind}:${link.id}`
    ];
}

/**
 * The attributes a link to this stored address is drawn with, or null to
 * draw none (LinkMark::anchor): a link by ID at its target's address now,
 * a place or a path on this site as it is, any other address the server
 * allows with noopener, and a target only when asked.
 */
function linkAnchor(
    href: string,
    newTab: boolean,
    context: Context,
): [string, string | null][] | null {
    if (href.startsWith('teme:')) {
        // A link by ID goes to its target's address now, its place kept (LinkMark).
        const link = linkTarget(href);
        const url = link === null ? undefined : targetUrl(link, context);

        return link === null || url === undefined
            ? null
            : [['href', `${url}${link.place}`]];
    }

    // A place on the same page or a path on this site: no target and no rel (LinkMark).
    if (isFragment(href) || isSitePath(href)) {
        return [['href', href]];
    }

    if (href === '' || !allowsHref(href)) {
        return null;
    }

    return [
        ['href', href],
        ['target', newTab ? '_blank' : null],
        ['rel', 'noopener'],
    ];
}

/**
 * The image wrapped in its link, with rel="sponsored nofollow" when it was
 * paid for (ImageCard::linked); the image alone when it links nowhere.
 */
function linkedImage(image: string, attrs: Attrs, context: Context): string {
    const href = text(attrs.href);
    const anchor =
        href === '' || !imageLinkAllowed(href)
            ? null
            : linkAnchor(href, attrs.newTab === true, context);

    if (anchor === null) {
        return image;
    }

    if (attrs.sponsored === true) {
        const rel = anchor.find(([name]) => name === 'rel');
        const values = [
            ...(rel?.[1] ? rel[1].split(' ') : []),
            'sponsored',
            'nofollow',
        ];
        const joined = [...new Set(values)].join(' ');

        if (rel === undefined) {
            anchor.push(['rel', joined]);
        } else {
            rel[1] = joined;
        }
    }

    return `<a${attributes(anchor)}>${image}</a>`;
}

/**
 * A mark's opening and closing tags, or null when it draws none: an
 * internal link to something unpublished, or an address the server refuses
 * (LinkMark).
 */
function markTags(mark: Mark, context: Context): [string, string] | null {
    switch (mark.type) {
        case 'bold':
            return ['<strong>', '</strong>'];
        case 'italic':
            return ['<em>', '</em>'];
        case 'underline':
            return ['<u>', '</u>'];
        case 'strike':
            return ['<s>', '</s>'];
        case 'code':
            return ['<code>', '</code>'];
        case 'highlight':
            return ['<mark>', '</mark>'];
        case 'subscript':
            return ['<sub>', '</sub>'];
        case 'superscript':
            return ['<sup>', '</sup>'];
        case 'link': {
            const anchor = linkAnchor(
                typeof mark.attrs?.href === 'string' ? mark.attrs.href : '',
                mark.attrs?.target === '_blank',
                context,
            );

            return anchor === null
                ? null
                : [`<a${attributes(anchor)}>`, '</a>'];
        }
        default:
            return null;
    }
}

/** The marks the server's renderer registers; any other is skipped whole. */
const MARKS = new Set([
    'bold',
    'italic',
    'underline',
    'strike',
    'code',
    'highlight',
    'subscript',
    'superscript',
    'link',
]);

/** Two marks are the same when their type and attributes are (PHP's `==`). */
function sameMark(a: Mark, b: Mark): boolean {
    return (
        a.type === b.type &&
        JSON.stringify(a.attrs ?? null) === JSON.stringify(b.attrs ?? null)
    );
}

/** Whether `other` lacks the mark, so it opens or closes here. */
function lacksMark(other: DocNode | undefined, mark: Mark): boolean {
    if (other === undefined || other.marks === undefined) {
        return true;
    }

    return !other.marks.some((each) => sameMark(each, mark));
}

type OpenMark = { mark: Mark; tags: [string, string] | null };

/**
 * One node, with tiptap-php's handling of marks: a mark shared by
 * neighbouring text stays open across them, and closing a mark that is not
 * on top closes and reopens the ones above it.
 */
function renderNode(
    node: DocNode,
    previous: DocNode | undefined,
    next: DocNode | undefined,
    stack: OpenMark[],
    context: Context,
): string {
    let html = '';

    const marks = (node.marks ?? []).filter((mark) => MARKS.has(mark.type));

    for (const mark of marks) {
        if (!lacksMark(previous, mark)) {
            continue;
        }

        const tags = markTags(mark, context);
        html += tags?.[0] ?? '';
        stack.push({ mark, tags });
    }

    const tags = nodeTags(node, context);
    html += tags?.[0] ?? '';

    if (node.content !== undefined) {
        const nested: OpenMark[] = [];

        node.content.forEach((child, index) => {
            html += renderNode(
                child,
                node.content?.[index - 1],
                node.content?.[index + 1],
                nested,
                context,
            );
        });
    } else if (typeof node.text === 'string') {
        html += escape(node.text);
    }

    html += tags?.[1] ?? '';

    if (marks.length > 0) {
        const toClose = [...marks]
            .reverse()
            .filter((mark) => lacksMark(next, mark));
        const toReopen: OpenMark[] = [];

        while (toClose.length > 0) {
            const open = stack.pop();

            if (open === undefined) {
                break;
            }

            html += open.tags?.[1] ?? '';
            const index = toClose.findIndex((mark) =>
                sameMark(mark, open.mark),
            );

            if (index === -1) {
                toReopen.push(open);
            } else {
                toClose.splice(index, 1);
            }
        }

        for (const open of toReopen.reverse()) {
            html += open.tags?.[0] ?? '';
            stack.push(open);
        }
    }

    return html;
}

function renderProse(run: DocNode[], context: Context): string {
    const stack: OpenMark[] = [];

    return run
        .map((node, index) =>
            renderNode(node, run[index - 1], run[index + 1], stack, context),
        )
        .join('');
}

// ---------------------------------------------------------------------------
// Cards, as each CardType::renderHtml() writes them
// ---------------------------------------------------------------------------

const EMBED_SANDBOX = 'allow-scripts allow-same-origin allow-presentation';

/**
 * A card's caption as CardCaption::html() writes it: plain words escaped,
 * rich ones (bold, italic, links) drawn as the body's text, with no
 * paragraph around them; '' when it has no words.
 */
function captionHtml(value: unknown, context: Context): string {
    if (typeof value === 'string') {
        return escape(value.trim());
    }

    if (value === null || typeof value !== 'object') {
        return '';
    }

    const paragraph = ((value as DocNode).content ?? [])[0];
    const run = paragraph?.content ?? [];
    const words = run
        .map((node) => (typeof node.text === 'string' ? node.text : ''))
        .join('')
        .trim();

    return words === '' ? '' : renderProse(run, context).trim();
}

function text(value: unknown): string {
    return typeof value === 'string' || typeof value === 'number'
        ? String(value)
        : '';
}

/** PHP's `$value ?? $fallback`: the fallback for null only, not for ''. */
function or(value: unknown, fallback: string): string {
    return value === null || value === undefined ? fallback : text(value);
}

/** The host, as PHP's parse_url() reads it: case kept, no port or user. */
function host(url: string): string {
    return (
        /^[a-z][a-z0-9+.-]*:\/\/(?:[^@/?#]*@)?([^:/?#]*)/i.exec(url)?.[1] ?? ''
    );
}

/** The frame address for a URL, from the first provider that matches it. */
function frameFor(url: string, manifest: CardManifest): string | null {
    for (const provider of manifest.embedProviders) {
        const groups = new RegExp(provider.match).exec(url);

        if (groups !== null) {
            return provider.frame.replace(/\$(\d)/g, (_, index: string) =>
                encodeURIComponent(groups[Number(index)] ?? ''),
            );
        }
    }

    return null;
}

/** The width the plain `src` aims for, as ImageMarkup::SRC_WIDTH. */
const SRC_WIDTH = 1000;

/**
 * An image as PHP's ImageMarkup::item() draws it: every width in `srcset`,
 * the one nearest 1,000 px as `src`, the theme's `sizes` for the context,
 * the original's size and the focal point. Never a priority image: that
 * needs the page's lead, which the editor has not.
 */
function imageMarkup(
    item: CardMedia,
    context: string,
    manifest: CardManifest,
    alt = '',
    decorative = false,
): string {
    const widths = Object.entries(item.variants)
        .filter(([key]) => /^w\d+$/.test(key))
        .map(([, variant]) => variant)
        .sort((a, b) => a.width - b.width);

    if (widths.length === 0) {
        return '';
    }

    let src = widths[0];

    for (const variant of widths) {
        if (
            Math.abs(variant.width - SRC_WIDTH) <=
            Math.abs(src.width - SRC_WIDTH)
        ) {
            src = variant;
        }
    }

    const text = decorative ? '' : alt.trim() || (item.alt ?? '');
    const srcset = widths
        .map((variant) => `${variant.url} ${variant.width}w`)
        .join(', ');
    const sizes = manifest.imageSizes[context] ?? '100vw';
    // An SVG is one file for every size, so there is nothing to choose from (issue 926).
    const choice = widths[0].path.endsWith('.svg')
        ? ''
        : ` srcset="${escape(srcset)}" sizes="${escape(sizes)}"`;
    const style =
        item.focalX !== 50 || item.focalY !== 50
            ? ` style="object-position: ${item.focalX}% ${item.focalY}%"`
            : '';

    return `<img src="${escape(src.url)}"${choice} alt="${escape(text)}" width="${item.width}" height="${item.height}"${style} loading="lazy" decoding="async">`;
}

/**
 * An outside picture as PHP's ImageCard draws it: the old site's file at its
 * address, while an import brings it into the library.
 */
function outsideMarkup(source: string, attrs: Attrs): string {
    const alt = attrs.decorative ? '' : text(attrs.alt).trim();
    const size =
        typeof attrs.sourceWidth === 'number' &&
        typeof attrs.sourceHeight === 'number'
            ? ` width="${attrs.sourceWidth}" height="${attrs.sourceHeight}"`
            : '';

    return `<img src="${escape(source)}" alt="${escape(alt)}"${size} loading="lazy" decoding="async" referrerpolicy="no-referrer">`;
}

type CardRenderer = (attrs: Attrs, context: Context) => string;

const CARDS: Record<string, CardRenderer> = {
    image: (attrs, context) => {
        const { media, manifest } = context;
        const item = media[text(attrs.mediaId)];
        const source = text(attrs.source);

        if (item === undefined && source === '') {
            return '';
        }

        const image =
            item === undefined
                ? outsideMarkup(source, attrs)
                : imageMarkup(
                      item,
                      'content',
                      manifest,
                      text(attrs.alt),
                      Boolean(attrs.decorative),
                  );

        if (image === '') {
            return '';
        }

        const linked = linkedImage(image, attrs, context);
        const caption = captionHtml(attrs.caption, context);
        const credit = imageCredit(attrs, item);
        const figcaption =
            caption === '' && credit === ''
                ? ''
                : `<figcaption>${caption}${
                      credit === ''
                          ? ''
                          : `<span class="credit">${escape(credit)}</span>`
                  }</figcaption>`;

        return `<figure class="${escape(`card-image card-image--${or(attrs.width, 'column')}`)}">${linked}${figcaption}</figure>`;
    },

    gallery: (attrs, context) => {
        const { media, manifest } = context;
        const ids = Array.isArray(attrs.mediaIds)
            ? attrs.mediaIds.map(text)
            : [];
        const images = ids
            .map((id) => media[id])
            .filter((item) => item !== undefined)
            .map((item) => imageMarkup(item, 'content', manifest))
            .filter((image) => image !== '')
            .map((image) => `<li>${image}</li>`)
            .join('');

        if (images === '') {
            return '';
        }

        const caption = captionHtml(attrs.caption, context);

        return `<figure class="${escape(`card-gallery card-gallery--${or(attrs.layout, 'grid')}`)}"><ul>${images}</ul>${
            caption === '' ? '' : `<figcaption>${caption}</figcaption>`
        }</figure>`;
    },

    embed: (attrs, context) => {
        const { media, manifest } = context;
        const url = text(attrs.url);
        const title = text(attrs.title).trim();
        const caption = captionHtml(attrs.caption, context);
        const figcaption =
            caption === '' ? '' : `<figcaption>${caption}</figcaption>`;
        const kind = or(attrs.kind, 'link');
        const frame = kind === 'link' ? null : frameFor(url, manifest);

        if (frame !== null) {
            return `<figure class="${escape(`card-embed card-embed--${kind}`)}"><iframe src="${escape(frame)}" loading="lazy" sandbox="${EMBED_SANDBOX}" referrerpolicy="strict-origin-when-cross-origin" title="${escape(title === '' ? 'Embedded content' : title)}"></iframe>${figcaption}</figure>`;
        }

        const thumbnailItem = media[text(attrs.thumbnailMediaId)];
        const thumbnail =
            thumbnailItem === undefined
                ? null
                : variant(thumbnailItem.variants);

        return `<figure class="card-embed card-embed--link"><a href="${escape(url)}" rel="noopener">${
            thumbnail === null
                ? ''
                : `<img src="${escape(thumbnail)}" alt="" loading="lazy" decoding="async">`
        }<span class="card-embed__title">${escape(title === '' ? url : title)}</span><span class="card-embed__host">${escape(host(url))}</span></a>${figcaption}</figure>`;
    },

    callout: (attrs) =>
        `<div class="${escape(`card-callout card-callout--${or(attrs.tone, 'note')}`)}" role="note"><p>${escape(text(attrs.text))}</p></div>`,

    // The server highlights code with highlight.php, which the browser does
    // not have: here every language renders as escaped plain text, which is
    // what the server does for `plain` (B-140).
    snippet: (attrs, context) => {
        const caption = captionHtml(attrs.caption, context);

        return `<figure class="card-snippet"><pre><code class="${escape(`language-${or(attrs.language, 'plain')}`)}">${escape(text(attrs.code))}</code></pre>${
            caption === '' ? '' : `<figcaption>${caption}</figcaption>`
        }</figure>`;
    },

    button: (attrs, { links }) => {
        const contentId = text(attrs.contentId);
        const href = contentId !== '' ? links[contentId] : text(attrs.url);

        if (href === undefined || href === '') {
            return '';
        }

        return `<a class="${escape(`card-button card-button--${or(attrs.style, 'primary')}`)}" href="${escape(href)}">${escape(text(attrs.label))}</a>`;
    },
};

/**
 * One card's HTML, as its CardType::renderHtml() writes it, with the
 * manifest's defaults for any attribute left out. A card this build does
 * not know renders nothing, as on the server.
 */
export function renderCard(
    name: string,
    attrs: Attrs,
    media: Record<string, CardMedia>,
    manifest: CardManifest,
    links: Record<string, string> = {},
): string {
    const entry = manifest.cards.find((card) => card.name === name);
    const render = CARDS[name];

    if (entry === undefined || render === undefined) {
        return '';
    }

    const withDefaults: Attrs = { ...attrs };

    for (const attribute of entry.attributes) {
        if (!(attribute.name in withDefaults) && attribute.default !== null) {
            withDefaults[attribute.name] = attribute.default;
        }
    }

    return withPluginAttributes(
        render(withDefaults, {
            media,
            manifest,
            links,
            headings: newHeadingIds(),
        }),
        name,
        withDefaults,
        manifest,
    );
}

/**
 * The card's HTML with each plugin setting that has a value written as
 * `data-{code}-{key}` on its outer element, as PluginCardAttributes::mark()
 * does for the site: a boolean as "1" only when true, text and a choice as
 * they are, escaped.
 */
function withPluginAttributes(
    html: string,
    name: string,
    attrs: Attrs,
    manifest: CardManifest,
): string {
    const plugins = attrs.plugins;

    if (
        html === '' ||
        plugins === null ||
        typeof plugins !== 'object' ||
        Array.isArray(plugins)
    ) {
        return html;
    }

    let written = '';

    for (const setting of manifest.cardAttributes ?? []) {
        if (setting.card !== name) {
            continue;
        }

        const values = (plugins as Record<string, unknown>)[setting.code];
        const value =
            values !== null &&
            typeof values === 'object' &&
            !Array.isArray(values)
                ? (values as Record<string, unknown>)[setting.key]
                : null;
        let shown: string | null = null;

        if (setting.type === 'boolean') {
            shown = value === true ? '1' : null;
        } else if (typeof value === 'string' && value !== '') {
            shown =
                setting.type === 'select' &&
                !setting.options.some((option) => option.value === value)
                    ? null
                    : value;
        }

        if (shown !== null) {
            written += ` data-${setting.code}-${setting.key}="${escape(shown)}"`;
        }
    }

    return written === ''
        ? html
        : html.replace(
              /^(\s*<[a-zA-Z][a-zA-Z0-9-]*)/,
              (open) => `${open}${written}`,
          );
}

/**
 * The document's HTML, as DocumentRenderer writes it for the site: prose
 * through tiptap-php's rules, cards through their own. Everything it knows
 * comes from its arguments. `links` maps an article's ID, or `term:{id}` and
 * `user:{id}`, to its address; a link by ID not in it, or to a file not in
 * `media`, renders as plain text, as a target with no address does on the
 * server.
 */
export function renderDocument(
    document: { content?: unknown[] },
    media: Record<string, CardMedia>,
    manifest: CardManifest,
    links: Record<string, string> = {},
): string {
    const context: Context = {
        media,
        manifest,
        links,
        headings: newHeadingIds(),
    };
    const cards = new Set(manifest.cards.map((card) => card.name));
    let html = '';
    let run: DocNode[] = [];

    for (const node of (document.content ?? []) as DocNode[]) {
        if (typeof node?.type === 'string' && cards.has(node.type)) {
            html += renderProse(run, context);
            run = [];
            html += renderCard(
                node.type,
                node.attrs ?? {},
                media,
                manifest,
                links,
            );
        } else {
            run.push(node);
        }
    }

    return html + renderProse(run, context);
}

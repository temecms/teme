import { ChevronDown } from 'lucide-react';
import { useId, useState } from 'react';
import { SearchResult } from '@/components/editor/rail/search-previews';
import { useCardMedia } from '@/components/editor/use-card-media';
import { MediaSetting } from '@/components/fields/media-setting';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Segmented, SegmentedItem } from '@/components/ui/segmented';
import { SelectField } from '@/components/ui/select-field';
import { Textarea } from '@/components/ui/textarea';
import { __ } from '@/lib/i18n';
import { largest, variant } from '@/lib/media-urls';
import { fillTitle } from '@/lib/title-template';
import { cn } from '@/lib/utils';
import { show as showSettings } from '@/routes/settings';
import type {
    CardMedia,
    FieldDefinition,
    HomePageLanguage,
    HomePageScreen,
} from '@/types';

/** About how much of a description a result shows, and where one is short. */
const SHOWN = 155;
const SHORT = 70;

/** The most languages side by side; with more, a select. */
const SIDE_BY_SIDE = 4;

type Words = Record<string, string>;

/**
 * Search and social's part "Home page" (issue 2014): what search engines and
 * social sites say of the site's first page while it shows the latest posts,
 * in each language, with both previews; while a page is the home page, the
 * way to that page's own box.
 */
export function HomePageSection({
    home,
    fields,
    separator,
    defaultTemplate,
    defaultImage,
    errors,
}: {
    home: HomePageScreen;
    /** The part's settings, by key, the title's template among them. */
    fields: Map<string, FieldDefinition>;
    /** The separator between a title's parts, as the form stands. */
    separator: string;
    /** The title's template when none is written. */
    defaultTemplate: string;
    /** The site's default social image, as last saved. */
    defaultImage: CardMedia | null;
    errors: Record<string, string>;
}) {
    const [words, setWords] = useState<Record<string, Words>>(() =>
        Object.fromEntries(
            home.languages.map((language) => [language.tag, language.words]),
        ),
    );
    const [shown, setShown] = useState(home.languages[0]?.tag ?? '');
    const [view, setView] = useState<'search' | 'card'>('search');
    const [sharing, setSharing] = useState(false);
    const { media, addMedia } = useCardMedia(
        Object.fromEntries(
            home.languages.flatMap((language) =>
                language.media === null
                    ? []
                    : [[language.words.home_social_image, language.media]],
            ),
        ),
    );

    if (home.front !== null) {
        return (
            <>
                <p className="text-body text-ink text-pretty">
                    {__(
                        'Your home page is the page “:title”. Its title, description and picture are in its own Search and social box, in the editor.',
                        { title: home.front.title },
                    )}
                </p>
                {home.front.edit !== null && (
                    <Button asChild variant="outline" className="w-fit">
                        <a href={home.front.edit} data-test="home-page-edit">
                            {__('Edit “:title”', { title: home.front.title })}
                        </a>
                    </Button>
                )}
                <p className="text-caption text-ink-3">
                    {__('To show your latest posts instead, change it under')}{' '}
                    <TextLink href={showSettings({ group: 'reading' })}>
                        {__('Home page and lists')}
                    </TextLink>
                    .
                </p>
            </>
        );
    }

    const change = (tag: string, key: string, value: string) =>
        setWords((now) => ({ ...now, [tag]: { ...now[tag], [key]: value } }));
    const main = home.languages.find((language) => language.isDefault);
    const refused = home.languages.filter(
        (language) =>
            language.tag !== shown &&
            Object.keys(errors).some((key) =>
                language.isDefault
                    ? [...fields.keys()].includes(key.replace('values.', ''))
                    : key.startsWith(`words.${language.tag}.`),
            ),
    );

    return (
        <>
            {home.languages.length > SIDE_BY_SIDE ? (
                <SelectField
                    aria-label={__('Language')}
                    value={shown}
                    onValueChange={setShown}
                    options={home.languages.map((language) => ({
                        value: language.tag,
                        label: language.name,
                    }))}
                    className="w-60 max-w-full"
                />
            ) : (
                home.languages.length > 1 && (
                    <Segmented
                        aria-label={__('Language')}
                        value={shown}
                        onValueChange={setShown}
                        className="w-fit max-w-full flex-wrap"
                    >
                        {home.languages.map((language) => (
                            <SegmentedItem
                                key={language.tag}
                                value={language.tag}
                                data-test={`home-language-${language.tag}`}
                            >
                                {language.name}
                            </SegmentedItem>
                        ))}
                    </Segmented>
                )
            )}
            {refused.length > 0 && (
                <p role="alert" className="text-small text-danger-ink">
                    {__('Something to put right in: :languages.', {
                        languages: refused
                            .map((language) => language.name)
                            .join(', '),
                    })}
                </p>
            )}
            {/* Every language's fields stay in the form, so one save keeps them all. */}
            {home.languages.map((language) => (
                <div
                    key={language.tag}
                    hidden={language.tag !== shown}
                    data-test={`home-words-${language.tag}`}
                    className="grid grid-cols-1 gap-5"
                >
                    <LanguageWords
                        language={language}
                        main={main ?? language}
                        fields={fields}
                        words={words[language.tag]}
                        fallbackTemplate={
                            (language.isDefault
                                ? ''
                                : (words[main?.tag ?? '']?.title_home ?? '')
                            ).trim() || defaultTemplate
                        }
                        fallbackImage={
                            (language.isDefault
                                ? undefined
                                : media[
                                      words[main?.tag ?? '']
                                          ?.home_social_image ?? ''
                                  ]) ?? defaultImage
                        }
                        image={
                            media[
                                words[language.tag].home_social_image ?? ''
                            ] ?? null
                        }
                        separator={separator}
                        errors={errors}
                        view={view}
                        onView={setView}
                        sharing={sharing}
                        onSharing={(open) => {
                            setSharing(open);

                            if (open) {
                                setView('card');
                            }
                        }}
                        onChange={(key, value) => {
                            if (key === 'home_social_image' && value !== '') {
                                void addMedia([value]);
                            }

                            change(language.tag, key, value);
                        }}
                    />
                </div>
            ))}
        </>
    );
}

/** One language's words: the title and the description, then what a shared link shows, then both previews. */
function LanguageWords({
    language,
    main,
    fields,
    words,
    fallbackTemplate,
    fallbackImage,
    image,
    separator,
    errors,
    view,
    onView,
    sharing,
    onSharing,
    onChange,
}: {
    language: HomePageLanguage;
    /** The site's own language. */
    main: HomePageLanguage;
    fields: Map<string, FieldDefinition>;
    words: Words;
    fallbackTemplate: string;
    fallbackImage: CardMedia | null;
    image: CardMedia | null;
    separator: string;
    errors: Record<string, string>;
    view: 'search' | 'card';
    onView: (view: 'search' | 'card') => void;
    sharing: boolean;
    onSharing: (open: boolean) => void;
    onChange: (key: string, value: string) => void;
}) {
    const more = useId();
    const { tag, isDefault } = language;
    const name = (key: string) =>
        isDefault ? `values[${key}]` : `words[${tag}][${key}]`;
    const id = (key: string) =>
        isDefault ? `field-${key}` : `field-${key}-${tag}`;
    const error = (key: string) =>
        errors[isDefault ? `values.${key}` : `words.${tag}.${key}`];
    const own = (key: string) => (words[key] ?? '').trim();
    const props = (key: string, look: 'search' | 'card') => ({
        id: id(key),
        name: name(key),
        value: words[key] ?? '',
        maxLength: fields.get(key)?.maxLength ?? undefined,
        lang: isDefault ? undefined : tag,
        onChange: (
            event: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>,
        ) => {
            onView(look);
            onChange(key, event.target.value);
        },
    });

    const title = fillTitle(
        own('title_home') || fallbackTemplate,
        {
            site: language.site,
            title: language.site,
            tagline: language.tagline,
        },
        separator,
    );
    const description = own('home_description') || language.tagline;
    const length = Array.from(own('home_description')).length;
    const picture = fields.get('home_social_image');

    return (
        <>
            <Field
                htmlFor={id('title_home')}
                label={__('Title')}
                help={__(
                    'Made from tokens such as {site}, {sep} and {tagline}, or your own words.',
                )}
                error={error('title_home')}
            >
                <Input
                    {...props('title_home', 'search')}
                    placeholder={fallbackTemplate}
                />
            </Field>
            <Field
                htmlFor={id('home_description')}
                label={__('Description')}
                help={
                    <>
                        {length > 0
                            ? __(
                                  'One or two sentences on what the site is about and who it is for.',
                              )
                            : language.tagline === ''
                              ? __(
                                    'Empty says nothing: your site has no tagline to use instead.',
                                )
                              : __('Empty uses your tagline: “:tagline”.', {
                                    tagline: language.tagline,
                                })}
                        <span
                            role="status"
                            data-test="home-description-length"
                            className={cn(
                                'block',
                                length > SHOWN
                                    ? 'text-warn-ink'
                                    : length >= SHORT && 'text-ok-ink',
                            )}
                        >
                            {lengthWords(length)}
                        </span>
                    </>
                }
                error={error('home_description')}
            >
                <Textarea rows={3} {...props('home_description', 'search')} />
            </Field>
            <div className="border-line border-t pt-4">
                <Button
                    type="button"
                    variant="ghost"
                    className="-ms-3"
                    aria-expanded={sharing}
                    aria-controls={more}
                    data-test="home-sharing"
                    onClick={() => onSharing(!sharing)}
                >
                    {__('When someone shares the link')}
                    <ChevronDown
                        aria-hidden="true"
                        className={sharing ? 'rotate-180' : undefined}
                    />
                </Button>
                <div
                    id={more}
                    hidden={!sharing}
                    className="grid grid-cols-1 gap-5 pt-4"
                >
                    {picture !== undefined && (
                        <Field
                            htmlFor={id('home_social_image')}
                            label={__('Picture')}
                            help={
                                isDefault
                                    ? __(
                                          'Empty uses the site’s default social image. 1200 × 630 pixels suits most services.',
                                      )
                                    : __(
                                          'Empty uses the one chosen for :language.',
                                          { language: main.name },
                                      )
                            }
                            error={error('home_social_image')}
                        >
                            <MediaSetting
                                field={{
                                    ...picture,
                                    label: __('the home page'),
                                }}
                                id={id('home_social_image')}
                                name={name('home_social_image')}
                                value={words.home_social_image}
                                media={language.media}
                                onChange={(next) => {
                                    onView('card');
                                    onChange('home_social_image', next);
                                }}
                            />
                        </Field>
                    )}
                    <Field
                        htmlFor={id('home_social_title')}
                        label={__('Title when shared')}
                        help={__('Empty uses the title above.')}
                        error={error('home_social_title')}
                    >
                        <Input {...props('home_social_title', 'card')} />
                    </Field>
                    <Field
                        htmlFor={id('home_social_text')}
                        label={__('Text when shared')}
                        help={__('Empty uses the description above.')}
                        error={error('home_social_text')}
                    >
                        <Textarea
                            rows={2}
                            {...props('home_social_text', 'card')}
                        />
                    </Field>
                </div>
            </div>
            <div className="grid grid-cols-1 gap-3">
                <Segmented
                    aria-label={__('Preview')}
                    value={view}
                    onValueChange={(next) => onView(next as 'search' | 'card')}
                    className="w-fit"
                >
                    <SegmentedItem value="search">
                        {__('In search results')}
                    </SegmentedItem>
                    <SegmentedItem value="card">
                        {__('When shared')}
                    </SegmentedItem>
                </Segmented>
                {view === 'search' ? (
                    <SearchResult
                        search={{
                            title: { text: title },
                            description: {
                                text: description === '' ? null : description,
                            },
                            // Whether the site is hidden is said beside its switch, further down.
                            listing: 'listed',
                        }}
                        address={language.address}
                        siteName={language.site}
                        date={null}
                        canonicalNote={null}
                        plural=""
                    />
                ) : (
                    <SharedLink
                        address={language.address}
                        title={own('home_social_title') || title}
                        text={own('home_social_text') || description}
                        image={image ?? fallbackImage}
                    />
                )}
            </div>
        </>
    );
}

/** What a description's length means for a search result. */
function lengthWords(length: number): string {
    if (length === 0) {
        return __('One or two sentences, up to about :most characters.', {
            most: SHOWN,
        });
    }

    if (length > SHOWN) {
        return __(
            ':count characters. Search engines may cut it after about :most.',
            { count: length, most: SHOWN },
        );
    }

    return length < SHORT
        ? __(':count characters. There is room for more, up to about :most.', {
              count: length,
              most: SHOWN,
          })
        : __(':count characters: a good length.', { count: length });
}

/** The home page as a link someone shared: its picture, whole, over the words. */
function SharedLink({
    address,
    title,
    text,
    image,
}: {
    address: string;
    title: string;
    text: string;
    image: CardMedia | null;
}) {
    const source =
        image === null
            ? null
            : (variant(image.variants, 'social') ?? largest(image.variants));

    return (
        <div
            data-test="home-shared-link"
            className="border-line bg-surface w-110 max-w-full overflow-hidden rounded-lg border wrap-anywhere"
        >
            {source === null ? (
                <div className="bg-surface-3 text-small text-ink-2 grid aspect-1200/630 place-items-center">
                    {__('No picture')}
                </div>
            ) : (
                <img
                    src={source}
                    alt=""
                    className="aspect-1200/630 w-full object-cover"
                />
            )}
            <div className="grid gap-1 px-4 py-3">
                <p className="text-caption text-ink-3">
                    {address.replace(/^[a-z]+:\/\//i, '').split('/')[0]}
                </p>
                <p className="text-body font-semibold">{title}</p>
                {text !== '' && (
                    <p className="text-small text-ink-2 line-clamp-2">{text}</p>
                )}
            </div>
        </div>
    );
}

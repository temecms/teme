import { useId } from 'react';
import { text } from '@/components/themes/design-field';
import { Segmented, SegmentedItem } from '@/components/ui/segmented';
import { SelectField } from '@/components/ui/select-field';
import { __ } from '@/lib/i18n';
import type { DesignField, ThemeWordsData, WordsLanguage } from '@/types';

/** The most languages side by side; with more, one list in the same space. */
const SIDE_BY_SIDE = 4;

/** The key a design draft holds a setting's words in another language under. */
export const wordsKey = (key: string, language: WordsLanguage) =>
    language.isDefault ? key : `${key}@${language.tag}`;

/**
 * "Words in": the language the boxes of a group are written in (issue 1940).
 * Up to four are buttons; from five it is one list, saying how many of the
 * boxes are filled in for each.
 */
export function WordsLanguages({
    languages,
    chosen,
    filled,
    count,
    onChoose,
}: {
    languages: WordsLanguage[];
    chosen: WordsLanguage;
    /** How many of the group's boxes have words in a language. */
    filled: (language: WordsLanguage) => number;
    /** How many boxes the group has. */
    count: number;
    onChoose: (tag: string) => void;
}) {
    const label = useId();

    return (
        <div className="grid gap-2" data-test="words-language">
            <p id={label} className="text-small text-ink-2 font-medium">
                {__('Words in')}
            </p>
            {languages.length > SIDE_BY_SIDE ? (
                <SelectField
                    aria-label={__('Words in')}
                    className="w-full"
                    value={chosen.tag}
                    options={languages.map((language) => ({
                        value: language.tag,
                        label: __(':language: :filled of :count', {
                            // Set apart, so a name written right to left leaves the count in its place.
                            language: `⁨${language.name}⁩`,
                            filled: filled(language),
                            count,
                        }),
                    }))}
                    onValueChange={onChoose}
                />
            ) : (
                <Segmented
                    aria-labelledby={label}
                    value={chosen.tag}
                    onValueChange={onChoose}
                    className="max-w-full flex-wrap justify-self-start"
                >
                    {languages.map((language) => (
                        <SegmentedItem
                            key={language.tag}
                            value={language.tag}
                            lang={language.tag}
                        >
                            {language.name}
                        </SegmentedItem>
                    ))}
                </Segmented>
            )}
            <p className="text-caption text-ink-3">
                {__(
                    'The boxes marked with a language can differ in each one. Everything else is the same in all of them.',
                )}
            </p>
        </div>
    );
}

/**
 * What an empty box means (issue 1940), in the order a page asks: the theme's
 * words in the language, the site's in its default language, the theme's own
 * default; undefined for a box that says nothing new, on a site in one
 * language.
 */
export function emptyBoxMeans(
    field: DesignField,
    words: ThemeWordsData,
    language: WordsLanguage,
    defaultValue: unknown,
): string | undefined {
    const brought = words.brought[field.key]?.[language.tag];
    const own = words.own[field.key];
    const main = words.languages[0];
    const typed = language.isDefault ? '' : text(defaultValue).trim();

    if (brought !== undefined) {
        return __('Leave empty to use the theme’s: “:words”.', {
            words: brought,
        });
    }

    if (typed !== '') {
        return __('Leave empty to use the :language: “:words”.', {
            language: main.name,
            words: typed,
        });
    }

    if (own !== undefined) {
        return __(
            'The theme brings no words in :language. Leave empty to use its :own: “:words”.',
            {
                language: language.name,
                own: own.language,
                words: own.words,
            },
        );
    }

    return words.languages.length > 1
        ? __('Empty shows nothing here.')
        : undefined;
}

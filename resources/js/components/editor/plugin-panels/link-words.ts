import type { WordRange } from './apply-change';

/** A word: letters and digits, with the marks that stand inside one. */
const WORD = /[\p{L}\p{N}]+(?:['’-][\p{L}\p{N}]+)*/gu;

/** The most characters a link's words may run to, as a suggested phrase's do. */
const MOST = 200;

/** Every word of the sentence, by position. */
function wordsOf(sentence: string): WordRange[] {
    return [...sentence.matchAll(WORD)].map((match) => ({
        start: match.index,
        end: match.index + match[0].length,
    }));
}

/** Where the phrase stands in the sentence as whole words; null unless it is there once. */
export function startingWords(
    sentence: string,
    phrase: string,
): WordRange | null {
    const folded = sentence.toLocaleLowerCase('en-US');
    const wanted = phrase.toLocaleLowerCase('en-US');

    // A letter that changes length in lower case would shift every position: such a link keeps its words.
    if (folded.length !== sentence.length || wanted === '') {
        return null;
    }

    const words = wordsOf(sentence);

    const found: WordRange[] = [];

    for (
        let at = folded.indexOf(wanted);
        at !== -1;
        at = folded.indexOf(wanted, at + 1)
    ) {
        const end = at + wanted.length;

        if (
            words.some((word) => word.start === at) &&
            words.some((word) => word.end === end)
        ) {
            found.push({ start: at, end });
        }
    }

    // Twice in one sentence, the plugin's count says which, not the words: such a link keeps them.
    return found.length === 1 ? found[0] : null;
}

/** How many words the range holds. */
export function countWords(sentence: string, range: WordRange): number {
    return wordsOf(sentence).filter(
        (word) => word.start >= range.start && word.end <= range.end,
    ).length;
}

/** One word more: the next, or once a comma or the end is reached, the one before; null when there is none. */
export function moreWords(
    sentence: string,
    range: WordRange,
): WordRange | null {
    const words = wordsOf(sentence);
    const next = words.find((word) => word.start >= range.end);
    const before = words.findLast((word) => word.end <= range.start);
    // Only spaces between: a link never runs over a comma or a bracket.
    const near = (from: number, to: number) =>
        /^\s+$/.test(sentence.slice(from, to));

    const wider =
        next !== undefined && near(range.end, next.start)
            ? { start: range.start, end: next.end }
            : before !== undefined && near(before.end, range.start)
              ? { start: before.start, end: range.end }
              : null;

    return wider !== null && wider.end - wider.start <= MOST ? wider : null;
}

/** One word fewer, from the end; null when only one is left. */
export function fewerWords(
    sentence: string,
    range: WordRange,
): WordRange | null {
    const held = wordsOf(sentence).filter(
        (word) => word.start >= range.start && word.end <= range.end,
    );

    return held.length < 2
        ? null
        : { start: range.start, end: held[held.length - 2].end };
}

/** A few words either side of the link, for the person to see where it is. */
export function around(
    sentence: string,
    range: WordRange,
): { before: string; words: string; after: string } {
    const words = wordsOf(sentence);
    const left = words.filter((word) => word.end <= range.start).slice(-4)[0];
    const right = words
        .filter((word) => word.start >= range.end)
        .slice(0, 4)
        .at(-1);
    const from = left?.start ?? 0;
    const to = right?.end ?? sentence.length;

    return {
        before: `${from > 0 ? '…' : ''}${sentence.slice(from, range.start)}`,
        words: sentence.slice(range.start, range.end),
        after: `${sentence.slice(range.end, to)}${to < sentence.length ? '…' : ''}`,
    };
}

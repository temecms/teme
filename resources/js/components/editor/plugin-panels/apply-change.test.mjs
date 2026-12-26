/**
 * Tests for applyLink (issues #536–#539). Run with:
 *   node --import ./tests/Fixtures/editor-hooks.mjs resources/js/components/editor/plugin-panels/apply-change.test.mjs
 */
import { Editor } from '@tiptap/core';
import { Link } from '@tiptap/extension-link';
import { StarterKit } from '@tiptap/starter-kit';
import {
    addLinks,
    addLinksUndoable,
    applyLink,
    placeOfPhrase,
    placeOfWords,
} from './apply-change.ts';
import {
    countWords,
    fewerWords,
    moreWords,
    startingWords,
} from './link-words.ts';

const itemId = '01kitemaaaaaaaaaaaaaaaaaaa';

function editorWith(content) {
    return new Editor({
        extensions: [
            StarterKit.configure({ link: false }),
            Link.configure({
                openOnClick: false,
                // Teme stores internal links as teme:content/{id} (rule 9).
                isAllowedUri: () => true,
                protocols: ['http', 'https', 'mailto', 'teme'],
            }),
        ],
        content: { type: 'doc', content },
    });
}

function linkedText(editor) {
    const parts = [];

    editor.state.doc.descendants((node) => {
        if (node.isText && node.marks.some((m) => m.type.name === 'link')) {
            parts.push(node.text ?? '');
        }

        return true;
    });

    return parts.join('');
}

let failed = 0;

function check(name, ok) {
    if (ok) {
        console.log(`ok - ${name}`);
    } else {
        failed += 1;
        console.error(`not ok - ${name}`);
    }
}

// #536: skip matches inside a code block
{
    const skip = editorWith([
        {
            type: 'paragraph',
            content: [{ type: 'text', text: 'See roses outside.' }],
        },
        {
            type: 'codeBlock',
            content: [{ type: 'text', text: 'const roses = true;' }],
        },
    ]);
    check(
        '#536 skips the match inside a code block',
        applyLink(skip, 'roses', itemId, 2) === 'fewer',
    );
    skip.destroy();

    const prose = editorWith([
        {
            type: 'paragraph',
            content: [{ type: 'text', text: 'See roses outside.' }],
        },
        {
            type: 'codeBlock',
            content: [{ type: 'text', text: 'const roses = true;' }],
        },
    ]);
    check(
        '#536 still links the prose match',
        applyLink(prose, 'roses', itemId, 1) === 'linked' &&
            linkedText(prose) === 'roses',
    );
    prose.destroy();
}

// #537: whole words only — "cat" inside "category" must not count
{
    const editor = editorWith([
        {
            type: 'paragraph',
            content: [
                { type: 'text', text: 'A category of cat food for the cat.' },
            ],
        },
    ]);
    const linked = applyLink(editor, 'cat', itemId, 1);
    check(
        '#537 links the first whole word cat',
        linked === 'linked' && linkedText(editor) === 'cat',
    );
    // After linking the first "cat" (in "cat food"), the document still has "category" intact.
    check('#537 left category unlinked', editor.getText().includes('category'));
    // Occurrence 2 is the second whole-word "cat", not a third from inside category.
    const second = editorWith([
        {
            type: 'paragraph',
            content: [
                { type: 'text', text: 'A category of cat food for the cat.' },
            ],
        },
    ]);
    check(
        '#537 second occurrence is the last cat',
        applyLink(second, 'cat', itemId, 2) === 'linked' &&
            second
                .getJSON()
                .content[0].content.filter((n) =>
                    n.marks?.some((m) => m.type === 'link'),
                ).length === 1,
    );
    // A third whole-word match does not exist (category does not count).
    check(
        '#537 no third whole-word match',
        applyLink(second, 'cat', itemId, 3) === 'fewer',
    );
    editor.destroy();
    second.destroy();
}

// #538: phrase split by formatting — documented limit (PHP LinkSuggester matches one run at a time)
{
    const editor = editorWith([
        {
            type: 'paragraph',
            content: [
                { type: 'text', text: 'natural ' },
                { type: 'text', text: 'antacids', marks: [{ type: 'bold' }] },
            ],
        },
    ]);
    check(
        '#538 cannot match a phrase split by formatting (documented limit)',
        applyLink(editor, 'natural antacids', itemId, 1) === 'missing',
    );
    editor.destroy();
}

// #539: Turkish İ — fold must map positions back to the original characters
{
    const editor = editorWith([
        {
            type: 'paragraph',
            content: [{ type: 'text', text: 'İstanbul and more' }],
        },
    ]);
    check(
        '#539 links İstanbul without shifting characters',
        applyLink(editor, 'İstanbul', itemId, 1) === 'linked' &&
            linkedText(editor) === 'İstanbul',
    );
    editor.destroy();
}

// #1144: say why nothing changed — phrase missing vs. fewer matches than asked
{
    const editor = editorWith([
        {
            type: 'paragraph',
            content: [{ type: 'text', text: 'One car here, and a carpet.' }],
        },
    ]);
    check(
        '#1144 a match past the last whole-word match is "fewer"',
        applyLink(editor, 'car', itemId, 2) === 'fewer',
    );
    check(
        '#1144 a phrase that is not there is "missing"',
        applyLink(editor, 'bicycle', itemId, 1) === 'missing',
    );
    check(
        '#1144 a phrase found only inside a longer word is "missing"',
        applyLink(editor, 'pet', itemId, 1) === 'missing',
    );
    check('#1144 nothing was linked', linkedText(editor) === '');
    editor.destroy();
}

// #540: with its sentence, a match that unsaved typing moved is still the one linked
{
    const moved = (...texts) =>
        editorWith(
            texts.map((text) => ({
                type: 'paragraph',
                content: [{ type: 'text', text }],
            })),
        );
    const linkedIn = (editor) => {
        let where = null;

        editor.state.doc.descendants((node, _pos, parent) => {
            if (node.isText && node.marks.some((m) => m.type.name === 'link')) {
                where = parent.textContent;
            }
        });

        return where;
    };
    const sentence = 'Feed your roses in spring.';

    const shifted = moved('New roses here.', `First. ${sentence} Last.`);
    check(
        '#540 links the match in its sentence after an earlier match was typed',
        applyLink(shifted, 'roses', itemId, 1, sentence) === 'linked' &&
            linkedIn(shifted) === `First. ${sentence} Last.`,
    );
    shifted.destroy();

    const gone = moved('Prune your roses in winter.');
    check(
        '#540 changes nothing when the sentence is gone',
        applyLink(gone, 'roses', itemId, 1, sentence) === 'moved' &&
            linkedIn(gone) === null,
    );
    gone.destroy();

    const twice = moved('Roses love roses.');
    check(
        '#540 the count still picks between two matches in one sentence',
        applyLink(twice, 'roses', itemId, 2, 'Roses love roses.') ===
            'linked' && linkedText(twice) === 'roses',
    );
    twice.destroy();

    const formatted = editorWith([
        {
            type: 'paragraph',
            content: [
                { type: 'text', text: 'Feed ' },
                { type: 'text', text: 'your', marks: [{ type: 'bold' }] },
                { type: 'hardBreak' },
                { type: 'text', text: 'roses in spring.' },
            ],
        },
    ]);
    check(
        '#540 reads the sentence across bold words and line breaks',
        applyLink(formatted, 'roses', itemId, 1, sentence) === 'linked',
    );
    formatted.destroy();
}

// #1157 and #1188: several links at once, and words the person chose
{
    const paragraph = (text) => ({
        type: 'paragraph',
        content: [{ type: 'text', text }],
    });
    const links = (editor) => {
        const found = [];

        editor.state.doc.descendants((node) => {
            if (node.isText && node.marks.some((m) => m.type.name === 'link')) {
                found.push(node.text);
            }
        });

        return found.join('|');
    };

    const editor = editorWith([
        paragraph('Roses first. Then feeding roses in spring.'),
        paragraph('And roses last.'),
    ]);
    let changes = 0;
    editor.on('transaction', ({ transaction }) => {
        changes += transaction.docChanged ? 1 : 0;
    });
    const skipped = addLinks(editor, [
        { place: placeOfPhrase(editor, 'roses', 3), itemId },
        { place: placeOfPhrase(editor, 'roses', 1), itemId },
        { place: placeOfPhrase(editor, 'feeding roses', 1), itemId },
        { place: placeOfPhrase(editor, 'roses', 2), itemId },
    ]);
    check(
        '#1157 links each where it was counted, and leaves out one inside another',
        links(editor) === 'Roses|feeding roses|roses' && skipped.join() === '3',
    );
    // The history needs a page, so a browser test undoes it (PluginPanelTest).
    check('#1157 makes them all in one change', changes === 1);
    editor.destroy();

    const sentence = 'Then feeding roses in spring.';
    const start = startingWords(sentence, 'feeding roses');
    const more = moreWords(sentence, start);
    const all = moreWords(sentence, moreWords(sentence, more));
    check(
        '#1188 adds the next word, then the one before, and stops at the ends',
        sentence.slice(more.start, more.end) === 'feeding roses in' &&
            sentence.slice(all.start, all.end) ===
                'Then feeding roses in spring' &&
            moreWords(sentence, all) === null &&
            countWords(sentence, all) === 5,
    );
    const fewer = fewerWords(sentence, start);
    check(
        '#1188 takes the last word off, and keeps one',
        sentence.slice(fewer.start, fewer.end) === 'feeding' &&
            fewerWords(sentence, fewer) === null,
    );
    check(
        '#1188 never runs over a comma',
        moreWords('Prune, feed, wait.', { start: 7, end: 11 }) === null,
    );
    check(
        '#1188 leaves the words alone when the phrase is there twice',
        startingWords('Roses love roses.', 'roses') === null,
    );

    const fresh = editorWith([
        paragraph('Roses first. Then feeding roses in spring.'),
    ]);
    addLinks(fresh, [{ place: placeOfWords(fresh, sentence, more), itemId }]);
    check('#1188 links the words chosen', links(fresh) === 'feeding roses in');
    check(
        '#1188 has no place once those words are linked, or the sentence is gone',
        placeOfWords(fresh, sentence, start) === 'moved' &&
            placeOfWords(fresh, 'Not here at all.', start) === 'moved',
    );
    fresh.destroy();
}

{
    const phrase = (editor, words) => placeOfPhrase(editor, words, 1, null);
    const typed = editorWith([
        {
            type: 'paragraph',
            content: [{ type: 'text', text: 'Feed the roses in spring.' }],
        },
    ]);
    const { undo } = addLinksUndoable(typed, [
        { place: phrase(typed, 'roses'), itemId },
    ]);
    typed.view.dispatch(typed.state.tr.insertText('Always. ', 1));
    typed.view.dispatch(
        typed.state.tr.insertText(' More.', typed.state.doc.content.size - 1),
    );
    undo();
    check(
        '#1531 takes the link out and leaves what was written since',
        linkedText(typed) === '' &&
            typed.getText() === 'Always. Feed the roses in spring. More.',
    );
    typed.destroy();

    const still = editorWith([
        {
            type: 'paragraph',
            content: [{ type: 'text', text: 'Feed the roses in spring.' }],
        },
    ]);
    const back = addLinksUndoable(still, [
        { place: phrase(still, 'roses'), itemId },
    ]);
    back.undo();
    check('#1531 undoes the link straight away', linkedText(still) === '');
    still.destroy();
}

if (failed > 0) {
    console.error(`${failed} failed`);
    process.exit(1);
}

console.log('All apply-change tests passed.');

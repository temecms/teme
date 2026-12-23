// Plain ESM, as a built plugin script is: one suggestion, applied as one change, and a full screen.
import { createElement as h, Fragment, useState } from 'react';
import { Button, FullScreen, Textarea, usePluginPage } from '@teme/kit';

export default function ImprovePane({ editor }) {
    const { props } = usePluginPage();
    const [applied, setApplied] = useState(false);
    const [rewriting, setRewriting] = useState(false);
    const [text, setText] = useState(props.suggestion.to);
    const apply = (words) => setApplied(editor.replace(props.suggestion.from, words));

    return h(
        'div',
        { 'data-test': 'drafter-pane', className: 'grid gap-3' },
        h('p', { 'data-test': 'drafter-title' }, 'About: ' + editor.title()),
        h('p', null, props.suggestion.to),
        applied
            ? h(Button, { variant: 'neutral', 'data-test': 'drafter-undo', onClick: () => { editor.undo(); setApplied(false); } }, 'Undo')
            : h(Fragment, null,
                h(Button, { 'data-test': 'drafter-apply', onClick: () => apply(props.suggestion.to) }, 'Apply'),
                h(Button, { variant: 'neutral', 'data-test': 'drafter-rewrite', onClick: () => setRewriting(true) }, 'Rewrite side by side')),
        h(FullScreen, {
            open: rewriting,
            onClose: () => setRewriting(false),
            title: 'Rewrite side by side',
            plugin: 'Drafter',
            action: 'Replace the paragraph',
            onAction: () => { apply(text); setRewriting(false); },
            unapplied: text !== props.suggestion.to,
        }, h(Textarea, { 'data-test': 'drafter-text', 'aria-label': 'New words', value: text, onChange: (event) => setText(event.target.value) })),
    );
}

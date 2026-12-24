// Plain ESM, as a built plugin script is: it says what it was given, and runs one action.
import { createElement as h, useState } from 'react';
import { Button, usePluginPage } from '@teme/kit';

export default function Part({ list, media, screen }) {
    const { props, act } = usePluginPage();
    const [said, setSaid] = useState('');

    return h(
        'div',
        { 'data-test': 'decorator-' + props.page, className: 'grid justify-items-start gap-2' },
        h('p', null, 'Drawn by the plugin: ' + [props.page, list, media?.title, screen].filter(Boolean).join(', ')),
        h(Button, { variant: 'neutral', size: 'sm', 'data-test': 'decorator-act', onClick: () => void act('press').then((answer) => setSaid(answer.data.about)) }, 'Press'),
        h('p', { role: 'status' }, said),
    );
}

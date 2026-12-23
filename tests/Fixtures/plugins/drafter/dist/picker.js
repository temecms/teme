import { createElement as h } from 'react';
import { Button, usePluginPage } from '@teme/kit';

export default function Photos({ choose }) {
    const { act } = usePluginPage();
    const bring = async () => {
        const answer = await act('bring', { photo: 'ferry' });

        if (answer.accepted) {
            await choose(answer.data.mediaId);
        }
    };

    return h('div', { 'data-test': 'drafter-photos' }, h(Button, { 'data-test': 'drafter-bring', onClick: bring }, 'Ferry crossing at dawn'));
}

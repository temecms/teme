// The browser test's fixture page (plain ESM, as a built plugin script is). It draws
// with the admin's React and kit by name, and runs one action from the page.
import { createElement as h, useState } from 'react';
import { Button, usePluginPage } from '@teme/kit';

export default function JobsPage() {
    const { props, act } = usePluginPage();
    const [answer, setAnswer] = useState('');

    const run = async () => {
        const result = await act('ping', { id: 7 });

        setAnswer(result.accepted ? 'Accepted' : result.reason);
    };

    return h(
        'div',
        { 'data-test': 'adminpage-jobs' },
        h('p', { 'data-test': 'adminpage-count' }, "Jobs waiting: " + String(props.count)),
        h(Button, { onClick: run, 'data-test': 'adminpage-run' }, 'Run it'),
        h('p', { 'data-test': 'adminpage-answer' }, answer),
    );
}

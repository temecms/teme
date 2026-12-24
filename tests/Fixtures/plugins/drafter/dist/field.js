import { createElement as h } from 'react';
import { Button, usePluginPage } from '@teme/kit';

export default function ShareSchedule({ id, value, onChange }) {
    const { props } = usePluginPage();
    const chosen = Array.isArray(value) ? value : [];

    return h('div', { id, role: 'group', 'aria-label': 'Share schedule', 'data-test': 'drafter-field' },
        props.networks.map((name) => h(Button, {
            key: name,
            size: 'sm',
            variant: 'neutral',
            'aria-pressed': chosen.includes(name),
            'data-test': 'drafter-' + name,
            onClick: () => onChange(chosen.includes(name) ? chosen.filter((each) => each !== name) : [...chosen, name]),
        }, name)));
}

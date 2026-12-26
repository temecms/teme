// A section's preview: drawn again from what is typed, at each change.
import { createElement as h } from 'react';

const ROUND = { square: 0, round: 8, pill: 999 };

export default function Sample({ values }) {
    return h(
        'p',
        {
            'data-test': 'stylist-sample',
            'data-values': JSON.stringify(values),
            style: {
                fontSize: Number(values.size) || 16,
                borderRadius: ROUND[values.corner] ?? 0,
                padding: '8px 16px',
                border: '1px solid currentColor',
            },
        },
        `${values.words || 'Your words here'} ${'★'.repeat(Number(values.stars ?? 0))}`,
    );
}

// A setting's own control (plain ESM, as a built plugin script is): five buttons.
import { createElement as h } from 'react';

export default function Stars({ id, describedBy, value, onChange }) {
    return h(
        'div',
        { id, role: 'group', 'aria-describedby': describedBy, 'data-test': 'stylist-stars' },
        [1, 2, 3, 4, 5].map((star) =>
            h(
                'button',
                {
                    key: star,
                    type: 'button',
                    'aria-pressed': Number(value) >= star,
                    'aria-label': String(star),
                    onClick: () => onChange(star),
                    style: { fontSize: 24, padding: 4 },
                },
                Number(value) >= star ? '★' : '☆',
            ),
        ),
    );
}

import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Combobox } from '@/components/ui/combobox';
import type { ComboboxOption } from '@/components/ui/combobox';
import { __ } from '@/lib/i18n';
import { shownTitle } from '@/lib/titles';
import { parents as contentParents } from '@/routes/content';

/** The page another sits under. */
export type ParentPage = { id: string; title: string };

type Choices = {
    choices: { id: string; title: string; address: string | null }[];
    more: boolean;
};

/** The value of the option for the top level, which is no page. */
const TOP = 'top';

/**
 * Under: the page a page sits beneath, chosen from those it may go under
 * (issue 57), found by typing. They are asked for once the person reaches for
 * the control, so a page opened to write costs nothing more.
 */
export function ParentPicker({
    id,
    content,
    value,
    onChange,
    disabled = false,
    size,
    describedBy,
    invalid,
}: {
    id: string;
    /** The item that goes under it. */
    content: string;
    /** Null at the top level. */
    value: ParentPage | null;
    onChange: (next: ParentPage | null) => void;
    disabled?: boolean;
    size?: 'md' | 'sm';
    describedBy?: string;
    invalid?: boolean;
}) {
    const { submit } = useHttp();
    const [wanted, setWanted] = useState(false);
    const [query, setQuery] = useState('');
    const [found, setFound] = useState<Choices | null>(null);
    const [loading, setLoading] = useState(true);
    const latest = useRef(0);

    useEffect(() => {
        if (!wanted) {
            return;
        }

        const asked = ++latest.current;
        setLoading(true);

        // Only the latest question's answer is kept.
        const timer = setTimeout(
            async () => {
                try {
                    const answer = (await submit(
                        contentParents(content, { query: { q: query } }),
                    )) as Choices;

                    if (asked === latest.current) {
                        setFound(answer);
                    }
                } finally {
                    if (asked === latest.current) {
                        setLoading(false);
                    }
                }
            },
            query === '' ? 0 : 200,
        );

        return () => clearTimeout(timer);
    }, [wanted, query, content, submit]);

    const top: ComboboxOption = {
        value: TOP,
        label: __('No page: the top level'),
    };
    const options: ComboboxOption[] = [
        ...(query.trim() === '' ? [top] : []),
        ...(found?.choices ?? []).map((choice) => ({
            value: choice.id,
            label: shownTitle(choice.title),
            description: choice.address ?? __('No address yet'),
        })),
    ];

    return (
        <div
            className="min-w-0"
            onPointerEnter={() => setWanted(true)}
            onFocusCapture={() => setWanted(true)}
        >
            <Combobox
                id={id}
                size={size}
                disabled={disabled}
                options={loading && found === null ? [] : options}
                value={
                    value === null
                        ? top
                        : { value: value.id, label: shownTitle(value.title) }
                }
                onValueChange={(next) => {
                    if (next === null) {
                        return;
                    }

                    onChange(
                        next.value === TOP
                            ? null
                            : { id: next.value, title: next.label },
                    );
                }}
                search={{ value: query, onChange: setQuery, loading }}
                placeholder={top.label}
                searchPlaceholder={__('Find a page')}
                footer={
                    found?.more === true
                        ? __('Type to find the others.')
                        : undefined
                }
                aria-describedby={describedBy}
                aria-invalid={invalid}
            />
        </div>
    );
}

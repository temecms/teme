import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Combobox, type ComboboxOption } from '@/components/ui/combobox';
import { __ } from '@/lib/i18n';
import { search as searchTerms } from '@/routes/terms';
import type { DesignField } from '@/types';

type Found = { id: string; slug: string; name: string; path: string };

/**
 * A theme's term or terms setting: the terms of the taxonomy it names, found
 * by typing and chosen on the shared Combobox, stored as slugs. A term's
 * setting holds one; a terms' setting holds a list in the order chosen.
 */
export function DesignTermField({
    id,
    field,
    value,
    onChange,
}: {
    id: string;
    field: DesignField;
    value: unknown;
    onChange: (value: unknown) => void;
}) {
    const { submit } = useHttp();
    const multiple = field.type === 'terms';
    const taxonomy = field.taxonomy ?? '';
    const chosen: string[] = multiple
        ? Array.isArray(value)
            ? (value as unknown[]).filter(
                  (slug): slug is string => typeof slug === 'string',
              )
            : []
        : typeof value === 'string' && value !== ''
          ? [value]
          : [];
    const [query, setQuery] = useState('');
    const [loading, setLoading] = useState(false);
    const [results, setResults] = useState<Found[]>([]);
    const [names, setNames] = useState<Record<string, string>>(
        field.names ?? {},
    );
    const latest = useRef(0);

    useEffect(() => {
        const asked = ++latest.current;

        if (query.trim() === '') {
            setResults([]);
            setLoading(false);

            return;
        }

        setLoading(true);

        const timer = setTimeout(async () => {
            try {
                const found = (await submit(
                    searchTerms({ query: { taxonomy, q: query } }),
                )) as Found[];

                if (asked === latest.current) {
                    setResults(found);
                    setNames((known) => ({
                        ...known,
                        ...Object.fromEntries(
                            found.map((term) => [term.slug, term.name]),
                        ),
                    }));
                }
            } finally {
                if (asked === latest.current) {
                    setLoading(false);
                }
            }
        }, 200);

        return () => clearTimeout(timer);
    }, [query, taxonomy, submit]);

    const options: ComboboxOption[] = results.map((term) => ({
        value: term.slug,
        label: term.name,
        description: term.path !== term.name ? term.path : undefined,
    }));

    return (
        <div data-test={`design-term-${field.key}`}>
            <Combobox
                id={id}
                multiple
                options={options}
                value={chosen.map((slug) => ({
                    value: slug,
                    label: names[slug] ?? slug,
                }))}
                onValueChange={(next) => {
                    const slugs = next.map((option) => option.value);

                    // A single term keeps the last one picked.
                    onChange(multiple ? slugs : (slugs.at(-1) ?? ''));
                }}
                search={{
                    value: query,
                    onChange: (next) => {
                        setQuery(next);
                        setLoading(next.trim() !== '');
                    },
                    loading,
                }}
                triggerLabel={field.label}
                placeholder={__('Find terms')}
                searchPlaceholder={__('Search terms')}
                removeLabel={(option) =>
                    __('Remove :name', { name: option.label })
                }
            />
        </div>
    );
}

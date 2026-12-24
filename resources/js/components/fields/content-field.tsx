import { useEffect, useRef, useState } from 'react';
import ItemChoicesController from '@/actions/App/Http/Admin/Contents/ItemChoicesController';
import { send } from '@/components/editor/editor-http';
import { useItemSearch } from '@/components/plugins/area/record-pickers';
import { Combobox } from '@/components/ui/combobox';
import type { ComboboxOption } from '@/components/ui/combobox';
import { formatDate } from '@/lib/dates';
import { __ } from '@/lib/i18n';

/**
 * One post or page, found by its title and kept as its ID (issue 1409), so
 * it stays right when its address or title changes. The one already chosen
 * is shown by its title, read once.
 */
export function ContentField({
    id,
    name,
    value,
    describedBy,
    disabled,
}: {
    id: string;
    name: string;
    value: string;
    describedBy?: string;
    disabled?: boolean;
}) {
    const [query, setQuery] = useState('');
    const [chosen, setChosen] = useState<ComboboxOption | null>(
        value === '' ? null : { value, label: __('Reading it…') },
    );
    const hidden = useRef<HTMLInputElement>(null);
    const first = useRef(true);
    const search = useItemSearch(query);

    useEffect(() => {
        if (value === '') {
            return;
        }

        let stale = false;

        void send(ItemChoicesController({ query: { id: value } }))
            .then((answer) => {
                const item = answer.body.item as
                    | { title: string }
                    | null
                    | undefined;

                if (!stale) {
                    setChosen((now) =>
                        now?.value === value
                            ? {
                                  value,
                                  label:
                                      item?.title ??
                                      __('An item that is no longer here'),
                              }
                            : now,
                    );
                }
            })
            .catch(() => undefined);

        return () => {
            stale = true;
        };
        // The value it opened with: a later choice brings its own title.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    // The card reads its form when a control says it changed; a hidden input never says so itself.
    useEffect(() => {
        if (first.current) {
            first.current = false;

            return;
        }

        hidden.current?.dispatchEvent(new Event('change', { bubbles: true }));
    }, [chosen?.value]);

    return (
        <div data-test="content-field">
            <Combobox
                id={id}
                options={search.items.map((item) => ({
                    value: item.id,
                    label: item.title,
                    description: `${item.kind} · ${formatDate(item.date)}`,
                    pill: item.status === 'published' ? undefined : __('Draft'),
                }))}
                value={chosen}
                onValueChange={setChosen}
                search={{
                    value: query,
                    onChange: setQuery,
                    loading: search.loading,
                }}
                searchingText={__('Searching posts and pages…')}
                highlight={query}
                placeholder={__('Choose a post or page')}
                searchPlaceholder={__('Find it by its title')}
                emptyText={
                    search.failed
                        ? __('The search didn’t work. Type again.')
                        : query.trim() === ''
                          ? __('Type part of its title.')
                          : __('Nothing has that title.')
                }
                aria-describedby={describedBy}
                disabled={disabled}
            />
            <input
                ref={hidden}
                type="hidden"
                name={name}
                value={chosen?.value ?? ''}
                disabled={disabled}
            />
        </div>
    );
}

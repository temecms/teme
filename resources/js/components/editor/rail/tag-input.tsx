import { http, useHttp } from '@inertiajs/react';
import { useId, useState } from 'react';
import TermController from '@/actions/App/Http/Admin/Taxonomy/TermController';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { StatusPill } from '@/components/ui/status-pill';
import { __ } from '@/lib/i18n';
import { search as searchTerms } from '@/routes/terms';
import type { ChosenTerm } from './taxonomy-panel';

/** The first message a refused request's answer carries, if it carries one. */
function serverMessage(error: unknown): string | null {
    const data = (error as { response?: { data?: unknown } }).response?.data;

    try {
        const body = (typeof data === 'string' ? JSON.parse(data) : data) as {
            message?: string;
            errors?: Record<string, string[]>;
        };

        return Object.values(body.errors ?? {})[0]?.[0] ?? body.message ?? null;
    } catch {
        return null;
    }
}

/**
 * A flat taxonomy in the rail (docs/architecture/design-system.md, 4.39):
 * its chosen terms as removable flat pills over "Add a tag and press Enter".
 * Enter or a comma takes the term of that name, or makes it for someone who may; pasting a comma-separated list takes each.
 */
export function TagInput({
    taxonomy,
    label,
    singular,
    segment,
    canCreate,
    value,
    onChange,
}: {
    taxonomy: string;
    /** The taxonomy's plural name: "Tags". */
    label: string;
    singular: string;
    segment: string;
    canCreate: boolean;
    value: ChosenTerm[];
    onChange: (next: ChosenTerm[]) => void;
}) {
    const id = useId();
    const { submit } = useHttp();
    const [typed, setTyped] = useState('');
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);

    // Takes each name in turn: the term of that name, or a new one for
    // someone who may make it. A name already chosen is skipped.
    const addNames = async (names: string[]) => {
        const wanted = names.map((name) => name.trim()).filter((n) => n !== '');
        const same = (one: string, other: string) =>
            one.trim().toLocaleLowerCase() === other.trim().toLocaleLowerCase();

        if (wanted.length === 0 || busy) {
            return;
        }

        setBusy(true);
        setProblem(null);

        let chosen = value;

        try {
            for (const name of wanted) {
                if (chosen.some((term) => same(term.name, name))) {
                    continue;
                }

                const found = (await submit(
                    searchTerms({ query: { taxonomy, q: name } }),
                )) as { id: string; name: string }[];
                const match = found.find((term) => same(term.name, name));

                if (match !== undefined) {
                    chosen = [...chosen, { ...match, taxonomy }];
                    onChange(chosen);

                    continue;
                }

                if (!canCreate) {
                    setProblem(
                        __('There is no :name “:typed”.', {
                            name: singular.toLowerCase(),
                            typed: name,
                        }),
                    );

                    return;
                }

                const response = await http.getClient().request({
                    method: 'post',
                    url: TermController.store(segment).url,
                    data: { name },
                    headers: { Accept: 'application/json' },
                });
                const term = JSON.parse(response.data) as {
                    id: string;
                    name: string;
                };

                chosen = [
                    ...chosen,
                    { id: term.id, name: term.name, taxonomy },
                ];
                onChange(chosen);
            }

            setTyped('');
        } catch (error) {
            setProblem(
                serverMessage(error) ??
                    __(
                        'Couldn’t add it. Check that the name isn’t already used.',
                    ),
            );
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="grid gap-2" data-test={`rail-terms-${taxonomy}`}>
            <Label htmlFor={id} className="sr-only">
                {label}
            </Label>
            {value.length > 0 && (
                <div className="flex flex-wrap gap-2">
                    {value.map((term) => (
                        <StatusPill
                            key={term.id}
                            tone="neutral"
                            flat
                            onRemove={() =>
                                onChange(
                                    value.filter(
                                        (other) => other.id !== term.id,
                                    ),
                                )
                            }
                            removeLabel={__('Remove the :name :term', {
                                name: singular.toLowerCase(),
                                term: term.name,
                            })}
                        >
                            {term.name}
                        </StatusPill>
                    ))}
                </div>
            )}
            <Input
                id={id}
                value={typed}
                autoComplete="off"
                // Not disabled: a browser takes the cursor out of a disabled field (issue 1533).
                readOnly={busy}
                aria-busy={busy || undefined}
                placeholder={__('Add a :name and press Enter', {
                    name: singular.toLowerCase(),
                })}
                aria-invalid={problem !== null ? true : undefined}
                aria-describedby={
                    problem !== null ? `${id}-problem` : undefined
                }
                onChange={(event) => {
                    setTyped(event.target.value);
                    setProblem(null);
                }}
                onKeyDown={(event) => {
                    event.stopPropagation();

                    // A comma ends a tag as Enter does.
                    if (event.key === 'Enter' || event.key === ',') {
                        event.preventDefault();
                        void addNames([typed]);
                    }
                }}
                onPaste={(event) => {
                    const text = event.clipboardData.getData('text');

                    // "a, b, c" is three tags; a single name pastes as text.
                    // What was selected is replaced by the paste, as in any field.
                    if (/[,\n]/.test(text)) {
                        const input = event.currentTarget;
                        const before = typed.slice(
                            0,
                            input.selectionStart ?? typed.length,
                        );
                        const after = typed.slice(
                            input.selectionEnd ?? typed.length,
                        );

                        event.preventDefault();
                        void addNames((before + text + after).split(/[,\n]/));
                    }
                }}
                className="h-8"
            />
            {problem !== null && (
                <p
                    id={`${id}-problem`}
                    role="alert"
                    className="text-small text-danger-ink"
                >
                    {problem}
                </p>
            )}
        </div>
    );
}

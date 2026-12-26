import { Link, router } from '@inertiajs/react';
import { Pin, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { __ } from '@/lib/i18n';
import { savePreferences } from '@/lib/preferences';
import type { Preferences, SavedView } from '@/types/preferences';

/** The most a list keeps, as the server holds it (PreferenceDefinition::MAX_VIEWS). */
const MOST = 20;

/** The filters of a list's address that a saved view keeps: not its order, nor the All tab it opens on anyway. */
export function viewFilters(
    filters: Record<string, string | undefined>,
): Record<string, string> {
    return Object.fromEntries(
        Object.entries(filters).filter(
            (entry): entry is [string, string] =>
                entry[1] !== undefined &&
                entry[1] !== '' &&
                !['sort', 'direction'].includes(entry[0]) &&
                !(entry[0] === 'tab' && entry[1] === 'all') &&
                !(entry[0] === 'in' && filters.search === undefined),
        ),
    );
}

const same = (a: Record<string, string>, b: Record<string, string>) =>
    Object.keys(a).length === Object.keys(b).length &&
    Object.entries(a).every(([key, value]) => b[key] === value);

/**
 * A person's own named filters over a list (issue 1375): a press opens one,
 * its cross removes it with an Undo, and filters that aren't saved yet offer
 * to be. Nothing shows while there is neither.
 */
export function SavedViews({
    list,
    views,
    filters,
    narrowed,
    suggestion,
    href,
}: {
    /** The type's key, as the preference names it. */
    list: string;
    views: SavedView[];
    /** The filters in force. */
    filters: Record<string, string | undefined>;
    /** Whether anything but the tab narrows the list. */
    narrowed: boolean;
    /** The name offered for the filters in force. */
    suggestion: string;
    /** The list's address with a view's filters. */
    href: (filters: Record<string, string>) => string;
}) {
    const [naming, setNaming] = useState(false);
    const [name, setName] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    // The views as last saved, for an Undo pressed after another was added (issue 1691).
    const latest = useRef(views);

    useEffect(() => {
        latest.current = views;
    }, [views]);

    const now = viewFilters(filters);
    const canSave =
        narrowed &&
        filters.tab !== 'trash' &&
        views.length < MOST &&
        !views.some((view) => same(view.filters, now));

    if (views.length === 0 && !canSave) {
        return null;
    }

    const keep = async (next: SavedView[]) => {
        const key: `lists.${string}.saved_views` = `lists.${list}.saved_views`;
        const values: Partial<Preferences> = {};
        values[key] = next;
        const saved = await savePreferences(values);

        if (saved) {
            latest.current = next;
            router.reload({ only: ['preferences'] });
        }

        return saved;
    };

    // The view removed goes back where it was, beside whatever was saved since.
    const putBack = async (view: SavedView) => {
        const now = latest.current;
        const taken = now.some(
            (each) => each.name.toLowerCase() === view.name.toLowerCase(),
        );

        if (taken) {
            toast.error(__('You have a view with that name already.'));

            return;
        }

        if (!(await keep(now.toSpliced(views.indexOf(view), 0, view)))) {
            toast.error(__('Couldn’t save. Try again in a moment.'));
        }
    };

    const remove = async (view: SavedView) => {
        if (!(await keep(views.filter((each) => each !== view)))) {
            toast.error(__('Couldn’t save. Try again in a moment.'));

            return;
        }

        toast.success(__('Removed the view “:name”.', { name: view.name }), {
            action: { label: __('Undo'), onClick: () => void putBack(view) },
        });
    };

    const save = async () => {
        const chosen = name.trim();

        if (chosen === '') {
            setError(__('Give it a name.'));

            return;
        }

        if (
            views.some(
                (view) => view.name.toLowerCase() === chosen.toLowerCase(),
            )
        ) {
            setError(__('You have a view with that name already.'));

            return;
        }

        setSaving(true);
        const saved = await keep([...views, { name: chosen, filters: now }]);
        setSaving(false);

        if (saved) {
            setNaming(false);
            toast.success(__('Saved “:name”.', { name: chosen }));
        } else {
            setError(__('Couldn’t save. Try again in a moment.'));
        }
    };

    return (
        <section
            aria-label={__('Saved views')}
            data-test="saved-views"
            className="flex flex-wrap items-center gap-2"
        >
            {views.length > 0 && (
                <span className="text-small text-ink-3">
                    {__('Saved views')}
                </span>
            )}
            {views.map((view) => {
                const current = same(view.filters, now);

                return (
                    <span
                        key={view.name}
                        data-current={current || undefined}
                        className="bg-surface-3 data-[current]:bg-accent-soft data-[current]:text-on-accent-soft inline-flex items-center rounded-full ps-1 pe-1"
                    >
                        <Button asChild variant="ghost" size="xs">
                            <Link
                                href={href(view.filters)}
                                aria-current={current ? 'true' : undefined}
                            >
                                {view.name}
                            </Link>
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-xs"
                            aria-label={__('Remove the view :name', {
                                name: view.name,
                            })}
                            onClick={() => void remove(view)}
                        >
                            <X aria-hidden="true" />
                        </Button>
                    </span>
                );
            })}
            {canSave && (
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    data-test="save-view"
                    onClick={() => {
                        setName(suggestion.slice(0, 60));
                        setError(null);
                        setNaming(true);
                    }}
                >
                    <Pin aria-hidden="true" />
                    {__('Save these filters')}
                </Button>
            )}
            <Dialog open={naming} onOpenChange={setNaming}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{__('Save these filters')}</DialogTitle>
                        <DialogDescription>
                            {__('It shows above this list, for you only.')}
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        noValidate
                        className="grid gap-2"
                        onSubmit={(event) => {
                            event.preventDefault();
                            void save();
                        }}
                    >
                        <Label htmlFor="view-name">{__('Name')}</Label>
                        <Input
                            id="view-name"
                            value={name}
                            maxLength={60}
                            aria-describedby="view-name-error"
                            aria-invalid={error !== null || undefined}
                            onChange={(event) => setName(event.target.value)}
                        />
                        <InputError
                            id="view-name-error"
                            message={error ?? undefined}
                        />
                        <DialogFooter className="pt-2">
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    {__('Cancel')}
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant="primary"
                                disabled={saving}
                            >
                                {__('Save')}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </section>
    );
}

import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Copy, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ListPage } from '@/components/patterns/list-page';
import { PageParts } from '@/components/plugins/area/page-parts';
import { PhoneFrame } from '@/components/plugins/phone-frame';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Panel } from '@/components/ui/panel';
import { ScrollArea } from '@/components/ui/scroll-area';
import { Segmented, SegmentedItem } from '@/components/ui/segmented';
import { Textarea } from '@/components/ui/textarea';
import { copyText } from '@/lib/clipboard';
import { useSectionCrumb } from '@/lib/crumbs';
import { __ } from '@/lib/i18n';
import { canDraw, pairAt, triedSorts, tryParts } from '@/lib/try-parts';
import type { Tried, TriedKind } from '@/lib/try-parts';
import { cn } from '@/lib/utils';
import { index as pluginsIndex } from '@/routes/plugins';

/** On a phone, one of the three at a time. */
type View = 'build' | 'see' | 'code';

/** The page a developer starts from: something of most kinds. */
const START: TriedKind[] = ['text', 'bars', 'values', 'copy'];

function fresh(kind: TriedKind, id: number): Tried {
    return {
        id,
        kind,
        values: Object.fromEntries(
            triedSorts()[kind].fields.map((field) => [field.key, field.start]),
        ),
    };
}

/**
 * Plugins › Try the parts (issue 1789), on development sites only: a page put
 * together from the ready-made parts, drawn by the same code as a plugin's
 * page, and the PHP that returns it. Nothing here is saved or sent.
 */
export default function TryParts() {
    const title = __('Try the parts');
    const sorts = triedSorts();
    const [list, setList] = useState<Tried[]>(() => START.map(fresh));
    const [next, setNext] = useState(START.length);
    const [beside, setBeside] = useState(true);
    const [width, setWidth] = useState<'phone' | 'computer'>('computer');
    const [view, setView] = useState<View>('build');
    const { parts, code } = tryParts(list, beside);
    const here = usePage().url;

    setLayoutProps({
        breadcrumbs: [
            useSectionCrumb('manage'),
            { title: __('Plugins'), href: pluginsIndex() },
            // Its own address: a live site has none for it, so none is generated.
            { title, href: here },
        ],
    });

    const add = (kind: TriedKind) => {
        setList([...list, fresh(kind, next)]);
        setNext(next + 1);
        toast.success(__(':part added.', { part: sorts[kind].name }));
    };
    const move = (at: number, by: -1 | 1) => {
        const moved = [...list];
        [moved[at], moved[at + by]] = [moved[at + by], moved[at]];
        setList(moved);
    };
    const write = (id: number, key: string, value: string) =>
        setList(
            list.map((one) =>
                one.id === id
                    ? { ...one, values: { ...one.values, [key]: value } }
                    : one,
            ),
        );
    const shows = (one: View) => cn('min-w-0', view !== one && 'max-md:hidden');

    const page = (
        <PageParts
            parts={parts}
            code=""
            page=""
            block={() => null}
            onPress={(button) =>
                toast.success(
                    __('Your plugin would be told: :label', {
                        label: button.label,
                    }),
                )
            }
        />
    );

    return (
        <ListPage
            title={title}
            description={__(
                'Put a page together from the parts Teme draws, see it at each width, and copy the code. Nothing here changes your site.',
            )}
        >
            <Head title={title} />

            <Segmented
                aria-label={__('What to show')}
                className="md:hidden"
                value={view}
                onValueChange={(value) => setView(value as View)}
            >
                <SegmentedItem value="build">{__('Build')}</SegmentedItem>
                <SegmentedItem value="see">{__('See')}</SegmentedItem>
                <SegmentedItem value="code">{__('Code')}</SegmentedItem>
            </Segmented>

            <div className="grid items-start gap-6 lg:grid-cols-3">
                <section
                    aria-label={__('Your page')}
                    className={cn('grid gap-4', shows('build'))}
                >
                    <h2 className="text-lead font-semibold">
                        {__('Add a part')}
                    </h2>
                    <ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                        {(Object.keys(sorts) as TriedKind[]).map((kind) => (
                            <li key={kind}>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="h-full w-full items-start justify-start py-2 text-start whitespace-normal"
                                    data-test={`try-add-${kind}`}
                                    onClick={() => add(kind)}
                                >
                                    <Plus aria-hidden="true" className="mt-1" />
                                    <span className="grid">
                                        {sorts[kind].name}
                                        <span className="text-small text-ink-3 font-normal">
                                            {sorts[kind].hint}
                                        </span>
                                    </span>
                                </Button>
                            </li>
                        ))}
                    </ul>

                    <h2 className="text-lead font-semibold">
                        {__('Your page')}
                    </h2>
                    {list.length === 0 && (
                        <p className="text-body text-ink-2">
                            {__('Nothing on it yet. Add a part above.')}
                        </p>
                    )}
                    {pairAt(list) !== -1 && (
                        <div className="flex min-h-11 items-center gap-3">
                            <Checkbox
                                id="try-beside"
                                checked={beside}
                                onCheckedChange={(on) => setBeside(on === true)}
                            />
                            <Label htmlFor="try-beside">
                                {__('Bars and values side by side')}
                            </Label>
                        </div>
                    )}
                    <ol className="grid gap-3" data-test="try-list">
                        {list.map((one, at) => (
                            <li key={one.id} data-test={`try-${one.kind}`}>
                                <Panel className="grid gap-3 p-4">
                                    <div className="flex items-center gap-1">
                                        <h3 className="text-body min-w-0 flex-1 font-semibold">
                                            {sorts[one.kind].name}
                                        </h3>
                                        {(
                                            [
                                                [
                                                    -1,
                                                    ArrowUp,
                                                    __('Move :part up', {
                                                        part: sorts[one.kind]
                                                            .name,
                                                    }),
                                                    at === 0,
                                                ],
                                                [
                                                    1,
                                                    ArrowDown,
                                                    __('Move :part down', {
                                                        part: sorts[one.kind]
                                                            .name,
                                                    }),
                                                    at === list.length - 1,
                                                ],
                                            ] as const
                                        ).map(([by, Icon, label, end]) => (
                                            <Button
                                                key={by}
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={label}
                                                aria-disabled={end || undefined}
                                                className="aria-disabled:opacity-55"
                                                onClick={() =>
                                                    !end && move(at, by)
                                                }
                                            >
                                                <Icon aria-hidden="true" />
                                            </Button>
                                        ))}
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={__('Remove :part', {
                                                part: sorts[one.kind].name,
                                            })}
                                            onClick={() =>
                                                setList(
                                                    list.filter(
                                                        (other) =>
                                                            other.id !== one.id,
                                                    ),
                                                )
                                            }
                                        >
                                            <X aria-hidden="true" />
                                        </Button>
                                    </div>
                                    {sorts[one.kind].fields.map((field) => {
                                        const id = `try-${one.id}-${field.key}`;
                                        const Control = field.lines
                                            ? Textarea
                                            : Input;

                                        return (
                                            <Field
                                                key={field.key}
                                                htmlFor={id}
                                                label={field.label}
                                                error={
                                                    field.lines && !canDraw(one)
                                                        ? __(
                                                              'Write at least one line. Until then it is left out.',
                                                          )
                                                        : undefined
                                                }
                                            >
                                                <Control
                                                    id={id}
                                                    value={
                                                        one.values[field.key]
                                                    }
                                                    onChange={(event) =>
                                                        write(
                                                            one.id,
                                                            field.key,
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                            </Field>
                                        );
                                    })}
                                </Panel>
                            </li>
                        ))}
                    </ol>
                </section>

                <div className="grid min-w-0 gap-6 lg:col-span-2">
                    <section
                        aria-label={__('How Teme draws it')}
                        className={cn('grid gap-3', shows('see'))}
                    >
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h2 className="text-lead font-semibold">
                                {__('How Teme draws it')}
                            </h2>
                            <Segmented
                                aria-label={__('Width')}
                                className="max-md:hidden"
                                value={width}
                                onValueChange={(value) =>
                                    setWidth(value as typeof width)
                                }
                            >
                                <SegmentedItem value="phone">
                                    {__('Phone')}
                                </SegmentedItem>
                                <SegmentedItem value="computer">
                                    {__('Computer')}
                                </SegmentedItem>
                            </Segmented>
                        </div>
                        <div
                            className="bg-surface-2 min-w-0 rounded-lg p-4"
                            data-test="try-stage"
                        >
                            {width === 'phone' ? (
                                <PhoneFrame title={__('Your page on a phone')}>
                                    <div className="bg-surface-2 p-1">
                                        {page}
                                    </div>
                                </PhoneFrame>
                            ) : (
                                page
                            )}
                        </div>
                    </section>
                    <section
                        aria-label={__('The code')}
                        className={cn('grid gap-3', shows('code'))}
                    >
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h2 className="text-lead font-semibold">
                                {__('The code')}
                            </h2>
                            <Button
                                type="button"
                                variant="neutral"
                                data-test="try-copy"
                                onClick={() =>
                                    void copyText(code).then(
                                        () => toast.success(__('Copied.')),
                                        () =>
                                            toast.error(
                                                __(
                                                    'The browser didn’t copy it. Select it and copy it yourself.',
                                                ),
                                            ),
                                    )
                                }
                            >
                                <Copy aria-hidden="true" />
                                {__('Copy')}
                            </Button>
                        </div>
                        <p className="text-small text-ink-2">
                            {__(
                                'For your plugin’s parts(). The page needs "parts": "plugin" in teme-plugin.json.',
                            )}
                        </p>
                        <ScrollArea
                            axis="x"
                            label={__('The PHP of your page')}
                            className="bg-surface-2 rounded-lg"
                        >
                            <pre className="text-small text-ink w-max p-4 font-mono">
                                <code data-test="try-code">{code}</code>
                            </pre>
                        </ScrollArea>
                    </section>
                </div>
            </div>
        </ListPage>
    );
}

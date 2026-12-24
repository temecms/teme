import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/i18n';
import { hostOf, networkOf } from '@/lib/social-networks';
import type { FieldDefinition } from '@/types';

type Link = { key: number; url: string; name: string };

/** A network's icon, in the text's colour. */
function Glyph({ path }: { path: string }) {
    return (
        <svg
            viewBox="0 0 24 24"
            aria-hidden="true"
            className="size-4.5 shrink-0"
            fill="currentColor"
        >
            <path fillRule="evenodd" d={path} />
        </svg>
    );
}

/**
 * The site's social links (issue 1345): an address a row, whose network is
 * known from it, with a name to change if wanted, in the order readers see,
 * then the list as they do. A row left empty isn't sent.
 */
export function SocialLinksField({
    field,
    value,
    errors,
}: {
    field: FieldDefinition;
    value: unknown;
    errors: Record<string, string>;
}) {
    const [links, setLinks] = useState<Link[]>(() =>
        (Array.isArray(value) ? value : []).map((link, key) => ({
            key,
            url: String(link?.url ?? ''),
            name: String(link?.name ?? ''),
        })),
    );
    const [next, setNext] = useState(links.length);
    /** The row just added, which takes the cursor. */
    const [added, setAdded] = useState<number | null>(null);
    const most = field.max ?? 20;
    const name = `values[${field.key}]`;
    const sent = links.filter((link) => link.url.trim() !== '');
    const nameOf = (link: Link) =>
        link.name.trim() || networkOf(link.url).name || __('Link');
    const change = (key: number, part: Partial<Link>) =>
        setLinks(
            links.map((link) =>
                link.key === key ? { ...link, ...part } : link,
            ),
        );
    const move = (from: number, to: number) => {
        const moved = [...links];
        moved.splice(to, 0, ...moved.splice(from, 1));
        setLinks(moved);
    };

    return (
        <fieldset className="grid gap-3" data-test="social-links">
            {/* The panel's heading and its line say this to everyone who sees them. */}
            <legend className="sr-only">{field.label}</legend>
            {links.length > 0 && (
                <ol className="divide-line divide-y">
                    {links.map((link, index) => {
                        const at = sent.indexOf(link);
                        const error =
                            errors[`values.${field.key}.${at}.url`] ??
                            errors[`values.${field.key}.${at}.name`];
                        const label = nameOf(link);

                        return (
                            <li
                                key={link.key}
                                data-test="social-link"
                                className="flex flex-wrap items-center gap-3 py-3"
                            >
                                <span className="bg-surface-2 grid size-9 shrink-0 place-items-center rounded-md">
                                    <Glyph path={networkOf(link.url).path} />
                                </span>
                                <Input
                                    type="url"
                                    value={link.url}
                                    spellCheck={false}
                                    placeholder={__('https://')}
                                    aria-label={__('Address of link :number', {
                                        number: index + 1,
                                    })}
                                    aria-invalid={
                                        at >= 0 && error ? true : undefined
                                    }
                                    autoFocus={link.key === added}
                                    className="min-w-0 flex-1 basis-56"
                                    onChange={(event) =>
                                        change(link.key, {
                                            url: event.target.value,
                                        })
                                    }
                                />
                                <Input
                                    value={link.name}
                                    maxLength={60}
                                    placeholder={
                                        networkOf(link.url).name || __('Name')
                                    }
                                    aria-label={__('Name of link :number', {
                                        number: index + 1,
                                    })}
                                    className="min-w-0 flex-1 basis-32"
                                    onChange={(event) =>
                                        change(link.key, {
                                            name: event.target.value,
                                        })
                                    }
                                />
                                <span className="flex gap-1">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon-sm"
                                        disabled={index === 0}
                                        aria-label={__('Move :label up', {
                                            label,
                                        })}
                                        onClick={() => move(index, index - 1)}
                                    >
                                        <ArrowUp aria-hidden="true" />
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon-sm"
                                        disabled={index === links.length - 1}
                                        aria-label={__('Move :label down', {
                                            label,
                                        })}
                                        onClick={() => move(index, index + 1)}
                                    >
                                        <ArrowDown aria-hidden="true" />
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon-sm"
                                        aria-label={__('Remove :name', {
                                            name: label,
                                        })}
                                        onClick={() =>
                                            setLinks(
                                                links.filter(
                                                    (one) =>
                                                        one.key !== link.key,
                                                ),
                                            )
                                        }
                                    >
                                        <Trash2 aria-hidden="true" />
                                    </Button>
                                </span>
                                {at >= 0 && error && (
                                    <p
                                        role="alert"
                                        className="text-small text-danger-ink basis-full"
                                    >
                                        {error}
                                    </p>
                                )}
                            </li>
                        );
                    })}
                </ol>
            )}
            <div>
                <Button
                    type="button"
                    variant="neutral"
                    size="sm"
                    disabled={links.length >= most}
                    data-test="social-add"
                    onClick={() => {
                        setLinks([...links, { key: next, url: '', name: '' }]);
                        setAdded(next);
                        setNext(next + 1);
                    }}
                >
                    <Plus aria-hidden="true" />
                    {__('Add a link')}
                </Button>
            </div>
            <div
                className="bg-surface-2 grid gap-2 rounded-md px-5 py-4"
                data-test="social-preview"
            >
                <p className="text-small text-ink-2">
                    {__('As readers see them, where your theme puts them')}
                </p>
                {sent.some((link) => hostOf(link.url) !== '') ? (
                    <ul className="flex flex-wrap gap-x-4 gap-y-2">
                        {sent
                            .filter((link) => hostOf(link.url) !== '')
                            .map((link) => (
                                <li
                                    key={link.key}
                                    className="flex items-center gap-2"
                                >
                                    <Glyph path={networkOf(link.url).path} />
                                    {nameOf(link)}
                                </li>
                            ))}
                    </ul>
                ) : (
                    <p>{__('Nothing yet.')}</p>
                )}
            </div>
            {sent.length === 0 ? (
                <input type="hidden" name={name} value="" />
            ) : (
                sent.flatMap((link, index) => [
                    <input
                        key={`${link.key}-url`}
                        type="hidden"
                        name={`${name}[${index}][url]`}
                        value={link.url.trim()}
                    />,
                    <input
                        key={`${link.key}-name`}
                        type="hidden"
                        name={`${name}[${index}][name]`}
                        value={link.name.trim()}
                    />,
                ])
            )}
        </fieldset>
    );
}

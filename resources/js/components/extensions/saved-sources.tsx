import ExtensionsController from '@/actions/App/Http/Admin/ExtensionsController';
import { useAsk } from '@/components/extensions/use-ask';
import { sourceLabel } from '@/components/extensions/words';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/i18n';
import type { ExtensionSourceLine } from '@/types';

/** The sources added before, where one is added (issue 1751): each with Remove, which takes its key too. */
export function SavedSources({ sources }: { sources: ExtensionSourceLine[] }) {
    const { ask, busy, password } = useAsk();

    if (sources.length === 0) {
        return null;
    }

    return (
        <section className="border-line grid gap-2 border-t pt-3">
            <h3 className="text-body font-semibold">{__('Saved sources')}</h3>
            <ul className="grid gap-2" data-test="extension-sources">
                {sources.map((source) => (
                    <li
                        key={source.id}
                        className="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1"
                    >
                        <span className="grid min-w-0 flex-1 basis-56">
                            <span className="text-body break-words">
                                {source.label}
                            </span>
                            <span className="text-small text-ink-2 wrap-anywhere">
                                {[
                                    sourceLabel(source.kind),
                                    source.url,
                                    source.hasKey ? __('key kept') : null,
                                ]
                                    .filter((part) => part !== null)
                                    .join(' · ')}
                            </span>
                        </span>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            loading={busy}
                            data-test="extension-source-remove"
                            onClick={() =>
                                ask({
                                    url: ExtensionsController.destroySource.url(
                                        source.id,
                                    ),
                                    method: 'delete',
                                })
                            }
                        >
                            {__('Remove')}
                            <span className="sr-only"> {source.label}</span>
                        </Button>
                    </li>
                ))}
            </ul>
            {password}
        </section>
    );
}

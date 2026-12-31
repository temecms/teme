import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import ThemesController from '@/actions/App/Http/Admin/ThemesController';
import { send } from '@/components/editor/editor-http';
import { showToast } from '@/components/flash-toast';
import type { PreviewWidth } from '@/components/themes/theme-live-preview';
import type { useDesignDraft } from '@/components/themes/use-design-draft';
import { __ } from '@/lib/i18n';
import { index as themesIndex } from '@/routes/themes';
import type { LiveSettingsPage } from '@/types';

/**
 * The split view's state (issue 757): the page and width shown, the signed
 * link the frame loads and when it is covered, and the foot bar's actions.
 * Every saved change, a publish and a discard land as a new draft, and each
 * asks for a fresh link, so the frame reloads.
 */
export function useLivePreview(
    page: LiveSettingsPage,
    design: ReturnType<typeof useDesignDraft>,
) {
    // A theme only being previewed keeps its draft as it goes: nothing there is unsaved.
    const previewing = page.preview !== null;
    const pages = page.previewPages ?? [];
    const [query, setQuery] = useState('');
    const [pageKey, setPageKey] = useState(pages[0]?.key ?? 'site');
    const [width, setWidth] = useState<PreviewWidth>('desktop');
    const [frame, setFrame] = useState<{ url: string; n: number } | null>(null);
    const [covered, setCovered] = useState(false);
    const [asking, setAsking] = useState(false);
    const [publishing, setPublishing] = useState(false);
    const latest = useRef(0);

    // The language the theme's words are written in, which the page shown follows; null for the default (issue 1940).
    const [language, setLanguage] = useState<string | null>(null);

    const path =
        page.words?.languages.find((each) => each.tag === language)?.paths[
            pageKey
        ] ??
        pages.find((row) => row.key === pageKey)?.path ??
        '/';
    const count = design.draft?.count ?? 0;
    const frameUrl = frame?.url ?? null;

    /** A signed link to the chosen page with the drafts shown; the frame reloads on it. */
    const refresh = useCallback(async () => {
        const mine = ++latest.current;

        await design.save();

        const answer = await send(ThemesController.previewLink(), {
            path,
            embed: true,
        });

        if (mine !== latest.current) {
            return;
        }

        if (answer.status < 400 && typeof answer.body.url === 'string') {
            const url = answer.body.url;

            // A new key every time: two links made in one second are the same address.
            setFrame((current) => ({ url, n: (current?.n ?? 0) + 1 }));
        } else {
            setCovered(false);
        }
        // design.save is stable; the path and the draft decide when to refresh.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [path]);

    // Not while the theme is being activated: the page is about to leave, and a
    // request beside it would take the message that says the theme is live.
    const leaving = design.activating !== null;

    useEffect(() => {
        if (!leaving) {
            void refresh();
        }
    }, [refresh, design.draft, leaving]);

    // What the workspace covers is taken out of reach, and the landmark it
    // sits in is named, so the site in the frame doesn't repeat a nameless
    // header and main.
    useEffect(() => {
        const header = [...document.getElementsByTagName('header')].find(
            (element) => element.dataset.slot === 'app-header',
        );
        const main = document.getElementById('main-content');

        header?.setAttribute('inert', '');
        header?.setAttribute('aria-hidden', 'true');
        main?.setAttribute('aria-label', __('Theme settings'));

        return () => {
            header?.removeAttribute('inert');
            header?.removeAttribute('aria-hidden');
            main?.removeAttribute('aria-label');
        };
    }, []);

    const sameOrigin =
        frameUrl === null ||
        new URL(frameUrl).origin === window.location.origin;

    // A failed save makes no new draft, so no reload would take the cover off (issue 1705).
    useEffect(() => {
        if (design.saveState === 'failed') {
            setCovered(false);
        }
    }, [design.saveState]);

    /** Leaves with the last change in the draft; one that can't be saved keeps the page open (issue 1541). */
    const leave = async () => {
        if (await design.save()) {
            router.visit(themesIndex());
        }
    };

    const close = () => {
        if (
            !previewing &&
            (count > 0 || Object.keys(design.edits).length > 0)
        ) {
            setAsking(true);

            return;
        }

        void leave();
    };

    const publish = () => {
        setPublishing(true);
        setCovered(true);
        void design.finish('publish', (done) => {
            setPublishing(false);

            if (!done) {
                setCovered(false);
            }
        });
    };

    const discard = () => {
        const held = design.draft?.values ?? {};

        setCovered(true);
        void design.finish('discard', (done) => {
            if (!done) {
                setCovered(false);

                return;
            }

            // The same words, with an Undo, in place of the server's own toast.
            toast.dismiss();
            showToast({
                type: 'success',
                message: __('Unpublished design changes discarded.'),
                action: {
                    label: __('Undo'),
                    onClick: () => {
                        void send(ThemesController.saveDraft(), {
                            groups: held,
                        }).then(() => router.reload());
                    },
                },
            });
        });
    };

    const status =
        design.saveState === 'saving'
            ? __('Saving the draft…')
            : design.saveState === 'failed'
              ? __(
                    'Something didn’t go through. Fix any field marked, then try again.',
                )
              : !previewing &&
                  (count > 0 || Object.keys(design.edits).length > 0)
                ? __('Unsaved changes')
                : '';

    return {
        pages,
        query,
        setQuery,
        pageKey,
        changePage: (key: string) => {
            setCovered(true);
            setPageKey(key);
        },
        language,
        changeLanguage: (tag: string) => {
            if (tag !== (language ?? page.words?.languages[0]?.tag)) {
                setCovered(true);
                setLanguage(tag);
            }
        },
        width,
        setWidth,
        frame,
        covered,
        setCovered,
        asking,
        setAsking,
        publishing,
        count,
        sameOrigin,
        status,
        close,
        publish,
        discard,
        leave: () => void leave(),
    };
}

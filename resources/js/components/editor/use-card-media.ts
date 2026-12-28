import { useHttp } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import CardMediaController from '@/actions/App/Http/Admin/Contents/CardMediaController';
import type { CardMedia } from '@/types';

/**
 * The media the article shows, as the server's renderer sees it: its cards'
 * and its featured image. What someone chooses is added from
 * content.card-media, which a contributor may read.
 */
export function useCardMedia(initial: Record<string, CardMedia>): {
    media: Record<string, CardMedia>;
    loading: string[];
    /** The IDs that couldn't be asked for: not gone, and worth asking again (issue 1667). */
    failed: string[];
    addMedia: (ids: string[]) => Promise<void>;
} {
    const { submit } = useHttp();
    // An empty map arrives from PHP as a list; spreading makes it an object.
    const [media, setMedia] = useState<Record<string, CardMedia>>(() => ({
        ...initial,
    }));

    // What is on its way, so a view can tell loading from gone.
    const [loading, setLoading] = useState<string[]>([]);
    const [failed, setFailed] = useState<string[]>([]);

    const addMedia = useCallback(
        async (ids: string[]) => {
            const others = (current: string[]) =>
                current.filter((id) => !ids.includes(id));

            setLoading((current) => [...current, ...ids]);
            setFailed(others);

            try {
                const found = (await submit(
                    CardMediaController({ query: { ids } }),
                )) as Record<string, CardMedia>;

                setMedia((current) => ({ ...current, ...found }));
            } catch {
                setFailed((current) => [...others(current), ...ids]);
            } finally {
                setLoading(others);
            }
        },
        [submit],
    );

    return { media, loading, failed, addMedia };
}

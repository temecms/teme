import { Square } from 'lucide-react';
import type { LucideProps } from 'lucide-react';
import { lucideIcon } from '@/lib/lucide-icons';

/**
 * A plugin card's icon in the insert menu: the Lucide icon its manifest
 * names, or a square when the name is none. Loaded lazily, because it pulls
 * in the whole Lucide set (I-3311).
 */
export default function EntryIcon({
    name,
    ...props
}: LucideProps & { name: string }) {
    const Icon = lucideIcon(name) ?? Square;

    return <Icon {...props} />;
}

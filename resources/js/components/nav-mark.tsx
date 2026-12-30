import { navIcon } from '@/lib/nav-icons';
import { cn } from '@/lib/utils';

/**
 * What stands before a name in the menu and in Go to: a plugin's own picture
 * when it ships one (issue 1193), else the icon it names. A picture keeps its
 * own colours, so where the person is shows on the line and never on it.
 */
export function NavMark({
    icon,
    picture,
    className,
}: {
    icon: string;
    picture?: string | null;
    className?: string;
}) {
    const Icon = navIcon(icon);

    return picture ? (
        <img
            src={picture}
            alt=""
            data-slot="nav-picture"
            className={cn(
                'outline-img-outline size-5 shrink-0 rounded-sm object-cover outline-1 -outline-offset-1',
                className,
            )}
        />
    ) : (
        <Icon aria-hidden="true" className={className} />
    );
}

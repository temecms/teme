import type { ReactNode } from 'react';
import { Page } from '@/components/patterns/page';
import { PageHeader } from '@/components/patterns/page-header';

/**
 * A list page (docs/architecture/design-system.md, section 5): the page
 * header, then the views, the filters, the bulk bar and the table frame the
 * page passes in.
 */
export function ListPage({
    title,
    description,
    actions,
    plugin,
    badge,
    titleAs,
    showTitle,
    children,
}: {
    title: string;
    description?: ReactNode;
    actions?: ReactNode;
    plugin?: string;
    /** Beside the title, such as a Soon tag. */
    badge?: ReactNode;
    titleAs?: 'h1' | 'div';
    /** Keep the large title when it is not the breadcrumb's last crumb. */
    showTitle?: boolean;
    children: ReactNode;
}) {
    return (
        <Page>
            <PageHeader
                title={title}
                description={description}
                actions={actions}
                plugin={plugin}
                badge={badge}
                showTitle={showTitle}
                as={titleAs}
            />
            {/* One column that may be narrower than what it holds: a row of views scrolls, the page doesn't widen. */}
            <div className="grid grid-cols-1 gap-4">{children}</div>
        </Page>
    );
}

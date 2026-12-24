import type { ReactNode } from 'react';
import { Page } from '@/components/patterns/page';
import { PageHeader } from '@/components/patterns/page-header';

/**
 * Home's page pattern (docs/architecture/design-system.md, section 5): the
 * page frame, its header (greeting, description, actions), then the figures
 * and panels the page draws. Pass showTitle only when the title says what the
 * breadcrumb doesn't, as Home's greeting does (issue 1425).
 */
export function DashboardPage({
    title,
    description,
    actions,
    showTitle,
    children,
}: {
    title: string;
    description?: ReactNode;
    actions?: ReactNode;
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
                showTitle={showTitle}
            />
            {children}
        </Page>
    );
}

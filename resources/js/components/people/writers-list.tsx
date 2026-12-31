import type { ReactNode } from 'react';
import { DataTable } from '@/components/list/data-table';
import type { Column } from '@/components/list/data-table';
import { LongText } from '@/components/list/long-text';
import { RowLinks } from '@/components/list/row-links';
import { PersonPicture } from '@/components/ui/person-picture';
import { __, __n } from '@/lib/i18n';
import { edit as editProfile } from '@/routes/users/profile';
import type { WriterRow } from '@/types';

/**
 * The people articles credit who can't sign in (issue 1903): each with
 * their picture, or that they have none, and the way to what readers see.
 */
export function WritersList({
    writers,
    footer,
    empty,
}: {
    writers: WriterRow[];
    footer: ReactNode;
    empty: ReactNode;
}) {
    const columns: Column<WriterRow>[] = [
        {
            id: 'name',
            owner: 'core',
            header: __('Name'),
            minWidth: 280,
            cell: (writer) => (
                <div className="flex items-start gap-3">
                    <PersonPicture
                        name={writer.name}
                        src={writer.picture}
                        size={40}
                        nameBeside
                    />
                    <div className="grid min-w-0 flex-1 grid-cols-1">
                        <LongText className="font-semibold">
                            {writer.name}
                        </LongText>
                        <span className="text-ink-2">
                            {__n(
                                ':count article|:count articles',
                                writer.articles,
                            )}
                        </span>
                        <RowLinks
                            label={__('Actions for :name', {
                                name: writer.name,
                            })}
                            more={__('More actions for :name', {
                                name: writer.name,
                            })}
                            items={[
                                {
                                    id: 'profile',
                                    owner: 'core',
                                    label: __('Edit profile'),
                                    href: editProfile({
                                        person: `person:${writer.id}`,
                                    }).url,
                                },
                            ]}
                        />
                    </div>
                </div>
            ),
        },
        {
            id: 'picture',
            owner: 'core',
            header: __('Picture'),
            holds: 'state',
            cell: (writer) => (
                <span className="text-ink-2">
                    {writer.picture === null
                        ? __('No picture')
                        : __('Has a picture')}
                </span>
            ),
        },
    ];

    return (
        <>
            <p className="text-small text-ink-3 mb-4">
                {__(
                    'People credited on articles who can’t sign in: they left, or came with an import. Readers see their names and pages.',
                )}
            </p>
            <DataTable
                columns={columns}
                rows={writers}
                rowKey={(writer) => writer.id}
                caption={__('Writers with no account')}
                footer={footer}
                empty={empty}
            />
        </>
    );
}

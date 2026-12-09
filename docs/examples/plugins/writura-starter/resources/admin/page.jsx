// The Jobs page of Writura, drawn only with the admin's kit (@teme/kit). The admin
// supplies React and the kit at run time, so this file bundles neither.
import { useState } from 'react';
import {
    BulkBar,
    Button,
    Checkbox,
    DataTable,
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
    EmptyState,
    Field,
    FilterRow,
    InPageNav,
    Input,
    Notice,
    PageHeader,
    Pager,
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
    StatusPill,
    Textarea,
} from '@teme/kit';

const jobs = [
    { id: 'garden', title: 'Ten ways to keep a garden in winter', status: 'Ready', tone: 'ok', updated: '2 hours ago' },
    { id: 'kettle', title: 'Why the kettle sings', status: 'Failed', tone: 'danger', updated: 'Yesterday' },
    { id: 'spring', title: 'Notes on a slow spring', status: 'Writing', tone: 'info', updated: 'Today' },
];

const tabs = [
    { href: '/admin/plugin/writura/page/jobs', label: 'Jobs', current: true },
    { href: '/admin/plugin/writura/page/jobs#new-article', label: 'New article' },
    { href: '/admin/plugin/writura/page/jobs#settings', label: 'Settings' },
];

export default function JobsPage() {
    const [query, setQuery] = useState('');
    const [status, setStatus] = useState('all');
    const [selected, setSelected] = useState(new Set());
    const [pendingDelete, setPendingDelete] = useState(null);

    const visible = jobs.filter(
        (job) =>
            job.title.toLowerCase().includes(query.trim().toLowerCase()) &&
            (status === 'all' || job.status === status),
    );
    const activeFilters = (query !== '' ? 1 : 0) + (status !== 'all' ? 1 : 0);

    const toggle = (id) => {
        const next = new Set(selected);

        next.has(id) ? next.delete(id) : next.add(id);
        setSelected(next);
    };

    const columns = [
        {
            id: 'select',
            owner: 'writura.jobs',
            header: '',
            cell: (job) => (
                <Checkbox
                    aria-label={`Select ${job.title}`}
                    checked={selected.has(job.id)}
                    onCheckedChange={() => toggle(job.id)}
                />
            ),
            width: 40,
        },
        {
            id: 'title',
            owner: 'writura.jobs',
            header: 'Title',
            cell: (job) => job.title,
            minWidth: 320,
        },
        {
            id: 'status',
            owner: 'writura.jobs',
            header: 'Status',
            cell: (job) => <StatusPill tone={job.tone}>{job.status}</StatusPill>,
        },
        {
            id: 'updated',
            owner: 'writura.jobs',
            header: 'Updated',
            cell: (job) => job.updated,
        },
        {
            id: 'actions',
            owner: 'writura.jobs',
            header: '',
            cell: (job) => (
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button variant="ghost" size="sm" aria-label={`Actions for ${job.title}`}>
                            More
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem>Open</DropdownMenuItem>
                        <DropdownMenuItem onSelect={() => setPendingDelete(job)}>
                            Delete…
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            ),
            width: 72,
        },
    ];

    return (
        <>
            <PageHeader
                title="Jobs"
                description="Articles Writura is writing or has written for this site."
                actions={
                    <Sheet>
                        <SheetTrigger asChild>
                            <Button>New article</Button>
                        </SheetTrigger>
                        <SheetContent>
                            <SheetHeader>
                                <SheetTitle>New article</SheetTitle>
                                <SheetDescription>Brief Writura, then start the job.</SheetDescription>
                            </SheetHeader>
                            <section aria-labelledby="brief-heading">
                                <h3 id="brief-heading">Brief</h3>
                                <Field label="Topic">
                                    <Input placeholder="What the article is about" />
                                </Field>
                                <Field label="Notes">
                                    <Textarea rows={4} />
                                </Field>
                            </section>
                            <section aria-labelledby="publishing-heading">
                                <h3 id="publishing-heading">Publishing</h3>
                                <Field label="When it's ready">
                                    <Select defaultValue="draft">
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="draft">Save as a draft</SelectItem>
                                            <SelectItem value="review">Send to review</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </Field>
                            </section>
                            <section aria-labelledby="options-heading">
                                <h3 id="options-heading">Options</h3>
                                <Field label="Title ideas">
                                    <Input type="number" min={1} max={10} defaultValue={3} />
                                </Field>
                            </section>
                            <SheetFooter>
                                <Button>Start the job</Button>
                            </SheetFooter>
                        </SheetContent>
                    </Sheet>
                }
            />

            <InPageNav label="Writura" items={tabs} />

            <Notice
                tone="warn"
                title="The AI budget is nearly spent"
                action={
                    <Button variant="neutral" size="sm" asChild>
                        <a href="/admin/settings/ai">Open AI settings</a>
                    </Button>
                }
            >
                New articles stop when the month’s budget runs out.
            </Notice>

            <FilterRow
                search={
                    <Input
                        type="search"
                        aria-label="Search jobs"
                        placeholder="Search jobs"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                    />
                }
                filters={
                    <Select value={status} onValueChange={setStatus}>
                        <SelectTrigger aria-label="Status">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Any status</SelectItem>
                            <SelectItem value="Ready">Ready</SelectItem>
                            <SelectItem value="Writing">Writing</SelectItem>
                            <SelectItem value="Failed">Failed</SelectItem>
                        </SelectContent>
                    </Select>
                }
                active={activeFilters}
                clear={
                    <Button
                        variant="ghost"
                        onClick={() => {
                            setQuery('');
                            setStatus('all');
                        }}
                    >
                        Clear filters
                    </Button>
                }
            />

            {selected.size > 0 && (
                <BulkBar
                    count={selected.size}
                    noun={{ one: 'job', many: 'jobs' }}
                    onClear={() => setSelected(new Set())}
                    more={[]}
                >
                    <Button variant="neutral" size="sm">
                        Try again
                    </Button>
                    <Button variant="neutral" size="sm" onClick={() => setPendingDelete('selected')}>
                        Delete
                    </Button>
                </BulkBar>
            )}

            <DataTable
                columns={columns}
                rows={visible}
                rowKey={(job) => job.id}
                caption="Writura jobs"
                selectedKeys={selected}
                empty={
                    <EmptyState
                        kind={query || status !== 'all' ? 'nothing-matches' : 'nothing-yet'}
                        title={query || status !== 'all' ? 'No jobs match' : 'No jobs yet'}
                    />
                }
                footer={<Pager newer={null} older={null} />}
            />

            <Dialog open={pendingDelete !== null} onOpenChange={(open) => !open && setPendingDelete(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete this job?</DialogTitle>
                        <DialogDescription>The article it wrote stays as a draft.</DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="neutral" onClick={() => setPendingDelete(null)}>
                            Cancel
                        </Button>
                        <Button variant="danger" onClick={() => setPendingDelete(null)}>
                            Delete
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

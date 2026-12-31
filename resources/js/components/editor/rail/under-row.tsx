import { useState } from 'react';
import ContentParentController from '@/actions/App/Http/Admin/Contents/ContentParentController';
import { ParentPicker } from '@/components/content/parent-picker';
import type { ParentPage } from '@/components/content/parent-picker';
import { showToast } from '@/components/flash-toast';
import { post, reasonOf } from '@/components/editor/editor-http';
import { __ } from '@/lib/i18n';
import { shownTitle } from '@/lib/titles';
import { Row } from './publish-panel';

/**
 * The page this one sits under (issue 57), a row of the Publish section for a
 * type that nests. Changed at once and outside the revision, as the author is:
 * the address follows, so what became of it is said, and a refusal is under
 * the row.
 */
export function UnderRow({
    content,
    place,
    onMoved,
}: {
    content: string;
    place: { parent: ParentPage | null; canMove: boolean };
    /** Called with the address pattern the item has now. */
    onMoved: (addressPattern: string) => void;
}) {
    const [parent, setParent] = useState(place.parent);
    const [saving, setSaving] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);

    const move = async (next: ParentPage | null) => {
        if (next?.id === parent?.id) {
            return;
        }

        setSaving(true);
        setProblem(null);

        try {
            const answer = await post(
                ContentParentController.store(content).url,
                { parent: next?.id ?? '' },
            );

            if (answer.status >= 400) {
                setProblem(reasonOf(answer.body));

                return;
            }

            setParent(next);
            showToast({
                type: 'success',
                message: answer.body.message as string,
            });

            if (typeof answer.body.addressPattern === 'string') {
                onMoved(answer.body.addressPattern);
            }
        } catch {
            setProblem(__('The connection failed. Try again.'));
        } finally {
            setSaving(false);
        }
    };

    if (!place.canMove) {
        return (
            <Row label={__('Under')}>
                {parent === null
                    ? __('No page: the top level')
                    : shownTitle(parent.title)}
            </Row>
        );
    }

    return (
        <Row label={__('Under')} htmlFor="editor-under">
            <ParentPicker
                id="editor-under"
                content={content}
                value={parent}
                onChange={(next) => void move(next)}
                disabled={saving}
                size="sm"
                describedBy={
                    problem === null ? undefined : 'editor-under-error'
                }
                invalid={problem !== null}
            />
            {problem !== null && (
                <p
                    id="editor-under-error"
                    role="alert"
                    className="text-danger-ink text-caption mt-1"
                >
                    {problem}
                </p>
            )}
        </Row>
    );
}

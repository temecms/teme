import type {
    FormComponentProps,
    FormComponentRef,
    FormComponentSlotProps,
} from '@inertiajs/core';
import { Form as InertiaForm } from '@inertiajs/react';
import type { ReactNode, Ref } from 'react';
import { useEffect, useRef, useState } from 'react';

/** Inertia's own props for its `Form`, which it doesn't export. */
type Props<TForm extends object> = FormComponentProps<TForm> &
    Omit<
        React.FormHTMLAttributes<HTMLFormElement>,
        keyof FormComponentProps | 'children'
    > &
    Omit<
        React.AllHTMLAttributes<HTMLFormElement>,
        keyof FormComponentProps | 'children'
    > & {
        children:
            | ReactNode
            | ((props: FormComponentSlotProps<TForm>) => ReactNode);
        ref?: Ref<FormComponentRef<TForm>>;
    };

/**
 * Every admin form (issue 508): Inertia's `Form` with the browser's own check
 * turned off, so a field's problem is always Teme's line under the field, in
 * Teme's words and the admin's language, never the browser's bubble. When
 * the server answers with problems, the cursor goes to the first field
 * marked wrong, as the browser's check did.
 */
export function Form<TForm extends object = Record<string, any>>({
    onError,
    children,
    ...props
}: Props<TForm>) {
    const anchor = useRef<HTMLSpanElement>(null);
    // Set by an answer with problems, and used once the page shows them.
    const answered = useRef(false);
    // Counts the answers, so the same problems twice still move the cursor.
    const [answers, setAnswers] = useState(0);

    return (
        <InertiaForm<TForm>
            {...props}
            noValidate
            onError={(errors) => {
                answered.current = true;
                setAnswers((count) => count + 1);
                onError?.(errors);
            }}
        >
            {(slot) => (
                <>
                    <span ref={anchor} hidden />
                    {typeof children === 'function' ? children(slot) : children}
                    <FirstProblem
                        errors={slot.errors}
                        answers={answers}
                        answered={answered}
                        anchor={anchor}
                    />
                </>
            )}
        </InertiaForm>
    );
}

/**
 * After the page has drawn an answer's problems, puts the cursor on the first
 * field marked wrong; within a field of parts, such as a time, on the first
 * part the browser also finds wrong, such as its empty minutes.
 */
function FirstProblem({
    errors,
    answers,
    answered,
    anchor,
}: {
    errors: object;
    answers: number;
    answered: React.RefObject<boolean>;
    anchor: React.RefObject<HTMLSpanElement | null>;
}) {
    useEffect(() => {
        if (!answered.current || Object.keys(errors).length === 0) {
            return;
        }

        answered.current = false;
        const form = anchor.current?.closest('form');
        const marked = [...(form?.elements ?? [])].filter(
            (element): element is HTMLElement =>
                element instanceof HTMLElement &&
                element.getAttribute('aria-invalid') === 'true',
        );
        const field = marked[0];
        const parts = marked.filter(
            (part) =>
                part.getAttribute('aria-describedby') ===
                field?.getAttribute('aria-describedby'),
        );
        const target = parts.find((part) => part.matches(':invalid')) ?? field;

        if (target && target !== document.activeElement) {
            target.focus();
        }
    }, [errors, answers, answered, anchor]);

    return null;
}

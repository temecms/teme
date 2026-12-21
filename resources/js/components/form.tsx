import type {
    FormComponentProps,
    FormComponentRef,
    FormComponentSlotProps,
} from '@inertiajs/core';
import { Form as InertiaForm } from '@inertiajs/react';
import type { ReactNode, Ref } from 'react';
import { useRef } from 'react';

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

    return (
        <InertiaForm<TForm>
            {...props}
            noValidate
            onError={(errors) => {
                onError?.(errors);

                window.requestAnimationFrame(() => {
                    const form = anchor.current?.closest('form');
                    const marked = [...(form?.elements ?? [])].filter(
                        (element): element is HTMLElement =>
                            element instanceof HTMLElement &&
                            element.getAttribute('aria-invalid') === 'true',
                    );
                    const field = marked[0];
                    // The parts of the same field, such as a time's hour and
                    // minutes: the first the browser also finds wrong.
                    const parts = marked.filter(
                        (part) =>
                            part.getAttribute('aria-describedby') ===
                            field?.getAttribute('aria-describedby'),
                    );
                    const target =
                        parts.find((part) => part.matches(':invalid')) ?? field;

                    if (target && target !== document.activeElement) {
                        target.focus();
                    }
                });
            }}
        >
            {(slot) => (
                <>
                    <span ref={anchor} hidden />
                    {typeof children === 'function' ? children(slot) : children}
                </>
            )}
        </InertiaForm>
    );
}

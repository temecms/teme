import { Eye, EyeOff } from 'lucide-react';
import type { ComponentProps, Ref } from 'react';
import { useEffect, useId, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/**
 * A password input with a labeled show and hide button at its end
 * (docs/architecture/design-system.md, section 4.44), reached by Tab like
 * any other control. It changes the input's type and nothing else, except
 * when given the site's `minimum` for a new password: then a count of the
 * characters typed shows once typing starts, and a password that is too
 * short stops the submit in the browser, with the same sentence the hint
 * above uses.
 */
export default function PasswordInput({
    className,
    ref,
    id,
    minimum = null,
    onInput,
    ...props
}: Omit<ComponentProps<'input'>, 'type'> & {
    ref?: Ref<HTMLInputElement>;
    minimum?: number | null;
}) {
    const [showPassword, setShowPassword] = useState(false);
    const [typed, setTyped] = useState(0);
    const field = useRef<HTMLInputElement | null>(null);
    const ownId = useId();
    const inputId = id ?? ownId;
    const tooShort = minimum !== null && typed > 0 && typed < minimum;

    useEffect(() => {
        const input = field.current;

        if (minimum === null || input === null) {
            return;
        }

        input.setCustomValidity(
            input.value.length < minimum
                ? __('At least :count characters.', { count: minimum })
                : '',
        );
    });

    useEffect(() => {
        const form = field.current?.form;
        const clear = () => setTyped(0);

        form?.addEventListener('reset', clear);

        return () => form?.removeEventListener('reset', clear);
    }, []);

    return (
        <div>
            <div className="relative">
                <Input
                    id={inputId}
                    type={showPassword ? 'text' : 'password'}
                    className={cn('pe-12', className)}
                    ref={(node) => {
                        field.current = node;

                        if (typeof ref === 'function') {
                            ref(node);
                        } else if (ref) {
                            ref.current = node;
                        }
                    }}
                    onInput={(event) => {
                        setTyped(event.currentTarget.value.length);
                        onInput?.(event);
                    }}
                    {...props}
                />
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    onClick={() => setShowPassword((shown) => !shown)}
                    className="absolute inset-y-0 end-1 my-auto"
                    aria-label={
                        showPassword ? __('Hide password') : __('Show password')
                    }
                    aria-pressed={showPassword}
                    aria-controls={inputId}
                >
                    {showPassword ? (
                        <EyeOff aria-hidden="true" />
                    ) : (
                        <Eye aria-hidden="true" />
                    )}
                </Button>
            </div>
            {minimum !== null ? (
                <p
                    data-test="password-count"
                    aria-live="polite"
                    className={cn(
                        'text-small mt-2 empty:hidden',
                        tooShort ? 'text-danger-ink' : 'text-ink-3',
                    )}
                >
                    {typed > 0
                        ? __(':typed of at least :count characters', {
                              typed,
                              count: minimum,
                          })
                        : null}
                </p>
            ) : null}
        </div>
    );
}

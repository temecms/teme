import { Eye, EyeOff } from 'lucide-react';
import type { ComponentProps, Ref } from 'react';
import { useEffect, useId, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { FieldInline } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Notice } from '@/components/ui/notice';
import { __, __n } from '@/lib/i18n';
import { passwordLength, SHORT_BELOW } from '@/lib/password';
import { cn } from '@/lib/utils';

/**
 * A password input with a labeled show and hide button at its end
 * (docs/architecture/design-system.md, section 4.44), reached by Tab like
 * any other control. It changes the input's type and nothing else, except
 * when given the site's `minimum` for a new password: then a count of the
 * characters typed shows once typing starts, and a password that is too
 * short stops the submit in the browser, with the same sentence the hint
 * above uses.
 *
 * `onShort` is for a password somebody is choosing: one that is allowed but
 * easy to guess says so under the field, with a tick to use it anyway, and
 * the page is told while that tick is missing, so it holds its button back
 * (issue 1241).
 */
export default function PasswordInput({
    className,
    ref,
    id,
    minimum = null,
    onShort,
    onInput,
    ...props
}: Omit<ComponentProps<'input'>, 'type'> & {
    ref?: Ref<HTMLInputElement>;
    minimum?: number | null;
    onShort?: (waiting: boolean) => void;
}) {
    const [showPassword, setShowPassword] = useState(false);
    const [typed, setTyped] = useState(0);
    const [accepted, setAccepted] = useState(false);
    const field = useRef<HTMLInputElement | null>(null);
    const ownId = useId();
    const inputId = id ?? ownId;
    const tooShort = minimum !== null && typed > 0 && typed < minimum;
    const choosing = onShort !== undefined;
    const short = choosing && typed > 0 && !tooShort && typed < SHORT_BELOW;
    const waiting = short && !accepted;

    useEffect(() => {
        const input = field.current;

        if (minimum === null || input === null) {
            return;
        }

        input.setCustomValidity(
            passwordLength(input.value) < minimum
                ? __('At least :count characters.', { count: minimum })
                : '',
        );
    });

    useEffect(() => {
        const form = field.current?.form;
        const clear = () => {
            setTyped(0);
            setAccepted(false);
        };

        form?.addEventListener('reset', clear);

        return () => form?.removeEventListener('reset', clear);
    }, []);

    useEffect(() => {
        onShort?.(waiting);

        return () => onShort?.(false);
    }, [onShort, waiting]);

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
                        const length = passwordLength(
                            event.currentTarget.value,
                        );

                        setTyped(length);

                        // The tick is for the short password it was given to.
                        if (length === 0 || length >= SHORT_BELOW) {
                            setAccepted(false);
                        }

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
            {minimum !== null || choosing ? (
                <p
                    data-test="password-count"
                    aria-live="polite"
                    className={cn(
                        'text-small mt-2 empty:hidden',
                        tooShort ? 'text-danger-ink' : 'text-ink-3',
                    )}
                >
                    {typed === 0
                        ? null
                        : minimum === null
                          ? __n(':count character|:count characters', typed)
                          : __(':typed of at least :count characters', {
                                typed,
                                count: minimum,
                            })}
                </p>
            ) : null}
            {choosing ? (
                <div aria-live="polite" className="empty:hidden">
                    {short ? (
                        <Notice
                            tone="warn"
                            className="mt-2"
                            data-test="short-password"
                            title={__(
                                'This password is short, so it’s easy to guess.',
                            )}
                        >
                            <p>
                                {__(
                                    'A longer one, such as a few words together, keeps the site safer.',
                                )}
                            </p>
                            <FieldInline
                                className="mt-3"
                                htmlFor={`${inputId}-short`}
                                label={__('Use this short password anyway')}
                            >
                                <Checkbox
                                    id={`${inputId}-short`}
                                    name="short_password"
                                    checked={accepted}
                                    onCheckedChange={(ticked) =>
                                        setAccepted(ticked === true)
                                    }
                                />
                            </FieldInline>
                        </Notice>
                    ) : null}
                </div>
            ) : null}
        </div>
    );
}

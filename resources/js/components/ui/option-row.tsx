import * as React from "react"

import { cn } from "@/lib/utils"

/**
 * One choice among a few, all of them in sight: a row of buttons drawn as the
 * segmented control, or a card with a picture for each
 * (docs/architecture/design-system.md, section 4.12). Each is a radio, so a
 * browser sends it with its form; without `onChange` they keep their own state.
 */
function OptionRow({
  id,
  label,
  options,
  pictures,
  name,
  value,
  onChange,
  disabled,
  required,
  "aria-describedby": describedBy,
}: {
  id: string
  label: string
  options: { value: string; label: string }[]
  /** Each option's picture by its value; left out for a row of buttons. */
  pictures?: Record<string, string | null>
  /** Its name in a form the browser sends. */
  name?: string
  value: string
  onChange?: (value: string) => void
  disabled?: boolean
  required?: boolean
  "aria-describedby"?: string
}) {
  const own = React.useId()

  return (
    <div
      id={id}
      role="radiogroup"
      aria-label={label}
      aria-describedby={describedBy}
      data-slot="option-row"
      className={
        pictures
          ? "flex flex-wrap gap-3"
          : "flex w-fit max-w-full flex-wrap items-center gap-1 rounded-md bg-surface-3 p-1"
      }
    >
      {options.map((option) => {
        const picture = pictures?.[option.value]
        const radio = (
          <input
            type="radio"
            name={name ?? own}
            value={option.value}
            {...(onChange === undefined
              ? { defaultChecked: option.value === value }
              : {
                  checked: option.value === value,
                  onChange: () => onChange(option.value),
                })}
            disabled={disabled}
            required={required}
            className={
              pictures ? "size-4 shrink-0 accent-accent" : "sr-only"
            }
          />
        )

        return (
          <label
            key={option.value}
            className={cn(
              "cursor-pointer text-small has-disabled:cursor-not-allowed has-disabled:opacity-55",
              pictures
                ? "grid w-36 content-between gap-2 rounded-md p-2 text-ink inset-ring inset-ring-edge has-checked:bg-accent-soft has-checked:inset-ring-accent"
                : "relative inline-flex min-h-(--ctl-h-xs) items-center rounded-sm px-3 font-medium text-ink-2 hover:text-ink has-checked:bg-surface has-checked:text-ink has-checked:shadow-raised has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring"
            )}
          >
            {picture != null && (
              <img
                src={picture}
                alt=""
                className="aspect-video w-full rounded-sm object-contain"
              />
            )}
            <span className="flex items-center gap-2">
              {radio}
              {option.label}
            </span>
          </label>
        )
      })}
    </div>
  )
}

export { OptionRow }

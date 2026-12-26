import * as React from "react"

import { __ } from "@/lib/i18n"

/**
 * A number between two ends, dragged or stepped with the arrow keys, its value
 * beside it (docs/architecture/design-system.md, section 4.12). Without
 * `onChange` it keeps its own value, for a form the browser sends.
 */
function Slider({
  id,
  label,
  min,
  max,
  unit,
  name,
  value,
  onChange,
  disabled,
  "aria-describedby": describedBy,
  "aria-invalid": invalid,
}: {
  id: string
  label: string
  min: number
  max: number
  unit?: string | null
  /** Its name in a form the browser sends. */
  name?: string
  value: string
  onChange?: (value: string) => void
  disabled?: boolean
  "aria-describedby"?: string
  "aria-invalid"?: boolean
}) {
  const [kept, setKept] = React.useState(value)
  // It always stands somewhere: with nothing chosen, at its least, and says so.
  const chosen = onChange === undefined ? kept : value
  const now = chosen || String(min)

  return (
    <div data-slot="slider" className="flex max-w-md items-center gap-3">
      <input
        id={id}
        type="range"
        name={name}
        min={min}
        max={max}
        value={now}
        onChange={(event) => {
          setKept(event.target.value)
          onChange?.(event.target.value)
        }}
        disabled={disabled}
        aria-label={label}
        aria-describedby={describedBy}
        aria-invalid={invalid || undefined}
        className="h-(--ctl-h) min-w-0 flex-1 cursor-pointer accent-accent disabled:cursor-not-allowed"
      />
      <output
        htmlFor={id}
        className="shrink-0 text-body text-ink-2 tabular-nums"
      >
        {chosen === "" && onChange !== undefined
          ? __("Not set")
          : unit != null
            ? `${now} ${unit}`
            : now}
      </output>
    </div>
  )
}

export { Slider }

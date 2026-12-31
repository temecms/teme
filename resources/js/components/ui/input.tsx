import * as React from "react"

import { cn } from "@/lib/utils"

/**
 * On a hidden box that asks for no saved word, such as a token's: password
 * managers pass over `autocomplete="off"`, so each is told in its own way to
 * leave the box alone (issue 1749).
 */
const NOT_A_SIGN_IN = {
  "data-1p-ignore": "true",
  "data-bwignore": "true",
  "data-lpignore": "true",
}

/**
 * A number box the person is in changes its number when the wheel turns over
 * it. Letting go of the box first leaves the number alone and scrolls the page
 * (issue 1885); the arrow keys and the box's own arrows still change it.
 */
function Input({ className, type, onWheel, ...props }: React.ComponentProps<"input">) {
  return (
    <input
      type={type}
      onWheel={(event) => {
        if (type === "number" && document.activeElement === event.currentTarget) {
          event.currentTarget.blur()
        }

        onWheel?.(event)
      }}
      data-slot="input"
      className={cn(
        "flex h-(--ctl-h) w-full min-w-0 rounded-md border border-edge bg-surface px-3 text-body text-ink placeholder:text-ink-3 selection:bg-accent selection:text-on-accent transition-[border-color] duration-(--dur-1) ease-(--ease) outline-none file:inline-flex file:h-(--ctl-h-xs) file:border-0 file:bg-transparent file:text-small file:font-medium file:text-ink",
        "focus-visible:border-transparent focus-visible:outline-2 focus-visible:outline-solid focus-visible:outline-offset-0 focus-visible:outline-ring",
        "aria-invalid:border-danger disabled:cursor-not-allowed disabled:bg-surface-2 disabled:text-ink-3 read-only:border-transparent read-only:bg-surface-2",
        className
      )}
      {...(type === "password" && props.autoComplete === "off" ? NOT_A_SIGN_IN : {})}
      {...props}
    />
  )
}

export { Input }

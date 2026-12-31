import * as React from "react"

import { cn } from "@/lib/utils"

/**
 * A text area (docs/architecture/design-system.md, section 4.5). With
 * `autoGrow` it draws without edge or ground and grows with its content.
 */
function Textarea({
  className,
  autoGrow = false,
  rows = 3,
  onInput,
  ...props
}: React.ComponentProps<"textarea"> & { autoGrow?: boolean }) {
  const ref = React.useRef<HTMLTextAreaElement>(null)

  const grow = React.useCallback(() => {
    const area = ref.current

    if (autoGrow && area) {
      area.style.height = "auto"

      // Drawn in a panel that is still closed it measures nothing, and keeps its rows until it is seen (issue 2030).
      if (area.scrollHeight > 0) {
        area.style.height = `${area.scrollHeight + area.offsetHeight - area.clientHeight}px`
      }
    }
  }, [autoGrow])

  React.useLayoutEffect(grow, [grow, props.value])

  // Measured again when it is first seen, and when its width changes how the words break.
  React.useEffect(() => {
    const area = ref.current

    if (!autoGrow || !area) {
      return
    }

    let width = area.clientWidth
    let frame = 0
    const observer = new ResizeObserver(() => {
      if (area.clientWidth !== width) {
        width = area.clientWidth
        // In the next frame: growing inside the observer's own turn would set it off again.
        cancelAnimationFrame(frame)
        frame = requestAnimationFrame(grow)
      }
    })
    observer.observe(area)

    return () => {
      cancelAnimationFrame(frame)
      observer.disconnect()
    }
  }, [autoGrow, grow])

  return (
    <textarea
      ref={ref}
      data-slot="textarea"
      rows={Math.max(rows, 3)}
      onInput={(event) => {
        grow()
        onInput?.(event)
      }}
      className={cn(
        "flex w-full min-w-0 rounded-md px-3 py-2 text-body leading-normal text-ink placeholder:text-ink-3 transition-[border-color] duration-(--dur-1) ease-(--ease) outline-none focus-visible:outline-2 focus-visible:outline-solid focus-visible:outline-offset-0 focus-visible:outline-ring",
        autoGrow
          ? "resize-none overflow-hidden border-0 bg-transparent"
          : "resize-y border border-edge bg-surface focus-visible:border-transparent",
        "aria-invalid:border-danger disabled:cursor-not-allowed disabled:bg-surface-2 disabled:text-ink-3 read-only:border-transparent read-only:bg-surface-2",
        className
      )}
      {...props}
    />
  )
}

export { Textarea }

import * as SheetPrimitive from "@radix-ui/react-dialog"
import { XIcon } from "lucide-react"
import * as React from "react"

import { Button } from "@/components/ui/button"
import { fromAnExtension } from "@/lib/from-an-extension"
import { __ } from "@/lib/i18n"
import { cn } from "@/lib/utils"
import { ScrollArea } from "@/components/ui/scroll-area"

type Guard = {
  /** Whether the footer is asking before the changes are lost. */
  asking: boolean
  /** A field in the body changed. */
  changed: () => void
  stay: () => void
  leave: () => void
}

const SheetGuard = React.createContext<Guard | null>(null)

/**
 * A panel from the side. With `guard`, closing it after a field in its
 * SheetBody changed asks first, in its SheetFooter: by Esc, by the close
 * button, outside it, or by a SheetClose such as Cancel. A save that closes
 * the panel itself, by `open`, never asks.
 */
function Sheet({
  guard = false,
  open,
  onOpenChange,
  ...props
}: React.ComponentProps<typeof SheetPrimitive.Root> & { guard?: boolean }) {
  const [changed, setChanged] = React.useState(false)
  const [asking, setAsking] = React.useState(false)
  const [seenOpen, setSeenOpen] = React.useState(open)

  // Each opening starts with nothing changed.
  if (seenOpen !== open) {
    setSeenOpen(open)
    setChanged(false)
    setAsking(false)
  }

  const root = (
    <SheetPrimitive.Root
      data-slot="sheet"
      open={open}
      onOpenChange={(next) => {
        if (!next && guard && changed) {
          setAsking(true)
        } else {
          onOpenChange?.(next)
        }
      }}
      {...props}
    />
  )

  if (!guard) {
    return root
  }

  return (
    <SheetGuard.Provider
      value={{
        asking,
        changed: () => {
          setChanged(true)
          setAsking(false)
        },
        stay: () => setAsking(false),
        leave: () => onOpenChange?.(false),
      }}
    >
      {root}
    </SheetGuard.Provider>
  )
}

function SheetTrigger({
  ...props
}: React.ComponentProps<typeof SheetPrimitive.Trigger>) {
  return <SheetPrimitive.Trigger data-slot="sheet-trigger" {...props} />
}

function SheetClose({
  ...props
}: React.ComponentProps<typeof SheetPrimitive.Close>) {
  return <SheetPrimitive.Close data-slot="sheet-close" {...props} />
}

function SheetPortal({
  ...props
}: React.ComponentProps<typeof SheetPrimitive.Portal>) {
  return <SheetPrimitive.Portal data-slot="sheet-portal" {...props} />
}

function SheetOverlay({
  className,
  ...props
}: React.ComponentProps<typeof SheetPrimitive.Overlay>) {
  return (
    <SheetPrimitive.Overlay
      data-slot="sheet-overlay"
      className={cn(
        "fixed inset-0 z-(--z-overlay) bg-scrim duration-(--dur-3) ease-(--ease) data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=closed]:animate-out data-[state=closed]:fade-out-0",
        className
      )}
      {...props}
    />
  )
}

function SheetContent({
  className,
  children,
  side = "right",
  onInteractOutside,
  ...props
}: React.ComponentProps<typeof SheetPrimitive.Content> & {
  side?: "top" | "right" | "bottom" | "left"
}) {
  return (
    <SheetPortal>
      <SheetOverlay />
      <SheetPrimitive.Content
        data-slot="sheet-content"
        className={cn(
          "fixed z-(--z-overlay) flex flex-col gap-4 bg-surface text-ink shadow-modal duration-(--dur-3) ease-(--ease) data-[state=open]:animate-in data-[state=closed]:animate-out",
          side === "right" &&
            "inset-y-0 end-0 h-full w-full max-w-(--sheet-w) rounded-s-xl data-[state=closed]:slide-out-to-right data-[state=open]:slide-in-from-right",
          side === "left" &&
            "inset-y-0 start-0 h-full w-full max-w-(--sheet-w) rounded-e-xl data-[state=closed]:slide-out-to-left data-[state=open]:slide-in-from-left",
          side === "top" &&
            "inset-x-0 top-0 h-auto rounded-b-xl data-[state=closed]:slide-out-to-top data-[state=open]:slide-in-from-top",
          side === "bottom" &&
            "inset-x-0 bottom-0 h-auto rounded-t-xl data-[state=closed]:slide-out-to-bottom data-[state=open]:slide-in-from-bottom",
          className
        )}
        onInteractOutside={(event) => {
          if (fromAnExtension(event.target)) {
            event.preventDefault()
          }

          onInteractOutside?.(event)
        }}
        {...props}
      >
        {children}
        <SheetPrimitive.Close asChild>
          <Button
            variant="ghost"
            size="icon-sm"
            className="absolute end-3 top-3"
          >
            <XIcon />
            <span className="sr-only">{__("Close")}</span>
          </Button>
        </SheetPrimitive.Close>
      </SheetPrimitive.Content>
    </SheetPortal>
  )
}

function SheetHeader({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="sheet-header"
      className={cn("flex min-w-0 flex-col gap-1 pt-4 pe-12 ps-6 wrap-anywhere", className)}
      {...props}
    />
  )
}

/**
 * What a side sheet holds, between its header and its footer: it scrolls in
 * here, so the heading stays at the top and the footer's buttons stay in view
 * at the bottom, however short the window (issue 1216). Its one column is the
 * sheet's width, so a long word or title never pushes a field past the edge
 * (issue 1347). Every sheet with a header has one (issue 1349).
 */
function SheetBody({ className, ...props }: React.ComponentProps<typeof ScrollArea>) {
  const guard = React.useContext(SheetGuard)

  return (
    <ScrollArea
      data-slot="sheet-body"
      className={cn("grid flex-1 grid-cols-1 content-start gap-4 px-6 pb-4 wrap-anywhere", className)}
      onChange={(event) => {
        // A dialog opened from here, such as the media picker, isn't the panel's own field.
        if (event.currentTarget.contains(event.target as Node)) {
          guard?.changed()
        }
      }}
      {...props}
    />
  )
}

/**
 * A side sheet's buttons, always in view under its body: Cancel, then the
 * main one, at the end. In a sheet with `guard` it asks before changes are
 * lost, in the buttons' place.
 */
function SheetFooter({ className, children, ...props }: React.ComponentProps<"div">) {
  const guard = React.useContext(SheetGuard)
  const asking = guard?.asking === true

  return (
    <div
      data-slot="sheet-footer"
      className={cn("mt-auto flex flex-wrap items-center justify-end gap-2 border-t border-line px-6 py-3", className)}
      {...props}
    >
      {asking && (
        <>
          <p role="alert" className="me-auto text-body text-ink">
            {__("Leave without saving?")}
          </p>
          <Button type="button" variant="ghost" autoFocus onClick={guard.stay}>
            {__("Keep editing")}
          </Button>
          <Button type="button" onClick={guard.leave}>
            {__("Leave")}
          </Button>
        </>
      )}
      {/* Kept while it asks, so the form keeps its buttons. */}
      <div className={asking ? "hidden" : "contents"}>{children}</div>
    </div>
  )
}

function SheetTitle({
  className,
  ...props
}: React.ComponentProps<typeof SheetPrimitive.Title>) {
  return (
    <SheetPrimitive.Title
      data-slot="sheet-title"
      className={cn("text-lead font-semibold text-ink", className)}
      {...props}
    />
  )
}

function SheetDescription({
  className,
  ...props
}: React.ComponentProps<typeof SheetPrimitive.Description>) {
  return (
    <SheetPrimitive.Description
      data-slot="sheet-description"
      className={cn("text-body text-ink-2", className)}
      {...props}
    />
  )
}

export {
  Sheet,
  SheetTrigger,
  SheetClose,
  SheetContent,
  SheetHeader,
  SheetBody,
  SheetFooter,
  SheetTitle,
  SheetDescription,
}

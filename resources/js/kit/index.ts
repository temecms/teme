/**
 * The admin's component kit (issue 821): the components a plugin's own page may
 * draw with, re-exported from the admin's own modules. A plugin imports them by
 * name, and the import map resolves `@teme/kit` to the admin's copy, so a plugin
 * page looks and behaves like the admin's own. Only existing components are
 * listed here; nothing is added in kit 1 except by a new part, and nothing is
 * removed while adminApi is 1.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

export { PluginAreaPage } from '@/components/patterns/plugin-area-page';
export { ListPage } from '@/components/patterns/list-page';
export { FormPage } from '@/components/patterns/form-page';
export { DetailPage } from '@/components/patterns/detail-page';
export { PageHeader } from '@/components/patterns/page-header';
export { InPageNav } from '@/components/patterns/in-page-nav';

export { Button, buttonVariants } from '@/components/ui/button';
export { Input } from '@/components/ui/input';
export { Textarea } from '@/components/ui/textarea';
export {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectLabel,
    SelectSeparator,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
export { Combobox } from '@/components/ui/combobox';
export { Checkbox } from '@/components/ui/checkbox';
export {
    RadioGroup,
    RadioGroupCard,
    RadioGroupChoice,
    RadioGroupItem,
} from '@/components/ui/radio-group';
export { Switch } from '@/components/ui/switch';
export { Segmented, SegmentedItem } from '@/components/ui/segmented';
export { Field, FieldInline } from '@/components/ui/field';

export { toast } from 'sonner';
export { Notice } from '@/components/ui/notice';
export { EmptyState } from '@/components/list/empty-state';
export { Skeleton } from '@/components/ui/skeleton';
export { Spinner } from '@/components/ui/spinner';
export { ErrorState } from '@/components/ui/error-state';
export { Progress } from '@/components/ui/progress';

export {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuShortcut,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
export {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
export {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
export {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
export {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';

export { DataTable } from '@/components/list/data-table';
export { LongText } from '@/components/list/long-text';
export { BulkBar } from '@/components/list/bulk-bar';
export { ColumnChooser } from '@/components/list/column-chooser';
export { FilterRow } from '@/components/list/filter-row';
export { Pager } from '@/components/list/pager';
export { SortableList } from '@/components/patterns/sortable-list';
export { StatusPill } from '@/components/ui/status-pill';
export { TermChips } from '@/components/ui/term-chips';
export { Badge } from '@/components/ui/badge';
export { Kbd } from '@/components/ui/kbd';
export { Panel, PanelBody, PanelHeader } from '@/components/ui/panel';
export { PluginMark } from '@/components/ui/plugin-mark';

export { usePluginPage } from './use-plugin-page';
export type { PluginPage, PluginPageAnswer } from './use-plugin-page';
export { FullScreen } from '@/components/plugins/full-screen';
export { SitePreview } from '@/components/plugins/site-preview';
export type {
    PluginEditor,
    EditorPartProps,
    FieldPartProps,
    FormPreviewProps,
    PickerPartProps,
} from '@/components/plugins/spot-props';
export { openMediaPicker } from '@/components/media/media-picker';
export { Icon } from '@/components/ui/icon';

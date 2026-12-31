import type { ImageEdits } from '@/lib/image-edits';
import type { ListPages } from '@/types/list-pages';

export type FeaturedImage = {
    id: string;
    title: string;
    thumbUrl: string | null;
    alt: string | null;
    decorative: boolean;
};

export type MediaKind = 'image' | 'video' | 'audio' | 'document';

/** The item open in the editor, which uploads made there record (I-553), and what to call it: "post", "page", "region". */
export type UploadTarget = { id: string; noun: string };

/** The item a file was uploaded for (I-553), as the drawer names it. */
export type UploadedFor = {
    id: string;
    title: string;
    status: string;
    trashed: boolean;
};

export type MediaRow = {
    id: string;
    kind: MediaKind;
    title: string;
    filename: string;
    extension: string;
    width: number | null;
    height: number | null;
    sizeBytes: number;
    thumbUrl: string | null;
    processing: 'pending' | 'ready' | 'failed';
    uses: number;
    hasAlt: boolean;
    alt: string | null;
    credit: string | null;
    licence: string | null;
    trashed: boolean;
    createdAt: string;
    uploaderName: string | null;
    /** The site an imported file came from; the library alone sends it. */
    importedFrom?: string | null;
    /** Words for the tile's facts line in place of its use count: a source's item says who made it. */
    fact?: string | null;
    /** A source's item that is a library file already. */
    here?: boolean;
};

/** A tab a plugin adds to the media picker. */
export type MediaSourceTab = {
    plugin: string;
    id: string;
    label: string;
    icon: string;
    /** Choices beside its search box, each with a first one that narrows nothing. */
    filters: {
        id: string;
        label: string;
        any: string;
        options: { value: string; label: string }[];
    }[];
};

/** One item in a plugin source's search; its picture comes through Teme. */
export type MediaSourceItem = {
    id: string;
    title: string;
    width: number;
    height: number;
    credit: string;
    licence: string;
    thumbUrl: string | null;
    /** What the source offers for the library (issue 1938); null when it gives it only once the picture is used. */
    alt: string | null;
    caption: string | null;
    /** The name the file will have, with no extension, and the extension when the source says it. */
    fileName: string;
    extension: string;
    /** The library file it became when it was brought in before; null when it wasn't. */
    mediaId: string | null;
};

/** What Suggest alt text offers this viewer for this image (I-321): where it would be sent, and their hourly limit. */
export type AltTextOffer = { sentTo: string[]; hourlyLimit: number };

export type MediaDetailsData = MediaRow & {
    mimeType: string;
    caption: string | null;
    focalX: number;
    focalY: number;
    previewUrl: string | null;
    /** How an image is turned, flipped and cropped from its original, the original's width and height, and a picture of it whole; null for not at all (issue 79). */
    edits: (ImageEdits & { of: [number, number]; wholeUrl: string }) | null;
    fileUrl: string | null;
    /** The file's public address, for Copy: an image's widest copy (originals are private), else the file itself. */
    fileAddress: string | null;
    processingError: string | null;
    workingUses: number;
    publishedUses: number;
    updatedAt: string;
    trashedAt: string | null;
    uploadedFor: UploadedFor | null;
    can: { edit: boolean; delete: boolean };
    altText: AltTextOffer | null;
    /** How many people use it as their picture; never who (I-3410). */
    pictureOf: number;
    /** Whether it is the site's logo, which the header shows. */
    siteLogo: boolean;
};

export type MediaUsage = {
    id: string;
    title: string;
    type: string;
    status: string;
    published: boolean;
};

/** One month of the Date select: its value ("2026-10") and its words ("October 2026"). */
export type MediaMonth = { value: string; label: string };

export type MediaIndexPage = {
    rows: MediaRow[];
    newer: string | null;
    older: string | null;
    paging: ListPages;
    tabs: { key: string; label: string; count: number }[];
    filtered: boolean;
    trashDays: number;
    filters: Record<string, string | undefined>;
    months: MediaMonth[];
    siteTimezone: string;
    uploadedFor: { id: string; title: string } | null;
    chips: { missingAlt: number; unused: number; imported: number };
};

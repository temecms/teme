import type { EditorDocument } from '@/types';

/** A part a plugin draws in a spot of one of Teme's screens, as the server gives it (issue 1362). */
export type PluginSpotEntry = {
    code: string;
    id: string;
    /** The plugin's name, which marks the part. */
    plugin: string;
    label: string;
    icon: string;
    /** The key of the plugin's own field it draws, for a field's control. */
    field: string | null;
    /** Where on the screen it stands; null where its place has one position. */
    at: 'top' | 'bottom' | 'side' | null;
    script: string;
    style: string | null;
};

/**
 * The article open in the editor, as a plugin's part reads and changes it.
 * Each change is one the person can undo, and is saved with the article.
 */
export type PluginEditor = {
    item: { id: string; type: string };
    title: () => string;
    setTitle: (title: string) => void;
    /** The article's words, a blank line between blocks. */
    text: () => string;
    /** The words selected now; '' for none. */
    selection: () => string;
    document: () => EditorDocument;
    /** Puts another document in the article's place. */
    setDocument: (document: EditorDocument) => boolean;
    /** Replaces the first place these words stand, inside one block; false when they aren't there. */
    replace: (words: string, replacement: string) => boolean;
    /** Puts the cursor on the first place these words stand; false when they aren't there. */
    show: (words: string) => boolean;
    /** Puts a picture of the library where the cursor is. */
    insertImage: (mediaId: string) => boolean;
    undo: () => void;
    /** Saves the draft, so the plugin's own server code reads what is typed; false when it couldn't. */
    save: () => Promise<boolean>;
};

/** What a part beside the article is given. */
export type EditorPartProps = { editor: PluginEditor };

/** What a part drawing one of the plugin's own fields is given. */
export type FieldPartProps = {
    /** The control's id, which its label names. */
    id: string;
    /** The id of the words that describe it, when it has some. */
    describedBy: string | undefined;
    value: unknown;
    /** Changes the value; null clears it. Saved with the article or the form, and checked as the field's type. */
    onChange: (value: unknown) => void;
    /** The article open in the editor; null in a settings or record form. */
    editor: PluginEditor | null;
};

/** What a preview beside a section of a plugin's form is given. */
export type FormPreviewProps = {
    /** What the form holds now, by key, given again at each change. Never a secret. */
    values: Record<string, unknown>;
};

/** A whole screen a plugin draws in Teme's place, as an administrator chose (issue 1362). */
export type PluginScreenEntry = PluginSpotEntry & {
    /** The screen's key: home, media, comments or a type's. */
    screen: string;
    /** The choice it is, in Provider choices. */
    slot: string;
    /** The screen's own name, for the tab and the breadcrumb. */
    title: string;
    /** Whether this person may give the screen back to Teme for everyone. */
    canChoose: boolean;
};

/** What a plugin's version of a screen is given. */
export type ScreenPartProps = { screen: string };

/** A part on any screen: `screen` is that screen's address after /admin/, or home. */
export type PluginPartEntry = PluginSpotEntry & { screen: string };

/** What a part above or below a list is given: the key of the type listed, or `media`. */
export type ListPartProps = { list: string };

/** What a part in a file's details is given. */
export type MediaPartProps = {
    media: {
        id: string;
        title: string;
        filename: string;
        kind: string;
        previewUrl: string | null;
    };
};

/** What a part in the picture picker is given. */
export type PickerPartProps = {
    /** Chooses a picture of the library, such as one the plugin's action just brought in. */
    choose: (mediaId: string) => Promise<void>;
    /** Whether several pictures may be chosen. */
    several: boolean;
};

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
    /** Changes the value; null clears it. Saved with the article, and checked as the field's type. */
    onChange: (value: unknown) => void;
    editor: PluginEditor | null;
};

/** What a part above a list is given: the key of the type listed, or `media`. */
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

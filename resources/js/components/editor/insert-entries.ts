import type { Editor } from '@tiptap/core';
import { __ } from '@/lib/i18n';
import { ulid } from '@/lib/ulid';
import type {
    CardManifestEntry,
    PluginCardEntry,
    ThemeCardEntry,
} from '@/types';
import type { RegionEntry } from './region-entry';

/** The theme region's type, the only one a region card is offered in. */
const REGION = 'region';

/** The group every plugin's cards are listed under in the picker. */
const PLUGIN_GROUP = 'From plugins';

/** Inserts a new card of this kind, with a fresh ID and the manifest's defaults, and selects it. */
export function insertCard(
    editor: Editor,
    card: CardManifestEntry,
    given: Record<string, unknown> = {},
): void {
    const attrs = Object.fromEntries(
        card.attributes.map((attribute) => [
            attribute.name,
            attribute.default ?? null,
        ]),
    );

    const id = ulid();

    editor
        .chain()
        .focus()
        .insertContent({ type: card.name, attrs: { ...attrs, ...given, id } })
        .run();

    // The new card is selected, so the person is in it, not on the line after.
    editor.state.doc.descendants((node, pos) => {
        if (node.attrs.id === id) {
            editor.commands.setNodeSelection(pos);
        }

        return node.attrs.id !== id;
    });
}

/**
 * Every card from the server's manifest that may be inserted, as + Insert
 * and the slash menu offer them; a card only the importer adds is left out
 * (I-329), and a region's card is offered only in a theme's region. Both menus are searched, so neither has a budget.
 */
export function cardEntries(cards: CardManifestEntry[]): RegionEntry[] {
    return cards
        .filter((card) => card.inMenus)
        .map((card, index): RegionEntry => ({
            id: `card:${card.name}`,
            owner: 'core',
            label: card.menuLabel,
            description: card.description,
            icon: card.icon,
            group: card.group,
            order: 100 + index,
            keywords: card.keywords,
            // A region's card is offered only while editing a theme's region (I-3127).
            when: card.regionOnly
                ? (context) => context.contentType === REGION
                : undefined,
            run: ({ editor }) => insertCard(editor, card),
        }));
}

/** Inserts a new plugin's or theme's card of this kind, with a fresh ID and no values yet, and selects it. */
export function insertDeclaredCard(
    editor: Editor,
    type: 'plugin-card' | 'theme-card',
    key: string,
): void {
    const id = ulid();

    editor
        .chain()
        .focus()
        .insertContent({ type, attrs: { id, card: key, values: {} } })
        .run();

    editor.state.doc.descendants((node, pos) => {
        if (node.attrs.id === id) {
            editor.commands.setNodeSelection(pos);
        }

        return node.attrs.id !== id;
    });
}

/**
 * The running plugins' cards, each where its manifest says it may go: in a
 * theme's region, in an article, or both. Each sits under one "From plugins"
 * group, its second line the card's own description and the plugin (docs/guides/developers/plugins/cards.md).
 */
export function pluginCardEntries(cards: PluginCardEntry[]): RegionEntry[] {
    return cards.map((card, index): RegionEntry => ({
        id: `plugin-card:${card.key}`,
        owner: card.code,
        label: card.label,
        description:
            card.description === ''
                ? __('From :plugin', { plugin: card.plugin })
                : `${card.description} ${__('· from :plugin', { plugin: card.plugin })}`,
        icon: card.icon,
        group: PLUGIN_GROUP,
        order: 500 + index,
        keywords: [...card.keywords, card.plugin],
        when: (context) =>
            context.contentType === REGION
                ? card.places.includes('regions')
                : card.places.includes('articles'),
        run: ({ editor }) =>
            insertDeclaredCard(editor, 'plugin-card', card.key),
    }));
}

/**
 * The region's theme's own cards, offered only in a theme's region, under
 * the theme (docs/guides/developers/themes/regions.md).
 */
export function themeCardEntries(cards: ThemeCardEntry[]): RegionEntry[] {
    return cards.map((card, index): RegionEntry => ({
        id: `theme-card:${card.key}`,
        owner: `theme:${card.theme}`,
        label: card.label,
        description: card.description,
        icon: card.icon,
        group: card.themeName,
        order: 400 + index,
        keywords: [...card.keywords, card.themeName],
        when: (context) => context.contentType === REGION,
        run: ({ editor }) => insertDeclaredCard(editor, 'theme-card', card.key),
    }));
}

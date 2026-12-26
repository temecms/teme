/** A card's setting in words: text and numbers as they are, a list or a group of settings as JSON (issue 1661). */
export function settingWords(value: unknown): string {
    return typeof value === 'object' && value !== null
        ? JSON.stringify(value)
        : String(value);
}

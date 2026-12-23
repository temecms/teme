/** Whether two names read the same, whatever their case and spaces (issue 1192). */
export function sameName(one: string, other: string): boolean {
    const plain = (name: string) =>
        name.replace(/\s+/g, '').toLocaleLowerCase('en-US');

    return plain(one) === plain(other);
}

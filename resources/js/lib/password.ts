/**
 * The site's shortest password, read from the rules the server sends for
 * the browser's password manager ("minlength: 12; maxlength: 256;"), so a
 * field's hint names the number the site's setting holds. Null when the
 * rules name none, or 1: any length is allowed, so there's nothing to say
 * (issue 1239).
 */
export function passwordMinimum(rules: string): number | null {
    const found = /minlength:\s*(\d+)/.exec(rules);

    return found === null || Number(found[1]) <= 1 ? null : Number(found[1]);
}

/** A new password with fewer characters than this needs a tick (issue 1241); NewPassword::SHORT_BELOW is the server's. */
export const SHORT_BELOW = 8;

/** How many characters a password has, counted as the server counts them. */
export function passwordLength(password: string): number {
    return Array.from(password).length;
}

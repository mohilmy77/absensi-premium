/**
 * Generate up to 2 uppercase initials from a person's name.
 * Uses the first letter of the first two words, or the first 2 characters for single-word names.
 */
export function getInitials(name, fallback = 'EM') {
    const cleaned = String(name || '').trim();
    if (!cleaned) {
        return fallback;
    }

    const words = cleaned.split(/\s+/).filter(Boolean);
    if (words.length >= 2) {
        return (words[0][0] + words[1][0]).toUpperCase();
    }

    return words[0].slice(0, 2).toUpperCase();
}

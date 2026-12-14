const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/**
 * Format a YYYY-MM-DD or ISO timestamp string into a clean, readable date like "14 Dec 2026"
 * without UTC timezone off-by-one shifts.
 */
export function formatDate(value, fallback = '—') {
    if (!value) return fallback;
    const str = String(value).trim();
    const match = str.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (match) {
        const year = Number(match[1]);
        const monthIdx = Number(match[2]) - 1;
        const day = Number(match[3]);
        if (monthIdx >= 0 && monthIdx < 12 && day >= 1 && day <= 31) {
            return `${day} ${MONTHS[monthIdx]} ${year}`;
        }
    }

    const parsed = new Date(str);
    if (Number.isNaN(parsed.getTime())) return str;

    return parsed.toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

/**
 * Format an ISO datetime string into a readable date & time like "14 Dec 2026, 2:30 PM".
 */
export function formatDateTime(value, fallback = '—') {
    if (!value) return fallback;
    const parsed = new Date(value);
    if (Number.isNaN(parsed.getTime())) return String(value);

    return parsed.toLocaleString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: true,
    });
}

/**
 * Format Naira decimal amount into Nigerian Naira currency string.
 * e.g., 25000.00 => "₦25,000.00"
 *
 * @param {number|string} amount
 * @param {boolean} includeSymbol
 * @returns {string}
 */
export function formatNaira(amount, includeSymbol = true) {
    if (amount === null || amount === undefined || amount === '' || isNaN(Number(amount))) {
        return includeSymbol ? '₦0.00' : '0.00';
    }

    const val = Number(amount);
    const formatted = new Intl.NumberFormat('en-NG', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(val);

    return includeSymbol ? `₦${formatted}` : formatted;
}

/**
 * Normalizes user input into standard 2-decimal Naira string.
 *
 * @param {number|string} value
 * @returns {string}
 */
export function parseNaira(value) {
    if (!value || isNaN(Number(value))) return '0.00';
    return Number(value).toFixed(2);
}

/**
 * Backward-compatible passthrough (Naira is now used directly).
 */
export function nairaToKobo(naira) {
    return naira;
}

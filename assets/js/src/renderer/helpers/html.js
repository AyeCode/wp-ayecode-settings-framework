// Small HTML escaping helpers, matching original behaviour where needed.

export function escapeAttr(val) {
    return String(val)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

export function escapeText(val) {
    // For plain text nodes; keep simple.
    return String(val)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

// Utility used where original code only escaped double quotes in placeholders etc.
export function escapeDoubleQuotes(val) {
    return String(val).replace(/"/g, '&quot;');
}

// A value as a JavaScript string literal that is safe inside a double quoted HTML
// attribute holding an Alpine expression, e.g. x-text="isLoading ? strings.processing : ${jsStringAttr(label)}".
// Entities in the value are decoded first: the attribute would decode them anyway, and
// an &quot; or &#039; decoded after the literal was built would end the string early.
export function jsStringAttr(val) {
    let text = String(val ?? '');
    if (text.indexOf('&') !== -1 && typeof document !== 'undefined') {
        const decoder = document.createElement('textarea');
        decoder.innerHTML = text;
        text = decoder.value;
    }
    return escapeAttr(JSON.stringify(text));
}

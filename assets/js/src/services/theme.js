// The page always opens light. Dark is only ever an explicit choice made with the
// toggle: the operating system's preference is deliberately not consulted.
// Admin_Page prints a small script that reads the same key before first paint.
const STORAGE_KEY = 'asf_theme';

export function initTheme(ctx) {
    ctx.theme = localStorage.getItem(STORAGE_KEY) === 'dark' ? 'dark' : 'light';
    ctx.$watch?.('theme', (v) => localStorage.setItem(STORAGE_KEY, v));
}
export function toggleTheme(ctx) {
    ctx.theme = ctx.theme === 'light' ? 'dark' : 'light';
}

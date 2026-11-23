export function showNotification(ctx, message, type = 'info') {
    // Try aui_toast first (preferred method for notifications)
    if (typeof window.aui_toast === 'function') {
        window.aui_toast('asf-settings-framework-' + type, type, message);
    }
    // Fallback to aui_modal for critical errors
    else if (typeof window.aui_modal === 'function') {
        const title = type === 'error' ? 'Error' : (type === 'success' ? 'Success' : 'Notice');
        window.aui_modal(title, message, '', true, 'text-center', '', '');
    }
    // Last resort: native alert
    else {
        alert(message);
    }
}

// Toasts are fixed to the bottom of the window, where the save bar also sits. Publishing
// the bar's height lets the stylesheet lift them clear of it, including when the bar
// appears while a toast is already showing.
export function keepToastsAboveSaveBar() {
    const bar = document.querySelector('.asf-save-bar');
    if (!bar || typeof window.ResizeObserver !== 'function') return;
    new ResizeObserver(() => {
        document.documentElement.style.setProperty('--asf-save-bar-height', bar.offsetHeight + 'px');
    }).observe(bar);
}

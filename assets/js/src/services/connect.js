// assets/js/src/services/connect.js
//
// AyeCode Connect for full-page setup screens. Shared by the wizard and the builder,
// which hold the same state (isConnected, isMemberActive, isConnecting, isRefreshing)
// and differ only in what they do once the site is connected.

/**
 * Posts a connect action to the page's tool endpoint.
 *
 * @param {Object} ctx        The Alpine component; reads ctx.config.
 * @param {string} toolAction connect_site | get_connect_url | refresh_membership_status.
 * @returns {Promise<Object>} The decoded { success, data } answer.
 */
async function post(ctx, toolAction) {
	const config = ctx.config || {};
	const formData = new FormData();

	formData.append('action', config.tool_ajax_action || 'asf_tool_action_' + config.page_slug);
	formData.append('tool_action', toolAction);
	formData.append('nonce', config.tool_nonce || '');

	const response = await fetch(config.ajax_url || window.ajaxurl, { method: 'POST', body: formData });

	return response.json();
}

/**
 * Starts connecting the site: activates AyeCode Connect if needed, then sends the
 * person to authorise. Calls onConnected() when the site turns out to be connected
 * already.
 *
 * @param {Object}   ctx         The Alpine component.
 * @param {Function} onConnected Optional. Called with the server's data.
 */
export async function connectSite(ctx, onConnected = null) {
	ctx.isConnecting = true;

	try {
		const result = await post(ctx, 'connect_site');

		if (!result.success) {
			ctx.showNotification(result.data?.message || ctx.strings.connection_failed || 'Connection failed', 'error');
		} else if (result.data.already_connected) {
			ctx.isConnected = true;
			ctx.isMemberActive = true;
			if (typeof onConnected === 'function') onConnected(result.data);
		} else if (result.data.redirect_url) {
			window.location.href = result.data.redirect_url;
		} else {
			// The plugin was only just activated; the connect URL comes from a second call.
			const next = await post(ctx, 'get_connect_url');

			if (next.success && next.data.redirect_url) {
				window.location.href = next.data.redirect_url;
			} else {
				ctx.showNotification(next.data?.message || ctx.strings.connection_failed || 'Connection failed', 'error');
			}
		}
	} catch (error) {
		console.error('Connect site error:', error);
		ctx.showNotification(ctx.strings.connection_failed || 'Connection failed. Please try again.', 'error');
	} finally {
		ctx.isConnecting = false;
	}
}

/**
 * Re-reads the membership status of a connected site. Calls onChange() with the new
 * status.
 *
 * @param {Object}   ctx      The Alpine component.
 * @param {Function} onChange Optional. Called with (isMemberActive, data).
 */
export async function refreshMembershipStatus(ctx, onChange = null) {
	ctx.isRefreshing = true;

	try {
		const result = await post(ctx, 'refresh_membership_status');

		if (result.success) {
			ctx.isMemberActive = !!result.data.is_member_active;
			if (typeof onChange === 'function') onChange(ctx.isMemberActive, result.data);
		} else {
			ctx.showNotification(result.data?.message || 'Failed to refresh status', 'error');
		}
	} catch (error) {
		console.error('Refresh membership status error:', error);
		ctx.showNotification('Failed to refresh status. Please try again.', 'error');
	} finally {
		ctx.isRefreshing = false;
	}
}

/**
 * Shows a message with whatever AyeCode UI offers on the page.
 *
 * @param {string} message The message.
 * @param {string} type    success | error | info | warning.
 */
export function notify(message, type = 'info') {
	if (typeof window.aui_toast === 'function') {
		window.aui_toast('asf-setup-notification', type, message);
	} else if (typeof window.aui_alert === 'function') {
		window.aui_alert(message, type === 'error' ? 'danger' : type, 5);
	} else {
		console.warn(message);
	}
}

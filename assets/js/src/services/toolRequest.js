// One transport for tool actions.
//
// A product that registers its tools with the framework gets a REST route on its own
// namespace, localized as `tools_rest_url`. Everything else goes through the admin-ajax
// handler that has always been there.
//
// Which of the two a page load uses is settled BEFORE any work is attempted, with one
// idempotent GET of the tool list route. That matters: a tool step is not idempotent,
// so a step that failed after reaching the server must never be replayed on the other
// transport. Once a run starts on REST it stays on REST, and a failure is reported as a
// failure, carrying its run id so it can be resumed instead of restarted.

// null while undecided, then 'rest' or 'ajax'.
let sessionTransport = null;

// The in-flight (or settled) transport probe, so concurrent first requests share one GET.
let probePromise = null;

// Returned by parseJson() when the body is not JSON at all, which is different from an
// empty body and very different from a JSON error.
const UNPARSEABLE = Symbol('unparseable');

// Keys the result envelope owns. Everything else a tool returns is an extra and
// travels with the next step.
const RESERVED_KEYS = ['success', 'message', 'progress', 'next_step', 'total', 'file', 'run_id', 'code', 'id'];

/**
 * Thrown only for answers that prove the tool was never dispatched: WordPress's own
 * JSON from before or at dispatch. Those, and nothing else, are safe to run again on
 * the other transport.
 *
 * `pin` says whether the whole session should give up on REST. A route that is not
 * registered pins; a single unregistered tool only falls back for that request, so one
 * legacy action button on a migrated page does not drag everything else onto admin-ajax.
 */
class TransportError extends Error {
    constructor(message, pin = true) {
        super(message);
        this.pin = pin;
    }
}

function resolveFramework(fw) {
    return fw || window.ayecodeSettingsFramework || window.ayecodeWizardFramework || {};
}

/**
 * The transport in use for this page load, or null while undecided. Exposed for tests
 * and for anything that wants to report which route a run took.
 */
export function getToolTransport() {
    return sessionTransport;
}

/**
 * Clears the pinned transport so the next request probes again.
 */
export function resetToolTransport() {
    sessionTransport = null;
    probePromise = null;
}

/**
 * Settles the transport for this page load, probing once if it has not been settled.
 */
async function resolveTransport(fw) {
    if (sessionTransport) return sessionTransport;
    if (!fw.tools_rest_url) return 'ajax';

    if (!probePromise) probePromise = probeRest(fw);

    sessionTransport = (await probePromise) ? 'rest' : 'ajax';

    return sessionTransport;
}

/**
 * Asks the tool list route whether REST is usable here. It only reads describe(), so
 * it is safe to call and safe to have fail, which is exactly what a transport decision
 * needs: a firewall, a security plugin or a broken rewrite is found now rather than
 * halfway through a job that has already written rows.
 */
async function probeRest(fw, retried = false) {
    // rest_url() gives us a trailing slash; WordPress untrailingslashes the route, but
    // the canonical form works under both pretty and plain permalinks.
    const url = fw.tools_rest_url.replace(/\/$/, '');

    let response;
    try {
        response = await fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'X-WP-Nonce': fw.rest_nonce || '' }
        });
    } catch (e) {
        console.warn('Tool REST route unreachable, using admin-ajax for this page:', e.message);

        return false;
    }

    const data = await parseJson(response);

    if (response.status === 403 && data !== UNPARSEABLE && data?.code === 'rest_cookie_invalid_nonce' && !retried) {
        // A page left open long enough for the nonce to age out should not lose REST.
        const nonce = await refreshRestNonce(fw);

        if (nonce) return probeRest(fw, true);
    }

    if (!response.ok || data === UNPARSEABLE || ! Array.isArray(data)) {
        console.warn(`Tool REST route did not answer as expected (status ${response.status}), using admin-ajax for this page.`);

        return false;
    }

    return true;
}

async function parseJson(response) {
    const text = await response.text();
    if (!text) return null;
    try {
        return JSON.parse(text);
    } catch (e) {
        return UNPARSEABLE;
    }
}

/**
 * The envelope for a step whose outcome we do not know: the server may have done the
 * work, so the step is reported as failed and never repeated. The run id and the step
 * number ride along so the run can be resumed rather than started again.
 */
function transportFailure(fw, request, detail) {
    const strings = fw.strings || {};
    const template = strings.tool_step_failed || 'The server did not complete this step. It has not been retried, in case the work was already done.';
    const parts = [template];

    if (request.run_id) {
        parts.push(`(run_id: ${request.run_id}, step: ${request.step})`);
    }

    console.error(`Tool step failed on the REST route: ${detail}`);

    return {
        success: false,
        data: {
            message: parts.join(' '),
            code: 'asf_tool_transport_failed',
            detail,
            run_id: request.run_id || '',
            failed_step: request.step,
            next_step: null,
            progress: 0
        }
    };
}

/**
 * Asks WordPress for a fresh REST nonce. The admin-ajax `rest-nonce` action returns
 * the bare nonce as its body.
 */
async function refreshRestNonce(fw) {
    const url = `${fw.ajax_url}${fw.ajax_url.indexOf('?') === -1 ? '?' : '&'}action=rest-nonce`;
    const res = await fetch(url, { credentials: 'same-origin' });
    if (!res.ok) return '';
    const nonce = (await res.text()).trim();
    if (nonce) fw.rest_nonce = nonce;
    return nonce;
}

function buildRestBody(payload, files) {
    if (!files) {
        return { body: JSON.stringify(payload), headers: { 'Content-Type': 'application/json' } };
    }

    const form = new FormData();
    Object.entries(payload).forEach(([key, value]) => {
        form.append(key, value !== null && typeof value === 'object' ? JSON.stringify(value) : value);
    });
    Object.entries(files).forEach(([key, file]) => {
        if (file) form.append(key, file);
    });

    // Let the browser set the multipart boundary.
    return { body: form, headers: {} };
}

async function restRequest(fw, request, retried = false) {
    const { tool_action, step, run_id, input_data, files } = request;
    const url = `${fw.tools_rest_url}${encodeURIComponent(tool_action)}/run`;
    const payload = { step, run_id, args: input_data };
    const { body, headers } = buildRestBody(payload, files);

    let response;
    try {
        response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-WP-Nonce': fw.rest_nonce || '', ...headers },
            body
        });
    } catch (e) {
        // The connection failed, which does not mean the request was never processed:
        // PHP can finish the work and the connection can still drop before the answer
        // lands. Running it again on admin-ajax would do the work twice.
        return transportFailure(fw, request, e.message);
    }

    const data = await parseJson(response);

    // Answers that prove the tool was never dispatched, and only those, may be repeated
    // on the other transport. Both come from WordPress ahead of the callback.
    if (response.status === 404 && data !== UNPARSEABLE) {
        const unregistered = data?.code === 'asf_tool_not_found';

        if (unregistered || data?.code === 'rest_no_route') {
            throw new TransportError(
                unregistered ? `No REST tool named "${tool_action}".` : 'Tool REST route not found.',
                !unregistered
            );
        }
    }

    if (response.status === 403 && data !== UNPARSEABLE && data?.code === 'rest_cookie_invalid_nonce' && !retried) {
        // Rejected at authentication, so the tool never ran and the retry is safe. The
        // user should never see this happen.
        const nonce = await refreshRestNonce(fw);
        if (nonce) return restRequest(fw, request, true);
    }

    if (data === UNPARSEABLE) {
        // A gateway error page, a PHP fatal, a plugin printing output. The route exists
        // and answered, so the step may well have run.
        return transportFailure(fw, request, `response was not JSON (status ${response.status})`);
    }

    if (!response.ok) {
        const failure = data?.data && typeof data.data === 'object' ? data.data : {};
        return {
            success: false,
            data: {
                ...failure,
                message: data?.message || `Server responded with status: ${response.status}`,
                code: data?.code || 'asf_tool_failed'
            }
        };
    }

    return { success: data?.success !== false, data: data || {} };
}

async function ajaxRequest(fw, { tool_action, step, run_id, input_data, files }) {
    const fields = {
        action: fw.tool_ajax_action,
        nonce: fw.tool_nonce,
        tool_action,
        step,
        input_data: JSON.stringify(input_data || {})
    };
    if (run_id) fields.run_id = run_id;

    let init;
    if (files) {
        const form = new FormData();
        Object.entries(fields).forEach(([key, value]) => form.append(key, value));
        Object.entries(files).forEach(([key, file]) => { if (file) form.append(key, file); });
        init = { method: 'POST', body: form };
    } else {
        init = {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams(fields)
        };
    }

    const response = await fetch(fw.ajax_url, { credentials: 'same-origin', ...init });
    if (!response.ok) throw new Error(`Server responded with status: ${response.status}`);

    const data = await response.json();

    return { success: !!data?.success, data: data?.data || {} };
}

/**
 * Runs one step of a tool action and normalises the answer to { success, data }.
 *
 * Never runs a step twice: the transport is settled before the first request, and a
 * step that reached the server is reported as failed rather than repeated elsewhere.
 *
 * @param {Object}  options
 * @param {string}  options.tool_action The tool id / legacy ajax_action.
 * @param {number}  options.step        Step index, 0 starts a run.
 * @param {string}  options.run_id      Run id returned by the previous step.
 * @param {Object}  options.input_data  Arguments for the tool.
 * @param {Object}  options.files       Optional map of field name to File.
 * @param {Object}  options.fw          Optional localized object override (wizard pages).
 * @returns {Promise<{success: boolean, data: Object}>}
 */
export async function asfToolRequest({ tool_action, step = 0, run_id = '', input_data = {}, files = null, fw = null }) {
    const framework = resolveFramework(fw);
    const request = { tool_action, step, run_id, input_data, files };

    if (await resolveTransport(framework) === 'rest') {
        try {
            return await restRequest(framework, request);
        } catch (e) {
            if (!(e instanceof TransportError)) throw e;
            if (e.pin) sessionTransport = 'ajax';
            console.warn('Falling back to admin-ajax for this tool request:', e.message);
        }
    }

    return ajaxRequest(framework, request);
}

/**
 * Drives a tool to completion, carrying the run id and anything the tool asked to
 * have handed back on the next step.
 *
 * @param {string}   tool_action The tool id / legacy ajax_action.
 * @param {Object}   input       Arguments for the tool.
 * @param {Function} onStep      Called with { success, data } after every step.
 * @param {Object}   options     { fw } to override the localized object.
 * @returns {Promise<{success: boolean, data: Object}>} The final step's answer.
 */
export async function asfToolRunBatched(tool_action, input = {}, onStep = null, options = {}) {
    const fw = options.fw || null;
    const args = { ...input };
    let step = 0;
    let run_id = '';
    let result;

    // eslint-disable-next-line no-constant-condition
    while (true) {
        result = await asfToolRequest({ tool_action, step, run_id, input_data: args, fw });
        const data = result.data || {};

        if (data.run_id) run_id = data.run_id;

        // Extras travel with the next step. Legacy handlers have no server side run
        // state, so this is how things like import_filename survive the loop.
        Object.keys(data).forEach(key => {
            if (!RESERVED_KEYS.includes(key)) args[key] = data[key];
        });

        if (typeof onStep === 'function') onStep(result);

        if (!result.success) return result;

        const progress = Number(data.progress) || 0;
        const next = data.next_step;

        if (next === null || next === undefined || progress >= 100) return result;

        step = Number(next);

        // A short breath between steps keeps the UI responsive on fast batches.
        await new Promise(resolve => setTimeout(resolve, 20));
    }
}

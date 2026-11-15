/* global chrome, browser */
const api = globalThis.browser ?? globalThis.chrome;

const DEFAULT_SERVER = 'https://app.zamzamint.com';

async function settings() {
    const stored = await api.storage.local.get(['server', 'token', 'pairedCompany']);
    return {
        server: (stored.server || DEFAULT_SERVER).replace(/\/+$/, ''),
        token: stored.token || '',
        pairedCompany: stored.pairedCompany || '',
    };
}

async function pair(code, label, server) {
    const base = (server || DEFAULT_SERVER).replace(/\/+$/, '');
    const response = await fetch(`${base}/api/v1/purchase-import/pair`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify({ code, label }),
    });
    const body = await response.json().catch(() => ({}));

    if (!response.ok) {
        throw new Error(body.message || `Pairing failed (${response.status}).`);
    }

    await api.storage.local.set({
        server: base,
        token: body.data.token,
        pairedCompany: body.data.company || '',
    });

    return body.data;
}

async function upload(payload) {
    const { server, token } = await settings();

    if (!token) {
        throw new Error('Pair the extension first.');
    }

    const response = await fetch(`${server}/api/v1/purchase-import/items`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'Authorization': `Bearer ${token}`,
        },
        body: JSON.stringify(payload),
    });
    const body = await response.json().catch(() => ({}));

    if (!response.ok) {
        throw new Error(body.message || `Capture failed (${response.status}).`);
    }

    return body.data;
}

/**
 * The marketplace CDN may refuse the ERP server while the owner's browser can
 * still read the file. Fetch it here and hand the bytes to the ERP so the
 * import does not end up with a product that has no pictures.
 */
async function uploadMedia({ url, kind, sourceUrl, sortOrder = 0 }) {
    const { server, token } = await settings();

    if (!token) {
        throw new Error('Pair the extension first.');
    }

    const options = { referrerPolicy: 'no-referrer-when-downgrade' };

    if (sourceUrl) {
        options.referrer = sourceUrl;
    }

    const media = await fetch(url, options);

    if (!media.ok) {
        throw new Error(`The marketplace refused this file (${media.status}).`);
    }

    const blob = await media.blob();
    const limit = kind === 'video' ? 120 * 1024 * 1024 : 10 * 1024 * 1024;

    if (blob.size === 0 || blob.size > limit) {
        throw new Error('The media file is empty or too large.');
    }

    const form = new FormData();
    form.append('kind', kind);
    form.append('original_url', url);
    form.append('sort_order', String(sortOrder));
    form.append('file', blob, filename(url, kind, blob.type));

    const response = await fetch(`${server}/api/v1/purchase-import/media`, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'Authorization': `Bearer ${token}`,
        },
        body: form,
    });
    const body = await response.json().catch(() => ({}));

    if (!response.ok) {
        throw new Error(body.message || `Media upload failed (${response.status}).`);
    }

    return body.data;
}

function filename(url, kind, mime) {
    try {
        const name = new URL(url).pathname.split('/').pop();

        if (name) {
            return name;
        }
    } catch {
        // Fall through to a generated name.
    }

    return kind === 'video' ? 'media.mp4' : (mime === 'image/png' ? 'media.png' : 'media.jpg');
}

api.runtime.onMessage.addListener((message, _sender, sendResponse) => {
    (async () => {
        try {
            if (message.type === 'pair') {
                sendResponse({ ok: true, data: await pair(message.code, message.label, message.server) });
                return;
            }

            if (message.type === 'upload') {
                sendResponse({ ok: true, data: await upload(message.payload) });
                return;
            }

            if (message.type === 'uploadMedia') {
                sendResponse({ ok: true, data: await uploadMedia(message) });
                return;
            }

            if (message.type === 'settings') {
                sendResponse({ ok: true, data: await settings() });
                return;
            }

            sendResponse({ ok: false, error: 'Unknown request.' });
        } catch (error) {
            sendResponse({ ok: false, error: error.message || String(error) });
        }
    })();

    return true;
});

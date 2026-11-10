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

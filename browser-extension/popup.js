/* global chrome */
const api = globalThis.browser ?? globalThis.chrome;
const $ = (id) => document.getElementById(id);

const statusBox = $('status');

function setStatus(message, tone = '') {
    statusBox.textContent = message;
    statusBox.className = `status ${tone}`.trim();
}

function send(message) {
    return new Promise((resolve) => api.runtime.sendMessage(message, resolve));
}

async function load() {
    const response = await send({ type: 'settings' });

    if (response?.ok) {
        $('server').value = response.data.server;
        $('paired').textContent = response.data.token
            ? `Paired${response.data.pairedCompany ? ` · ${response.data.pairedCompany}` : ''}.`
            : 'Not paired yet.';
    }
}

$('pair').addEventListener('click', async () => {
    const code = $('code').value.replace(/\D/g, '');

    if (code.length !== 6) {
        setStatus('Enter the six-digit code from Purchasing → Supplier import.', 'bad');
        return;
    }

    setStatus('Pairing…');
    const response = await send({
        type: 'pair',
        code,
        server: $('server').value,
        label: navigator.userAgent.slice(0, 100),
    });

    if (!response?.ok) {
        setStatus(response?.error || 'Pairing failed.', 'bad');
        return;
    }

    $('code').value = '';
    $('paired').textContent = `Paired${response.data.company ? ` · ${response.data.company}` : ''}.`;
    setStatus('Paired. Open an Alibaba or 1688 product page and press Capture this page.', 'ok');
});

$('capture').addEventListener('click', async () => {
    const [tab] = await api.tabs.query({ active: true, currentWindow: true });

    if (!tab?.id || !/^https:\/\/([a-z0-9-]+\.)*(alibaba\.com|1688\.com)\//i.test(tab.url || '')) {
        setStatus('Open a product page on alibaba.com or 1688.com first.', 'bad');
        return;
    }

    setStatus('Reading this page…');

    const extracted = await new Promise((resolve) => api.tabs.sendMessage(tab.id, { type: 'extract' }, resolve));

    if (!extracted?.ok) {
        setStatus(extracted?.error || 'The page could not be read. Reload the product page and try again.', 'bad');
        return;
    }

    const payload = extracted.payload;
    const images = payload.items?.[0]?.images?.length || 0;
    const videos = payload.items?.[0]?.videos?.length || 0;

    setStatus(`Sending ${images} image(s), ${videos} video(s)…`);

    const response = await send({ type: 'upload', payload });

    if (!response?.ok) {
        setStatus(response?.error || 'Capture failed.', 'bad');
        return;
    }

    setStatus(`Captured. Open Purchasing → Supplier import to review it (capture #${response.data.id}).`, 'ok');
});

load();

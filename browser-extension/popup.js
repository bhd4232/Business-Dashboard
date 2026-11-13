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
    setStatus('Paired. Open an Alibaba, 1688 or Amazon product page and press Capture this page.', 'ok');
});

$('capture').addEventListener('click', async () => {
    const [tab] = await api.tabs.query({ active: true, currentWindow: true });

    if (!tab?.id || !/^https:\/\/([a-z0-9-]+\.)*(alibaba\.com|1688\.com|amazon\.com|amazon\.ae|amazon\.co\.uk|amazon\.de|amazon\.in)\//i.test(tab.url || '')) {
        setStatus('Open a product page on Alibaba, 1688 or Amazon first.', 'bad');
        return;
    }

    setStatus('Reading this page…');

    const extracted = await new Promise((resolve) => api.tabs.sendMessage(tab.id, { type: 'extract' }, resolve));

    if (!extracted?.ok) {
        setStatus(extracted?.error || 'The page could not be read. Reload the product page and try again.', 'bad');
        return;
    }

    const payload = extracted.payload;
    const item = payload.items?.[0];
    const images = item?.images || [];
    const videos = item?.videos || [];
    const media = [
        ...images.slice(0, 12).map((url) => ({ url, kind: 'image' })),
        ...videos.slice(0, 5).map((url) => ({ url, kind: 'video' })),
    ];
    const uploadedImages = [];
    const uploadedVideos = [];
    let serverFallback = 0;

    for (let index = 0; index < media.length; index++) {
        setStatus(`Uploading media ${index + 1}/${media.length}…`);

        const mediaResponse = await send({
            type: 'uploadMedia',
            url: media[index].url,
            kind: media[index].kind,
            sourceUrl: tab.url,
            sortOrder: index,
        });

        if (mediaResponse?.ok) {
            (media[index].kind === 'image' ? uploadedImages : uploadedVideos).push(mediaResponse.data.id);
        } else {
            serverFallback++;
        }
    }

    if (item) {
        item.uploaded_images = uploadedImages;
        item.uploaded_videos = uploadedVideos;
    }

    setStatus(`Sending ${images.length} image(s), ${videos.length} video(s)…`);

    const response = await send({ type: 'upload', payload });

    if (!response?.ok) {
        setStatus(response?.error || 'Capture failed.', 'bad');
        return;
    }

    setStatus(
        `Captured. Open Purchasing → Supplier import to review it (capture #${response.data.id}).`
        + (serverFallback > 0 ? ` ${serverFallback} media file(s) will be tried by the server.` : ''),
        'ok'
    );
});

load();

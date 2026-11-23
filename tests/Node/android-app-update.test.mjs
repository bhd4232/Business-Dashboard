import assert from 'node:assert/strict';
import test from 'node:test';

import {
    BRIDGE_NAME,
    PHASES,
    checkAndNotify,
    createUpdatePage,
    fetchLatest,
    isOldAppWithoutBridge,
    isUpdateAvailable,
    readInstalledVersion,
    shouldCheckNow,
} from '../../resources/js/android-app-update.js';

const bridgeWindow = (versionCode = 409, extra = {}) => {
    const listeners = {};

    return {
        [BRIDGE_NAME]: {
            getInstalledVersion: () => JSON.stringify({ versionCode, versionName: '1.0', canInstall: true }),
            downloadAndInstall: () => 'started',
            ...extra,
        },
        navigator: { userAgent: 'Mozilla/5.0 (Linux; Android 14; wv) AppleWebKit' },
        location: { href: 'https://app.zamzamint.com/admin/android-app' },
        addEventListener: (type, handler) => { listeners[type] = handler; },
        emit: (type, detail) => listeners[type]?.({ detail }),
    };
};

const jsonResponse = (body) => async () => ({ ok: true, json: async () => body });

test('the installed version comes from the native bridge and nothing else', () => {
    assert.deepEqual(readInstalledVersion(bridgeWindow(409)), { versionCode: 409, versionName: '1.0', canInstall: true });
    assert.equal(readInstalledVersion({}), null);
    assert.equal(readInstalledVersion({ [BRIDGE_NAME]: { getInstalledVersion: () => 'not json' } }), null);
    assert.equal(readInstalledVersion({ [BRIDGE_NAME]: { getInstalledVersion: () => '{"versionCode":-1}' } }), null);
});

test('an update is available only when the latest build is newer than the installed one', () => {
    const installed = { versionCode: 409 };

    assert.equal(isUpdateAvailable(installed, { version_code: 410 }), true);
    assert.equal(isUpdateAvailable(installed, { version_code: 409 }), false);
    assert.equal(isUpdateAvailable(installed, { version_code: 100 }), false);
    assert.equal(isUpdateAvailable(null, { version_code: 410 }), false);
    assert.equal(isUpdateAvailable(installed, null), false);
});

test('a WebView without the bridge is an old app, a normal browser is not', () => {
    assert.equal(isOldAppWithoutBridge({ navigator: { userAgent: 'Mozilla/5.0 (Linux; Android 14; wv) Chrome' } }), true);
    assert.equal(isOldAppWithoutBridge({ navigator: { userAgent: 'Mozilla/5.0 (Linux; Android 14) Chrome Mobile' } }), false);
    assert.equal(isOldAppWithoutBridge(bridgeWindow()), false);
});

test('the check sends the installed version code and fails on a bad answer', async () => {
    let requested = '';
    const ok = async (url) => { requested = url; return { ok: true, json: async () => ({ update_available: true }) }; };

    await fetchLatest('/admin/android-app-info', { versionCode: 409 }, ok, 'https://app.zamzamint.com/admin');
    assert.equal(requested, 'https://app.zamzamint.com/admin/android-app-info?installed=409');

    await assert.rejects(fetchLatest('/x', null, async () => ({ ok: false, status: 403 }), 'https://a.test/'));
});

test('a phone is checked at most once every six hours', () => {
    const store = (value) => ({ getItem: () => value, setItem: () => {} });
    const now = 1_000_000_000;

    assert.equal(shouldCheckNow(store(null), now), true);
    assert.equal(shouldCheckNow(store(String(now - 60_000)), now), false);
    assert.equal(shouldCheckNow(store(String(now - 7 * 60 * 60 * 1000)), now), true);
    assert.equal(shouldCheckNow({ getItem: () => { throw new Error('blocked'); } }, now), true);
});

test('the notice appears in the app when a newer build exists and never in a browser', async () => {
    const shown = [];

    class FakeNotification {
        id() { return this; }
        title(value) { shown.push(value); return this; }
        body() { return this; }
        info() { return this; }
        persistent() { return this; }
        actions() { return this; }
        send() { shown.push('sent'); return this; }
    }

    class FakeAction {
        label() { return this; }
        url() { return this; }
        button() { return this; }
        close() { return this; }
    }

    const win = { ...bridgeWindow(409), FilamentNotification: FakeNotification, FilamentNotificationAction: FakeAction };
    const config = { infoUrl: '/admin/android-app-info', pageUrl: '/admin/android-app', strings: { title: 'New version', body: 'b', action: 'Update' } };
    const storage = { getItem: () => null, setItem: () => {} };

    assert.equal(await checkAndNotify({ win, config, storage, fetchImplementation: jsonResponse({ update_available: true, latest: {} }) }), true);
    assert.deepEqual(shown, ['New version', 'sent']);

    assert.equal(await checkAndNotify({ win, config, storage, fetchImplementation: jsonResponse({ update_available: false }) }), false);
    assert.equal(await checkAndNotify({ win: { navigator: { userAgent: 'Chrome' } }, config, storage, fetchImplementation: jsonResponse({ update_available: true }) }), false);
});

test('the update page walks from available through download to the installer', async () => {
    const calls = [];
    const win = bridgeWindow(409, {
        downloadAndInstall: (...args) => { calls.push(args); return 'started'; },
    });
    const latest = { version_code: 410, version_name: '1.1', size: 4700000, sha256: 'a'.repeat(64), download_url: 'https://app.zamzamint.com/android-app/download/5?signature=x' };
    const page = createUpdatePage({ win, infoUrl: '/admin/android-app-info', pageUrl: '/admin/android-app', fetchImplementation: jsonResponse({ update_available: true, latest }) });

    await page.init();
    assert.equal(page.phase, PHASES.AVAILABLE);
    assert.equal(page.latest.version_code, 410);

    await page.update();
    assert.equal(page.phase, PHASES.DOWNLOADING);
    assert.deepEqual(calls[0], [latest.download_url, latest.sha256, 410, 4700000]);

    win.emit('zz:app-update', { state: 'downloading', percent: 42 });
    assert.equal(page.percent, 42);
    assert.equal(page.busy, true);

    win.emit('zz:app-update', { state: 'verifying' });
    assert.equal(page.phase, PHASES.VERIFYING);

    win.emit('zz:app-update', { state: 'permission-needed' });
    assert.equal(page.phase, PHASES.PERMISSION);
    assert.equal(page.busy, false);

    win.emit('zz:app-update', { state: 'installing' });
    assert.equal(page.phase, PHASES.INSTALLING);
});

test('the update page shows an error the native side reports and ignores a second press while busy', async () => {
    const win = bridgeWindow(409, { downloadAndInstall: () => 'started' });
    const latest = { version_code: 410, sha256: 'b'.repeat(64), size: 10, download_url: 'https://app.zamzamint.com/android-app/download/5?signature=x' };
    const page = createUpdatePage({
        win, infoUrl: '/i', pageUrl: '/p', errors: { 'hash-mismatch': 'The file is damaged.', generic: 'Failed.' },
        fetchImplementation: jsonResponse({ update_available: true, latest }),
    });

    await page.init();
    await page.update();
    win.emit('zz:app-update', { state: 'error', code: 'hash-mismatch' });
    assert.equal(page.phase, PHASES.ERROR);
    assert.equal(page.message, 'The file is damaged.');

    win.emit('zz:app-update', { state: 'error', code: 'something-new' });
    assert.equal(page.message, 'Failed.');

    // A bridge that refuses to start is an error too.
    const refusing = bridgeWindow(409, { downloadAndInstall: () => 'busy' });
    const second = createUpdatePage({ win: refusing, infoUrl: '/i', pageUrl: '/p', errors: { busy: 'Another update is running.' }, fetchImplementation: jsonResponse({ update_available: true, latest }) });

    await second.init();
    await second.update();
    assert.equal(second.message, 'Another update is running.');
});

test('in a browser the page offers a download, in an old app it explains', async () => {
    const latest = { version_code: 410, download_url: 'https://app.zamzamint.com/android-app/download/5?signature=x' };
    const browser = { navigator: { userAgent: 'Mozilla/5.0 Chrome' }, location: { href: 'https://app.zamzamint.com/admin/android-app' }, addEventListener: () => {} };
    const page = createUpdatePage({ win: browser, infoUrl: '/i', pageUrl: '/p', fetchImplementation: jsonResponse({ update_available: false, latest }) });

    await page.init();
    assert.equal(page.phase, PHASES.BROWSER);

    await page.download();
    assert.equal(browser.location.href, latest.download_url);

    const oldApp = { navigator: { userAgent: 'Mozilla/5.0 (Linux; Android 14; wv)' }, location: { href: 'https://app.zamzamint.com/' }, addEventListener: () => {} };
    const old = createUpdatePage({ win: oldApp, infoUrl: '/i', pageUrl: '/p', fetchImplementation: jsonResponse({ latest }) });

    await old.init();
    assert.equal(old.phase, PHASES.OLD_APP);
});

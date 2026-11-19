// The Android app updates itself from the ERP (owner request 2026-11-16). This module is the web side of it:
//   - it asks the native bridge (window.ZzAppUpdate, android/.../AppUpdateBridge.java) which version is installed,
//   - asks the ERP which build is the latest (GET /admin/android-app-info?installed=<versionCode>),
//   - shows a persistent notice when the phone is behind, and
//   - drives the "App update" page: Update downloads the APK, checks it, and hands it to Android's installer.
// A plain browser has no bridge: the page then offers the APK as an ordinary download.

export const BRIDGE_NAME = 'ZzAppUpdate';
export const NATIVE_EVENT = 'zz:app-update';
const CHECKED_AT_KEY = 'zz-android-app-update-checked-at';
const CHECK_EVERY_MS = 6 * 60 * 60 * 1000;

/** What the native bridge says about the installed app, or null in a browser / an app that has no bridge. */
export function readInstalledVersion(win = globalThis.window) {
    const bridge = win?.[BRIDGE_NAME];

    if (!bridge || typeof bridge.getInstalledVersion !== 'function') {
        return null;
    }

    try {
        const raw = JSON.parse(bridge.getInstalledVersion());
        const versionCode = Number(raw?.versionCode);

        if (!Number.isInteger(versionCode) || versionCode < 0) {
            return null;
        }

        return {
            versionCode,
            versionName: typeof raw.versionName === 'string' ? raw.versionName : '',
            canInstall: raw.canInstall !== false,
        };
    } catch {
        return null;
    }
}

export function isUpdateAvailable(installed, latest) {
    return Boolean(installed && latest) && Number(latest.version_code) > installed.versionCode;
}

/** An app that is a WebView of the ERP but has no update bridge: an older build, which cannot update itself. */
export function isOldAppWithoutBridge(win = globalThis.window) {
    return !readInstalledVersion(win) && /;\s*wv\)/.test(win?.navigator?.userAgent ?? '');
}

export async function fetchLatest(infoUrl, installed, fetchImplementation = globalThis.fetch, base = globalThis.location?.href) {
    const url = new URL(infoUrl, base);

    if (installed) {
        url.searchParams.set('installed', String(installed.versionCode));
    }

    const response = await fetchImplementation(url.toString(), {
        cache: 'no-store',
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
    });

    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }

    return response.json();
}

/** Only one check per 6 hours per phone, so opening pages is never slowed down by it. */
export function shouldCheckNow(storage, now = Date.now()) {
    try {
        const last = Number(storage?.getItem(CHECKED_AT_KEY));

        return !Number.isFinite(last) || now - last >= CHECK_EVERY_MS;
    } catch {
        return true;
    }
}

export function rememberCheck(storage, now = Date.now()) {
    try {
        storage?.setItem(CHECKED_AT_KEY, String(now));
    } catch {
        // A blocked storage just means the next page checks again.
    }
}

/** The persistent Filament notice "A new app version is available" with an Update button. */
export function showUpdateNotice(win, strings, pageUrl) {
    const Notification = win?.FilamentNotification;
    const Action = win?.FilamentNotificationAction;

    if (typeof Notification !== 'function' || typeof Action !== 'function') {
        return false;
    }

    new Notification()
        .id('zz-android-app-update')
        .title(strings.title)
        .body(strings.body)
        .info()
        .persistent()
        .actions([new Action('open').label(strings.action).url(pageUrl).button().close()])
        .send();

    return true;
}

const PHASES = {
    CHECKING: 'checking',
    BROWSER: 'browser',
    OLD_APP: 'old-app',
    UP_TO_DATE: 'up-to-date',
    AVAILABLE: 'available',
    DOWNLOADING: 'downloading',
    VERIFYING: 'verifying',
    PERMISSION: 'permission',
    INSTALLING: 'installing',
    ERROR: 'error',
};

export { PHASES };

/** The state of the "App update" page. Alpine reads it; the native bridge reports into it through zz:app-update events. */
export function createUpdatePage({ win = globalThis.window, infoUrl, pageUrl, errors = {}, fetchImplementation } = {}) {
    return {
        phase: PHASES.CHECKING,
        installed: null,
        latest: null,
        percent: 0,
        message: '',
        copied: false,

        init() {
            this.installed = readInstalledVersion(win);
            win.addEventListener(NATIVE_EVENT, (event) => this.onNative(event.detail ?? {}));

            return this.refresh();
        },

        async refresh() {
            this.phase = PHASES.CHECKING;

            try {
                const info = await fetchLatest(infoUrl, this.installed, fetchImplementation ?? win.fetch.bind(win), win.location?.href);
                this.latest = info.latest ?? null;
            } catch {
                this.message = errors.check ?? 'Could not check for a new version.';
                this.phase = PHASES.ERROR;

                return;
            }

            if (!this.installed) {
                this.phase = isOldAppWithoutBridge(win) ? PHASES.OLD_APP : PHASES.BROWSER;

                return;
            }

            this.phase = isUpdateAvailable(this.installed, this.latest) ? PHASES.AVAILABLE : PHASES.UP_TO_DATE;
        },

        get busy() {
            return [PHASES.DOWNLOADING, PHASES.VERIFYING, PHASES.INSTALLING].includes(this.phase);
        },

        /** Update (in the app): the bridge downloads the signed link, checks size and SHA-256, and opens Android's installer. */
        async update() {
            if (this.busy) {
                return;
            }

            this.message = '';

            // The link is signed for a few minutes, so a fresh one is fetched when the button is pressed.
            let latest = this.latest;

            try {
                latest = (await fetchLatest(infoUrl, this.installed, fetchImplementation ?? win.fetch.bind(win), win.location?.href)).latest ?? latest;
            } catch {
                this.message = errors.check ?? 'Could not check for a new version.';
                this.phase = PHASES.ERROR;

                return;
            }

            if (!latest?.download_url) {
                this.message = errors.missing ?? 'No update is available.';
                this.phase = PHASES.ERROR;

                return;
            }

            this.latest = latest;
            this.percent = 0;
            this.phase = PHASES.DOWNLOADING;

            const started = win[BRIDGE_NAME].downloadAndInstall(latest.download_url, latest.sha256, Number(latest.version_code), Number(latest.size));

            if (started !== 'started') {
                this.fail(started);
            }
        },

        /** Download (in a browser): the same signed link as an ordinary download. */
        async download() {
            try {
                const info = await fetchLatest(infoUrl, null, fetchImplementation ?? win.fetch.bind(win), win.location?.href);

                if (info.latest?.download_url) {
                    win.location.href = info.latest.download_url;
                }
            } catch {
                this.message = errors.check ?? 'Could not check for a new version.';
                this.phase = PHASES.ERROR;
            }
        },

        openInstallSettings() {
            win[BRIDGE_NAME]?.openInstallPermissionSettings?.();
        },

        async copyPageLink() {
            try {
                await win.navigator.clipboard.writeText(pageUrl);
                this.copied = true;
            } catch {
                this.copied = false;
            }
        },

        onNative(detail) {
            switch (detail.state) {
                case 'downloading':
                    this.phase = PHASES.DOWNLOADING;
                    this.percent = Math.max(0, Math.min(100, Number(detail.percent) || 0));
                    break;
                case 'verifying':
                    this.phase = PHASES.VERIFYING;
                    break;
                case 'permission-needed':
                    this.phase = PHASES.PERMISSION;
                    break;
                case 'installing':
                    this.phase = PHASES.INSTALLING;
                    break;
                case 'error':
                    this.fail(detail.code);
                    break;
                default:
                    break;
            }
        },

        fail(code) {
            this.message = errors[code] ?? errors.generic ?? 'The update could not be installed.';
            this.phase = PHASES.ERROR;
        },
    };
}

/** On every admin page inside the app: once in a while, tell the person when a newer app version can be installed. */
export async function checkAndNotify({ win = globalThis.window, config, storage = globalThis.localStorage, fetchImplementation } = {}) {
    const installed = readInstalledVersion(win);

    if (!installed || !config?.infoUrl || !shouldCheckNow(storage)) {
        return false;
    }

    try {
        const info = await fetchLatest(config.infoUrl, installed, fetchImplementation ?? win.fetch.bind(win), win.location?.href);

        rememberCheck(storage);

        if (!info.update_available) {
            return false;
        }

        return showUpdateNotice(win, config.strings, config.pageUrl);
    } catch {
        return false;
    }
}

if (typeof window !== 'undefined') {
    window.zzAndroidAppUpdate = (options) => createUpdatePage({ win: window, ...options });

    const start = () => {
        const element = document.querySelector('#zz-android-app-update-config');

        if (!element || window.location.pathname.endsWith('/android-app')) {
            return;
        }

        void checkAndNotify({
            config: {
                infoUrl: element.dataset.infoUrl,
                pageUrl: element.dataset.pageUrl,
                strings: {
                    title: element.dataset.title,
                    body: element.dataset.body,
                    action: element.dataset.action,
                },
            },
        });
    };

    // A new-version push received while the app is open asks for the check at once.
    window.addEventListener('zz:android-app-update', () => {
        try {
            window.localStorage?.removeItem(CHECKED_AT_KEY);
        } catch {
            // Nothing to clear.
        }

        start();
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
}

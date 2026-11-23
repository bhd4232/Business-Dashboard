import assert from 'node:assert/strict';
import test from 'node:test';
import {
    APP_UPDATE_CHANNEL_ID,
    BUSINESS_ALERT_CHANNEL_ID,
    BUSINESS_ALERT_PUSH_KIND,
    PUSH_INSTALLATION_STORAGE_KEY,
    adminActionPath,
    buildPushRegistrationPayload,
    deliverAndroidAppUpdatePush,
    deliverAppUpdatePush,
    deliverBusinessAlertPush,
    extractPushData,
    initializeNativePushNotifications,
    installationId,
    isAppUpdatePush,
    isBusinessAlertPush,
    isNativeAndroid,
    isPushNotificationsAvailable,
    nativeAppVersion,
    permissionAction,
    sameOriginUrl,
} from '../../resources/js/push-notifications.js';

const androidCapacitor = {
    isNativePlatform: () => true,
    getPlatform: () => 'android',
};

test('native push initializes only for the Android Capacitor runtime', () => {
    assert.equal(isNativeAndroid({
        isNativePlatform: () => true,
        getPlatform: () => 'android',
    }), true);
    assert.equal(isNativeAndroid({
        isNativePlatform: () => false,
        getPlatform: () => 'android',
    }), false);
    assert.equal(isNativeAndroid({
        isNativePlatform: () => true,
        getPlatform: () => 'web',
    }), false);
});

test('push availability is proven false only when the native bridge says so', () => {
    // Non-Android platforms never had this crash risk (the guard is
    // Android-only) -- always available, bridge or not.
    assert.equal(isPushNotificationsAvailable(
        { isNativePlatform: () => true, getPlatform: () => 'web' },
        {},
    ), true);

    // An APK built before PushAvailabilityBridge existed has no bridge --
    // fall back to the old (unguarded) behavior rather than disabling push
    // on every already-installed device.
    assert.equal(isPushNotificationsAvailable(androidCapacitor, {}), true);
    assert.equal(isPushNotificationsAvailable(androidCapacitor, undefined), true);

    // The bridge is present (current APK) and proves Firebase initialized.
    assert.equal(isPushNotificationsAvailable(androidCapacitor, {
        ZzNativeBridge: { isPushNotificationsAvailable: () => true },
    }), true);

    // The bridge is present and proves Firebase was NOT initialized (no
    // google-services.json) -- this is the crash this guard exists to avoid.
    assert.equal(isPushNotificationsAvailable(androidCapacitor, {
        ZzNativeBridge: { isPushNotificationsAvailable: () => false },
    }), false);

    // A bridge call that itself throws is treated as unavailable, not as
    // "fall back to old behavior" -- an unexpected native error is not proof
    // Firebase is safe to use.
    assert.equal(isPushNotificationsAvailable(androidCapacitor, {
        ZzNativeBridge: {
            isPushNotificationsAvailable: () => {
                throw new Error('native bridge error');
            },
        },
    }), false);
});

test('permission states request once and register only when granted', () => {
    assert.equal(permissionAction('granted'), 'register');
    assert.equal(permissionAction('prompt'), 'request');
    assert.equal(permissionAction('prompt-with-rationale'), 'request');
    assert.equal(permissionAction('denied'), 'skip');
});

test('registration payload accepts a non-empty Android FCM token only', () => {
    assert.deepEqual(buildPushRegistrationPayload(
        ' token-123 ',
        'android',
        ' android:installation-1 ',
        ' 1.22.0+22 ',
    ), {
        token: 'token-123',
        platform: 'android',
        device_id: 'android:installation-1',
        app_version: '1.22.0+22',
    });
    assert.equal(buildPushRegistrationPayload(''), null);
    assert.equal(buildPushRegistrationPayload('token-123', 'web'), null);
});

test('installation id is stable and app metadata includes the native build', () => {
    const values = new Map();
    const storage = {
        getItem: (key) => values.get(key) ?? null,
        setItem: (key, value) => values.set(key, value),
    };
    const cryptoImplementation = {
        randomUUID: () => '7fcfa20f-3a3d-4b52-8d90-5ca0eb86f7f2',
    };

    assert.equal(
        installationId(storage, cryptoImplementation),
        'android:7fcfa20f-3a3d-4b52-8d90-5ca0eb86f7f2',
    );
    assert.equal(
        installationId(storage, { randomUUID: () => 'should-not-replace' }),
        'android:7fcfa20f-3a3d-4b52-8d90-5ca0eb86f7f2',
    );
    assert.equal(
        values.get(PUSH_INSTALLATION_STORAGE_KEY),
        'android:7fcfa20f-3a3d-4b52-8d90-5ca0eb86f7f2',
    );
    assert.equal(nativeAppVersion({ version: '1.22.0', build: '22' }), '1.22.0+22');
    assert.equal(nativeAppVersion({ version: '1.22.0' }), '1.22.0');
});

test('registration endpoint must remain on the current origin', () => {
    assert.equal(
        sameOriginUrl('/admin/push-devices', 'https://app.example.com'),
        'https://app.example.com/admin/push-devices',
    );
    assert.equal(
        sameOriginUrl('https://evil.example/push', 'https://app.example.com'),
        null,
    );
});

test('app-update data is extracted from receive and tap payload shapes', () => {
    const received = {
        data: {
            kind: 'app-update',
            deployment_id: 'deploy-new',
        },
    };
    const tapped = {
        notification: {
            data: {
                kind: 'app-update',
                deployment_id: 'deploy-new',
            },
        },
    };

    assert.deepEqual(extractPushData(received), received.data);
    assert.deepEqual(extractPushData(tapped), tapped.notification.data);
    assert.equal(isAppUpdatePush(received), true);
    assert.equal(isAppUpdatePush({ data: { kind: 'business-alert' } }), false);
});

test('app-update push delegates to the updater without reloading or acknowledging', () => {
    const calls = [];
    const targetWindow = {
        ZamZamAppUpdater: {
            receiveUpdateNotification: (data) => calls.push(data),
        },
    };
    const data = {
        kind: 'app-update',
        deployment_id: 'deploy-new',
    };

    assert.equal(deliverAppUpdatePush({ data }, targetWindow), true);
    assert.deepEqual(calls, [data]);
    assert.equal(deliverAppUpdatePush({
        data: { kind: 'business-alert' },
    }, targetWindow), false);
    assert.equal(APP_UPDATE_CHANNEL_ID, 'app-updates');
    assert.equal('location' in targetWindow, false);
});

test('a cold-start update action is queued until the updater has booted', () => {
    const events = [];

    class TestCustomEvent {
        constructor(type, options) {
            this.type = type;
            this.detail = options.detail;
        }
    }

    const targetWindow = {
        CustomEvent: TestCustomEvent,
        dispatchEvent: (event) => events.push(event),
    };
    const data = {
        kind: 'app-update',
        deployment_id: 'deploy-cold-start',
    };

    assert.equal(deliverAppUpdatePush({
        notification: { data },
    }, targetWindow), true);
    assert.deepEqual(targetWindow.__zzPendingAppUpdateSignal, data);
    assert.equal(events[0].type, 'zz:app-update-available');
    assert.deepEqual(events[0].detail, data);
    assert.equal('location' in targetWindow, false);
});

test('native initialization registers a stable installation and app version', async () => {
    const listeners = new Map();
    const windowListeners = new Map();
    const requests = [];
    const pushNotifications = {
        addListener: async (name, listener) => {
            listeners.set(name, listener);
        },
        createChannel: async (channel) => {
            assert.ok(
                [APP_UPDATE_CHANNEL_ID, BUSINESS_ALERT_CHANNEL_ID].includes(channel.id),
                `unexpected channel id: ${channel.id}`,
            );
        },
        checkPermissions: async () => ({ receive: 'granted' }),
        register: async () => {
            listeners.get('registration')({ value: ' fcm-token ' });
        },
    };
    const documentObject = {
        querySelector: (selector) => {
            if (selector === '#zz-app-updater-config') {
                return {
                    dataset: {
                        pushRegisterUrl: '/admin/push-devices',
                    },
                };
            }

            if (selector === 'meta[name="csrf-token"]') {
                return { content: 'csrf-token' };
            }

            return null;
        },
    };
    const windowObject = {
        location: {
            origin: 'https://app.example.com',
        },
        addEventListener: (name, listener) => {
            windowListeners.set(name, listener);
        },
    };
    const storageValues = new Map();

    assert.equal(await initializeNativePushNotifications({
        capacitor: {
            isNativePlatform: () => true,
            getPlatform: () => 'android',
        },
        app: {
            getInfo: async () => ({
                version: '1.22.0',
                build: '22',
            }),
        },
        pushNotifications,
        documentObject,
        windowObject,
        fetchImplementation: async (url, options) => {
            requests.push({ url, options });

            return {
                ok: true,
                status: 201,
            };
        },
        storage: {
            getItem: (key) => storageValues.get(key) ?? null,
            setItem: (key, value) => storageValues.set(key, value),
        },
        cryptoImplementation: {
            randomUUID: () => '7fcfa20f-3a3d-4b52-8d90-5ca0eb86f7f2',
        },
    }), true);

    await new Promise((resolve) => setTimeout(resolve, 0));

    assert.equal(requests.length, 1);
    assert.equal(
        requests[0].url,
        'https://app.example.com/admin/push-devices',
    );
    assert.deepEqual(JSON.parse(requests[0].options.body), {
        token: 'fcm-token',
        platform: 'android',
        device_id: 'android:7fcfa20f-3a3d-4b52-8d90-5ca0eb86f7f2',
        app_version: '1.22.0+22',
    });
    assert.equal(requests[0].options.headers['X-CSRF-TOKEN'], 'csrf-token');
    assert.equal(windowListeners.has('online'), true);
    assert.equal(windowListeners.has('focus'), true);
});

test('initialization skips entirely when the native bridge reports Firebase is not configured', async () => {
    let pluginTouched = false;
    const pushNotifications = {
        addListener: async () => {
            pluginTouched = true;
        },
        createChannel: async () => {
            pluginTouched = true;
        },
        checkPermissions: async () => {
            pluginTouched = true;

            return { receive: 'granted' };
        },
        register: async () => {
            // This is the exact call that crashes the app natively when
            // Firebase isn't configured -- it must never be reached.
            pluginTouched = true;
        },
    };
    const documentObject = {
        querySelector: (selector) => {
            if (selector === '#zz-app-updater-config') {
                return { dataset: { pushRegisterUrl: '/admin/push-devices' } };
            }

            if (selector === 'meta[name="csrf-token"]') {
                return { content: 'csrf-token' };
            }

            return null;
        },
    };
    const windowObject = {
        location: { origin: 'https://app.example.com' },
        addEventListener: () => {},
        ZzNativeBridge: { isPushNotificationsAvailable: () => false },
    };

    assert.equal(await initializeNativePushNotifications({
        capacitor: androidCapacitor,
        app: { getInfo: async () => ({ version: '1.22.0', build: '22' }) },
        pushNotifications,
        documentObject,
        windowObject,
        fetchImplementation: async () => ({ ok: true, status: 201 }),
        storage: { getItem: () => null, setItem: () => {} },
        cryptoImplementation: { randomUUID: () => '7fcfa20f-3a3d-4b52-8d90-5ca0eb86f7f2' },
    }), false);

    assert.equal(pluginTouched, false);
});

test('business-alert pushes are recognized by kind and use a separate channel from app updates', () => {
    assert.equal(BUSINESS_ALERT_PUSH_KIND, 'business-alert');
    assert.notEqual(BUSINESS_ALERT_CHANNEL_ID, APP_UPDATE_CHANNEL_ID);

    assert.equal(isBusinessAlertPush({ data: { kind: 'business-alert' } }), true);
    assert.equal(isBusinessAlertPush({ data: { kind: 'app-update' } }), false);
});

test('a foreground business-alert receive dispatches an event but never navigates', () => {
    const events = [];

    class TestCustomEvent {
        constructor(type, options) {
            this.type = type;
            this.detail = options.detail;
        }
    }

    const targetWindow = {
        CustomEvent: TestCustomEvent,
        dispatchEvent: (event) => events.push(event),
        location: { href: 'https://app.example.com/admin' },
    };
    const data = { kind: 'business-alert', alert_kind: 'order.created', action_url: '/admin/orders/1' };

    assert.equal(deliverBusinessAlertPush({ data }, targetWindow), true);
    assert.equal(events.length, 1);
    assert.equal(events[0].type, 'zz:business-alert');
    assert.deepEqual(events[0].detail, data);
    // No navigate: true was passed, so the current page must be left alone.
    assert.equal(targetWindow.location.href, 'https://app.example.com/admin');

    assert.equal(deliverBusinessAlertPush({ data: { kind: 'app-update' } }, targetWindow), false);
});

test('a tapped business-alert notification navigates to its action_url', () => {
    const targetWindow = {
        dispatchEvent: () => {},
        location: { href: 'https://app.example.com/admin' },
    };
    const data = { kind: 'business-alert', alert_kind: 'order.created', action_url: '/admin/orders/1' };

    assert.equal(deliverBusinessAlertPush({ data }, targetWindow, { navigate: true }), true);
    assert.equal(targetWindow.location.href, '/admin/orders/1');
});

test('a tapped business-alert notification never follows a foreign host', () => {
    const targetWindow = {
        dispatchEvent: () => {},
        location: { href: 'https://app.zamzamint.com/admin' },
    };
    const data = {
        kind: 'business-alert',
        alert_kind: 'order.created',
        action_url: 'https://offer.zamzamint.com/admin/sales/orders/12',
    };

    assert.equal(deliverBusinessAlertPush({ data }, targetWindow, { navigate: true }), true);
    assert.equal(targetWindow.location.href, '/admin/sales/orders/12');
});

test('a non-admin action URL is not opened inside the app', () => {
    const targetWindow = {
        dispatchEvent: () => {},
        location: { href: 'https://app.zamzamint.com/admin' },
    };
    const data = {
        kind: 'business-alert',
        alert_kind: 'order.created',
        action_url: 'https://example.com/somewhere',
    };

    assert.equal(deliverBusinessAlertPush({ data }, targetWindow, { navigate: true }), true);
    assert.equal(targetWindow.location.href, 'https://app.zamzamint.com/admin');
});

test('adminActionPath keeps the path, query and hash on the app origin', () => {
    assert.equal(
        adminActionPath('/admin/notifications/open?token=a%2Bb#x', 'https://app.zamzamint.com/admin'),
        '/admin/notifications/open?token=a%2Bb#x',
    );
    assert.equal(
        adminActionPath('https://offer.zamzamint.com/admin/sales/orders/1?tab=items', 'https://app.zamzamint.com/admin'),
        '/admin/sales/orders/1?tab=items',
    );
    assert.equal(adminActionPath('', 'https://app.zamzamint.com/admin'), null);
    assert.equal(adminActionPath('https://example.com/admin', 'https://app.zamzamint.com/admin'), '/admin');
});

test('a new Android app version push opens the app update page only when it is tapped', () => {
    const events = [];

    class TestCustomEvent {
        constructor(type, options) {
            this.type = type;
            this.detail = options.detail;
        }
    }

    const targetWindow = {
        CustomEvent: TestCustomEvent,
        dispatchEvent: (event) => events.push(event),
        location: { href: 'https://app.zamzamint.com/admin/orders' },
    };
    const data = { kind: 'android-app-update', version_code: '412', action_url: '/admin/android-app' };

    assert.equal(deliverAndroidAppUpdatePush({ data }, targetWindow), true);
    assert.equal(events[0].type, 'zz:android-app-update');
    // A foreground receive must not pull the user off the page they are on.
    assert.equal(targetWindow.location.href, 'https://app.zamzamint.com/admin/orders');

    assert.equal(deliverAndroidAppUpdatePush({ data }, targetWindow, { navigate: true }), true);
    assert.equal(targetWindow.location.href, '/admin/android-app');

    // Other kinds are not this push, and a foreign host is never followed.
    assert.equal(deliverAndroidAppUpdatePush({ data: { kind: 'business-alert' } }, targetWindow), false);
    const foreign = { dispatchEvent: () => {}, location: { href: 'https://app.zamzamint.com/admin' } };
    deliverAndroidAppUpdatePush({ data: { ...data, action_url: 'https://evil.example/admin/android-app' } }, foreign, { navigate: true });
    assert.equal(foreign.location.href, '/admin/android-app');
});

import axios from 'axios';

function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const raw = window.atob(base64);
    const output = new Uint8Array(raw.length);
    for (let i = 0; i < raw.length; i += 1) {
        output[i] = raw.charCodeAt(i);
    }
    return output;
}

function withTimeout(promise, ms, label) {
    return new Promise((resolve, reject) => {
        const timer = setTimeout(() => {
            reject(new Error(`${label} استغرق وقتًا طويلًا. أعد المحاولة.`));
        }, ms);
        promise.then(
            (value) => {
                clearTimeout(timer);
                resolve(value);
            },
            (err) => {
                clearTimeout(timer);
                reject(err);
            }
        );
    });
}

export function browserSupportsWebPush() {
    return typeof window !== 'undefined'
        && 'serviceWorker' in navigator
        && 'PushManager' in window
        && 'Notification' in window;
}

export function isIosDevice() {
    if (typeof window === 'undefined') {
        return false;
    }
    const ua = window.navigator.userAgent || '';
    return /iPad|iPhone|iPod/.test(ua)
        || (window.navigator.platform === 'MacIntel' && window.navigator.maxTouchPoints > 1);
}

export function isStandaloneDisplay() {
    if (typeof window === 'undefined') {
        return false;
    }
    return window.matchMedia('(display-mode: standalone)').matches
        || window.navigator.standalone === true;
}

export async function ensureServiceWorker() {
    const registration = await withTimeout(
        navigator.serviceWorker.register('/sw.js', { scope: '/' }),
        15000,
        'تسجيل Service Worker'
    );

    if (registration.waiting) {
        registration.waiting.postMessage({ type: 'SKIP_WAITING' });
    }

    return withTimeout(navigator.serviceWorker.ready, 20000, 'تفعيل Service Worker');
}

/**
 * Request permission (if needed) and register this device for Web Push.
 */
export async function subscribeDevice({ vapidPublicKey, deviceName = null, onProgress = null } = {}) {
    if (!browserSupportsWebPush()) {
        throw new Error('هذا المتصفح لا يدعم Web Push.');
    }
    if (!vapidPublicKey) {
        throw new Error('مفتاح VAPID غير مضبوط على السيرفر.');
    }
    if (isIosDevice() && !isStandaloneDisplay()) {
        throw new Error('على آيفون: أضف الموقع للشاشة الرئيسية وافتحه من الأيقونة ثم فعّل الإشعارات.');
    }

    onProgress?.('طلب إذن الإشعارات...');
    const permissionResult = await withTimeout(
        Notification.requestPermission(),
        30000,
        'طلب إذن الإشعارات'
    );
    if (permissionResult !== 'granted') {
        throw new Error('تم رفض إذن الإشعارات من المتصفح.');
    }

    onProgress?.('تسجيل Service Worker...');
    const registration = await ensureServiceWorker();

    onProgress?.('إنشاء اشتراك Push...');
    let subscription = await withTimeout(
        registration.pushManager.getSubscription(),
        10000,
        'قراءة الاشتراك الحالي'
    );
    if (!subscription) {
        subscription = await withTimeout(
            registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlBase64ToUint8Array(vapidPublicKey),
            }),
            30000,
            'اشتراك Push'
        );
    }

    const payload = subscription.toJSON();
    if (!payload?.endpoint || !payload?.keys?.p256dh || !payload?.keys?.auth) {
        throw new Error('المتصفح لم يُرجع مفاتيح اشتراك صالحة.');
    }

    onProgress?.('حفظ الاشتراك على السيرفر...');
    await withTimeout(
        axios.post(route('push-subscriptions.store'), {
            endpoint: payload.endpoint,
            keys: payload.keys,
            contentEncoding: 'aes128gcm',
            device_name: deviceName || null,
        }),
        20000,
        'حفظ الاشتراك'
    );

    return subscription;
}

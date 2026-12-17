<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    vapidPublicKey: { type: String, default: '' },
    subscriptions: { type: Array, default: () => [] },
    currentUserId: { type: Number, required: true },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success || '');
const status = ref('');
const statusError = ref('');
const progress = ref('');
const subscribing = ref(false);
const permission = ref(typeof Notification !== 'undefined' ? Notification.permission : 'unsupported');
const deviceName = ref('');
const isIos = ref(false);
const isStandalone = ref(false);

const form = useForm({
    subscription_id: props.subscriptions.find((s) => s.is_mine)?.id || props.subscriptions[0]?.id || null,
    title: 'اختبار من نظام الكاشير',
    body: 'لو وصلك الإشعار فـ Web Push شغال حتى والصفحة مقفولة.',
    url: '/dashboard',
});

const canSubscribe = computed(() =>
    typeof window !== 'undefined'
    && 'serviceWorker' in navigator
    && 'PushManager' in window
    && 'Notification' in window
);

function withTimeout(promise, ms, label) {
    return new Promise((resolve, reject) => {
        const timer = setTimeout(() => {
            reject(new Error(`${label} استغرق وقتًا طويلًا. أعد تحميل الصفحة وحاول مرة أخرى.`));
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

function detectEnvironment() {
    const ua = window.navigator.userAgent || '';
    isIos.value = /iPad|iPhone|iPod/.test(ua)
        || (window.navigator.platform === 'MacIntel' && window.navigator.maxTouchPoints > 1);
    isStandalone.value = window.matchMedia('(display-mode: standalone)').matches
        || window.navigator.standalone === true;
}

async function ensureServiceWorker() {
    progress.value = 'تسجيل Service Worker...';
    const registration = await withTimeout(
        navigator.serviceWorker.register('/sw.js', { scope: '/' }),
        15000,
        'تسجيل Service Worker'
    );

    if (registration.waiting) {
        registration.waiting.postMessage({ type: 'SKIP_WAITING' });
    }

    progress.value = 'انتظار تفعيل Service Worker...';
    const ready = await withTimeout(navigator.serviceWorker.ready, 20000, 'تفعيل Service Worker');
    return ready || registration;
}

async function subscribeThisDevice() {
    status.value = '';
    statusError.value = '';
    progress.value = '';

    if (!canSubscribe.value) {
        statusError.value = 'هذا المتصفح لا يدعم Web Push.';
        return;
    }
    if (isIos.value && !isStandalone.value) {
        statusError.value = 'على آيفون: أضف الموقع للشاشة الرئيسية وافتحه من الأيقونة ثم فعّل الإشعارات.';
        return;
    }
    if (!props.vapidPublicKey) {
        statusError.value = 'مفتاح VAPID غير مضبوط على السيرفر.';
        return;
    }

    subscribing.value = true;
    try {
        progress.value = 'طلب إذن الإشعارات...';
        const permissionResult = await withTimeout(
            Notification.requestPermission(),
            30000,
            'طلب إذن الإشعارات'
        );
        permission.value = permissionResult;
        if (permissionResult !== 'granted') {
            statusError.value = 'تم رفض إذن الإشعارات من المتصفح.';
            return;
        }

        const registration = await ensureServiceWorker();

        progress.value = 'إنشاء اشتراك Push...';
        let subscription = await withTimeout(
            registration.pushManager.getSubscription(),
            10000,
            'قراءة الاشتراك الحالي'
        );
        if (!subscription) {
            subscription = await withTimeout(
                registration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: urlBase64ToUint8Array(props.vapidPublicKey),
                }),
                30000,
                'اشتراك Push'
            );
        }

        const payload = subscription.toJSON();
        if (!payload?.endpoint || !payload?.keys?.p256dh || !payload?.keys?.auth) {
            throw new Error('المتصفح لم يُرجع مفاتيح اشتراك صالحة.');
        }

        progress.value = 'حفظ الاشتراك على السيرفر...';
        await withTimeout(
            axios.post(route('push-subscriptions.store'), {
                endpoint: payload.endpoint,
                keys: payload.keys,
                contentEncoding: 'aes128gcm',
                device_name: deviceName.value || null,
            }),
            20000,
            'حفظ الاشتراك'
        );

        status.value = 'تم تفعيل الإشعارات على هذا الجهاز.';
        progress.value = '';
        router.reload({ preserveScroll: true });
    } catch (err) {
        const validation = err?.response?.data?.errors;
        const firstValidation = validation
            ? Object.values(validation).flat()[0]
            : null;
        statusError.value = firstValidation
            || err?.response?.data?.message
            || err?.message
            || 'تعذر تفعيل الإشعارات على هذا الجهاز.';
        progress.value = '';
    } finally {
        subscribing.value = false;
    }
}

async function unsubscribeThisDevice() {
    status.value = '';
    statusError.value = '';
    progress.value = '';
    try {
        const registration = await navigator.serviceWorker.ready;
        const subscription = await registration.pushManager.getSubscription();
        if (subscription) {
            await axios.delete(route('push-subscriptions.destroy'), {
                data: { endpoint: subscription.endpoint },
            });
            await subscription.unsubscribe();
        }
        status.value = 'تم إيقاف الإشعارات على هذا الجهاز.';
        router.reload({ preserveScroll: true });
    } catch (err) {
        statusError.value = err?.response?.data?.message || 'تعذر إيقاف الاشتراك.';
    }
}

function sendTest() {
    form.post(route('admin.web-push.send'), { preserveScroll: true });
}

onMounted(() => {
    detectEnvironment();
    if (typeof Notification !== 'undefined') {
        permission.value = Notification.permission;
    }
});
</script>

<template>
    <Head title="تجربة إشعارات الجوال" />

    <AppLayout title="تجربة إشعارات الجوال">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">إشعارات Web Push</h2>
        </template>

        <div class="py-8" dir="rtl">
            <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
                <div v-if="flashSuccess" class="rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-900 px-4 py-3 text-sm font-medium">
                    {{ flashSuccess }}
                </div>

                <div
                    v-if="isIos && !isStandalone"
                    class="rounded-xl border border-amber-200 bg-amber-50 text-amber-950 px-4 py-3 text-sm"
                >
                    على iPhone/iPad لازم تضيف الموقع للشاشة الرئيسية (مشاركة ← Add to Home Screen) وتفتحه من الأيقونة قبل تفعيل الإشعارات.
                </div>

                <div class="bg-white shadow-xl sm:rounded-2xl p-6 space-y-4">
                    <div>
                        <h3 class="text-lg font-bold text-gray-900">1) تفعيل هذا الجهاز</h3>
                        <p class="text-sm text-gray-600 mt-1">
                            اضغط السماح للإشعارات ثم فعّل الاشتراك. يعمل على Android Chrome بشكل ممتاز، وعلى iOS بعد إضافة الموقع للشاشة الرئيسية (PWA).
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2 text-xs">
                        <span class="rounded-full bg-slate-100 px-3 py-1 font-bold text-slate-700">إذن المتصفح: {{ permission }}</span>
                        <span class="rounded-full px-3 py-1 font-bold" :class="canSubscribe ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'">
                            {{ canSubscribe ? 'المتصفح يدعم Push' : 'غير مدعوم' }}
                        </span>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-800 mb-1">اسم الجهاز (اختياري)</label>
                        <input
                            v-model="deviceName"
                            type="text"
                            maxlength="120"
                            placeholder="مثال: موبايل أحمد · Chrome"
                            class="w-full rounded-xl border-gray-300 text-sm"
                        />
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-4 py-2.5 rounded-xl disabled:opacity-50"
                            :disabled="subscribing || !canSubscribe"
                            @click="subscribeThisDevice"
                        >
                            {{ subscribing ? 'جاري التفعيل...' : 'تفعيل الإشعارات على هذا الجهاز' }}
                        </button>
                        <button
                            type="button"
                            class="bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold px-4 py-2.5 rounded-xl"
                            @click="unsubscribeThisDevice"
                        >
                            إيقاف على هذا الجهاز
                        </button>
                    </div>

                    <p v-if="progress" class="text-sm font-medium text-slate-600">{{ progress }}</p>
                    <p v-if="status" class="text-sm font-bold text-emerald-700">{{ status }}</p>
                    <p v-if="statusError" class="text-sm font-bold text-rose-700">{{ statusError }}</p>
                </div>

                <div class="bg-white shadow-xl sm:rounded-2xl p-6 space-y-4">
                    <div>
                        <h3 class="text-lg font-bold text-gray-900">2) إرسال إشعار لجهاز محدد</h3>
                        <p class="text-sm text-gray-600 mt-1">اختر جهازاً من القائمة ثم أرسل. الإشعار يظهر حتى لو التطبيق مقفول (حسب دعم نظام التشغيل/المتصفح).</p>
                    </div>

                    <div v-if="!subscriptions.length" class="rounded-xl border border-dashed border-gray-300 p-8 text-center text-gray-500 text-sm">
                        لا توجد أجهزة مشتركة بعد. فعّل هذا الجهاز أولاً من الخطوة 1.
                    </div>

                    <template v-else>
                        <div>
                            <label class="block text-sm font-semibold text-gray-800 mb-1">الجهاز</label>
                            <select v-model="form.subscription_id" class="w-full rounded-xl border-gray-300 text-sm">
                                <option v-for="s in subscriptions" :key="s.id" :value="s.id">
                                    {{ s.device_name }} — {{ s.user_name }} ({{ s.endpoint_hint }})
                                    {{ s.is_mine ? '· جهازك' : '' }}
                                </option>
                            </select>
                            <div v-if="form.errors.subscription_id" class="text-sm text-rose-600 mt-1">{{ form.errors.subscription_id }}</div>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-gray-800 mb-1">العنوان</label>
                            <input v-model="form.title" type="text" maxlength="120" class="w-full rounded-xl border-gray-300 text-sm" />
                            <div v-if="form.errors.title" class="text-sm text-rose-600 mt-1">{{ form.errors.title }}</div>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-gray-800 mb-1">النص</label>
                            <textarea v-model="form.body" rows="3" maxlength="500" class="w-full rounded-xl border-gray-300 text-sm" />
                            <div v-if="form.errors.body" class="text-sm text-rose-600 mt-1">{{ form.errors.body }}</div>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-gray-800 mb-1">رابط عند الضغط (اختياري)</label>
                            <input v-model="form.url" type="text" maxlength="500" class="w-full rounded-xl border-gray-300 text-sm" placeholder="/dashboard" />
                        </div>

                        <div class="flex justify-end">
                            <button
                                type="button"
                                class="bg-blue-600 hover:bg-blue-700 text-white font-bold px-5 py-2.5 rounded-xl disabled:opacity-50"
                                :disabled="form.processing || !form.subscription_id"
                                @click="sendTest"
                            >
                                {{ form.processing ? 'جاري الإرسال...' : 'إرسال إشعار تجريبي' }}
                            </button>
                        </div>
                    </template>
                </div>

                <div v-if="subscriptions.length" class="bg-white shadow-xl sm:rounded-2xl overflow-hidden">
                    <div class="px-5 py-3 border-b border-gray-100">
                        <h3 class="font-bold text-gray-900">الأجهزة المسجّلة ({{ subscriptions.length }})</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="bg-gray-50 text-gray-600">
                                <tr>
                                    <th class="px-3 py-2 text-right">الجهاز</th>
                                    <th class="px-3 py-2 text-right">المستخدم</th>
                                    <th class="px-3 py-2 text-right">المعرّف</th>
                                    <th class="px-3 py-2 text-right">آخر تحديث</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="s in subscriptions" :key="s.id" class="border-t border-gray-100">
                                    <td class="px-3 py-2 font-semibold text-gray-900">
                                        {{ s.device_name }}
                                        <span v-if="s.is_mine" class="mr-1 text-[10px] rounded-full bg-cyan-100 text-cyan-800 px-2 py-0.5">جهازك</span>
                                    </td>
                                    <td class="px-3 py-2 text-gray-700">{{ s.user_name }}</td>
                                    <td class="px-3 py-2 font-mono text-xs text-gray-500">{{ s.endpoint_hint }}</td>
                                    <td class="px-3 py-2 text-gray-600">{{ s.updated_at || '—' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

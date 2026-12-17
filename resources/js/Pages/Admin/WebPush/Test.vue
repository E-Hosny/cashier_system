<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    browserSupportsWebPush,
    ensureServiceWorker,
    isIosDevice,
    isStandaloneDisplay,
    subscribeDevice,
} from '@/Composables/useWebPush';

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
const canSubscribe = computed(() => browserSupportsWebPush());

const form = useForm({
    subscription_id: props.subscriptions.find((s) => s.is_mine)?.id || props.subscriptions[0]?.id || null,
    title: 'اختبار من نظام الكاشير',
    body: 'لو وصلك الإشعار فـ Web Push شغال حتى والصفحة مقفولة.',
    url: '/dashboard',
    images: [],
});

const imagePreviews = ref([]);
const imageInput = ref(null);
const MAX_IMAGES = 8;

function revokePreviews() {
    imagePreviews.value.forEach((url) => URL.revokeObjectURL(url));
    imagePreviews.value = [];
}

function onImagesChange(event) {
    const selected = Array.from(event.target.files || []);
    const next = [...(form.images || []), ...selected].slice(0, MAX_IMAGES);
    form.images = next;
    revokePreviews();
    imagePreviews.value = next.map((file) => URL.createObjectURL(file));
    if (imageInput.value) {
        imageInput.value.value = '';
    }
}

function removeImageAt(index) {
    const next = [...(form.images || [])];
    next.splice(index, 1);
    form.images = next;
    if (imagePreviews.value[index]) {
        URL.revokeObjectURL(imagePreviews.value[index]);
    }
    imagePreviews.value = next.map((file) => URL.createObjectURL(file));
}

function clearImages() {
    form.images = [];
    revokePreviews();
    if (imageInput.value) {
        imageInput.value.value = '';
    }
}

async function subscribeThisDevice() {
    status.value = '';
    statusError.value = '';
    progress.value = '';
    subscribing.value = true;
    try {
        await subscribeDevice({
            vapidPublicKey: props.vapidPublicKey,
            deviceName: deviceName.value || null,
            onProgress: (msg) => {
                progress.value = msg;
            },
        });
        if (typeof Notification !== 'undefined') {
            permission.value = Notification.permission;
        }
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
        if (typeof Notification !== 'undefined') {
            permission.value = Notification.permission;
        }
    } finally {
        subscribing.value = false;
    }
}

async function unsubscribeThisDevice() {
    status.value = '';
    statusError.value = '';
    progress.value = '';
    try {
        await ensureServiceWorker();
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
    form.post(route('admin.web-push.send'), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            clearImages();
        },
    });
}

onMounted(() => {
    isIos.value = isIosDevice();
    isStandalone.value = isStandaloneDisplay();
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

                        <div>
                            <label class="block text-sm font-semibold text-gray-800 mb-1">صور مرفقة (اختياري)</label>
                            <p class="text-xs text-gray-500 mb-2">
                                حتى {{ MAX_IMAGES }} صور. تظهر في صفحة الإشعارات داخل النظام. قد لا تظهر داخل إشعار الجوال نفسه.
                            </p>
                            <input
                                ref="imageInput"
                                type="file"
                                multiple
                                accept="image/jpeg,image/jpg,image/png,image/webp,image/gif"
                                class="block w-full text-sm text-gray-600 file:me-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100"
                                @change="onImagesChange"
                            />
                            <div v-if="form.errors.images" class="text-sm text-rose-600 mt-1">{{ form.errors.images }}</div>
                            <div v-if="form.errors['images.0']" class="text-sm text-rose-600 mt-1">{{ form.errors['images.0'] }}</div>

                            <div v-if="imagePreviews.length" class="mt-3 space-y-2">
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                    <div
                                        v-for="(preview, index) in imagePreviews"
                                        :key="preview"
                                        class="relative group"
                                    >
                                        <img :src="preview" alt="" class="h-24 w-full rounded-xl object-cover border border-gray-200" />
                                        <button
                                            type="button"
                                            class="absolute top-1 left-1 rounded-md bg-rose-600/90 text-white text-[10px] font-bold px-1.5 py-0.5 opacity-90 hover:opacity-100"
                                            @click="removeImageAt(index)"
                                        >
                                            حذف
                                        </button>
                                    </div>
                                </div>
                                <button type="button" class="text-xs font-bold text-rose-700 hover:underline" @click="clearImages">
                                    إزالة كل الصور
                                </button>
                            </div>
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

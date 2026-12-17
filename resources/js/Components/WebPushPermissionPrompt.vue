<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import {
    browserSupportsWebPush,
    isIosDevice,
    isStandaloneDisplay,
    subscribeDevice,
} from '@/Composables/useWebPush';

const DISMISS_PREFIX = 'webpush-prompt-dismissed:';

const page = usePage();
const visible = ref(false);
const busy = ref(false);
const error = ref('');
const progress = ref('');

const user = computed(() => page.props.auth?.user || null);
const permissions = computed(() => user.value?.permissions || []);
const webPushEnabled = computed(() => !!page.props.tenantFeatures?.web_push);
const vapidPublicKey = computed(() => page.props.webPush?.vapidPublicKey || '');
const canReceive = computed(() =>
    permissions.value.includes('notifications.receive')
    || (user.value?.roles || []).includes('super admin')
);

function dismissKey() {
    return `${DISMISS_PREFIX}${user.value?.id || 'guest'}`;
}

function isDismissed() {
    try {
        return localStorage.getItem(dismissKey()) === '1';
    } catch {
        return false;
    }
}

function markDismissed() {
    try {
        localStorage.setItem(dismissKey(), '1');
    } catch {
        // ignore
    }
}

function evaluate() {
    error.value = '';
    progress.value = '';

    if (!user.value || !webPushEnabled.value || !canReceive.value || !vapidPublicKey.value) {
        visible.value = false;
        return;
    }
    if (!browserSupportsWebPush()) {
        visible.value = false;
        return;
    }
    if (typeof Notification === 'undefined' || Notification.permission !== 'default') {
        visible.value = false;
        return;
    }
    if (isDismissed()) {
        visible.value = false;
        return;
    }
    if (isIosDevice() && !isStandaloneDisplay()) {
        // Show once with instructions — still useful on first visit.
        visible.value = true;
        return;
    }

    visible.value = true;
}

async function allow() {
    busy.value = true;
    error.value = '';
    try {
        await subscribeDevice({
            vapidPublicKey: vapidPublicKey.value,
            onProgress: (msg) => {
                progress.value = msg;
            },
        });
        markDismissed();
        visible.value = false;
    } catch (err) {
        error.value = err?.response?.data?.message || err?.message || 'تعذر تفعيل الإشعارات.';
        if (typeof Notification !== 'undefined' && Notification.permission !== 'default') {
            markDismissed();
        }
    } finally {
        busy.value = false;
        progress.value = '';
    }
}

function later() {
    markDismissed();
    visible.value = false;
}

onMounted(evaluate);
watch(
    () => [
        user.value?.id,
        webPushEnabled.value,
        canReceive.value,
        vapidPublicKey.value,
        page.url,
    ],
    evaluate
);
</script>

<template>
    <div
        v-if="visible"
        class="pointer-events-none fixed inset-x-0 bottom-0 z-[75] flex flex-col gap-2 p-3 sm:p-4"
        dir="rtl"
    >
        <div class="pointer-events-auto mx-auto w-full max-w-md overflow-hidden rounded-2xl border border-emerald-200 bg-white/95 shadow-xl backdrop-blur">
            <div class="p-4 space-y-3">
                <div>
                    <p class="text-sm font-bold text-gray-900">تفعيل إشعارات النظام</p>
                    <p class="mt-1 text-xs leading-5 text-gray-600">
                        للبقاء على اطلاع حتى لو التطبيق مقفول. يمكنك تغيير الإذن لاحقاً من إعدادات المتصفح.
                    </p>
                    <p v-if="isIosDevice() && !isStandaloneDisplay()" class="mt-2 text-xs font-semibold text-amber-800">
                        على iPhone: أضف الموقع للشاشة الرئيسية وافتحه من الأيقونة ثم اضغط «السماح».
                    </p>
                </div>

                <p v-if="progress" class="text-xs font-medium text-slate-600">{{ progress }}</p>
                <p v-if="error" class="text-xs font-bold text-rose-700">{{ error }}</p>

                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        class="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-800 disabled:opacity-50"
                        :disabled="busy"
                        @click="allow"
                    >
                        {{ busy ? 'جاري التفعيل...' : 'السماح بالإشعارات' }}
                    </button>
                    <button
                        type="button"
                        class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-200 disabled:opacity-50"
                        :disabled="busy"
                        @click="later"
                    >
                        لاحقاً
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

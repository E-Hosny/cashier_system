<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps({
    notifications: { type: Object, required: true },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success || '');
const lightboxUrl = ref('');

function markAsRead(id) {
    router.post(route('notifications.read', id), {}, { preserveScroll: true });
}

function markAllAsRead() {
    router.post(route('notifications.read-all'), {}, { preserveScroll: true });
}

function openNotification(item) {
    if (item.is_unread) {
        router.post(route('notifications.read', item.id), {}, {
            preserveScroll: true,
            onFinish: () => {
                if (item.url) {
                    window.location.href = item.url;
                }
            },
        });
        return;
    }
    if (item.url) {
        window.location.href = item.url;
    }
}

function openLightbox(url, event) {
    event?.stopPropagation?.();
    lightboxUrl.value = url;
}

function closeLightbox() {
    lightboxUrl.value = '';
}
</script>

<template>
    <Head title="الإشعارات" />

    <AppLayout title="الإشعارات">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">الإشعارات</h2>
        </template>

        <div class="py-8" dir="rtl">
            <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
                <div v-if="flashSuccess" class="rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-900 px-4 py-3 text-sm font-medium">
                    {{ flashSuccess }}
                </div>

                <div class="flex items-center justify-between gap-3">
                    <p class="text-sm text-gray-600">من الأحدث إلى الأقدم</p>
                    <button
                        v-if="notifications.data?.length"
                        type="button"
                        class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-200"
                        @click="markAllAsRead"
                    >
                        تعليم الكل كمقروء
                    </button>
                </div>

                <div v-if="!notifications.data?.length" class="rounded-2xl border border-dashed border-gray-300 bg-white p-10 text-center text-sm text-gray-500">
                    لا توجد إشعارات بعد.
                </div>

                <div v-else class="space-y-3">
                    <article
                        v-for="item in notifications.data"
                        :key="item.id"
                        class="rounded-2xl border bg-white p-4 shadow-sm transition hover:border-emerald-200"
                        :class="item.is_unread ? 'border-emerald-300 bg-emerald-50/40' : 'border-gray-200'"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <button type="button" class="min-w-0 flex-1 text-right" @click="openNotification(item)">
                                <div class="flex items-center gap-2">
                                    <h3 class="text-sm font-bold text-gray-900">{{ item.title }}</h3>
                                    <span
                                        v-if="item.is_unread"
                                        class="rounded-full bg-emerald-600 px-2 py-0.5 text-[10px] font-bold text-white"
                                    >
                                        جديد
                                    </span>
                                </div>
                                <p class="mt-1 text-sm leading-6 text-gray-700 whitespace-pre-wrap">{{ item.body }}</p>

                                <div
                                    v-if="item.image_urls?.length"
                                    class="mt-3 grid gap-2"
                                    :class="item.image_urls.length === 1
                                        ? 'grid-cols-1'
                                        : item.image_urls.length === 2
                                            ? 'grid-cols-2'
                                            : 'grid-cols-2 sm:grid-cols-3'"
                                    @click.stop
                                >
                                    <button
                                        v-for="(img, imgIndex) in item.image_urls"
                                        :key="`${item.id}-${imgIndex}`"
                                        type="button"
                                        class="overflow-hidden rounded-xl border border-gray-200 bg-gray-50 focus:outline-none focus:ring-2 focus:ring-emerald-500"
                                        @click="openLightbox(img, $event)"
                                    >
                                        <img
                                            :src="img"
                                            alt=""
                                            class="h-36 w-full object-cover sm:h-44"
                                            loading="lazy"
                                        />
                                    </button>
                                </div>

                                <p class="mt-2 text-xs text-gray-500">{{ item.created_at || '—' }}</p>
                            </button>

                            <button
                                v-if="item.is_unread"
                                type="button"
                                class="shrink-0 rounded-lg bg-white px-2.5 py-1 text-[11px] font-bold text-emerald-800 border border-emerald-200 hover:bg-emerald-50"
                                @click="markAsRead(item.id)"
                            >
                                مقروء
                            </button>
                        </div>
                    </article>
                </div>

                <div v-if="notifications.links?.length > 3" class="flex flex-wrap justify-center gap-2 pt-2">
                    <template v-for="(link, idx) in notifications.links" :key="idx">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            class="rounded-lg px-3 py-1.5 text-xs font-bold"
                            :class="link.active ? 'bg-emerald-700 text-white' : 'bg-white text-gray-700 border border-gray-200'"
                            v-html="link.label"
                        />
                        <span
                            v-else
                            class="rounded-lg px-3 py-1.5 text-xs font-bold text-gray-400 bg-gray-50"
                            v-html="link.label"
                        />
                    </template>
                </div>
            </div>
        </div>

        <div
            v-if="lightboxUrl"
            class="fixed inset-0 z-[80] flex items-center justify-center bg-black/80 p-4"
            @click="closeLightbox"
        >
            <button
                type="button"
                class="absolute top-4 left-4 rounded-lg bg-white/90 px-3 py-1.5 text-xs font-bold text-gray-800"
                @click="closeLightbox"
            >
                إغلاق
            </button>
            <img
                :src="lightboxUrl"
                alt=""
                class="max-h-[90vh] max-w-full rounded-xl object-contain"
                @click.stop
            />
        </div>
    </AppLayout>
</template>

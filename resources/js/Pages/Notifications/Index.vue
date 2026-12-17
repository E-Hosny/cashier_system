<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps({
    notifications: { type: Object, required: true },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success || '');

const lightboxOpen = ref(false);
const lightboxImages = ref([]);
const lightboxIndex = ref(0);
const touchStartX = ref(0);
const touchDeltaX = ref(0);
const isSwiping = ref(false);

const currentLightboxImage = computed(() => lightboxImages.value[lightboxIndex.value] || '');
const hasMultipleLightboxImages = computed(() => lightboxImages.value.length > 1);

function openNotification(item) {
    if (item.url) {
        window.location.href = item.url;
    }
}

function openLightbox(images, index, event) {
    event?.stopPropagation?.();
    lightboxImages.value = Array.isArray(images) ? images : [];
    lightboxIndex.value = index;
    lightboxOpen.value = true;
    touchDeltaX.value = 0;
}

function closeLightbox() {
    lightboxOpen.value = false;
    lightboxImages.value = [];
    lightboxIndex.value = 0;
    touchDeltaX.value = 0;
    isSwiping.value = false;
}

function showNext() {
    if (!hasMultipleLightboxImages.value) {
        return;
    }
    lightboxIndex.value = (lightboxIndex.value + 1) % lightboxImages.value.length;
}

function showPrev() {
    if (!hasMultipleLightboxImages.value) {
        return;
    }
    lightboxIndex.value = (lightboxIndex.value - 1 + lightboxImages.value.length) % lightboxImages.value.length;
}

function onTouchStart(event) {
    if (!hasMultipleLightboxImages.value) {
        return;
    }
    const touch = event.changedTouches?.[0];
    if (!touch) {
        return;
    }
    touchStartX.value = touch.clientX;
    touchDeltaX.value = 0;
    isSwiping.value = true;
}

function onTouchMove(event) {
    if (!isSwiping.value) {
        return;
    }
    const touch = event.changedTouches?.[0];
    if (!touch) {
        return;
    }
    touchDeltaX.value = touch.clientX - touchStartX.value;
}

function onTouchEnd() {
    if (!isSwiping.value) {
        return;
    }
    const threshold = 50;
    // RTL: swipe right (positive delta) = previous visually feels natural for "go back"
    // But user asked swipe left/right to flip easily — treat left as next, right as prev.
    if (touchDeltaX.value <= -threshold) {
        showNext();
    } else if (touchDeltaX.value >= threshold) {
        showPrev();
    }
    touchDeltaX.value = 0;
    isSwiping.value = false;
}

function onKeydown(event) {
    if (!lightboxOpen.value) {
        return;
    }
    if (event.key === 'Escape') {
        closeLightbox();
    } else if (event.key === 'ArrowLeft') {
        showNext();
    } else if (event.key === 'ArrowRight') {
        showPrev();
    }
}

onMounted(() => {
    window.addEventListener('keydown', onKeydown);
});

onUnmounted(() => {
    window.removeEventListener('keydown', onKeydown);
});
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

                <p class="text-sm text-gray-600">من الأحدث إلى الأقدم</p>

                <div v-if="!notifications.data?.length" class="rounded-2xl border border-dashed border-gray-300 bg-white p-10 text-center text-sm text-gray-500">
                    لا توجد إشعارات بعد.
                </div>

                <div v-else class="space-y-3">
                    <article
                        v-for="item in notifications.data"
                        :key="item.id"
                        class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm transition hover:border-emerald-200"
                    >
                        <div class="mb-3 flex items-center justify-between gap-2 border-b border-gray-100 pb-2">
                            <div class="text-right">
                                <p class="text-sm font-bold text-gray-900">{{ item.created_date || item.created_at || '—' }}</p>
                                <p class="text-xs font-semibold text-emerald-700 mt-0.5">{{ item.created_time || '' }}</p>
                            </div>
                        </div>

                        <button type="button" class="w-full text-right" @click="openNotification(item)">
                            <h3 class="text-sm font-bold text-gray-900">{{ item.title }}</h3>
                            <p class="mt-1 text-sm leading-6 text-gray-700 whitespace-pre-wrap">{{ item.body }}</p>
                        </button>

                        <div
                            v-if="item.image_urls?.length"
                            class="mt-3 grid gap-2"
                            :class="item.image_urls.length === 1
                                ? 'grid-cols-1'
                                : item.image_urls.length === 2
                                    ? 'grid-cols-2'
                                    : 'grid-cols-2 sm:grid-cols-3'"
                        >
                            <button
                                v-for="(img, imgIndex) in item.image_urls"
                                :key="`${item.id}-${imgIndex}`"
                                type="button"
                                class="overflow-hidden rounded-xl border border-gray-200 bg-gray-50 focus:outline-none focus:ring-2 focus:ring-emerald-500"
                                @click="openLightbox(item.image_urls, imgIndex, $event)"
                            >
                                <img
                                    :src="img"
                                    alt=""
                                    class="h-36 w-full object-cover sm:h-44"
                                    loading="lazy"
                                />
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
            v-if="lightboxOpen"
            class="fixed inset-0 z-[80] flex items-center justify-center bg-black/85 p-3 select-none"
            @click="closeLightbox"
        >
            <button
                type="button"
                class="absolute top-4 left-4 z-10 rounded-lg bg-white/90 px-3 py-1.5 text-xs font-bold text-gray-800"
                @click.stop="closeLightbox"
            >
                إغلاق
            </button>

            <button
                v-if="hasMultipleLightboxImages"
                type="button"
                class="absolute right-2 sm:right-4 z-10 rounded-full bg-white/90 px-3 py-2 text-sm font-bold text-gray-800 shadow"
                @click.stop="showPrev"
            >
                ‹
            </button>
            <button
                v-if="hasMultipleLightboxImages"
                type="button"
                class="absolute left-2 sm:left-4 z-10 rounded-full bg-white/90 px-3 py-2 text-sm font-bold text-gray-800 shadow"
                @click.stop="showNext"
            >
                ›
            </button>

            <div
                class="relative flex max-h-[90vh] w-full max-w-4xl items-center justify-center touch-pan-y"
                @click.stop
                @touchstart.passive="onTouchStart"
                @touchmove.passive="onTouchMove"
                @touchend.passive="onTouchEnd"
            >
                <img
                    :src="currentLightboxImage"
                    alt=""
                    class="max-h-[85vh] max-w-full rounded-xl object-contain transition-transform duration-150"
                    :style="{ transform: isSwiping ? `translateX(${touchDeltaX}px)` : 'translateX(0)' }"
                    draggable="false"
                />
            </div>

            <p
                v-if="hasMultipleLightboxImages"
                class="absolute bottom-4 rounded-full bg-black/60 px-3 py-1 text-xs font-bold text-white"
            >
                {{ lightboxIndex + 1 }} / {{ lightboxImages.length }}
            </p>
        </div>
    </AppLayout>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { translateSize } from '@/utils/productSizes';

const props = defineProps({
    monitor: { type: Object, required: true },
    tenantName: { type: String, default: '' },
    fridgeWasteEnabled: { type: Boolean, default: false },
});

const selectedBranchId = ref(props.monitor.branches?.[0]?.id ?? null);
const expandedProducts = ref({});
const showAlertsOnly = ref(false);

watch(
    () => props.monitor.branches,
    (branches) => {
        if (!branches?.length) {
            selectedBranchId.value = null;
            return;
        }
        if (!branches.some((b) => b.id === selectedBranchId.value)) {
            selectedBranchId.value = branches[0].id;
        }
    },
    { deep: true }
);

const selectedBranch = computed(() =>
    (props.monitor.branches || []).find((b) => b.id === selectedBranchId.value) || null
);

const visibleProducts = computed(() => {
    const products = selectedBranch.value?.products || [];
    if (!showAlertsOnly.value) return products;
    const alertKeys = new Set((selectedBranch.value?.fifo_alerts || []).map((a) => a.key));
    return products.filter((p) => alertKeys.has(p.key));
});

const bucketMeta = {
    today: { label: 'اليوم', class: 'bg-emerald-500', soft: 'bg-emerald-50 text-emerald-900 border-emerald-200', chip: 'bg-emerald-500' },
    yesterday: { label: 'أمس', class: 'bg-amber-400', soft: 'bg-amber-50 text-amber-950 border-amber-200', chip: 'bg-amber-400' },
    day_before: { label: 'قبل أمس', class: 'bg-orange-500', soft: 'bg-orange-50 text-orange-950 border-orange-200', chip: 'bg-orange-500' },
    older: { label: 'أقدم', class: 'bg-rose-600', soft: 'bg-rose-50 text-rose-950 border-rose-200', chip: 'bg-rose-600' },
};

function bucketLabel(key) {
    return bucketMeta[key]?.label || key;
}

function softClass(key) {
    return bucketMeta[key]?.soft || 'bg-gray-50 text-gray-800 border-gray-200';
}

function chipClass(key) {
    return bucketMeta[key]?.chip || 'bg-gray-400';
}

function toggleProduct(key) {
    expandedProducts.value = {
        ...expandedProducts.value,
        [key]: !expandedProducts.value[key],
    };
}

function refresh() {
    router.reload({ preserveScroll: true });
}

function ageBarWidth(byAge, key, total) {
    if (!total) return '0%';
    return `${Math.round(((byAge?.[key] || 0) / total) * 100)}%`;
}

const cupFill = {
    today: '#10b981',
    yesterday: '#fbbf24',
    day_before: '#f97316',
    older: '#e11d48',
};

function cupColor(bucket) {
    return cupFill[bucket] || '#94a3b8';
}

function scrollToWasteDetails() {
    document.getElementById('fridge-waste-details')?.scrollIntoView({
        behavior: 'smooth',
        block: 'start',
    });
}
</script>

<template>
    <AppLayout title="مراقبة التلاجة">
        <Head title="مراقبة التلاجة" />

        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-xl text-gray-800 leading-tight">🧊 مراقبة التلاجة</h2>
                    <p class="text-sm text-gray-500 mt-0.5">{{ tenantName }} — {{ monitor.business_day_label }}</p>
                </div>
                <button
                    type="button"
                    class="rounded-lg bg-cyan-600 hover:bg-cyan-700 text-white text-sm font-bold px-4 py-2"
                    @click="refresh"
                >
                    تحديث
                </button>
            </div>
        </template>

        <div class="py-6" dir="rtl">
            <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 space-y-4">
                <!-- KPIs -->
                <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
                    <div class="rounded-2xl bg-white border border-gray-200 p-4 shadow-sm">
                        <p class="text-xs text-gray-500">وحدات بالتلاجة الآن</p>
                        <p class="text-2xl font-black text-gray-900 mt-1">{{ monitor.summary.in_stock_total }}</p>
                    </div>
                    <div class="rounded-2xl bg-white border border-gray-200 p-4 shadow-sm">
                        <p class="text-xs text-gray-500">مبيعات اليوم (وحدات)</p>
                        <p class="text-2xl font-black text-cyan-700 mt-1">{{ monitor.summary.sold_today_total }}</p>
                    </div>
                    <button
                        v-if="fridgeWasteEnabled"
                        type="button"
                        class="rounded-2xl bg-white border border-rose-200 p-4 shadow-sm text-right w-full hover:bg-rose-50 hover:border-rose-300 transition focus:outline-none focus:ring-2 focus:ring-rose-300"
                        @click="scrollToWasteDetails"
                    >
                        <p class="text-xs text-rose-700">هالك اليوم</p>
                        <p class="text-2xl font-black text-rose-700 mt-1">{{ monitor.summary.wasted_today_total || 0 }}</p>
                        <p class="text-[11px] text-rose-600/80 mt-1 font-semibold">اضغط لعرض التفاصيل ↓</p>
                    </button>
                    <div class="rounded-2xl bg-white border border-rose-200 p-4 shadow-sm">
                        <p class="text-xs text-rose-700">وحدات قديمة (≥ قبل أمس)</p>
                        <p class="text-2xl font-black text-rose-700 mt-1">{{ monitor.summary.stale_units }}</p>
                    </div>
                    <div class="rounded-2xl bg-white border border-amber-200 p-4 shadow-sm">
                        <p class="text-xs text-amber-800">تنبيهات FIFO اليوم</p>
                        <p class="text-2xl font-black text-amber-800 mt-1">{{ monitor.summary.fifo_alerts }}</p>
                    </div>
                </div>

                <!-- Legend -->
                <div class="rounded-2xl bg-white border border-gray-200 p-3 sm:p-4 shadow-sm">
                    <p class="text-sm font-bold text-gray-800 mb-2">دليل الألوان حسب تاريخ التكويد</p>
                    <div class="flex flex-wrap gap-2">
                        <span
                            v-for="item in monitor.legend"
                            :key="item.key"
                            class="inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-xs font-bold"
                            :class="softClass(item.key)"
                        >
                            <span class="h-2.5 w-2.5 rounded-full" :class="chipClass(item.key)"></span>
                            {{ item.label }}
                        </span>
                    </div>
                </div>

                <!-- Branch switcher -->
                <div class="flex gap-2 overflow-x-auto pb-1 -mx-1 px-1">
                    <button
                        v-for="branch in monitor.branches"
                        :key="branch.id"
                        type="button"
                        class="shrink-0 rounded-xl px-4 py-2.5 text-sm font-bold border transition"
                        :class="selectedBranchId === branch.id
                            ? 'bg-cyan-600 text-white border-cyan-700 shadow'
                            : 'bg-white text-gray-700 border-gray-200 hover:bg-cyan-50'"
                        @click="selectedBranchId = branch.id"
                    >
                        {{ branch.name }}
                        <span class="opacity-80 font-semibold mr-1">({{ branch.stock_total }})</span>
                    </button>
                </div>

                <template v-if="selectedBranch">
                    <!-- Branch age bars -->
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                        <div class="rounded-2xl bg-white border border-gray-200 p-4 shadow-sm">
                            <h3 class="font-bold text-gray-900 mb-3">مخزون {{ selectedBranch.name }} حسب العمر</h3>
                            <div class="h-4 rounded-full overflow-hidden flex bg-gray-100 mb-3">
                                <div
                                    v-for="key in ['today','yesterday','day_before','older']"
                                    :key="'stock-'+key"
                                    class="h-full transition-all"
                                    :class="chipClass(key)"
                                    :style="{ width: ageBarWidth(selectedBranch.stock_by_age, key, selectedBranch.stock_total) }"
                                    :title="bucketLabel(key)"
                                ></div>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-center text-xs">
                                <div
                                    v-for="key in ['today','yesterday','day_before','older']"
                                    :key="'sc-'+key"
                                    class="rounded-xl border px-2 py-2"
                                    :class="softClass(key)"
                                >
                                    <div class="font-black text-lg">{{ selectedBranch.stock_by_age[key] || 0 }}</div>
                                    <div>{{ bucketLabel(key) }}</div>
                                </div>
                            </div>
                        </div>

                        <div class="rounded-2xl bg-white border border-gray-200 p-4 shadow-sm">
                            <h3 class="font-bold text-gray-900 mb-3">مبيعات اليوم حسب تاريخ تكويد المنتج</h3>
                            <div class="h-4 rounded-full overflow-hidden flex bg-gray-100 mb-3">
                                <div
                                    v-for="key in ['today','yesterday','day_before','older']"
                                    :key="'sold-'+key"
                                    class="h-full transition-all"
                                    :class="chipClass(key)"
                                    :style="{ width: ageBarWidth(selectedBranch.sold_by_age, key, selectedBranch.sold_today_total) }"
                                ></div>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-center text-xs">
                                <div
                                    v-for="key in ['today','yesterday','day_before','older']"
                                    :key="'sd-'+key"
                                    class="rounded-xl border px-2 py-2"
                                    :class="softClass(key)"
                                >
                                    <div class="font-black text-lg">{{ selectedBranch.sold_by_age[key] || 0 }}</div>
                                    <div>{{ bucketLabel(key) }}</div>
                                </div>
                            </div>
                            <p class="text-xs text-gray-500 mt-3">
                                الهدف: نسبة المبيعات من «أقدم / قبل أمس» أعلى من الأخضر عندما يوجد مخزون قديم.
                            </p>
                        </div>
                    </div>

                    <!-- FIFO alerts -->
                    <div
                        v-if="selectedBranch.fifo_alerts?.length"
                        class="rounded-2xl border border-amber-300 bg-amber-50 p-4 shadow-sm space-y-3"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="font-black text-amber-950">⚠ بيع من الأحدث رغم وجود أقدم</h3>
                            <label class="inline-flex items-center gap-2 text-xs font-semibold text-amber-950">
                                <input v-model="showAlertsOnly" type="checkbox" class="rounded border-amber-400" />
                                اعرض الأصناف المنبّهة فقط
                            </label>
                        </div>
                        <div
                            v-for="alert in selectedBranch.fifo_alerts"
                            :key="alert.key"
                            class="rounded-xl bg-white/80 border border-amber-200 px-3 py-3"
                        >
                            <p class="font-bold text-gray-900">
                                {{ alert.product_name }}
                                <span v-if="alert.size" class="text-gray-500 font-medium">({{ translateSize(alert.size) }})</span>
                            </p>
                            <p class="text-sm text-amber-950 mt-1">{{ alert.message }}</p>
                            <div class="mt-2 flex flex-wrap gap-2 text-[11px]">
                                <span class="rounded-full px-2 py-1 border font-bold" :class="softClass(alert.oldest_bucket)">
                                    أقدم مخزون: {{ alert.oldest_in_stock }}
                                </span>
                                <span class="rounded-full px-2 py-1 bg-gray-100 text-gray-800 font-bold">
                                    متبقي بنفس/أقدم تاريخ: {{ alert.older_units_left }}
                                </span>
                                <span class="rounded-full px-2 py-1 bg-cyan-100 text-cyan-900 font-bold">
                                    مبيع أحدث اليوم: {{ alert.sold_newer_count }}
                                </span>
                            </div>
                        </div>
                    </div>
                    <div
                        v-else
                        class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 font-semibold"
                    >
                        لا توجد تنبيهات FIFO في {{ selectedBranch.name }} لهذا اليوم — ممتاز.
                    </div>

                    <!-- Fridge shelves -->
                    <div class="rounded-2xl bg-slate-900 text-white p-3 sm:p-5 shadow-xl">
                        <div class="flex flex-wrap items-end justify-between gap-2 mb-4">
                            <div>
                                <h3 class="text-lg font-black">تمثيل التلاجة — {{ selectedBranch.name }}</h3>
                                <p class="text-xs text-slate-300 mt-1">كل كوب = وحدة فعلية بتاريخ تكويدها</p>
                            </div>
                            <p class="text-sm font-bold text-cyan-200">{{ visibleProducts.length }} صنف</p>
                        </div>

                        <div v-if="!visibleProducts.length" class="rounded-xl bg-slate-800/80 p-8 text-center text-slate-300">
                            لا توجد وحدات في هذه التلاجة حالياً.
                        </div>

                        <div class="space-y-3">
                            <div
                                v-for="product in visibleProducts"
                                :key="product.key"
                                class="rounded-2xl bg-slate-800/90 border border-slate-700 overflow-hidden"
                            >
                                <button
                                    type="button"
                                    class="w-full text-right px-3 sm:px-4 py-3 flex flex-wrap items-center justify-between gap-3 hover:bg-slate-700/50 transition"
                                    @click="toggleProduct(product.key)"
                                >
                                    <div class="min-w-0">
                                        <p class="font-bold text-white truncate">
                                            {{ product.product_name }}
                                            <span v-if="product.size" class="text-slate-300 font-medium">({{ translateSize(product.size) }})</span>
                                        </p>
                                        <p class="text-[11px] text-slate-400 mt-0.5">
                                            أقدم: {{ product.oldest_coded_at || '—' }}
                                            · أحدث: {{ product.newest_coded_at || '—' }}
                                            · مبيع اليوم: {{ product.sold_today }}
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="rounded-lg bg-slate-950/60 px-2.5 py-1 text-sm font-black">{{ product.total }}</span>
                                        <span class="text-slate-400 text-xs">{{ expandedProducts[product.key] ? 'إخفاء' : 'تفاصيل' }}</span>
                                    </div>
                                </button>

                                <!-- أكواب حسب تاريخ التكويد -->
                                <div class="px-3 sm:px-4 pb-3">
                                    <div class="flex flex-wrap items-end gap-1.5 sm:gap-2">
                                        <div
                                            v-for="unit in product.units"
                                            :key="unit.id"
                                            class="flex flex-col items-center"
                                            :title="`${unit.short_code ? unit.short_code + ' · ' : ''}${unit.unit_code} · ${unit.coded_at} · ${bucketLabel(unit.bucket)}`"
                                        >
                                            <svg
                                                class="w-5 h-6 sm:w-6 sm:h-7 drop-shadow"
                                                viewBox="0 0 24 28"
                                                xmlns="http://www.w3.org/2000/svg"
                                                aria-hidden="true"
                                            >
                                                <path
                                                    d="M4 3.5h16l-1.4 18.2A3 3 0 0115.6 24.5H8.4a3 3 0 01-3-2.8L4 3.5z"
                                                    :fill="cupColor(unit.bucket)"
                                                    stroke="rgba(0,0,0,0.25)"
                                                    stroke-width="0.8"
                                                />
                                                <path
                                                    d="M5.2 6.2h13.6"
                                                    stroke="rgba(255,255,255,0.45)"
                                                    stroke-width="1.2"
                                                    stroke-linecap="round"
                                                />
                                                <path
                                                    d="M7.5 3.2c.6-1.2 1.8-2 3.2-2h2.6c1.4 0 2.6.8 3.2 2"
                                                    fill="none"
                                                    stroke="rgba(255,255,255,0.35)"
                                                    stroke-width="1"
                                                    stroke-linecap="round"
                                                />
                                            </svg>
                                        </div>
                                    </div>
                                    <div class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-2">
                                        <div
                                            v-for="key in ['older','day_before','yesterday','today']"
                                            :key="'cnt-'+product.key+key"
                                            v-show="(product.by_age[key] || 0) > 0 || (product.sold_today_by_age?.[key] || 0) > 0"
                                            class="rounded-xl border px-2.5 py-2 text-[11px] sm:text-xs"
                                            :class="softClass(key)"
                                        >
                                            <div class="flex items-center gap-1.5 font-black mb-1">
                                                <svg class="w-3.5 h-4 shrink-0" viewBox="0 0 24 28" aria-hidden="true">
                                                    <path
                                                        d="M4 3.5h16l-1.4 18.2A3 3 0 0115.6 24.5H8.4a3 3 0 01-3-2.8L4 3.5z"
                                                        :fill="cupColor(key)"
                                                    />
                                                </svg>
                                                {{ bucketLabel(key) }}
                                            </div>
                                            <div class="font-bold">متبقي: {{ product.by_age[key] || 0 }}</div>
                                            <div class="font-semibold opacity-90">اتباع اليوم: {{ product.sold_today_by_age?.[key] || 0 }}</div>
                                        </div>
                                    </div>
                                </div>

                                <div v-if="expandedProducts[product.key]" class="border-t border-slate-700 bg-slate-950/40 px-3 sm:px-4 py-3">
                                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                                        <div
                                            v-for="unit in product.units"
                                            :key="'detail-'+unit.id"
                                            class="rounded-xl border px-3 py-2 text-xs flex items-start gap-2"
                                            :class="softClass(unit.bucket)"
                                        >
                                            <svg class="w-5 h-6 shrink-0 mt-0.5" viewBox="0 0 24 28" aria-hidden="true">
                                                <path
                                                    d="M4 3.5h16l-1.4 18.2A3 3 0 0115.6 24.5H8.4a3 3 0 01-3-2.8L4 3.5z"
                                                    :fill="cupColor(unit.bucket)"
                                                    stroke="rgba(0,0,0,0.2)"
                                                    stroke-width="0.8"
                                                />
                                            </svg>
                                            <div class="min-w-0">
                                                <div class="font-mono font-bold break-all flex flex-wrap items-center gap-1.5">
                                                    <span
                                                        v-if="unit.short_code"
                                                        class="tracking-widest text-amber-900 bg-amber-100/80 border border-amber-200 rounded px-1.5 py-0.5"
                                                    >{{ unit.short_code }}</span>
                                                    <span>{{ unit.unit_code }}</span>
                                                </div>
                                                <div class="mt-1 font-semibold">تكويد: {{ unit.coded_at }}</div>
                                                <div class="opacity-80">{{ bucketLabel(unit.bucket) }} · منذ {{ unit.age_days }} يوم</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- تفاصيل الهوالك -->
                    <div
                        v-if="fridgeWasteEnabled"
                        id="fridge-waste-details"
                        class="rounded-2xl bg-white border border-rose-100 shadow-sm overflow-hidden scroll-mt-20"
                    >
                        <div class="px-4 py-3 border-b border-rose-100 bg-rose-50/70 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="font-black text-rose-950">تفاصيل الهوالك — {{ selectedBranch.name }}</h3>
                                <p class="text-xs text-rose-800/80 mt-0.5">
                                    هالك اليوم: {{ selectedBranch.wasted_today_total || 0 }} وحدة
                                    · آخر {{ (selectedBranch.waste_details || []).length }} عملية مسجّلة
                                </p>
                            </div>
                            <div
                                v-if="selectedBranch.wasted_today_total"
                                class="flex flex-wrap gap-1.5 text-[11px]"
                            >
                                <span
                                    v-for="key in ['older','day_before','yesterday','today']"
                                    :key="'waste-age-'+key"
                                    v-show="(selectedBranch.wasted_today_by_age?.[key] || 0) > 0"
                                    class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 font-bold"
                                    :class="softClass(key)"
                                >
                                    {{ bucketLabel(key) }}: {{ selectedBranch.wasted_today_by_age[key] }}
                                </span>
                            </div>
                        </div>

                        <div
                            v-if="!(selectedBranch.waste_details || []).length"
                            class="px-4 py-8 text-center text-sm text-gray-500"
                        >
                            لا توجد هوالك مسجّلة لهذا الفرع بعد.
                        </div>

                        <div v-else class="overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead class="bg-gray-50 text-gray-600">
                                    <tr>
                                        <th class="px-3 py-2 text-right font-semibold">المنتج</th>
                                        <th class="px-3 py-2 text-right font-semibold">تاريخ التكويد</th>
                                        <th class="px-3 py-2 text-right font-semibold">العمر</th>
                                        <th class="px-3 py-2 text-right font-semibold">الكود</th>
                                        <th class="px-3 py-2 text-right font-semibold">وقت الهالك</th>
                                        <th class="px-3 py-2 text-right font-semibold">بواسطة</th>
                                        <th class="px-3 py-2 text-right font-semibold">ملاحظة</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="row in selectedBranch.waste_details"
                                        :key="'waste-'+row.id"
                                        class="border-t border-gray-100"
                                        :class="row.is_today ? 'bg-rose-50/40' : ''"
                                    >
                                        <td class="px-3 py-2 text-gray-900 font-medium">
                                            {{ row.product_name }}
                                            <span v-if="row.size" class="text-gray-500 font-normal">· {{ translateSize(row.size) }}</span>
                                        </td>
                                        <td class="px-3 py-2 font-mono text-gray-700">{{ row.coded_at || '—' }}</td>
                                        <td class="px-3 py-2">
                                            <span
                                                class="inline-flex rounded-md border px-2 py-0.5 text-[11px] font-bold"
                                                :class="softClass(row.bucket)"
                                            >
                                                {{ bucketLabel(row.bucket) }}
                                            </span>
                                        </td>
                                        <td class="px-3 py-2 font-mono text-xs text-gray-600">
                                            <span v-if="row.short_code" class="font-black tracking-widest text-rose-800">{{ row.short_code }}</span>
                                            <span v-if="row.short_code" class="text-gray-300 mx-1">·</span>
                                            {{ row.unit_code }}
                                        </td>
                                        <td class="px-3 py-2 text-gray-700 whitespace-nowrap">
                                            {{ row.wasted_at || '—' }}
                                            <span
                                                v-if="row.is_today"
                                                class="mr-1 text-[10px] font-bold text-rose-700"
                                            >اليوم</span>
                                        </td>
                                        <td class="px-3 py-2 text-gray-700">{{ row.wasted_by_name || '—' }}</td>
                                        <td class="px-3 py-2 text-gray-500">{{ row.waste_note || '—' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </template>

                <div v-else class="rounded-2xl bg-white border p-8 text-center text-gray-500">
                    لا توجد فروع نشطة لعرض التلاجة.
                </div>
            </div>
        </div>
    </AppLayout>
</template>

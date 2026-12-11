<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import { translateSize } from '@/utils/productSizes';

const props = defineProps({
    branch: { type: Object, required: true },
    stockTotal: { type: Number, default: 0 },
    groups: { type: Array, default: () => [] },
    recentWaste: { type: Array, default: () => [] },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success || '');
const flashError = computed(() => page.props.flash?.error || '');

const search = ref('');
const showOldOnly = ref(false);
const expandedGroups = ref({});
const scanCode = ref('');
const shortCode = ref('');
const scanNote = ref('');
const scanLoading = ref(false);
const scanError = ref('');
const scanSuccess = ref('');
const scanInput = ref(null);
const shortInput = ref(null);
let scanTimer = null;

const filteredGroups = computed(() => {
    const q = search.value.trim().toLowerCase();
    return (props.groups || []).filter((g) => {
        if (showOldOnly.value && (g.age_days == null || g.age_days < 1)) return false;
        if (!q) return true;
        const hay = `${g.product_name} ${translateSize(g.size)} ${g.coded_at} ${(g.units || [])
            .map((u) => `${u.unit_code} ${u.short_code || ''}`)
            .join(' ')}`.toLowerCase();
        return hay.includes(q);
    });
});

watch(
    () => props.recentWaste,
    () => {
        scanSuccess.value = scanSuccess.value || '';
    }
);

function focusScan(message = '', source = 'barcode') {
    if (message) scanError.value = message;
    nextTick(() => {
        const el = source === 'short' ? shortInput.value : scanInput.value;
        if (el) {
            el.focus();
            el.select?.();
        }
    });
}

function clearScanTimer() {
    if (scanTimer) {
        clearTimeout(scanTimer);
        scanTimer = null;
    }
}

function onScanInput() {
    clearScanTimer();
    const code = String(scanCode.value || '').trim().toUpperCase();
    const looksComplete = /^FU[A-Z0-9]{8,}$/i.test(code) || code.length >= 10;
    if (!looksComplete) return;
    scanTimer = setTimeout(() => {
        submitScan();
    }, 120);
}

function onShortInput() {
    shortCode.value = String(shortCode.value || '').replace(/\D/g, '').slice(0, 4);
    if (shortCode.value.length === 4) {
        submitShortScan();
    }
}

function submitShortScan() {
    const code = String(shortCode.value || '').replace(/\D/g, '').slice(0, 4);
    if (code.length !== 4) return;
    shortCode.value = '';
    submitScanWithCode(code, 'short');
}

async function submitScan() {
    clearScanTimer();
    const code = String(scanCode.value || '').trim();
    if (!code) return;
    scanCode.value = '';
    await submitScanWithCode(code, 'barcode');
}

async function submitScanWithCode(code, source = 'barcode') {
    if (scanLoading.value) return;
    const scanValue = String(code || '').trim();
    if (!scanValue) return;

    scanLoading.value = true;
    scanError.value = '';
    scanSuccess.value = '';

    try {
        const res = await axios.post(
            route('admin.fridge-waste.store'),
            {
                unit_code: scanValue,
                note: scanNote.value || null,
            },
            {
                headers: { Accept: 'application/json' },
            }
        );
        const short = res.data?.short_code ? ` · ${res.data.short_code}` : '';
        scanSuccess.value = res.data?.message || `تم تسجيل الهالك${short}.`;
        router.reload({ preserveScroll: true });
        focusScan('', source);
    } catch (err) {
        scanError.value = err?.response?.data?.message || 'تعذر تسجيل هالك هذه الوحدة.';
        focusScan(scanError.value, source);
    } finally {
        scanLoading.value = false;
    }
}

function toggleGroup(key) {
    expandedGroups.value = {
        ...expandedGroups.value,
        [key]: !expandedGroups.value[key],
    };
}

function refresh() {
    router.reload({ preserveScroll: true });
}

function ageClass(days) {
    if (days == null) return 'bg-gray-100 text-gray-700';
    if (days <= 0) return 'bg-emerald-100 text-emerald-900';
    if (days === 1) return 'bg-amber-100 text-amber-950';
    if (days === 2) return 'bg-orange-100 text-orange-950';
    return 'bg-rose-100 text-rose-950';
}

onMounted(() => focusScan());
onUnmounted(() => clearScanTimer());
</script>

<template>
    <Head title="هالك أو هدر التلاجة" />

    <AppLayout title="هالك أو هدر التلاجة">
        <template #header>
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between w-full">
                <div>
                    <h2 class="font-semibold text-xl text-gray-800 leading-tight">هالك أو هدر التلاجة</h2>
                    <p class="text-sm text-gray-500 mt-0.5">
                        فرع {{ branch.name }} — إجمالي المخزون بالباركود: {{ stockTotal }} وحدة
                    </p>
                </div>
                <button
                    type="button"
                    class="text-sm bg-gray-200 hover:bg-gray-300 text-gray-800 px-3 py-1.5 rounded-lg"
                    @click="refresh"
                >
                    تحديث
                </button>
            </div>
        </template>

        <div class="py-6">
            <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
                <div
                    v-if="flashSuccess"
                    class="rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-900 px-4 py-3 text-sm font-medium"
                >
                    {{ flashSuccess }}
                </div>
                <div
                    v-if="flashError"
                    class="rounded-xl border border-rose-200 bg-rose-50 text-rose-900 px-4 py-3 text-sm font-medium"
                >
                    {{ flashError }}
                </div>

                <!-- مسح باركود الوحدة أو الرقم الرباعي — لتسجيل الهالك -->
                <div class="rounded-2xl border-2 border-rose-300 bg-rose-50 p-4 sm:p-5 space-y-3 shadow-sm">
                    <div>
                        <h3 class="font-black text-rose-950 text-lg">تسجيل هالك وحدة التلاجة</h3>
                        <p class="text-xs text-rose-800 mt-1">امسح الباركود، أو اكتب الرقم الرباعي من الاستيكر.</p>
                    </div>
                    <div class="flex flex-col sm:flex-row gap-2">
                        <input
                            ref="scanInput"
                            v-model="scanCode"
                            type="text"
                            autocomplete="off"
                            autocapitalize="characters"
                            placeholder="امسح باركود الوحدة (FU…)"
                            class="flex-1 rounded-xl border-rose-300 text-base font-mono tracking-wide focus:border-rose-500 focus:ring-rose-500"
                            :disabled="scanLoading"
                            @input="onScanInput"
                            @keydown.enter.prevent="submitScan"
                        />
                        <input
                            ref="shortInput"
                            v-model="shortCode"
                            type="text"
                            inputmode="numeric"
                            pattern="[0-9]*"
                            maxlength="4"
                            autocomplete="off"
                            placeholder="1234"
                            title="بديل يدوي: الرقم الرباعي من الاستيكر"
                            class="w-full sm:w-[5.5rem] rounded-xl border-rose-400 text-center text-xl font-black font-mono tracking-widest focus:border-rose-500 focus:ring-rose-500"
                            :disabled="scanLoading"
                            @input="onShortInput"
                            @keydown.enter.prevent="submitShortScan"
                        />
                        <button
                            type="button"
                            class="bg-rose-600 hover:bg-rose-700 text-white font-bold px-5 py-2.5 rounded-xl disabled:opacity-50"
                            :disabled="scanLoading || (!String(scanCode || '').trim() && String(shortCode || '').length !== 4)"
                            @click="String(shortCode || '').length === 4 ? submitShortScan() : submitScan()"
                        >
                            {{ scanLoading ? 'جاري التسجيل...' : 'تسجيل هالك' }}
                        </button>
                    </div>
                    <input
                        v-model="scanNote"
                        type="text"
                        maxlength="255"
                        placeholder="ملاحظة اختيارية تُحفظ مع كل مسح تالي (سبب الهالك)..."
                        class="w-full rounded-xl border-rose-200 text-sm"
                    />
                    <p v-if="scanError" class="text-sm font-bold text-rose-700">{{ scanError }}</p>
                    <p v-else-if="scanSuccess" class="text-sm font-bold text-emerald-800">{{ scanSuccess }}</p>
                </div>

                <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 flex flex-col sm:flex-row gap-3 sm:items-center">
                    <input
                        v-model="search"
                        type="search"
                        placeholder="بحث بالمنتج أو التاريخ أو كود الوحدة..."
                        class="flex-1 rounded-lg border-gray-300 text-sm"
                    />
                    <label class="inline-flex items-center gap-2 text-sm text-gray-700 whitespace-nowrap">
                        <input v-model="showOldOnly" type="checkbox" class="rounded border-gray-300" />
                        عرض الأقدم فقط (ليس اليوم)
                    </label>
                </div>

                <div v-if="!filteredGroups.length" class="bg-white rounded-xl shadow-sm border border-dashed border-gray-200 p-10 text-center text-gray-500">
                    لا يوجد مخزون ظاهر في تلاجة هذا الفرع{{ search || showOldOnly ? ' حسب التصفية' : '' }}.
                </div>

                <div v-else class="space-y-3">
                    <p class="text-xs text-gray-500 px-1">
                        القائمة للمراجعة فقط — لتسجيل الهالك امسح باركود الوحدة من الحقل أعلاه.
                    </p>
                    <div
                        v-for="group in filteredGroups"
                        :key="group.key"
                        class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden"
                    >
                        <button
                            type="button"
                            class="w-full text-right p-4 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between hover:bg-gray-50 transition"
                            @click="toggleGroup(group.key)"
                        >
                            <div class="min-w-0">
                                <div class="font-bold text-gray-900 text-base break-words">
                                    {{ group.product_name }}
                                    <span v-if="group.size" class="text-gray-500 font-medium">· {{ translateSize(group.size) }}</span>
                                </div>
                                <div class="mt-1 flex flex-wrap items-center gap-2 text-sm">
                                    <span class="font-mono text-gray-800 bg-gray-50 border border-gray-200 rounded-md px-2 py-0.5">
                                        {{ group.coded_at }}
                                    </span>
                                    <span class="rounded-md px-2 py-0.5 text-xs font-bold" :class="ageClass(group.age_days)">
                                        {{ group.age_label }}
                                    </span>
                                    <span class="text-gray-600">{{ group.quantity }} وحدة متاحة</span>
                                </div>
                            </div>
                            <span class="text-xs font-semibold text-gray-500 shrink-0">
                                {{ expandedGroups[group.key] ? 'إخفاء الأكواد' : 'عرض الأكواد' }}
                            </span>
                        </button>

                        <div
                            v-if="expandedGroups[group.key]"
                            class="border-t border-gray-100 bg-slate-50 px-4 py-3"
                        >
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                                <div
                                    v-for="unit in group.units"
                                    :key="unit.id"
                                    class="rounded-lg border border-gray-200 bg-white px-3 py-2 font-mono text-xs text-gray-800 break-all"
                                >
                                    <span v-if="unit.short_code" class="font-black tracking-widest text-rose-800">{{ unit.short_code }}</span>
                                    <span v-if="unit.short_code" class="text-gray-400 mx-1">·</span>
                                    <span class="text-gray-600">{{ unit.unit_code }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-100">
                        <h3 class="font-bold text-gray-900">آخر عمليات الهالك</h3>
                        <p class="text-xs text-gray-500 mt-0.5">آخر 40 وحدة هُدرت في هذا الفرع (كل وحدة بكودها)</p>
                    </div>
                    <div v-if="!recentWaste.length" class="px-4 py-8 text-center text-sm text-gray-500">
                        لا توجد عمليات هالك مسجّلة بعد.
                    </div>
                    <div v-else class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="bg-gray-50 text-gray-600">
                                <tr>
                                    <th class="px-3 py-2 text-right font-semibold">المنتج</th>
                                    <th class="px-3 py-2 text-right font-semibold">تاريخ التكويد</th>
                                    <th class="px-3 py-2 text-right font-semibold">الكود</th>
                                    <th class="px-3 py-2 text-right font-semibold">وقت الهالك</th>
                                    <th class="px-3 py-2 text-right font-semibold">بواسطة</th>
                                    <th class="px-3 py-2 text-right font-semibold">ملاحظة</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in recentWaste"
                                    :key="row.id"
                                    class="border-t border-gray-100"
                                >
                                    <td class="px-3 py-2 text-gray-900">
                                        {{ row.product_name }}
                                        <span v-if="row.size" class="text-gray-500">· {{ translateSize(row.size) }}</span>
                                    </td>
                                    <td class="px-3 py-2 font-mono text-gray-700">{{ row.coded_at || '—' }}</td>
                                    <td class="px-3 py-2 font-mono text-xs text-gray-600">
                                        <span v-if="row.short_code" class="font-black tracking-widest text-rose-800">{{ row.short_code }}</span>
                                        <span v-if="row.short_code" class="text-gray-400 mx-1">·</span>
                                        {{ row.unit_code }}
                                    </td>
                                    <td class="px-3 py-2 text-gray-700">{{ row.wasted_at || '—' }}</td>
                                    <td class="px-3 py-2 text-gray-700">{{ row.wasted_by_name || '—' }}</td>
                                    <td class="px-3 py-2 text-gray-500">{{ row.waste_note || '—' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

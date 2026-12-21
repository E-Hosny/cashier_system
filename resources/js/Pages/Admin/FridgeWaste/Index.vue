<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import { translateSize } from '@/utils/productSizes';

const props = defineProps({
    branch: { type: Object, required: true },
    stockTotal: { type: Number, default: 0 },
    recentWaste: { type: Array, default: () => [] },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success || '');
const flashError = computed(() => page.props.flash?.error || '');

const scanCode = ref('');
const shortCode = ref('');
const scanNote = ref('');
const scanLoading = ref(false);
const scanError = ref('');
const scanSuccess = ref('');
const scanInput = ref(null);
const shortInput = ref(null);
let scanTimer = null;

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

function refresh() {
    router.reload({ preserveScroll: true });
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

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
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
const wasteModal = ref(null);
const qtyDrafts = reactive({});

watch(
    () => props.groups,
    (groups) => {
        for (const g of groups || []) {
            if (qtyDrafts[g.key] == null) {
                qtyDrafts[g.key] = 1;
            }
        }
    },
    { immediate: true, deep: true }
);

const filteredGroups = computed(() => {
    const q = search.value.trim().toLowerCase();
    return (props.groups || []).filter((g) => {
        if (showOldOnly.value && (g.age_days == null || g.age_days < 1)) return false;
        if (!q) return true;
        const hay = `${g.product_name} ${translateSize(g.size)} ${g.coded_at}`.toLowerCase();
        return hay.includes(q);
    });
});

const form = useForm({
    product_id: null,
    size: '',
    coded_at: '',
    quantity: 1,
    note: '',
});

function openWaste(group) {
    const qty = Math.min(Math.max(1, Number(qtyDrafts[group.key]) || 1), group.quantity);
    qtyDrafts[group.key] = qty;
    form.product_id = group.product_id;
    form.size = group.size || '';
    form.coded_at = group.coded_at;
    form.quantity = qty;
    form.note = '';
    wasteModal.value = group;
}

function closeWaste() {
    wasteModal.value = null;
    form.reset();
    form.clearErrors();
}

function submitWaste() {
    form.post(route('admin.fridge-waste.store'), {
        preserveScroll: true,
        onSuccess: () => closeWaste(),
    });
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

                <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 flex flex-col sm:flex-row gap-3 sm:items-center">
                    <input
                        v-model="search"
                        type="search"
                        placeholder="بحث بالمنتج أو التاريخ..."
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
                    <div
                        v-for="group in filteredGroups"
                        :key="group.key"
                        class="bg-white rounded-xl shadow-sm border border-gray-100 p-4"
                    >
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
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

                            <div class="flex items-center gap-2 shrink-0">
                                <input
                                    v-model.number="qtyDrafts[group.key]"
                                    type="number"
                                    min="1"
                                    :max="group.quantity"
                                    class="w-20 rounded-lg border-gray-300 text-sm text-center"
                                />
                                <button
                                    type="button"
                                    class="bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm px-4 py-2 rounded-lg"
                                    @click="openWaste(group)"
                                >
                                    تسجيل هالك
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-100">
                        <h3 class="font-bold text-gray-900">آخر عمليات الهالك</h3>
                        <p class="text-xs text-gray-500 mt-0.5">آخر 40 وحدة هُدرت في هذا الفرع</p>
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
                                    <td class="px-3 py-2 font-mono text-xs text-gray-600">{{ row.unit_code }}</td>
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

        <div
            v-if="wasteModal"
            class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4"
            @click.self="closeWaste"
        >
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-5 space-y-4" dir="rtl">
                <h3 class="text-lg font-black text-rose-900 text-center">تأكيد تسجيل الهالك</h3>
                <p class="text-sm text-gray-700 text-center leading-relaxed">
                    سيتم خصم
                    <strong>{{ form.quantity }}</strong>
                    وحدة من
                    «{{ wasteModal.product_name }}»
                    <span v-if="wasteModal.size">({{ translateSize(wasteModal.size) }})</span>
                    بتاريخ تكويد
                    <strong class="font-mono">{{ wasteModal.coded_at }}</strong>
                    من مخزون تلاجة الفرع.
                </p>
                <div>
                    <label class="block text-xs font-bold text-gray-600 mb-1">ملاحظة (اختياري)</label>
                    <input
                        v-model="form.note"
                        type="text"
                        maxlength="255"
                        placeholder="سبب الهالك..."
                        class="w-full rounded-lg border-gray-300 text-sm"
                    />
                </div>
                <div v-if="form.errors.quantity || form.errors.product_id" class="text-sm text-rose-600 text-center">
                    {{ form.errors.quantity || form.errors.product_id }}
                </div>
                <div class="flex gap-2">
                    <button
                        type="button"
                        class="flex-1 bg-rose-600 hover:bg-rose-700 text-white font-bold py-2.5 rounded-xl disabled:opacity-50"
                        :disabled="form.processing"
                        @click="submitWaste"
                    >
                        {{ form.processing ? 'جاري التسجيل...' : 'تأكيد الهالك' }}
                    </button>
                    <button
                        type="button"
                        class="flex-1 bg-gray-200 hover:bg-gray-300 text-gray-800 font-bold py-2.5 rounded-xl"
                        :disabled="form.processing"
                        @click="closeWaste"
                    >
                        إلغاء
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

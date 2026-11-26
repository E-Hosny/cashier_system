<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
    payments: { type: Array, default: () => [] },
    title: { type: String, default: 'آخر الدفعات المسددة' },
    /** بدون إطار/خلفية (للاستخدام داخل كارت آخر) */
    bare: { type: Boolean, default: false },
    defaultCount: { type: Number, default: 3 },
    expandedCount: { type: Number, default: 10 },
});

const expanded = ref(false);

const visible = computed(() => props.payments.slice(0, expanded.value ? props.expandedCount : props.defaultCount));
const canExpand = computed(() => props.payments.length > props.defaultCount);

function money(value) {
    return Number(value || 0).toLocaleString('ar-EG', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
}
</script>

<template>
    <div :class="bare ? '' : 'rounded-2xl bg-white p-4 shadow-sm'">
        <div class="mb-2 text-sm font-semibold text-gray-700">{{ title }}</div>

        <p v-if="!payments.length" class="py-2 text-xs text-gray-500">لا توجد دفعات مسددة.</p>

        <ul v-else class="divide-y divide-gray-100">
            <li
                v-for="payment in visible"
                :key="payment.id"
                class="flex flex-nowrap items-center gap-2 py-1.5 text-xs sm:text-sm"
            >
                <span class="shrink-0 font-bold text-green-700">{{ money(payment.amount) }}</span>
                <span class="shrink-0 text-gray-500" dir="ltr">{{ payment.paid_on }}</span>
                <span class="min-w-0 flex-1 truncate font-semibold text-gray-900">{{ payment.supplier_name }}</span>
                <span
                    class="shrink-0 rounded-md px-1.5 py-0.5 font-bold"
                    :style="Number(payment.remaining) > 0 ? 'background-color:#fef3c7;color:#78350f' : 'background-color:#dcfce7;color:#166534'"
                >
                    {{ money(payment.remaining) }}
                </span>
            </li>
        </ul>

        <button
            v-if="canExpand"
            type="button"
            class="mt-2 w-full rounded-lg bg-gray-100 px-3 py-1.5 text-xs font-semibold text-gray-800 sm:text-sm"
            @click.prevent.stop="expanded = !expanded"
        >
            {{ expanded ? 'عرض أقل' : 'عرض المزيد' }}
        </button>
    </div>
</template>

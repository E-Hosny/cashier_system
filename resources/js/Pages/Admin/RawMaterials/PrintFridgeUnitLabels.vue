<template>
  <div class="sticker-print-page unit-labels-page container mx-auto p-6" dir="rtl">
    <div class="no-print flex flex-wrap justify-between items-center gap-4 mb-6">
      <a :href="route('admin.fridge.pull')" class="btn-gray">⬅️ العودة لسحب التلاجة</a>
      <button type="button" class="btn-primary" @click="doPrint">
        🖨️ طباعة كل الوحدات ({{ units.length }})
      </button>
    </div>

    <div class="no-print bg-white border rounded-xl p-4 mb-6 shadow">
      <h2 class="text-lg font-bold mb-1">أكواد وحدات للطباعة</h2>
      <p class="text-sm text-gray-600">
        كود السحب: <span class="font-mono">{{ labelCode }}</span> — {{ units.length }} ملصق
      </p>
      <p class="text-xs text-amber-800 mt-2">
        كل ملصق يُلصق على قطعة فعلية في التلاجة. يظهر اسم المنتج وتاريخ التكويد تحت الباركود.
      </p>
    </div>

    <div class="no-print grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-8">
      <div
        v-for="unit in units"
        :key="'preview-' + unit.id"
        class="border rounded-lg p-3 bg-white text-center shadow-sm"
      >
        <p class="font-bold text-sm mb-1">{{ unit.product_name }}</p>
        <p v-if="unit.size" class="text-xs text-gray-500 mb-1">{{ translateSize(unit.size) }}</p>
        <svg :ref="(el) => setPreviewRef(unit.id, el)" class="mx-auto max-w-full"></svg>
        <p class="font-mono text-xs mt-1 break-all">{{ unit.unit_code }}</p>
        <p class="text-xs text-gray-600 mt-1">{{ unit.coded_at }}</p>
      </div>
    </div>

    <div
      v-for="unit in units"
      :key="'print-' + unit.id"
      class="label-print-area print-only sticker-label unit-sticker"
      dir="rtl"
    >
      <h2 class="sticker-title">{{ shortName(unit.product_name) }}</h2>
      <div class="sticker-barcode-wrap">
        <svg :ref="(el) => setPrintRef(unit.id, el)" class="sticker-barcode"></svg>
      </div>
      <p class="sticker-code sticker-code-text">{{ shortName(unit.product_name) }}</p>
      <p class="sticker-qty sticker-meta">{{ unit.coded_at }}</p>
    </div>
  </div>
</template>

<script>
import AppLayout from '@/Layouts/AppLayout.vue';
import { translateSize } from '@/utils/productSizes';
import { renderPreviewBarcode, renderPrintBarcode } from '@/utils/barcodeLabel';

export default {
  layout: AppLayout,
  props: {
    labelId: { type: [Number, String], required: true },
    labelCode: { type: String, default: '' },
    units: { type: Array, default: () => [] },
  },
  data() {
    return {
      previewEls: {},
      printEls: {},
      marked: false,
    };
  },
  mounted() {
    this.$nextTick(() => this.renderAll());
  },
  methods: {
    translateSize,
    shortName(name) {
      const s = String(name || '');
      return s.length > 22 ? s.slice(0, 22) + '…' : s;
    },
    setPreviewRef(id, el) {
      if (el) this.previewEls[id] = el;
    },
    setPrintRef(id, el) {
      if (el) this.printEls[id] = el;
    },
    renderAll() {
      for (const unit of this.units) {
        if (this.previewEls[unit.id]) {
          renderPreviewBarcode(this.previewEls[unit.id], unit.unit_code);
        }
        if (this.printEls[unit.id]) {
          renderPrintBarcode(this.printEls[unit.id], unit.unit_code);
        }
      }
    },
    async markPrinted() {
      if (this.marked || !this.labelId) return;
      try {
        await window.axios.post(route('admin.fridge.labels.unit-print.mark', this.labelId));
        this.marked = true;
      } catch (e) {
        console.error(e);
      }
    },
    async doPrint() {
      this.renderAll();
      await this.markPrinted();
      window.print();
    },
  },
};
</script>

<style scoped>
.btn-primary { @apply bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-lg; }
.btn-gray { @apply bg-gray-500 hover:bg-gray-600 text-white font-bold py-2 px-4 rounded-lg; }
</style>

<style>
@media print {
  @page {
    size: 38mm 25mm;
    margin: 0;
  }

  .unit-labels-page > *:not(.unit-sticker) {
    display: none !important;
  }

  .unit-labels-page .unit-sticker {
    display: flex !important;
    position: relative !important;
    top: auto !important;
    left: auto !important;
    right: auto !important;
    width: 38mm !important;
    height: 25mm !important;
    max-width: 38mm !important;
    max-height: 25mm !important;
    min-width: 38mm !important;
    min-height: 25mm !important;
    padding: 0.8mm 1.2mm !important;
    margin: 0 !important;
    box-sizing: border-box !important;
    overflow: hidden !important;
    flex-direction: column !important;
    align-items: center !important;
    justify-content: space-between !important;
    gap: 0.3mm !important;
    page-break-after: always !important;
    break-after: page !important;
    page-break-inside: avoid !important;
  }

  .unit-labels-page .unit-sticker:last-child {
    page-break-after: auto !important;
    break-after: auto !important;
  }

  .unit-labels-page .unit-sticker .sticker-title {
    font-size: 6.5pt !important;
    line-height: 1.05 !important;
    max-width: 100% !important;
  }

  .unit-labels-page .unit-sticker .sticker-barcode-wrap {
    flex: 1 1 auto !important;
    width: 100% !important;
    min-height: 0 !important;
  }

  .unit-labels-page .unit-sticker .sticker-barcode,
  .unit-labels-page .unit-sticker svg {
    width: 100% !important;
    max-width: 34mm !important;
    max-height: 10mm !important;
    height: auto !important;
  }

  .unit-labels-page .unit-sticker .sticker-code-text,
  .unit-labels-page .unit-sticker .sticker-meta {
    font-size: 5.5pt !important;
    line-height: 1 !important;
  }
}
</style>

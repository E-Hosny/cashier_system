<template>
  <div class="sticker-print-page unit-labels-page mx-auto max-w-6xl p-6" dir="rtl">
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
        كل ملصق يُلصق على قطعة فعلية. الباركود للماسح، والرقم الرباعي بديل يدوي (كاشير/تقفيلة).
      </p>
    </div>

    <div class="no-print grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-8">
      <div
        v-for="unit in units"
        :key="'preview-' + unit.id"
        class="border rounded-lg p-3 bg-white text-center shadow-sm"
      >
        <p class="font-bold text-sm mb-1">{{ productLabel(unit) }}</p>
        <svg :ref="(el) => setPreviewRef(unit.id, el)" class="mx-auto max-w-full"></svg>
        <p class="font-black text-2xl tracking-widest text-gray-900 mt-1">{{ unit.short_code || '----' }}</p>
        <p class="font-mono text-[10px] mt-0.5 break-all text-gray-500">{{ unit.unit_code }}</p>
        <p class="text-xs text-gray-600 mt-1">{{ unit.coded_at }}</p>
      </div>
    </div>

    <div
      v-for="unit in units"
      :key="'print-' + unit.id"
      class="label-print-area print-only sticker-label unit-sticker"
    >
      <h2 class="sticker-title" dir="rtl">{{ shortName(productLabel(unit)) }}</h2>
      <div class="sticker-barcode-wrap" dir="ltr">
        <svg :ref="(el) => setPrintRef(unit.id, el)" class="sticker-barcode"></svg>
      </div>
      <p class="sticker-short-code" dir="ltr">{{ unit.short_code || '----' }}</p>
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
    productLabel(unit) {
      const name = String(unit?.product_name || '').trim();
      const size = unit?.size ? this.translateSize(unit.size) : '';
      if (!size) return name;
      return `${name} (${size})`;
    },
    shortName(name) {
      const s = String(name || '');
      return s.length > 26 ? s.slice(0, 26) + '…' : s;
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

<template>
  <AppLayout :title="isEdit ? 'تعديل عرض' : 'عرض جديد'">
    <template #header>
      <h2 class="font-semibold text-xl text-gray-800 leading-tight">
        {{ isEdit ? 'تعديل عرض' : 'عرض جديد' }}
      </h2>
    </template>

    <div class="py-8" dir="rtl">
      <div class="mx-auto max-w-4xl sm:px-6 lg:px-8">
        <form @submit.prevent="submit" class="space-y-6 rounded-xl bg-white p-6 shadow">
          <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div class="md:col-span-2">
              <label class="mb-1 block text-sm font-medium text-gray-700">اسم العرض *</label>
              <input v-model="form.name" type="text" required class="w-full rounded-lg border px-3 py-2" />
            </div>
            <div class="md:col-span-2">
              <label class="mb-1 block text-sm font-medium text-gray-700">الوصف</label>
              <textarea v-model="form.description" rows="2" class="w-full rounded-lg border px-3 py-2" />
            </div>

            <div class="md:col-span-2">
              <label class="mb-2 block text-sm font-medium text-gray-700">نوع العرض *</label>
              <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label
                  class="cursor-pointer rounded-xl border-2 p-4 transition"
                  :class="form.kind === 'bundle' ? 'border-indigo-500 bg-indigo-50' : 'border-gray-200 hover:border-gray-300'"
                >
                  <input v-model="form.kind" type="radio" value="bundle" class="sr-only" @change="onKindChange" />
                  <div class="font-semibold text-gray-900">باقة بسعر ثابت</div>
                  <div class="mt-1 text-xs text-gray-600">تجميع منتجات/فئات في باقة واحدة بسعر إجمالي (النوع الحالي).</div>
                </label>
                <label
                  class="cursor-pointer rounded-xl border-2 p-4 transition"
                  :class="form.kind === 'unit_price' ? 'border-teal-500 bg-teal-50' : 'border-gray-200 hover:border-gray-300'"
                >
                  <input v-model="form.kind" type="radio" value="unit_price" class="sr-only" @change="onKindChange" />
                  <div class="font-semibold text-gray-900">أسعار كمية مخفّضة</div>
                  <div class="mt-1 text-xs text-gray-600">عند شراء X أو أكثر من منتجات/فئة محددة يُطبَّق سعر أقل لكل قطعة تلقائياً.</div>
                </label>
              </div>
            </div>

            <div v-if="form.kind === 'bundle'">
              <label class="mb-1 block text-sm font-medium text-gray-700">سعر العرض *</label>
              <input v-model.number="form.offer_price" type="number" min="0" step="0.01" required class="w-full rounded-lg border px-3 py-2" />
            </div>
            <div v-else>
              <label class="mb-1 block text-sm font-medium text-gray-700">الحد الأدنى للكمية *</label>
              <input v-model.number="form.min_quantity" type="number" min="2" max="50" required class="w-full rounded-lg border px-3 py-2" />
              <p class="mt-1 text-xs text-gray-500">مثال: 2 = عند طلب قطعتين أو أكثر يُطبَّق السعر المخفّض على كل القطع المؤهلة.</p>
            </div>

            <div>
              <label class="mb-1 block text-sm font-medium text-gray-700">الأولوية</label>
              <input v-model.number="form.priority" type="number" min="0" max="999" class="w-full rounded-lg border px-3 py-2" />
            </div>
            <div>
              <label class="mb-1 block text-sm font-medium text-gray-700">يبدأ من</label>
              <input v-model="form.starts_at" type="datetime-local" class="w-full rounded-lg border px-3 py-2" />
            </div>
            <div>
              <label class="mb-1 block text-sm font-medium text-gray-700">ينتهي في</label>
              <input v-model="form.ends_at" type="datetime-local" class="w-full rounded-lg border px-3 py-2" />
            </div>
            <div class="md:col-span-2">
              <label class="inline-flex items-center gap-2 text-sm">
                <input v-model="form.is_active" type="checkbox" class="rounded" />
                العرض نشط
              </label>
            </div>
          </div>

          <hr />

          <!-- Bundle rules -->
          <template v-if="form.kind === 'bundle'">
            <div class="flex items-center justify-between">
              <h3 class="text-lg font-semibold text-gray-800">شروط العرض</h3>
              <button type="button" class="rounded-lg bg-blue-600 px-3 py-1.5 text-sm text-white hover:bg-blue-700" @click="addRule">
                إضافة شرط
              </button>
            </div>

            <div v-if="form.rules.length === 0" class="rounded-lg border border-dashed py-6 text-center text-gray-500">
              أضف شرطاً واحداً على الأقل.
            </div>

            <div
              v-for="(rule, ruleIndex) in form.rules"
              :key="ruleIndex"
              class="space-y-4 rounded-xl border border-gray-200 bg-gray-50 p-4"
            >
              <div class="flex items-center justify-between">
                <h4 class="font-semibold text-gray-800">الشرط {{ ruleIndex + 1 }}</h4>
                <button type="button" class="text-sm text-red-600" @click="removeRule(ruleIndex)">حذف</button>
              </div>

              <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                  <label class="mb-1 block text-sm font-medium text-gray-700">نوع الشرط</label>
                  <select v-model="rule.rule_type" class="w-full rounded-lg border px-3 py-2" @change="onRuleTypeChange(rule)">
                    <option value="fixed_products">منتجات محددة (بالكمية)</option>
                    <option value="category_pick">أي X من فئة</option>
                    <option value="product_pick">أي X من مجموعة منتجات</option>
                  </select>
                </div>

                <div v-if="rule.rule_type === 'category_pick'">
                  <label class="mb-1 block text-sm font-medium text-gray-700">الفئة</label>
                  <select v-model="rule.category_id" class="w-full rounded-lg border px-3 py-2" required @change="onCategoryChange(rule)">
                    <option :value="null">— اختر فئة —</option>
                    <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                  </select>
                </div>

                <div v-if="rule.rule_type === 'category_pick' && categoryHasSizes(rule.category_id)">
                  <label class="mb-1 block text-sm font-medium text-gray-700">الحجم *</label>
                  <select v-model="rule.size" class="w-full rounded-lg border px-3 py-2" required>
                    <option :value="null">— اختر الحجم —</option>
                    <option v-for="size in categorySizes(rule.category_id)" :key="size" :value="size">
                      {{ translateSize(size) }}
                    </option>
                  </select>
                </div>

                <div v-if="rule.rule_type !== 'fixed_products'">
                  <label class="mb-1 block text-sm font-medium text-gray-700">العدد المطلوب</label>
                  <input v-model.number="rule.quantity" type="number" min="1" max="50" class="w-full rounded-lg border px-3 py-2" />
                </div>
              </div>

              <div v-if="rule.rule_type === 'fixed_products' || rule.rule_type === 'product_pick'" class="space-y-2">
                <div class="flex items-center justify-between">
                  <label class="text-sm font-medium text-gray-700">
                    {{ rule.rule_type === 'fixed_products' ? 'المنتجات والكميات' : 'المنتجات المؤهلة' }}
                  </label>
                  <button type="button" class="text-sm text-blue-600" @click="addProductToRule(rule)">منتج</button>
                </div>

                <div
                  v-for="(row, rowIndex) in rule.products"
                  :key="rowIndex"
                  class="flex flex-col items-start gap-2 rounded-lg border bg-white p-2 sm:flex-row sm:items-center"
                >
                  <select
                    v-model="row.product_id"
                    class="flex-1 rounded-lg border px-2 py-1.5 text-sm"
                    required
                    @change="onProductChange(row)"
                  >
                    <option :value="null">— منتج —</option>
                    <option v-for="p in products" :key="p.id" :value="p.id">{{ p.name }}</option>
                  </select>
                  <select
                    v-if="productHasSizes(row.product_id)"
                    v-model="row.size"
                    class="w-36 rounded-lg border px-2 py-1.5 text-sm"
                    required
                  >
                    <option :value="null">— الحجم —</option>
                    <option v-for="size in productSizes(row.product_id)" :key="size" :value="size">
                      {{ translateSize(size) }}
                    </option>
                  </select>
                  <span v-else-if="row.product_id" class="w-36 text-center text-xs text-gray-400">بدون أحجام</span>
                  <input
                    v-if="rule.rule_type === 'fixed_products'"
                    v-model.number="row.quantity"
                    type="number"
                    min="1"
                    class="w-24 rounded-lg border px-2 py-1.5 text-sm"
                    placeholder="كمية"
                  />
                  <button type="button" class="px-2 text-sm text-red-500" @click="rule.products.splice(rowIndex, 1)">×</button>
                </div>
              </div>
            </div>
          </template>

          <!-- Unit price offer -->
          <template v-else>
            <div class="space-y-6">
              <div>
                <h3 class="text-lg font-semibold text-gray-800">نطاق العرض والأسعار</h3>
                <p class="mt-1 text-sm text-gray-500">
                  يمكنك الجمع بين منتجات محددة وأي منتج من فئة في نفس العرض. الحد الأدنى يُحسب على مجموع القطع المؤهلة من الاثنين.
                </p>
              </div>

              <section class="space-y-4 rounded-xl border border-gray-200 p-4">
                <h4 class="font-semibold text-gray-900">منتجات محددة</h4>
                <div class="flex flex-wrap items-end gap-2">
                  <div class="min-w-0 flex-1">
                    <label class="mb-1 block text-sm font-medium text-gray-700">إضافة منتج</label>
                    <select v-model="productToAdd" class="w-full rounded-lg border px-3 py-2">
                      <option :value="null">— اختر منتجاً —</option>
                      <option
                        v-for="p in availableProductsToAdd"
                        :key="p.id"
                        :value="p.id"
                      >
                        {{ p.name }}
                      </option>
                    </select>
                  </div>
                  <button
                    type="button"
                    class="rounded-lg bg-teal-600 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-700 disabled:opacity-50"
                    :disabled="!productToAdd"
                    @click="addUnitPriceProduct"
                  >
                    إضافة
                  </button>
                </div>

                <div v-if="selectedProductIds.length === 0" class="rounded-lg border border-dashed py-5 text-center text-sm text-gray-500">
                  اختياري — أضف منتجات وحدد سعر العرض لكل حجم.
                </div>

                <div
                  v-for="productId in selectedProductIds"
                  :key="productId"
                  class="rounded-xl border border-gray-200 bg-gray-50 p-4"
                >
                  <div class="mb-3 flex items-center justify-between gap-2">
                    <h5 class="font-semibold text-gray-900">{{ productName(productId) }}</h5>
                    <button type="button" class="text-sm text-red-600" @click="removeUnitPriceProduct(productId)">إزالة</button>
                  </div>
                  <p class="mb-2 text-xs text-gray-500">يجب تحديد سعر لكل الأحجام الخاصة بهذا المنتج.</p>
                  <div class="space-y-2">
                    <div
                      v-for="row in unitPriceRowsForProduct(productId)"
                      :key="`${productId}-${row.size || 'none'}`"
                      class="flex flex-wrap items-center gap-3 rounded-lg border bg-white px-3 py-2"
                    >
                      <span class="w-28 text-sm font-medium text-gray-700">
                        {{ row.size ? translateSize(row.size) : 'بدون حجم' }}
                      </span>
                      <span v-if="regularPrice(productId, row.size) != null" class="text-xs text-gray-400">
                        السعر الحالي: {{ formatPrice(regularPrice(productId, row.size)) }}
                      </span>
                      <input
                        v-model.number="row.unit_price"
                        type="number"
                        min="0"
                        step="0.01"
                        required
                        class="mr-auto w-36 rounded-lg border px-2 py-1.5 text-sm"
                        placeholder="سعر العرض"
                      />
                    </div>
                  </div>
                </div>
              </section>

              <section class="space-y-4 rounded-xl border border-gray-200 p-4">
                <h4 class="font-semibold text-gray-900">أي منتج من فئة</h4>
                <p class="text-xs text-gray-500">
                  يمكن إضافة أكثر من فئة. أي منتج من الفئات المحددة يدخل ضمن الحد الأدنى.
                  إذا كان المنتج محدداً أيضاً أعلاه، يُستخدم سعر المنتج المحدد له.
                </p>
                <div class="flex flex-wrap items-end gap-2">
                  <div class="min-w-0 flex-1">
                    <label class="mb-1 block text-sm font-medium text-gray-700">إضافة فئة</label>
                    <select v-model="categoryToAdd" class="w-full rounded-lg border px-3 py-2">
                      <option :value="null">— اختر فئة —</option>
                      <option
                        v-for="cat in availableCategoriesToAdd"
                        :key="cat.id"
                        :value="cat.id"
                      >
                        {{ cat.name }}
                      </option>
                    </select>
                  </div>
                  <button
                    type="button"
                    class="rounded-lg bg-teal-600 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-700 disabled:opacity-50"
                    :disabled="!categoryToAdd"
                    @click="addUnitPriceCategory"
                  >
                    إضافة
                  </button>
                </div>

                <div v-if="selectedCategoryIds.length === 0" class="rounded-lg border border-dashed py-5 text-center text-sm text-gray-500">
                  اختياري — أضف فئة أو أكثر وحدد سعر العرض لكل حجم.
                </div>

                <div
                  v-for="categoryId in selectedCategoryIds"
                  :key="`cat-${categoryId}`"
                  class="rounded-xl border border-gray-200 bg-gray-50 p-4"
                >
                  <div class="mb-3 flex items-center justify-between gap-2">
                    <h5 class="font-semibold text-gray-900">{{ categoryName(categoryId) }}</h5>
                    <button type="button" class="text-sm text-red-600" @click="removeUnitPriceCategory(categoryId)">إزالة</button>
                  </div>
                  <p class="mb-2 text-xs text-gray-500">حدد سعر العرض لكل حجم في هذه الفئة.</p>
                  <div v-if="!unitPriceRowsForCategory(categoryId).length" class="text-sm text-gray-500">لا توجد أحجام — سيُستخدم سعر واحد.</div>
                  <div class="space-y-2">
                    <div
                      v-for="row in unitPriceRowsForCategory(categoryId)"
                      :key="`cat-${categoryId}-${row.size || 'none'}`"
                      class="flex flex-wrap items-center gap-3 rounded-lg border bg-white px-3 py-2"
                    >
                      <span class="w-28 text-sm font-medium text-gray-700">
                        {{ row.size ? translateSize(row.size) : 'بدون حجم' }}
                      </span>
                      <input
                        v-model.number="row.unit_price"
                        type="number"
                        min="0"
                        step="0.01"
                        required
                        class="mr-auto w-36 rounded-lg border px-2 py-1.5 text-sm"
                        placeholder="سعر العرض"
                      />
                    </div>
                  </div>
                </div>
              </section>
            </div>
          </template>

          <div class="flex gap-3 border-t pt-4">
            <button
              type="submit"
              :disabled="submitting"
              class="rounded-lg bg-green-600 px-6 py-2 font-semibold text-white hover:bg-green-700 disabled:opacity-50"
            >
              {{ submitting ? 'جاري الحفظ...' : 'حفظ العرض' }}
            </button>
            <Link :href="route('admin.offers.index')" class="rounded-lg bg-gray-500 px-6 py-2 font-semibold text-white hover:bg-gray-600">
              إلغاء
            </Link>
          </div>
        </form>
      </div>
    </div>
  </AppLayout>
</template>

<script>
import AppLayout from '@/Layouts/AppLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { translateSize } from '@/utils/productSizes';

export default {
  layout: AppLayout,
  components: { Link },
  props: {
    offer: { type: Object, default: null },
    categories: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] },
  },
  data() {
    const form = this.buildForm();
    return {
      submitting: false,
      form,
      productToAdd: null,
      categoryToAdd: null,
      productUnitPriceMap: this.buildProductUnitPriceMap(form),
      categoryUnitPriceMap: this.buildCategoryUnitPriceMap(form),
    };
  },
  computed: {
    isEdit() {
      return !!this.offer?.id;
    },
    productsById() {
      return Object.fromEntries((this.products || []).map((p) => [p.id, p]));
    },
    categoriesById() {
      return Object.fromEntries((this.categories || []).map((c) => [c.id, c]));
    },
    selectedProductIds() {
      return Object.keys(this.productUnitPriceMap).map((id) => Number(id));
    },
    selectedCategoryIds() {
      return Object.keys(this.categoryUnitPriceMap).map((id) => Number(id));
    },
    availableProductsToAdd() {
      const selected = new Set(this.selectedProductIds);
      return (this.products || []).filter((p) => !selected.has(p.id));
    },
    availableCategoriesToAdd() {
      const selected = new Set(this.selectedCategoryIds);
      return (this.categories || []).filter((c) => !selected.has(c.id));
    },
  },
  methods: {
    translateSize,
    formatPrice(v) {
      return Number(v || 0).toFixed(2);
    },
    buildForm() {
      if (this.offer) {
        return {
          name: this.offer.name,
          description: this.offer.description || '',
          kind: this.offer.kind || 'bundle',
          offer_price: this.offer.offer_price ?? 0,
          min_quantity: this.offer.min_quantity || 2,
          category_id: null,
          is_active: this.offer.is_active,
          priority: this.offer.priority ?? 0,
          starts_at: this.offer.starts_at || '',
          ends_at: this.offer.ends_at || '',
          rules: (this.offer.rules || []).map((r) => ({
            rule_type: r.rule_type,
            quantity: r.quantity || 1,
            category_id: r.category_id,
            size: r.size || null,
            products: (r.products || []).map((p) => ({
              product_id: p.product_id,
              quantity: p.quantity || 1,
              size: p.size || null,
            })),
          })),
          unit_prices: this.offer.unit_prices || [],
        };
      }

      return {
        name: '',
        description: '',
        kind: 'bundle',
        offer_price: 0,
        min_quantity: 2,
        category_id: null,
        is_active: true,
        priority: 0,
        starts_at: '',
        ends_at: '',
        rules: [this.emptyRule('fixed_products')],
        unit_prices: [],
      };
    },
    buildProductUnitPriceMap(form) {
      const map = {};
      if ((form.kind || 'bundle') !== 'unit_price') {
        return map;
      }
      (form.unit_prices || []).forEach((row) => {
        if (!row.product_id) return;
        const id = Number(row.product_id);
        if (!map[id]) map[id] = [];
        map[id].push({
          product_id: id,
          size: row.size || null,
          unit_price: Number(row.unit_price) || 0,
        });
      });
      return map;
    },
    buildCategoryUnitPriceMap(form) {
      const map = {};
      if ((form.kind || 'bundle') !== 'unit_price') {
        return map;
      }
      const legacyCategoryId = this.offer?.category_id || null;
      (form.unit_prices || []).forEach((row) => {
        if (row.product_id) return;
        const categoryId = Number(row.category_id || legacyCategoryId);
        if (!categoryId) return;
        if (!map[categoryId]) map[categoryId] = [];
        map[categoryId].push({
          product_id: null,
          category_id: categoryId,
          size: row.size || null,
          unit_price: Number(row.unit_price) || 0,
        });
      });
      // Ensure all required sizes exist for each loaded category.
      Object.keys(map).forEach((id) => {
        map[id] = this.buildRowsForCategory(Number(id), map[id]);
      });
      return map;
    },
    buildRowsForCategory(categoryId, existingRows = []) {
      const existing = Object.fromEntries(
        (existingRows || []).map((r) => [r.size || '', Number(r.unit_price) || 0])
      );
      const sizes = this.categorySizes(categoryId);
      const rows = sizes.map((size) => ({
        product_id: null,
        category_id: Number(categoryId),
        size,
        unit_price: existing[size] ?? 0,
      }));
      if (!sizes.length || this.categoryHasSizelessProducts(categoryId)) {
        rows.push({
          product_id: null,
          category_id: Number(categoryId),
          size: null,
          unit_price: existing[''] ?? 0,
        });
      }
      return rows;
    },
    emptyRule(type = 'fixed_products') {
      return {
        rule_type: type,
        quantity: 1,
        category_id: null,
        size: null,
        products: [{ product_id: null, quantity: 1, size: null }],
      };
    },
    productName(productId) {
      return this.productsById[productId]?.name || this.productsById[Number(productId)]?.name || `#${productId}`;
    },
    categoryName(categoryId) {
      return this.categoriesById[categoryId]?.name || this.categoriesById[Number(categoryId)]?.name || `#${categoryId}`;
    },
    productSizes(productId) {
      if (!productId) return [];
      const product = this.productsById[productId] || this.productsById[Number(productId)];
      if (!product?.size_variants?.length) return [];
      return product.size_variants.map((v) => v?.size).filter((size) => !!size);
    },
    productHasSizes(productId) {
      return this.productSizes(productId).length > 0;
    },
    regularPrice(productId, size) {
      const product = this.productsById[productId] || this.productsById[Number(productId)];
      if (!product?.size_variants?.length) return null;
      if (!size) return null;
      const variant = product.size_variants.find((v) => v.size === size);
      return variant ? Number(variant.price) : null;
    },
    categorySizes(categoryId) {
      if (!categoryId) return [];
      const sizes = [];
      (this.products || []).forEach((product) => {
        if (Number(product.category_id) !== Number(categoryId)) return;
        (product.size_variants || []).forEach((variant) => {
          if (variant?.size && !sizes.includes(variant.size)) {
            sizes.push(variant.size);
          }
        });
      });
      const order = ['small', 'medium', 'large', 'extra_large'];
      return sizes.sort((a, b) => {
        const ai = order.indexOf(a);
        const bi = order.indexOf(b);
        if (ai === -1 && bi === -1) return a.localeCompare(b);
        if (ai === -1) return 1;
        if (bi === -1) return -1;
        return ai - bi;
      });
    },
    categoryHasSizes(categoryId) {
      return this.categorySizes(categoryId).length > 0;
    },
    unitPriceRowsForProduct(productId) {
      return this.productUnitPriceMap[productId] || this.productUnitPriceMap[Number(productId)] || [];
    },
    unitPriceRowsForCategory(categoryId) {
      return this.categoryUnitPriceMap[categoryId] || this.categoryUnitPriceMap[Number(categoryId)] || [];
    },
    onKindChange() {
      if (this.form.kind === 'unit_price') {
        this.form.rules = [];
        this.form.offer_price = null;
        this.form.min_quantity = this.form.min_quantity || 2;
        this.form.category_id = null;
        this.productUnitPriceMap = {};
        this.categoryUnitPriceMap = {};
        this.productToAdd = null;
        this.categoryToAdd = null;
      } else {
        this.form.min_quantity = 2;
        this.form.category_id = null;
        this.form.offer_price = this.form.offer_price ?? 0;
        this.form.rules = this.form.rules?.length ? this.form.rules : [this.emptyRule('fixed_products')];
        this.productUnitPriceMap = {};
        this.categoryUnitPriceMap = {};
        this.productToAdd = null;
        this.categoryToAdd = null;
      }
    },
    addUnitPriceProduct() {
      const productId = Number(this.productToAdd);
      if (!productId || this.productUnitPriceMap[productId]) return;
      const sizes = this.productSizes(productId);
      this.productUnitPriceMap = {
        ...this.productUnitPriceMap,
        [productId]: sizes.length
          ? sizes.map((size) => ({
              product_id: productId,
              size,
              unit_price: this.regularPrice(productId, size) ?? 0,
            }))
          : [{ product_id: productId, size: null, unit_price: 0 }],
      };
      this.productToAdd = null;
    },
    removeUnitPriceProduct(productId) {
      const next = { ...this.productUnitPriceMap };
      delete next[productId];
      delete next[Number(productId)];
      this.productUnitPriceMap = next;
    },
    addUnitPriceCategory() {
      const categoryId = Number(this.categoryToAdd);
      if (!categoryId || this.categoryUnitPriceMap[categoryId]) return;
      this.categoryUnitPriceMap = {
        ...this.categoryUnitPriceMap,
        [categoryId]: this.buildRowsForCategory(categoryId),
      };
      this.categoryToAdd = null;
    },
    removeUnitPriceCategory(categoryId) {
      const next = { ...this.categoryUnitPriceMap };
      delete next[categoryId];
      delete next[Number(categoryId)];
      this.categoryUnitPriceMap = next;
    },
    categoryHasSizelessProducts(categoryId) {
      if (!categoryId) return false;
      return (this.products || []).some(
        (product) => Number(product.category_id) === Number(categoryId)
          && !(product.size_variants || []).some((v) => v?.size)
      );
    },
    onCategoryChange(rule) {
      const sizes = this.categorySizes(rule.category_id);
      if (!sizes.length) {
        rule.size = null;
        return;
      }
      if (!sizes.includes(rule.size)) {
        rule.size = sizes.length === 1 ? sizes[0] : null;
      }
    },
    onProductChange(row) {
      const sizes = this.productSizes(row.product_id);
      if (!sizes.length) {
        row.size = null;
        return;
      }
      if (!sizes.includes(row.size)) {
        row.size = sizes.length === 1 ? sizes[0] : null;
      }
    },
    addRule() {
      this.form.rules.push(this.emptyRule('category_pick'));
    },
    removeRule(index) {
      this.form.rules.splice(index, 1);
    },
    onRuleTypeChange(rule) {
      rule.category_id = null;
      rule.size = null;
      rule.quantity = 1;
      if (rule.rule_type === 'category_pick') {
        rule.products = [];
      } else {
        rule.products = [{ product_id: null, quantity: 1, size: null }];
      }
    },
    addProductToRule(rule) {
      rule.products.push({ product_id: null, quantity: 1, size: null });
    },
    collectUnitPricesPayload() {
      const productRows = this.selectedProductIds.flatMap((productId) =>
        this.unitPriceRowsForProduct(productId).map((row) => ({
          product_id: Number(productId),
          category_id: null,
          size: row.size || null,
          unit_price: Number(row.unit_price) || 0,
        }))
      );
      const categoryRows = this.selectedCategoryIds.flatMap((categoryId) =>
        this.unitPriceRowsForCategory(categoryId).map((row) => ({
          product_id: null,
          category_id: Number(categoryId),
          size: row.size || null,
          unit_price: Number(row.unit_price) || 0,
        }))
      );
      return [...productRows, ...categoryRows];
    },
    validateUnitPriceForm() {
      if (!this.form.min_quantity || this.form.min_quantity < 2) {
        alert('الحد الأدنى للكمية يجب أن يكون 2 أو أكثر');
        return false;
      }
      if (!this.selectedProductIds.length && !this.selectedCategoryIds.length) {
        alert('أضف منتجات محددة و/أو فئة واحدة على الأقل');
        return false;
      }

      for (const productId of this.selectedProductIds) {
        const sizes = this.productSizes(productId);
        const rows = this.unitPriceRowsForProduct(productId);
        if (sizes.length) {
          for (const size of sizes) {
            const row = rows.find((r) => r.size === size);
            if (!row || row.unit_price === null || row.unit_price === '' || Number(row.unit_price) < 0) {
              alert(`حدد سعر العرض لكل أحجام المنتج «${this.productName(productId)}»`);
              return false;
            }
          }
        } else if (!rows.length || Number(rows[0].unit_price) < 0) {
          alert(`حدد سعر العرض للمنتج «${this.productName(productId)}»`);
          return false;
        }
      }

      for (const categoryId of this.selectedCategoryIds) {
        const rows = this.unitPriceRowsForCategory(categoryId);
        if (!rows.length) {
          alert(`حدد أسعار العرض للفئة «${this.categoryName(categoryId)}»`);
          return false;
        }
        for (const row of rows) {
          if (row.unit_price === null || row.unit_price === '' || Number(row.unit_price) < 0) {
            alert(`أكمل أسعار كل الأحجام في الفئة «${this.categoryName(categoryId)}»`);
            return false;
          }
        }
      }
      return true;
    },
    validateSizes() {
      for (const [ruleIndex, rule] of this.form.rules.entries()) {
        if (rule.rule_type === 'category_pick' && this.categoryHasSizes(rule.category_id) && !rule.size) {
          alert(`اختر الحجم للشرط ${ruleIndex + 1}`);
          return false;
        }
        if (!['fixed_products', 'product_pick'].includes(rule.rule_type)) continue;
        for (const [rowIndex, row] of (rule.products || []).entries()) {
          if (!this.productHasSizes(row.product_id)) continue;
          if (!row.size) {
            alert(`اختر الحجم للمنتج في الشرط ${ruleIndex + 1} (صف ${rowIndex + 1})`);
            return false;
          }
        }
      }
      return true;
    },
    submit() {
      if (this.form.kind === 'unit_price') {
        if (!this.validateUnitPriceForm()) return;
      } else {
        if (this.form.rules.length === 0) {
          alert('أضف شرطاً واحداً على الأقل');
          return;
        }
        if (!this.validateSizes()) return;
      }

      this.submitting = true;
      const payload = {
        name: this.form.name,
        description: this.form.description,
        kind: this.form.kind,
        is_active: this.form.is_active,
        priority: this.form.priority,
        starts_at: this.form.starts_at || null,
        ends_at: this.form.ends_at || null,
      };

      if (this.form.kind === 'unit_price') {
        payload.min_quantity = this.form.min_quantity;
        payload.unit_prices = this.collectUnitPricesPayload();
        payload.rules = [];
        payload.offer_price = null;
      } else {
        payload.offer_price = this.form.offer_price;
        payload.rules = this.form.rules;
        payload.min_quantity = null;
        payload.unit_prices = [];
      }

      const url = this.isEdit
        ? route('admin.offers.update', this.offer.id)
        : route('admin.offers.store');
      const method = this.isEdit ? 'put' : 'post';

      router[method](url, payload, {
        onFinish: () => { this.submitting = false; },
      });
    },
  },
};
</script>

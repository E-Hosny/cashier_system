<template>
  <AppLayout title="رفع صور التقفيلة">
    <template #header>
      <h2 class="font-semibold text-xl text-gray-800 leading-tight">رفع صور التقفيلة</h2>
    </template>

    <div class="py-8" dir="rtl">
      <div class="max-w-xl mx-auto sm:px-6 lg:px-8 space-y-4">
        <div v-if="statusMessage" class="rounded-lg bg-green-50 text-green-800 px-4 py-3 text-sm">
          {{ statusMessage }}
        </div>
        <div v-if="errorMessage" class="rounded-lg bg-red-50 text-red-800 px-4 py-3 text-sm">
          {{ errorMessage }}
        </div>

        <div class="bg-white shadow-xl sm:rounded-lg p-5 space-y-3">
          <div class="flex items-start justify-between gap-3">
            <div>
              <h3 class="text-lg font-semibold text-gray-900">{{ closingTypeLabel }}</h3>
              <p class="text-sm text-gray-600">
                {{ branch.name }} · {{ businessDate }}
              </p>
            </div>
            <span
              class="px-3 py-1 rounded-full text-xs font-semibold whitespace-nowrap"
              :class="localComplete ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-900'"
            >
              {{ statusBadge }}
            </span>
          </div>

          <div class="flex flex-wrap gap-2 text-xs font-semibold">
            <span
              class="px-2 py-1 rounded-full"
              :class="photosComplete ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600'"
            >
              1) الصور {{ photosComplete ? '✓' : `${doneRequired}/${requiredItems.length}` }}
            </span>
            <span
              v-if="fridgeRequired"
              class="px-2 py-1 rounded-full"
              :class="fridgeCounted ? 'bg-emerald-100 text-emerald-800' : 'bg-cyan-100 text-cyan-900'"
            >
              2) أعداد التلاجة {{ fridgeCounted ? '✓' : 'مطلوب' }}
            </span>
            <span
              v-if="shortagesRequired"
              class="px-2 py-1 rounded-full"
              :class="shortagesCompleted ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900'"
            >
              {{ fridgeRequired ? '3' : '2' }}) النواقص {{ shortagesCompleted ? '✓' : `${shortagesAnswered}/${shortagesTotal}` }}
            </span>
          </div>

          <div class="h-2 rounded-full bg-gray-100 overflow-hidden">
            <div
              class="h-full bg-emerald-500 transition-all duration-300"
              :style="{ width: progressPercent + '%' }"
            />
          </div>

          <a
            v-if="localComplete"
            :href="salesReportUrl"
            class="block text-center bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-3 rounded-xl text-sm font-semibold"
          >
            فتح تقارير المبيعات
          </a>
        </div>

        <div v-if="canChooseType" class="flex gap-2 text-sm">
          <button
            type="button"
            class="flex-1 px-3 py-2 rounded-lg border"
            :class="closingType === 'evening' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white'"
            @click="switchType('evening')"
          >
            التقفيلة الأولى
          </button>
          <button
            type="button"
            class="flex-1 px-3 py-2 rounded-lg border"
            :class="closingType === 'dawn' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white'"
            @click="switchType('dawn')"
          >
            التقفيلة الثانية
          </button>
        </div>

        <!-- مرحلة الصور -->
        <template v-if="phase === 'photos'">
          <div v-if="!localItems.length" class="bg-white shadow-xl sm:rounded-lg p-8 text-center text-gray-500">
            لا توجد بنود مفعّلة لهذا النوع من التقفيلة.
          </div>

          <template v-else>
            <div
              v-if="activeItem"
              class="bg-white shadow-xl sm:rounded-lg p-5 space-y-4 ring-2 ring-emerald-400"
            >
              <div class="flex items-start justify-between gap-2">
                <div>
                  <div class="text-xs text-gray-500 mb-1">
                    البند {{ activeIndex + 1 }} من {{ localItems.length }}
                  </div>
                  <h4 class="font-semibold text-gray-900 text-lg">
                    {{ activeItem.title }}
                    <span v-if="activeItem.is_required" class="text-red-600 text-xs">* إجباري</span>
                  </h4>
                  <p v-if="activeItem.description" class="text-sm text-gray-600 mt-1">{{ activeItem.description }}</p>
                </div>
                <span
                  class="text-xs px-2 py-1 rounded font-semibold"
                  :class="activeItem.photo ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600'"
                >
                  {{ activeItem.photo ? 'تم' : 'مطلوب' }}
                </span>
              </div>

              <div v-if="activeItem.photo" class="rounded-xl overflow-hidden border bg-gray-50">
                <img
                  :src="activeItem.photo.preview_url || activeItem.photo.url"
                  :alt="activeItem.title"
                  class="w-full max-h-64 object-contain bg-black/5"
                  loading="lazy"
                />
              </div>

              <input
                ref="cameraInput"
                type="file"
                accept="image/*"
                capture="environment"
                class="hidden"
                :disabled="uploading"
                @change="onCameraSelected"
              />

              <button
                type="button"
                class="w-full bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 text-white px-4 py-4 rounded-xl text-base font-bold disabled:opacity-50"
                :disabled="uploading"
                @click="triggerCamera"
              >
                <span v-if="uploading">جاري الرفع...</span>
                <span v-else-if="activeItem.photo">إعادة التصوير</span>
                <span v-else>تصوير الآن</span>
              </button>

              <div class="flex gap-2">
                <button
                  type="button"
                  class="flex-1 border border-gray-300 text-gray-700 px-3 py-3 rounded-xl text-sm disabled:opacity-40"
                  :disabled="activeIndex <= 0 || uploading"
                  @click="goPrev"
                >
                  السابق
                </button>
                <button
                  type="button"
                  class="flex-1 bg-slate-800 text-white px-3 py-3 rounded-xl text-sm disabled:opacity-40"
                  :disabled="activeIndex >= localItems.length - 1 || uploading"
                  @click="goNext"
                >
                  التالي
                </button>
              </div>
            </div>

            <div class="bg-white shadow-xl sm:rounded-lg p-4 space-y-2">
              <div class="text-sm font-semibold text-gray-800 mb-2">كل البنود</div>
              <button
                v-for="(item, idx) in localItems"
                :key="item.id"
                type="button"
                class="w-full flex items-center justify-between gap-2 text-right px-3 py-2.5 rounded-lg border text-sm"
                :class="idx === activeIndex
                  ? 'border-emerald-400 bg-emerald-50'
                  : (item.photo ? 'border-green-200 bg-green-50/50' : 'border-gray-200')"
                :disabled="uploading"
                @click="activeIndex = idx"
              >
                <span class="truncate">
                  <span class="text-gray-400 ml-1">{{ idx + 1 }}.</span>
                  {{ item.title }}
                </span>
                <span
                  class="shrink-0 text-[11px] px-2 py-0.5 rounded-full font-semibold"
                  :class="item.photo ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-900'"
                >
                  {{ item.photo ? 'تم' : 'متبقي' }}
                </span>
              </button>
            </div>

            <button
              v-if="photosComplete && fridgeRequired && !fridgeCounted"
              type="button"
              class="w-full bg-cyan-700 hover:bg-cyan-800 text-white px-4 py-4 rounded-xl text-base font-bold"
              @click="phase = 'fridge'"
            >
              التالي: إدخال أعداد التلاجة الفعلية
            </button>
            <button
              v-else-if="photosComplete && (!fridgeRequired || fridgeCounted) && shortagesRequired && !shortagesCompleted"
              type="button"
              class="w-full bg-amber-600 hover:bg-amber-700 text-white px-4 py-4 rounded-xl text-base font-bold"
              @click="phase = 'shortages'"
            >
              التالي: تحديد النواقص
            </button>
          </template>
        </template>

        <!-- مرحلة أعداد التلاجة -->
        <template v-else-if="phase === 'fridge'">
          <div class="bg-white shadow-xl sm:rounded-lg p-5 space-y-4">
            <div>
              <h4 class="text-lg font-bold text-gray-900">أعداد التلاجة الفعلية</h4>
              <p class="text-sm text-gray-600 mt-1">
                <template v-if="!fridgeCounted">
                  1) اكتب العدد الموجود فعليًا في تلاجة
                  <strong>{{ branch.name }}</strong>.
                  2) لو ظهر عجز وجزء موجود: أدخل الأرقام الرباعية للموجود فقط.
                  لو الفعلي صفر: عجز كامل تلقائي بدون أكواد — يُسجَّل
                  <strong class="text-red-700">عجز</strong>
                  (مش هالك).
                </template>
                <template v-else>
                  تم حفظ جرد تلاجة فرع <strong>{{ branch.name }}</strong> وتسوية المخزون.
                  النتيجة أدناه نهائية ولا يمكن إعادة الحفظ.
                </template>
              </p>
            </div>

            <div v-if="fridgeSummary" class="rounded-xl border border-cyan-200 bg-cyan-50 p-3 text-sm space-y-3">
              <div class="font-semibold text-cyan-900">{{ fridgeCounted ? 'نتيجة التسوية' : 'نتيجة آخر تسوية' }}</div>
              <div class="grid grid-cols-2 gap-2 text-xs sm:text-sm">
                <div class="rounded-lg bg-white border border-blue-100 p-2">
                  <div class="text-blue-800 font-semibold">زيادة إجمالية</div>
                  <div class="text-lg font-bold text-blue-900">+{{ formatQty(fridgeSummary.surplus_total) }}</div>
                  <div class="mt-0.5 text-sm font-bold text-blue-800">{{ formatMoney(fridgeSummary.surplus_value_total) }}</div>
                </div>
                <div class="rounded-lg bg-white border border-red-100 p-2">
                  <div class="text-red-700 font-semibold">عجز إجمالي</div>
                  <div class="text-lg font-bold text-red-800">-{{ formatQty(fridgeSummary.shortage_total) }}</div>
                  <div class="mt-0.5 text-sm font-bold text-red-700">{{ formatMoney(fridgeSummary.shortage_value_total) }}</div>
                </div>
              </div>
              <div class="text-gray-700 flex flex-wrap gap-x-3 gap-y-1">
                <span>مطابق: {{ fridgeSummary.matched_count }} · بفروقات: {{ fridgeSummary.variance_count }}</span>
                <span
                  v-if="fridgeSummary.net_value !== undefined && fridgeSummary.net_value !== null"
                  :class="Number(fridgeSummary.net_value) >= 0 ? 'text-blue-800 font-semibold' : 'text-red-700 font-semibold'"
                >
                  صافي القيمة: {{ formatMoney(fridgeSummary.net_value, true) }}
                </span>
              </div>

              <div v-if="(fridgeSummary.shortage_items || []).length" class="space-y-2">
                <div class="font-bold text-red-800">منتجات فيها عجز</div>
                <div
                  v-for="item in fridgeSummary.shortage_items"
                  :key="'shortage-' + item.config_id"
                  class="rounded-lg border border-red-200 bg-white p-2.5"
                >
                  <div class="flex items-start justify-between gap-2">
                    <div class="font-semibold text-gray-900">
                      {{ item.product_name }}
                      <span v-if="item.size" class="text-xs text-gray-500 font-normal">({{ translateSize(item.size) }})</span>
                    </div>
                    <div class="text-red-700 font-bold whitespace-nowrap">{{ formatMoney(Math.abs(item.diff_value || 0)) }}</div>
                  </div>
                  <div class="mt-1 text-xs text-gray-700 flex flex-wrap gap-x-3 gap-y-1">
                    <span>المسجّل: <strong>{{ formatQty(item.system_qty) }}</strong></span>
                    <span>الفعلي: <strong>{{ formatQty(item.actual_qty) }}</strong></span>
                    <span class="text-red-700 font-bold">العجز: {{ formatQty(Math.abs(item.diff_qty)) }}</span>
                    <span v-if="item.unit_price">سعر الوحدة: {{ formatMoney(item.unit_price) }}</span>
                  </div>
                  <div
                    v-if="(item.missing_units || []).length || (item.missing_unit_codes || []).length"
                    class="mt-2 text-xs"
                  >
                    <div class="font-semibold text-red-800 mb-1">أكواد العجز (الضائع):</div>
                    <div class="flex flex-wrap gap-1">
                      <span
                        v-for="(unit, uIdx) in (item.missing_units || [])"
                        :key="'miss-' + item.config_id + '-' + uIdx"
                        class="inline-flex items-center gap-1 font-mono bg-red-50 border border-red-200 text-red-800 px-2 py-0.5 rounded"
                      >
                        <span v-if="unit.short_code" class="font-black tracking-widest">{{ unit.short_code }}</span>
                        <span v-if="unit.short_code && unit.unit_code" class="text-red-300">·</span>
                        <span v-if="unit.unit_code">{{ unit.unit_code }}</span>
                      </span>
                      <template v-if="!(item.missing_units || []).length">
                        <span
                          v-for="code in item.missing_unit_codes"
                          :key="'miss-code-' + item.config_id + '-' + code"
                          class="font-mono font-black tracking-widest bg-red-50 border border-red-200 text-red-800 px-2 py-0.5 rounded"
                        >{{ code }}</span>
                      </template>
                    </div>
                  </div>
                </div>
              </div>

              <div v-if="(fridgeSummary.surplus_items || []).length" class="space-y-2">
                <div class="font-bold text-blue-800">منتجات فيها زيادة</div>
                <div
                  v-for="item in fridgeSummary.surplus_items"
                  :key="'surplus-' + item.config_id"
                  class="rounded-lg border border-blue-200 bg-white p-2.5"
                >
                  <div class="flex items-start justify-between gap-2">
                    <div class="font-semibold text-gray-900">
                      {{ item.product_name }}
                      <span v-if="item.size" class="text-xs text-gray-500 font-normal">({{ translateSize(item.size) }})</span>
                    </div>
                    <div class="text-blue-800 font-bold whitespace-nowrap">+{{ formatMoney(Math.abs(item.diff_value || 0)) }}</div>
                  </div>
                  <div class="mt-1 text-xs text-gray-700 flex flex-wrap gap-x-3 gap-y-1">
                    <span>المسجّل: <strong>{{ formatQty(item.system_qty) }}</strong></span>
                    <span>الفعلي: <strong>{{ formatQty(item.actual_qty) }}</strong></span>
                    <span class="text-blue-800 font-bold">الزيادة: +{{ formatQty(item.diff_qty) }}</span>
                    <span v-if="item.unit_price">سعر الوحدة: {{ formatMoney(item.unit_price) }}</span>
                  </div>
                </div>
              </div>

              <div
                v-if="!(fridgeSummary.shortage_items || []).length && !(fridgeSummary.surplus_items || []).length"
                class="text-emerald-800 font-semibold"
              >
                كل المنتجات مطابقة للمخزون المسجّل.
              </div>
            </div>

            <div v-if="!fridgeCounted" class="space-y-3">
              <div
                v-for="product in fridgeInputs"
                :key="product.config_id"
                class="border border-gray-200 rounded-xl p-3 space-y-2"
                :class="(needsPresentScan(product) || isFullShortage(product)) ? 'border-red-300 bg-red-50/40' : ''"
              >
                <div class="flex items-start justify-between gap-2">
                  <div>
                    <div class="font-semibold text-gray-900">{{ product.product_name }}</div>
                    <div v-if="product.size" class="text-xs text-gray-500">المقاس: {{ translateSize(product.size) }}</div>
                    <div v-if="product.require_unit_barcode" class="text-[11px] text-cyan-800 font-semibold mt-0.5">بيع بالباركود</div>
                  </div>
                  <div class="text-xs text-gray-600 text-left">
                    المسجّل:
                    <span class="font-bold text-gray-900">{{ formatQty(product.registered_qty) }}</span>
                  </div>
                </div>

                <label class="block text-xs font-semibold text-gray-700">العدد الفعلي *</label>
                <input
                  v-model.number="product.actual_qty"
                  type="number"
                  step="1"
                  min="0"
                  class="w-full border rounded-lg px-3 py-2.5 text-base"
                  :disabled="savingFridge"
                  required
                  @input="onActualQtyChanged(product)"
                />

                <div class="text-xs font-semibold" :class="diffClass(liveDiff(product))">
                  {{ diffLabel(liveDiff(product)) }}
                </div>

                <div
                  v-if="isFullShortage(product)"
                  class="rounded-lg border border-red-300 bg-red-50 p-3 space-y-1"
                >
                  <div class="text-sm font-bold text-red-800">
                    عجز كامل — مفيش وحدات موجودة
                  </div>
                  <p class="text-xs text-red-900">
                    كل الـ {{ formatQty(product.registered_qty) }} وحدة المسجّلة هتتسجل
                    <strong>عجز</strong>
                    تلقائيًا (مش هالك) — مش محتاج تدخل أي كود.
                  </p>
                </div>

                <div
                  v-else-if="needsPresentScan(product)"
                  class="rounded-lg border p-3 space-y-2"
                  :class="isPresentScanComplete(product)
                    ? 'border-emerald-300 bg-emerald-50'
                    : 'border-red-200 bg-white'"
                >
                  <template v-if="isPresentScanComplete(product)">
                    <div class="text-sm font-bold text-emerald-800">
                      تم إدخال {{ scanNeedCount(product) }} كود قصير للموجود ✓
                    </div>
                    <p class="text-xs text-emerald-900">
                      الباقي هيتسجل <strong>عجز</strong> (مش هالك). تقدر تشيل كود لو حابب تعدّل.
                    </p>
                  </template>
                  <template v-else>
                    <div class="text-sm font-bold text-red-800">
                      أدخل {{ scanNeedCount(product) }} رقم رباعي للموجود الآن
                    </div>
                    <p class="text-xs text-gray-600">
                      أدخلت {{ (product.present_unit_codes || []).length }} من {{ scanNeedCount(product) }}.
                      الرقم مكتوب كبير على الاستيكر — اللي مش هيتدخل هيتسجل <strong>عجز</strong>.
                    </p>
                    <input
                      :ref="(el) => setScanInputRef(product.config_id, el)"
                      v-model="product.scan_buffer"
                      type="text"
                      inputmode="numeric"
                      pattern="[0-9]*"
                      maxlength="4"
                      autocomplete="off"
                      class="w-full border rounded-xl px-3 py-3 font-mono text-center text-2xl font-black tracking-[0.35em]"
                      placeholder="••••"
                      :disabled="savingFridge"
                      @input="onPresentScanInput(product)"
                      @keydown.enter.prevent="addPresentCode(product)"
                    />
                  </template>
                  <div v-if="(product.present_unit_codes || []).length" class="flex flex-wrap gap-1">
                    <span
                      v-for="(code, idx) in product.present_unit_codes"
                      :key="product.config_id + '-' + code"
                      class="inline-flex items-center gap-1 font-mono text-sm font-bold bg-emerald-50 border border-emerald-200 text-emerald-900 px-2.5 py-1 rounded-lg tracking-widest"
                    >
                      {{ code }}
                      <button type="button" class="text-red-600 font-bold" @click="removePresentCode(product, idx)">×</button>
                    </span>
                  </div>
                </div>
              </div>
            </div>

            <div class="flex gap-2">
              <button
                type="button"
                class="flex-1 border border-gray-300 text-gray-700 px-3 py-3 rounded-xl text-sm"
                :disabled="savingFridge"
                @click="phase = 'photos'"
              >
                رجوع للصور
              </button>
              <button
                v-if="!fridgeCounted"
                type="button"
                class="flex-[2] bg-cyan-700 hover:bg-cyan-800 text-white px-3 py-3 rounded-xl text-sm font-bold disabled:opacity-50"
                :disabled="savingFridge || !fridgeInputsReady"
                @click="submitFridgeCounts"
              >
                {{ savingFridge ? 'جاري الحفظ والتسوية...' : 'حفظ ومقارنة وتسوية' }}
              </button>
              <button
                v-else-if="shortagesRequired && !shortagesCompleted"
                type="button"
                class="flex-[2] bg-amber-600 hover:bg-amber-700 text-white px-3 py-3 rounded-xl text-sm font-bold"
                @click="phase = 'shortages'"
              >
                التالي: تحديد النواقص
              </button>
              <a
                v-else
                :href="salesReportUrl"
                class="flex-[2] text-center bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-3 rounded-xl text-sm font-bold"
              >
                فتح تقارير المبيعات
              </a>
            </div>
          </div>
        </template>

        <!-- مرحلة النواقص -->
        <template v-else-if="phase === 'shortages'">
          <div class="bg-white shadow-xl sm:rounded-lg p-5 space-y-4">
            <div>
              <h4 class="text-lg font-bold text-gray-900">النواقص</h4>
              <p class="text-sm text-gray-600 mt-1">
                مرّ على كل بند واختر فقط
                <strong>محتاج</strong>
                أو
                <strong>مش محتاج</strong>.
                لا يمكن الحفظ قبل إكمال كل البنود.
              </p>
              <div class="mt-2 text-sm font-semibold text-amber-800">
                تم تحديد {{ shortagesAnswered }} من {{ shortagesTotal }}
              </div>
            </div>

            <div v-if="shortagesCompleted" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900 font-semibold">
              تم حفظ النواقص لهذه التقفيلة.
              <span v-if="localShortages.needed_count">المحتاج: {{ localShortages.needed_count }}</span>
            </div>

            <div v-else class="space-y-4">
              <div
                v-for="group in shortageGroups"
                :key="group.category"
                class="space-y-2"
              >
                <div class="text-xs font-bold text-gray-500 border-b border-gray-100 pb-1">{{ group.category }}</div>
                <div
                  v-for="item in group.items"
                  :key="item.key"
                  class="rounded-xl border p-3 space-y-2"
                  :class="item.status ? 'border-emerald-200 bg-emerald-50/40' : 'border-gray-200'"
                >
                  <div class="font-semibold text-gray-900">{{ item.title }}</div>
                  <div class="grid grid-cols-2 gap-2">
                    <button
                      type="button"
                      class="rounded-lg px-3 py-2.5 text-sm font-bold"
                      :class="item.status === 'needed' ? 'bg-red-600 text-white' : 'bg-red-50 text-red-700'"
                      :disabled="savingShortages"
                      @click="setShortageStatus(item.key, 'needed')"
                    >
                      محتاج
                    </button>
                    <button
                      type="button"
                      class="rounded-lg px-3 py-2.5 text-sm font-bold"
                      :class="item.status === 'not_needed' ? 'bg-emerald-600 text-white' : 'bg-emerald-50 text-emerald-800'"
                      :disabled="savingShortages"
                      @click="setShortageStatus(item.key, 'not_needed')"
                    >
                      مش محتاج
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <div class="flex gap-2">
              <button
                type="button"
                class="flex-1 border border-gray-300 text-gray-700 px-3 py-3 rounded-xl text-sm"
                :disabled="savingShortages"
                @click="phase = fridgeRequired ? 'fridge' : 'photos'"
              >
                رجوع
              </button>
              <button
                v-if="!shortagesCompleted"
                type="button"
                class="flex-[2] bg-amber-600 hover:bg-amber-700 text-white px-3 py-3 rounded-xl text-sm font-bold disabled:opacity-50"
                :disabled="savingShortages || !shortagesReady"
                @click="submitShortages"
              >
                {{ savingShortages ? 'جاري الحفظ...' : 'حفظ النواقص' }}
              </button>
              <a
                v-else
                :href="salesReportUrl"
                class="flex-[2] text-center bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-3 rounded-xl text-sm font-bold"
              >
                فتح تقارير المبيعات
              </a>
            </div>
          </div>
        </template>
      </div>
    </div>

    <!-- مودال إجباري: تحميل عجز التلاجة على موظف الكاشير -->
    <div
      v-if="showShortageEmployeeModal"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60"
      dir="rtl"
    >
      <div
        class="w-full max-w-md bg-white rounded-2xl shadow-2xl p-5 space-y-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="shortage-employee-title"
      >
        <div>
          <h3 id="shortage-employee-title" class="text-lg font-bold text-red-800">
            عجز في التلاجة — اختيار المسؤول إجباري
          </h3>
          <p class="text-sm text-gray-600 mt-1">
            يوجد عجز يجب تحميله على موظف كاشير هذه الوردية. لا يمكن إغلاق الجرد قبل الاختيار.
          </p>
        </div>

        <div class="rounded-xl border border-red-200 bg-red-50 p-3 text-sm space-y-1">
          <div class="flex justify-between gap-2">
            <span class="text-red-800 font-semibold">كمية العجز</span>
            <span class="font-bold text-red-900">{{ formatQty(liveShortageQty) }}</span>
          </div>
          <div class="flex justify-between gap-2">
            <span class="text-red-800 font-semibold">قيمة الخصم المتوقعة</span>
            <span class="font-bold text-red-900">{{ formatMoney(liveShortageValue) }}</span>
          </div>
        </div>

        <div>
          <label class="block text-sm font-bold text-gray-800 mb-2">
            موظف الكاشير المسؤول <span class="text-red-500">*</span>
          </label>
          <select
            v-model="selectedShortageEmployeeId"
            class="w-full border border-gray-300 rounded-xl px-3 py-3 text-base"
            required
          >
            <option :value="null" disabled>اختر الموظف...</option>
            <option
              v-for="emp in shiftEmployees"
              :key="emp.id"
              :value="emp.id"
            >
              {{ emp.name }}{{ emp.position ? ` — ${emp.position}` : '' }}
            </option>
          </select>
          <p v-if="!shiftEmployees.length" class="text-xs text-amber-700 mt-2">
            لا يوجد موظفون نشطون في الفرع. أضف موظفين أولاً ثم أعد المحاولة.
          </p>
        </div>

        <div class="flex gap-2">
          <button
            type="button"
            class="flex-1 border border-gray-300 text-gray-700 px-3 py-3 rounded-xl text-sm font-semibold"
            :disabled="savingFridge"
            @click="cancelShortageEmployeeModal"
          >
            رجوع للتعديل
          </button>
          <button
            type="button"
            class="flex-[2] bg-red-700 hover:bg-red-800 text-white px-3 py-3 rounded-xl text-sm font-bold disabled:opacity-50"
            :disabled="savingFridge || !selectedShortageEmployeeId || !shiftEmployees.length"
            @click="confirmShortageEmployeeAndSave"
          >
            {{ savingFridge ? 'جاري التسجيل...' : 'تأكيد وتحميل العجز كخصم' }}
          </button>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script>
import AppLayout from '@/Layouts/AppLayout.vue';
import { router } from '@inertiajs/vue3';
import { translateSize } from '@/utils/productSizes';

export default {
  layout: AppLayout,
  props: {
    branch: { type: Object, required: true },
    closingType: { type: String, required: true },
    closingTypeLabel: { type: String, required: true },
    businessDate: { type: String, required: true },
    enabled: { type: Boolean, default: false },
    currentRequirement: { type: Object, default: null },
    submission: { type: Object, default: null },
    items: { type: Array, default: () => [] },
    fridge: { type: Object, default: () => ({ required: false, counted: false, products: [], summary: null }) },
    shortages: { type: Object, default: () => ({ required: false, completed: false, items: [], groups: [] }) },
    shiftEmployees: { type: Array, default: () => [] },
    canChooseType: { type: Boolean, default: false },
    salesReportUrl: { type: String, required: true },
  },
  data() {
    const localItems = (this.items || []).map((item) => ({ ...item, photo: item.photo ? { ...item.photo } : null }));
    const firstPending = localItems.findIndex((item) => item.is_required && !item.photo);
    const fridge = this.fridge || { required: false, counted: false, products: [], summary: null };
    const shortages = this.shortages || { required: false, completed: false, items: [], groups: [] };
    const photosDone = this.computePhotosComplete(localItems, this.submission);
    let phase = 'photos';
    if (photosDone && fridge.required && !fridge.counted) {
      phase = 'fridge';
    } else if (photosDone && (!fridge.required || fridge.counted) && shortages.required && !shortages.completed) {
      phase = 'shortages';
    }

    return {
      localItems,
      localSubmission: this.submission ? { ...this.submission } : null,
      localFridge: { ...fridge, products: [...(fridge.products || [])] },
      localShortages: {
        ...shortages,
        items: (shortages.items || []).map((item) => ({ ...item })),
        groups: (shortages.groups || []).map((group) => ({
          ...group,
          items: (group.items || []).map((item) => ({ ...item })),
        })),
      },
      shortageAnswers: Object.fromEntries(
        (shortages.items || []).filter((item) => item.status).map((item) => [item.key, item.status])
      ),
      fridgeInputs: [],
      scanInputRefs: {},
      presentScanTimers: {},
      phase,
      activeIndex: firstPending >= 0 ? firstPending : 0,
      uploading: false,
      savingFridge: false,
      savingShortages: false,
      statusMessage: null,
      errorMessage: null,
      showShortageEmployeeModal: false,
      selectedShortageEmployeeId: null,
      pendingShortageEmployeeId: null,
    };
  },
  computed: {
    activeItem() {
      return this.localItems[this.activeIndex] || null;
    },
    requiredItems() {
      return this.localItems.filter((i) => i.is_required);
    },
    doneRequired() {
      return this.requiredItems.filter((i) => !!i.photo).length;
    },
    photosComplete() {
      return this.computePhotosComplete(this.localItems, this.localSubmission);
    },
    fridgeRequired() {
      return !!(this.localFridge?.required && (this.localFridge.products || []).length);
    },
    fridgeCounted() {
      return !!(this.localFridge?.counted || this.localSubmission?.fridge_counted_at);
    },
    fridgeSummary() {
      return this.localFridge?.summary || null;
    },
    liveShortageQty() {
      return (this.fridgeInputs || []).reduce((sum, product) => {
        const diff = this.liveDiff(product);
        if (diff === null || diff >= -0.0001) return sum;
        return sum + Math.abs(diff);
      }, 0);
    },
    liveShortageValue() {
      return (this.fridgeInputs || []).reduce((sum, product) => {
        const diff = this.liveDiff(product);
        if (diff === null || diff >= -0.0001) return sum;
        const unitPrice = Number(product.unit_price || 0);
        return sum + Math.abs(diff) * unitPrice;
      }, 0);
    },
    hasLiveShortage() {
      return this.liveShortageQty > 0.0001;
    },
    shortagesRequired() {
      return !!(this.localShortages?.required && (this.localShortages.items || []).length);
    },
    shortagesCompleted() {
      return !!(this.localShortages?.completed || this.localSubmission?.shortages_completed_at);
    },
    shortagesTotal() {
      return (this.localShortages?.items || []).length;
    },
    shortagesAnswered() {
      return Object.keys(this.shortageAnswers || {}).length;
    },
    shortagesReady() {
      return this.shortagesTotal > 0 && this.shortagesAnswered === this.shortagesTotal;
    },
    shortageGroups() {
      const map = {};
      (this.localShortages?.items || []).forEach((item) => {
        const category = item.category_name || 'بدون فئة';
        if (!map[category]) map[category] = [];
        map[category].push({
          ...item,
          status: this.shortageAnswers[item.key] || null,
        });
      });
      return Object.keys(map).sort().map((category) => ({
        category,
        items: map[category],
      }));
    },
    localComplete() {
      if (this.localSubmission?.is_complete) return true;
      if (!this.photosComplete) return false;
      if (this.fridgeRequired && !this.fridgeCounted) return false;
      if (this.shortagesRequired && !this.shortagesCompleted) return false;
      return true;
    },
    fridgeInputsReady() {
      return this.fridgeInputs.length > 0
        && this.fridgeInputs.every((p) => {
          if (p.actual_qty === null || p.actual_qty === '' || Number.isNaN(Number(p.actual_qty))) return false;
          if (this.needsPresentScan(p)) {
            return (p.present_unit_codes || []).length === this.scanNeedCount(p);
          }
          return true;
        });
    },
    statusBadge() {
      if (this.localComplete) return 'مكتمل';
      if (this.photosComplete && this.fridgeRequired && !this.fridgeCounted) return 'متبقي: التلاجة';
      if (this.photosComplete && (!this.fridgeRequired || this.fridgeCounted) && this.shortagesRequired && !this.shortagesCompleted) {
        return 'متبقي: النواقص';
      }
      return `${this.doneRequired}/${this.requiredItems.length}`;
    },
    progressPercent() {
      const steps = [this.requiredItems.length ? this.doneRequired / this.requiredItems.length : 0];
      if (this.fridgeRequired) steps.push(this.fridgeCounted ? 1 : 0);
      if (this.shortagesRequired) {
        steps.push(this.shortagesCompleted ? 1 : (this.shortagesTotal ? this.shortagesAnswered / this.shortagesTotal : 0));
      }
      const sum = steps.reduce((a, b) => a + b, 0);
      return Math.round((sum / steps.length) * 100);
    },
  },
  watch: {
    items: {
      deep: true,
      handler(value) {
        this.localItems = (value || []).map((item) => ({ ...item, photo: item.photo ? { ...item.photo } : null }));
      },
    },
    fridge: {
      deep: true,
      immediate: true,
      handler(value) {
        this.localFridge = { ...(value || {}), products: [...((value && value.products) || [])] };
        this.syncFridgeInputs();
      },
    },
    shortages: {
      deep: true,
      immediate: true,
      handler(value) {
        const shortages = value || { required: false, completed: false, items: [], groups: [] };
        this.localShortages = {
          ...shortages,
          items: (shortages.items || []).map((item) => ({ ...item })),
          groups: (shortages.groups || []).map((group) => ({
            ...group,
            items: (group.items || []).map((item) => ({ ...item })),
          })),
        };
        this.shortageAnswers = Object.fromEntries(
          (shortages.items || []).filter((item) => item.status).map((item) => [item.key, item.status])
        );
      },
    },
  },
  methods: {
    translateSize,
    computePhotosComplete(items, submission) {
      if (submission?.photos_complete) return true;
      const required = (items || []).filter((i) => i.is_required);
      if (!required.length) return false;
      return required.every((i) => !!i.photo);
    },
    syncFridgeInputs() {
      const next = this.buildFridgeInputs(this.localFridge);
      const prevById = Object.fromEntries(
        (this.fridgeInputs || []).map((p) => [p.config_id, p.actual_qty])
      );
      const prevCodes = Object.fromEntries(
        (this.fridgeInputs || []).map((p) => [p.config_id, p.present_unit_codes || []])
      );
      this.fridgeInputs = next.map((p) => ({
        ...p,
        actual_qty: prevById[p.config_id] !== undefined && prevById[p.config_id] !== null
          ? prevById[p.config_id]
          : p.actual_qty,
        present_unit_codes: prevCodes[p.config_id] || p.present_unit_codes || [],
        scan_buffer: '',
      }));
    },
    buildFridgeInputs(fridge) {
      return (fridge?.products || [])
        .filter((p) => !p.exclude_from_closing_count)
        .map((p) => ({
          config_id: p.config_id,
          product_id: p.product_id,
          product_name: p.product_name,
          size: p.size || '',
          registered_qty: Number(p.registered_qty ?? 0),
          unit_price: Number(p.unit_price ?? 0),
          require_unit_barcode: !!p.require_unit_barcode,
          available_short_codes: Array.isArray(p.available_short_codes) ? [...p.available_short_codes] : [],
          actual_qty: p.actual_qty === null || p.actual_qty === undefined ? null : Number(p.actual_qty),
          present_unit_codes: Array.isArray(p.present_unit_codes) ? [...p.present_unit_codes] : [],
          scan_buffer: '',
        }));
    },
    cancelShortageEmployeeModal() {
      this.showShortageEmployeeModal = false;
      this.selectedShortageEmployeeId = null;
      this.pendingShortageEmployeeId = null;
    },
    confirmShortageEmployeeAndSave() {
      if (!this.selectedShortageEmployeeId) {
        this.errorMessage = 'يجب اختيار موظف الكاشير المسؤول عن العجز.';
        return;
      }
      this.pendingShortageEmployeeId = Number(this.selectedShortageEmployeeId);
      this.showShortageEmployeeModal = false;
      this.performFridgeCountsSave();
    },
    needsPresentScan(product) {
      if (!product?.require_unit_barcode) return false;
      const diff = this.liveDiff(product);
      // عجز جزئي فقط: فيه وحدات موجودة فعليًا محتاجة تعريف بالرقم الرباعي
      return diff !== null && diff < -0.0001 && this.scanNeedCount(product) > 0;
    },
    isFullShortage(product) {
      if (!product?.require_unit_barcode) return false;
      const diff = this.liveDiff(product);
      return diff !== null && diff < -0.0001 && this.scanNeedCount(product) === 0;
    },
    scanNeedCount(product) {
      const n = Number(product?.actual_qty);
      if (Number.isNaN(n) || n < 0) return 0;
      return Math.round(n);
    },
    isPresentScanComplete(product) {
      const need = this.scanNeedCount(product);
      return this.needsPresentScan(product)
        && need > 0
        && (product.present_unit_codes || []).length >= need;
    },
    onActualQtyChanged(product) {
      const need = this.scanNeedCount(product);
      if (!this.needsPresentScan(product)) {
        this.clearPresentScanTimer(product.config_id);
        product.present_unit_codes = [];
        product.scan_buffer = '';
        return;
      }
      if ((product.present_unit_codes || []).length > need) {
        product.present_unit_codes = product.present_unit_codes.slice(0, need);
      }
      this.$nextTick(() => this.focusScanInput(product.config_id));
    },
    setScanInputRef(configId, el) {
      if (!this.scanInputRefs) this.scanInputRefs = {};
      if (el) this.scanInputRefs[configId] = el;
      else delete this.scanInputRefs[configId];
    },
    focusScanInput(configId) {
      const el = this.scanInputRefs?.[configId];
      if (el && typeof el.focus === 'function') el.focus();
    },
    clearPresentScanTimer(configId) {
      if (!this.presentScanTimers) this.presentScanTimers = {};
      if (this.presentScanTimers[configId]) {
        clearTimeout(this.presentScanTimers[configId]);
        delete this.presentScanTimers[configId];
      }
    },
    normalizeShortCode(value) {
      const digits = String(value || '').replace(/\D/g, '');
      if (!digits) return '';
      return digits.slice(-4).padStart(4, '0');
    },
    onPresentScanInput(product) {
      this.clearPresentScanTimer(product.config_id);
      product.scan_buffer = String(product.scan_buffer || '').replace(/\D/g, '').slice(0, 4);
      if (product.scan_buffer.length < 4) return;
      if (!this.presentScanTimers) this.presentScanTimers = {};
      this.presentScanTimers[product.config_id] = setTimeout(() => {
        this.addPresentCode(product);
      }, 80);
    },
    addPresentCode(product) {
      this.clearPresentScanTimer(product.config_id);
      const code = this.normalizeShortCode(product.scan_buffer);
      product.scan_buffer = '';
      if (!code || code.length !== 4) return;
      if (!this.needsPresentScan(product)) return;
      const need = this.scanNeedCount(product);
      if ((product.present_unit_codes || []).length >= need) {
        this.errorMessage = `تم إدخال العدد المطلوب (${need}) لهذا المنتج.`;
        return;
      }
      const available = (product.available_short_codes || []).map((c) => this.normalizeShortCode(c));
      if (!available.includes(code)) {
        this.errorMessage = `الكود ${code} مش من وحدات «${product.product_name}» المتبقية في التلاجة.`;
        this.statusMessage = null;
        this.$nextTick(() => this.focusScanInput(product.config_id));
        return;
      }
      if ((product.present_unit_codes || []).includes(code)) {
        this.errorMessage = `الكود ${code} مُدخل بالفعل.`;
        this.$nextTick(() => this.focusScanInput(product.config_id));
        return;
      }
      product.present_unit_codes = [...(product.present_unit_codes || []), code];
      this.errorMessage = null;
      this.statusMessage = `تم تسجيل ${code} (${product.present_unit_codes.length}/${need})`;
      this.$nextTick(() => this.focusScanInput(product.config_id));
    },
    removePresentCode(product, index) {
      product.present_unit_codes = (product.present_unit_codes || []).filter((_, i) => i !== index);
      this.$nextTick(() => this.focusScanInput(product.config_id));
    },
    formatQty(value) {
      const n = Number(value);
      if (Number.isNaN(n)) return '—';
      return Number.isInteger(n) ? String(n) : n.toFixed(2);
    },
    formatMoney(value, signed = false) {
      const n = Number(value);
      if (Number.isNaN(n)) return '—';
      const abs = Math.abs(n).toFixed(2);
      const prefix = signed ? (n > 0 ? '+' : n < 0 ? '-' : '') : '';
      return `${prefix}${abs} ج.م`;
    },
    liveDiff(product) {
      if (product.actual_qty === null || product.actual_qty === '' || Number.isNaN(Number(product.actual_qty))) {
        return null;
      }
      return Number(product.actual_qty) - Number(product.registered_qty || 0);
    },
    diffLabel(diff) {
      if (diff === null) return 'أدخل العدد للمقارنة';
      if (Math.abs(diff) <= 0.0001) return 'مطابق للمخزون المسجّل';
      if (diff > 0) return `زيادة: +${this.formatQty(diff)}`;
      return `عجز: ${this.formatQty(diff)}`;
    },
    diffClass(diff) {
      if (diff === null) return 'text-gray-500';
      if (Math.abs(diff) <= 0.0001) return 'text-emerald-700';
      if (diff > 0) return 'text-blue-700';
      return 'text-red-700';
    },
    switchType(type) {
      router.get(route('admin.closing-photo-reports.submit'), {
        closing_type: type,
        business_date: this.businessDate,
      }, { preserveState: false });
    },
    goPrev() {
      if (this.activeIndex > 0) this.activeIndex -= 1;
    },
    goNext() {
      if (this.activeIndex < this.localItems.length - 1) this.activeIndex += 1;
    },
    jumpToNextPending(fromIndex = this.activeIndex) {
      const next = this.localItems.findIndex((item, idx) => idx > fromIndex && item.is_required && !item.photo);
      if (next >= 0) {
        this.activeIndex = next;
        return;
      }
      const any = this.localItems.findIndex((item) => item.is_required && !item.photo);
      if (any >= 0) {
        this.activeIndex = any;
        return;
      }
      if (this.photosComplete && this.fridgeRequired && !this.fridgeCounted) {
        this.phase = 'fridge';
        return;
      }
      if (this.photosComplete && (!this.fridgeRequired || this.fridgeCounted) && this.shortagesRequired && !this.shortagesCompleted) {
        this.phase = 'shortages';
      }
    },
    setShortageStatus(key, status) {
      this.shortageAnswers = {
        ...this.shortageAnswers,
        [key]: status,
      };
    },
    triggerCamera() {
      this.errorMessage = null;
      this.statusMessage = null;
      const input = this.$refs.cameraInput;
      if (input) {
        input.value = '';
        input.click();
      }
    },
    async onCameraSelected(event) {
      const file = event.target.files?.[0];
      event.target.value = '';
      if (!file || !this.activeItem) return;

      this.uploading = true;
      this.errorMessage = null;
      this.statusMessage = null;

      const itemId = this.activeItem.id;
      const itemIndex = this.activeIndex;
      let previewUrl = null;

      try {
        const compressed = await this.compressImage(file);
        previewUrl = URL.createObjectURL(compressed);

        const item = this.localItems.find((i) => i.id === itemId);
        if (item) {
          item.photo = {
            ...(item.photo || {}),
            preview_url: previewUrl,
            url: previewUrl,
            original_name: compressed.name,
            uploaded_at: 'جاري الرفع...',
          };
        }

        const formData = new FormData();
        formData.append('item_id', String(itemId));
        formData.append('closing_type', this.closingType);
        formData.append('business_date', this.businessDate);
        formData.append('file', compressed, compressed.name || `closing_${itemId}.jpg`);

        const response = await fetch(route('admin.closing-photo-reports.upload'), {
          method: 'POST',
          headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
          },
          body: formData,
        });

        const data = await response.json().catch(() => ({}));

        if (!response.ok || !data.success) {
          throw new Error(data.message || data.errors?.file?.[0] || 'فشل رفع الصورة');
        }

        if (Array.isArray(data.items)) {
          this.localItems = data.items.map((row) => ({ ...row, photo: row.photo ? { ...row.photo } : null }));
        } else if (data.photo) {
          const target = this.localItems.find((i) => i.id === itemId);
          if (target) target.photo = { ...data.photo };
        }

        if (data.submission) {
          this.localSubmission = data.submission;
        }
        if (data.fridge) {
          this.localFridge = { ...data.fridge, products: [...(data.fridge.products || [])] };
          this.fridgeInputs = this.buildFridgeInputs(this.localFridge);
        }
        if (data.shortages) {
          this.localShortages = {
            ...data.shortages,
            items: (data.shortages.items || []).map((item) => ({ ...item })),
          };
        }

        this.statusMessage = data.message || 'تم الرفع';
        this.jumpToNextPending(itemIndex);
      } catch (e) {
        console.error(e);
        this.errorMessage = e.message || 'حدث خطأ أثناء الرفع';
        const item = this.localItems.find((i) => i.id === itemId);
        if (item && item.photo?.uploaded_at === 'جاري الرفع...') {
          item.photo = null;
        }
      } finally {
        this.uploading = false;
        if (previewUrl) {
          setTimeout(() => URL.revokeObjectURL(previewUrl), 15000);
        }
      }
    },
    async submitFridgeCounts() {
      if (!this.fridgeInputsReady) {
        this.errorMessage = 'أدخل العدد الفعلي لكل المنتجات.';
        return;
      }

      this.errorMessage = null;
      this.statusMessage = null;

      if (this.hasLiveShortage) {
        if (!this.shiftEmployees.length) {
          this.errorMessage = 'يوجد عجز لكن لا يوجد موظفون لاختيار المسؤول. أضف موظفين للفرع أولاً.';
          return;
        }
        this.selectedShortageEmployeeId = this.pendingShortageEmployeeId;
        this.showShortageEmployeeModal = true;
        return;
      }

      this.pendingShortageEmployeeId = null;
      await this.performFridgeCountsSave();
    },
    async performFridgeCountsSave() {
      this.savingFridge = true;
      this.errorMessage = null;
      this.statusMessage = null;

      try {
        const payload = {
          closing_type: this.closingType,
          business_date: this.businessDate,
          counts: this.fridgeInputs.map((p) => ({
            config_id: p.config_id,
            actual_qty: Number(p.actual_qty),
            present_unit_codes: this.needsPresentScan(p) ? (p.present_unit_codes || []) : [],
          })),
        };
        if (this.pendingShortageEmployeeId) {
          payload.shortage_employee_id = this.pendingShortageEmployeeId;
        }

        const response = await fetch(route('admin.closing-photo-reports.fridge-count'), {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
          },
          body: JSON.stringify(payload),
        });

        const data = await response.json().catch(() => ({}));
        if (!response.ok || !data.success) {
          const firstError = data.errors
            ? Object.values(data.errors).flat().find(Boolean)
            : null;
          const shortageError = data.errors?.shortage_employee_id?.[0];
          if (shortageError) {
            this.showShortageEmployeeModal = true;
          }
          throw new Error(
            data.message
              || shortageError
              || firstError
              || data.errors?.fridge?.[0]
              || data.errors?.counts?.[0]
              || 'فشل حفظ أعداد التلاجة'
          );
        }

        if (data.submission) {
          this.localSubmission = data.submission;
        }
        if (data.fridge) {
          this.localFridge = { ...data.fridge, products: [...(data.fridge.products || [])] };
          this.fridgeInputs = this.buildFridgeInputs(this.localFridge);
        }
        if (data.shortages) {
          this.localShortages = {
            ...data.shortages,
            items: (data.shortages.items || []).map((item) => ({ ...item })),
          };
        }

        this.pendingShortageEmployeeId = null;
        this.selectedShortageEmployeeId = null;
        this.showShortageEmployeeModal = false;
        this.statusMessage = data.message || 'تم حفظ أعداد التلاجة وتسوية المخزون.';
        if (this.shortagesRequired && !this.shortagesCompleted) {
          this.phase = 'shortages';
        }
      } catch (e) {
        console.error(e);
        this.errorMessage = e.message || 'حدث خطأ أثناء حفظ أعداد التلاجة';
      } finally {
        this.savingFridge = false;
      }
    },
    async submitShortages() {
      if (!this.shortagesReady) {
        this.errorMessage = 'يجب تحديد محتاج أو مش محتاج لكل البنود.';
        return;
      }

      this.savingShortages = true;
      this.errorMessage = null;
      this.statusMessage = null;

      try {
        const answers = (this.localShortages.items || []).map((item) => ({
          source: item.source,
          product_id: item.product_id,
          custom_item_id: item.custom_item_id,
          status: this.shortageAnswers[item.key],
        }));

        const response = await fetch(route('admin.closing-photo-reports.shortages.store'), {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
          },
          body: JSON.stringify({
            closing_type: this.closingType,
            business_date: this.businessDate,
            answers,
          }),
        });

        const data = await response.json().catch(() => ({}));
        if (!response.ok || !data.success) {
          throw new Error(data.message || data.errors?.shortages?.[0] || 'فشل حفظ النواقص');
        }

        if (data.submission) {
          this.localSubmission = data.submission;
        }
        if (data.shortages) {
          this.localShortages = {
            ...data.shortages,
            items: (data.shortages.items || []).map((item) => ({ ...item })),
          };
          this.shortageAnswers = Object.fromEntries(
            (data.shortages.items || []).filter((item) => item.status).map((item) => [item.key, item.status])
          );
        }

        this.statusMessage = data.message || 'تم حفظ النواقص.';
      } catch (e) {
        console.error(e);
        this.errorMessage = e.message || 'حدث خطأ أثناء حفظ النواقص';
      } finally {
        this.savingShortages = false;
      }
    },
    async compressImage(file, maxWidth = 1280, quality = 0.72) {
      if (file.size && file.size < 350 * 1024 && file.type === 'image/jpeg') {
        return file;
      }

      const bitmap = await createImageBitmap(file).catch(() => null);
      if (!bitmap) {
        return file;
      }

      try {
        const ratio = Math.min(1, maxWidth / Math.max(bitmap.width, bitmap.height));
        const width = Math.max(1, Math.round(bitmap.width * ratio));
        const height = Math.max(1, Math.round(bitmap.height * ratio));

        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d', { alpha: false });
        ctx.drawImage(bitmap, 0, 0, width, height);

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
        bitmap.close?.();

        if (!blob) return file;

        return new File([blob], `closing_${Date.now()}.jpg`, {
          type: 'image/jpeg',
          lastModified: Date.now(),
        });
      } catch (e) {
        bitmap.close?.();
        return file;
      }
    },
  },
};
</script>

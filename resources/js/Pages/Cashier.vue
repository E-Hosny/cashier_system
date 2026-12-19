<template>
  <div class="h-screen flex flex-col" dir="rtl">
    <!-- Header ثابت -->
    <div class="flex-shrink-0 bg-white border-b border-gray-200 p-2 px-4">
              <div class="flex justify-between items-center gap-2">
          <div class="flex items-center gap-3">
            <img
              v-if="$page.props.tenantBranding?.logoUrl"
              :src="$page.props.tenantBranding.logoUrl"
              :alt="$page.props.tenantBranding?.name || 'الشعار'"
              class="h-10 w-auto max-w-[120px] object-contain"
            />
            <h1 class="text-xl font-extrabold text-gray-800">🍹 واجهة الكاشير</h1>
          </div>
          <div class="flex items-center gap-4">

            
            <!-- زر إدارة الوردية -->
            <div class="flex items-center gap-2">
              <button
                type="button"
                @click="openRefundModal"
                class="bg-amber-500 hover:bg-amber-600 text-white px-4 py-2 rounded-lg text-sm font-semibold transition"
              >
                ↩️ مرتجع
              </button>
              <button 
                v-if="!currentShift" 
                @click="showShiftModal = true"
                class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg text-sm font-semibold transition"
              >
                🕐 بدء وردية
              </button>
              <button 
                v-else 
                @click="showCloseShiftModal = true"
                class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-lg text-sm font-semibold transition"
              >
                🔒 تقفيل الوردية
              </button>
            </div>
          </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="flex-1 flex overflow-hidden">
      <!-- الفئات - ثابتة مع إمكانية التمرير -->
      <div class="w-64 bg-gray-50 border-l border-gray-200 flex-shrink-0 flex flex-col">
        <div class="p-3 flex-shrink-0">
          <h3 class="text-base font-semibold text-gray-800 mb-3 text-center">📋 الفئات</h3>
        </div>
        <div class="flex-1 overflow-y-auto hover:overflow-y-scroll scrollbar-thin scrollbar-thumb-gray-300 scrollbar-track-gray-100 px-3 pb-3">
          <div class="space-y-1">
            <div
              v-if="fridgeSectionEnabled"
              class="cursor-pointer px-3 py-2 rounded-lg text-center font-bold shadow transition-colors text-sm border-2"
              :class="showFridgeView ? 'bg-cyan-500 text-white border-cyan-600' : 'bg-cyan-50 text-cyan-800 border-cyan-300 hover:bg-cyan-100'"
              @click="selectFridgeView()"
            >🧊 التلاجة</div>

            <div
              class="cursor-pointer px-3 py-2 bg-blue-100 hover:bg-blue-200 rounded-lg text-center font-bold text-blue-800 shadow transition-colors text-sm"
              :class="{ 'bg-blue-300': !showFridgeView && selectedCategoryId === null }"
              @click="selectCategory(null)"
            >📋 كل المنتجات</div>

            <div
              v-for="cat in categories"
              :key="cat.id"
              class="cursor-pointer px-3 py-2 bg-white hover:bg-gray-100 rounded-lg text-center font-semibold shadow transition-colors border border-gray-200 text-sm"
              :class="{ 'bg-green-200 border-green-300': !showFridgeView && selectedCategoryId === cat.id }"
              @click="selectCategory(cat.id)"
            >{{ cat.name }}</div>

            <div v-if="offers.length" class="pt-2 mt-2 border-t border-gray-300">
              <p class="text-xs text-gray-500 text-center mb-1">🎁 عروض نشطة</p>
              <div
                v-for="offer in offers"
                :key="offer.id"
                class="px-2 py-1.5 mb-1 bg-purple-50 border border-purple-200 rounded-lg text-xs text-purple-900 text-center"
              >
                <div class="font-bold">{{ offer.name }}</div>
                <div>{{ offer.offer_price }} جنيه</div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- المنتجات - قابلة للتمرير -->
      <div class="flex-1 flex flex-col overflow-hidden">
        <!-- شريط البحث ثابت -->
        <div class="flex-shrink-0 p-4 bg-white border-b border-gray-200 space-y-3">
          <div
            v-if="fridgeBarcodeSaleEnabled"
            class="rounded-xl border-2 border-cyan-400 bg-cyan-50 p-3 space-y-2"
          >
            <label class="block text-sm font-bold text-cyan-900">مسح باركود وحدة التلاجة</label>
            <div class="flex gap-2 items-stretch">
              <input
                ref="fridgeUnitScanInput"
                v-model="fridgeUnitScanCode"
                type="text"
                autocomplete="off"
                placeholder="امسح كود الوحدة (FU…) — يُضاف تلقائياً"
                class="flex-1 min-w-0 p-3 border border-cyan-300 rounded-lg font-mono text-sm focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 bg-white"
                @keydown.enter.prevent="submitFridgeUnitScan"
                @input="onFridgeUnitScanInput"
              />
              <input
                ref="fridgeUnitShortInput"
                v-model="fridgeUnitShortCode"
                type="text"
                inputmode="numeric"
                pattern="[0-9]*"
                maxlength="4"
                autocomplete="off"
                placeholder="1234"
                title="بديل يدوي: الرقم الرباعي من الاستيكر"
                class="w-[4.75rem] shrink-0 p-3 border border-cyan-400 rounded-lg font-mono text-center text-base font-black tracking-widest focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 bg-white"
                @keydown.enter.prevent="submitFridgeUnitShortCode"
                @input="onFridgeUnitShortInput"
              />
            </div>
            <p v-if="fridgeUnitScanError" class="text-sm text-rose-700 font-semibold">{{ fridgeUnitScanError }}</p>
            <p v-else class="text-xs text-cyan-800">امسح الباركود، أو اكتب الرقم الرباعي من الاستيكر لو الماسح عطلان.</p>
          </div>
          <input 
            v-model="searchQuery" 
            type="text" 
            placeholder="ابحث عن عصير..." 
            class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
          />

          <div v-if="showFridgeView && fridgeCategories.length" class="flex gap-2 overflow-x-auto pb-1">
            <button
              type="button"
              class="shrink-0 px-3 py-1.5 rounded-full text-sm font-semibold border transition"
              :class="selectedFridgeCategoryId === null
                ? 'bg-cyan-600 text-white border-cyan-700'
                : 'bg-white text-cyan-800 border-cyan-200 hover:bg-cyan-50'"
              @click="selectFridgeCategory(null)"
            >
              كل التلاجة
            </button>
            <button
              v-for="cat in fridgeCategories"
              :key="cat.id"
              type="button"
              class="shrink-0 px-3 py-1.5 rounded-full text-sm font-semibold border transition"
              :class="Number(selectedFridgeCategoryId) === Number(cat.id)
                ? 'bg-cyan-600 text-white border-cyan-700'
                : 'bg-white text-cyan-800 border-cyan-200 hover:bg-cyan-50'"
              @click="selectFridgeCategory(cat.id)"
            >
              {{ cat.name }}
            </button>
          </div>
        </div>

        <!-- قائمة المنتجات - قابلة للتمرير -->
        <div class="flex-1 overflow-y-auto p-4">
          <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-5 gap-4">
            <div
              v-for="product in displayProducts"
              :key="product.cartKey || product.id"
              class="bg-white rounded-lg shadow-lg overflow-hidden transform transition-all hover:scale-105 flex flex-col border text-sm"
              :class="product.from_fridge ? 'border-cyan-400' : 'border-gray-200'"
            >
              <!-- <div class="relative w-full h-32">
                <img v-if="product.image" :src="`/storage/${product.image}`" alt="صورة المنتج" class="w-full h-full object-contain rounded-t-lg" />
                <div v-else class="w-full h-full bg-gray-100 flex items-center justify-center rounded-t-lg">
                  <span class="text-gray-400">🖼️</span>
                </div>
              </div> -->
              <div class="p-3 flex-1 flex flex-col justify-between">
                <h3 class="text-sm font-semibold text-gray-800 text-center leading-tight">
                  {{ product.name }}
                  <span v-if="product.from_fridge" class="text-cyan-600 text-xs block">
                    تلاجة ({{ getFridgeQuantity(product) }})
                    <span v-if="fridgeProductRequiresBarcode(product)" class="text-cyan-900 font-bold"> · باركود</span>
                    <span v-if="isFridgeOutOfStock(product)" class="text-red-600"> — نفد</span>
                  </span>
                </h3>
                
                <!-- Size Selection -->
                <div v-if="hasVariants(product)" class="my-2 flex justify-center gap-1 flex-wrap">
                    <button 
                      v-for="(variant, v_idx) in product.size_variants" 
                      :key="variant.size"
                      type="button"
                      @click="selectVariant(product, v_idx)"
                      :class="['px-2 py-1 rounded-full text-xs font-semibold', Number(product.selectedVariantIndex) === Number(v_idx) ? (product.from_fridge ? 'bg-cyan-600 text-white' : 'bg-green-500 text-white') : 'bg-gray-200 text-gray-700']"
                    >
                      {{ translateSize(variant.size) }}
                      <span v-if="product.from_fridge" class="opacity-80">({{ parseFloat(variant.fridge_quantity) || 0 }})</span>
                    </button>
                </div>

                <p class="text-center text-green-700 text-base font-bold mb-2">
                  {{ getProductPrice(product) }}
                </p>

                <div class="mt-auto text-center">
                  <input
                    v-if="!(product.from_fridge && fridgeProductRequiresBarcode(product))"
                    v-model.number="product.quantityToAdd"
                    type="number"
                    min="1"
                    placeholder="العدد"
                    class="p-2 border border-gray-300 rounded-lg text-center w-full text-sm"
                  />
                  <button
                    @click="product.from_fridge ? addFridgeToCart(product) : addToCart(product)"
                    class="text-white px-3 py-1.5 rounded-lg transition mt-2 w-full text-sm"
                    :class="product.from_fridge
                      ? (fridgeProductRequiresBarcode(product) ? 'bg-amber-500 hover:bg-amber-600' : 'bg-cyan-600 hover:bg-cyan-700')
                      : 'bg-blue-500 hover:bg-blue-600'"
                  >
                    {{ product.from_fridge && fridgeProductRequiresBarcode(product) ? 'امسح الباركود للإضافة' : 'إضافة للسلة' }}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- السلة - ثابتة -->
      <div class="w-80 bg-gray-100 border-r border-gray-200 flex-shrink-0 flex flex-col">
        <div class="p-4 border-b border-gray-200">
          <h2 class="text-xl font-semibold text-center">🛒 السلة</h2>
        </div>
        
        <!-- محتوى السلة - قابل للتمرير -->
        <div class="flex-1 overflow-y-auto p-4">
          <div v-if="cart.length === 0" class="text-center text-gray-500 py-8">
              السلة فارغة حالياً.
          </div>
          <div v-for="(item, index) in cart" :key="item.cartItemId" class="flex flex-col sm:flex-row justify-between items-center mb-3 pb-3 border-b border-gray-200 gap-2" :class="item.type === 'offer' ? 'bg-purple-50 -mx-2 px-2 rounded-lg' : ''">
            <div class="text-right w-full sm:w-auto">
              <span class="font-medium text-sm">{{ item.name }}</span>
              <span v-if="item.type === 'offer'" class="text-xs text-purple-700 block">عرض — وفرت {{ item.savings }} جنيه</span>
              <span v-if="item.type === 'offer'" class="text-xs text-gray-500 block">
                {{ item.components.map(c => `${c.quantity}× ${c.product_name}${c.size ? ' (' + translateSize(c.size) + ')' : ''}${c.from_fridge ? ' (تلاجة)' : ''}`).join(' + ') }}
              </span>
              <span v-if="item.size" class="text-xs text-gray-600 block">({{ translateSize(item.size) }})</span>
              <span v-if="item.is_required_addon" class="text-[11px] text-amber-700 font-semibold block">
                إضافة إجبارية
                <span v-if="!(Number(item.price) > 0)" class="text-gray-500">(مشمولة)</span>
              </span>
              <br>
              <span class="text-green-600 font-bold">{{ item.price }} جنيه</span>
              <span v-if="item.type === 'offer' && item.original_total" class="text-xs text-gray-400 line-through mr-1">{{ item.original_total }}</span>
            </div>
            <div v-if="item.type !== 'offer'" class="flex items-center gap-2 self-end sm:self-center">
              <button
                v-if="!item.fridge_unit_barcode_id"
                @click="updateQuantity(index, -1)"
                :disabled="item.quantity <= 1"
                class="bg-yellow-500 text-white w-7 h-7 rounded-full transition disabled:opacity-50 text-sm"
              >-</button>
              <span class="text-gray-700 font-bold w-8 text-center text-sm">{{ item.quantity }}</span>
              <button
                v-if="!item.fridge_unit_barcode_id"
                @click="updateQuantity(index, 1)"
                class="bg-yellow-500 text-white w-7 h-7 rounded-full transition text-sm"
              >+</button>
              <button @click="removeFromCart(index)" class="bg-red-500 text-white w-7 h-7 rounded-full transition mr-2 text-sm">×</button>
            </div>
            <div v-else class="flex items-center gap-2 self-end text-xs text-purple-600">
              <span>تلقائي</span>
              <button @click="removeFromCart(index)" class="bg-red-500 text-white w-7 h-7 rounded-full transition text-sm" title="إزالة العرض من السلة">×</button>
            </div>
          </div>
        </div>

        <!-- أزرار الدفع - ثابتة -->
        <div class="p-4 border-t border-gray-200 bg-white">
          <div class="mb-4">
            <p class="font-bold text-xl text-end">الإجمالي: {{ totalAmount }} جنيه</p>
            <p v-if="totalSavings > 0" class="text-sm text-purple-700 text-end">وفرت {{ totalSavings.toFixed(2) }} جنيه من العروض 🎁</p>
          </div>

          <div v-if="usesDualPrinters" class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-1">ملاحظات لطابعة العامل</label>
            <textarea
              v-model="staffNotes"
              rows="2"
              maxlength="1000"
              class="w-full border border-gray-300 rounded-lg p-2 text-sm resize-none"
            ></textarea>
            <p class="text-xs text-gray-500 mt-1">تظهر في نسخة العامل فقط ولا تُطبع للزبون.</p>
          </div>

          <button
            @click="checkout" 
            :disabled="cart.length === 0 || isCheckoutLoading" 
            class="w-full bg-green-600 hover:bg-green-700 text-white font-bold py-3 rounded-lg transition disabled:bg-gray-400 flex items-center justify-center gap-2"
          >
            <svg v-if="isCheckoutLoading" class="animate-spin h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            {{ isCheckoutLoading ? 'جاري إصدار الفاتورة...' : 'إصدار الفاتورة' }}
          </button>
          <button @click="clearCart" class="w-full bg-red-500 hover:bg-red-600 text-white font-bold py-3 rounded-lg mt-2 transition">تصفير السلة 🗑️</button>
        </div>
      </div>
    </div>

    <!-- ✅ إطار الطباعة -->
    <div
      v-if="iframeVisible"
      class="fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center"
      @click.self="closeIframe"
    >
      <div class="bg-white rounded-lg shadow-lg overflow-hidden w-[320px] h-[500px] p-2">
        <iframe id="invoice-frame" class="w-full h-full" frameborder="0"></iframe>
      </div>
    </div>



    <!-- نافذة: إضافات إجبارية -->
    <div
      v-if="showAddonModal"
      class="fixed inset-0 bg-black bg-opacity-50 z-[60] flex items-center justify-center p-4"
      @click.self="cancelAddonModal"
    >
      <div class="bg-white rounded-xl shadow-xl p-5 w-full max-w-lg max-h-[90vh] overflow-y-auto" dir="rtl">
        <h3 class="text-lg font-bold text-amber-900 mb-1 text-center">إضافات إجبارية</h3>
        <p class="text-sm text-gray-600 mb-4 text-center">
          للمنتج: <span class="font-semibold text-gray-900">{{ addonModalParent?.name }}</span>
          <span v-if="addonModalParentSize"> ({{ translateSize(addonModalParentSize) }})</span>
          × {{ addonModalQuantity }}
        </p>

        <div v-for="group in addonModalGroups" :key="'ag-' + group.id" class="mb-4 border border-amber-200 rounded-xl p-3 bg-amber-50/50">
          <div class="font-semibold text-gray-900 mb-1">{{ group.name }}</div>
          <div class="text-xs text-amber-800 mb-2">
            اختَر {{ group.required_count }} —
            محدد الآن: {{ addonSelectionCount(group.id) }}
          </div>
          <div class="space-y-2">
            <label
              v-for="opt in group.options"
              :key="'ao-' + group.id + '-' + opt.addon_product_id"
              class="flex items-center justify-between gap-2 bg-white border rounded-lg px-3 py-2 cursor-pointer hover:border-amber-400"
              :class="isAddonSelected(group.id, opt.addon_product_id) ? 'border-amber-500 ring-1 ring-amber-300' : 'border-gray-200'"
            >
              <div class="flex items-center gap-2 min-w-0">
                <input
                  type="checkbox"
                  class="rounded border-gray-300 text-amber-600"
                  :checked="isAddonSelected(group.id, opt.addon_product_id)"
                  @change="toggleAddonSelection(group, opt)"
                />
                <span class="text-sm font-medium text-gray-900 truncate">{{ opt.name }}</span>
              </div>
              <span class="text-xs font-bold whitespace-nowrap" :class="addonOptionPrice(opt) > 0 ? 'text-green-700' : 'text-gray-500'">
                <template v-if="addonOptionPrice(opt) > 0">+{{ addonOptionPrice(opt) }} ج</template>
                <template v-else>مشمول</template>
                <span v-if="opt.default_size" class="text-gray-500 font-normal"> ({{ translateSize(opt.default_size) }})</span>
              </span>
            </label>
          </div>
        </div>

        <div class="flex gap-2 mt-2">
          <button
            type="button"
            class="flex-1 bg-green-600 hover:bg-green-700 text-white font-bold py-3 rounded-lg disabled:opacity-50"
            :disabled="!addonSelectionsReady"
            @click="confirmAddonModal"
          >
            تأكيد والإضافة
          </button>
          <button
            type="button"
            class="flex-1 bg-gray-500 hover:bg-gray-600 text-white font-bold py-3 rounded-lg"
            @click="cancelAddonModal"
          >
            إلغاء
          </button>
        </div>
      </div>
    </div>

    <!-- هالك إجباري: منتجات تلاجة منتهية الصلاحية -->
    <div
      v-if="showExpiryWasteModal"
      class="fixed inset-0 bg-black/80 z-[200] flex items-center justify-center p-3 sm:p-4"
    >
      <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[92vh] overflow-hidden border-4 border-rose-500 flex flex-col" dir="rtl">
        <div class="p-4 sm:p-5 border-b border-rose-100 bg-rose-50">
          <div class="text-center">
            <div class="inline-flex items-center justify-center w-14 h-14 rounded-full bg-rose-100 text-3xl mb-2">⛔</div>
            <h3 class="text-lg sm:text-xl font-black text-rose-950">منتجات منتهية الصلاحية في التلاجة</h3>
            <div class="mt-3 inline-flex flex-col items-center rounded-2xl border-2 border-rose-400 bg-white px-6 py-3 shadow-sm">
              <span class="text-xs font-bold text-rose-700">المتبقي للسحب</span>
              <span class="text-4xl font-black text-rose-700 leading-none mt-1 tabular-nums">{{ expiryWasteState.remaining_count }}</span>
              <span class="text-sm font-bold text-rose-800 mt-1">وحدة منتهية</span>
            </div>
            <p class="text-sm text-rose-900 mt-3 leading-relaxed font-semibold">
              اسحب كل الوحدات المنتهية كهالك من التلاجة قبل استخدام الكاشير.
              امسح الباركود أو الرقم الرباعي من الاستيكر على المنتج.
            </p>
          </div>
        </div>

        <div class="p-4 sm:p-5 space-y-3 overflow-y-auto flex-1">
          <div class="rounded-xl border-2 border-rose-300 bg-rose-50 p-3 space-y-2">
            <div class="flex flex-col sm:flex-row gap-2">
              <input
                ref="expiryWasteScanInput"
                v-model="expiryWasteScanCode"
                type="text"
                autocomplete="off"
                autocapitalize="characters"
                placeholder="امسح باركود الوحدة (FU…)"
                class="flex-1 rounded-xl border-rose-300 text-base font-mono tracking-wide focus:border-rose-500 focus:ring-rose-500"
                :disabled="expiryWasteLoading"
                @input="onExpiryWasteScanInput"
                @keydown.enter.prevent="submitExpiryWasteScan"
              />
              <input
                ref="expiryWasteShortInput"
                v-model="expiryWasteShortCode"
                type="text"
                inputmode="numeric"
                pattern="[0-9]*"
                maxlength="4"
                autocomplete="off"
                placeholder="1234"
                class="w-full sm:w-[5.5rem] rounded-xl border-rose-400 text-center text-xl font-black font-mono tracking-widest focus:border-rose-500 focus:ring-rose-500"
                :disabled="expiryWasteLoading"
                @input="onExpiryWasteShortInput"
                @keydown.enter.prevent="submitExpiryWasteShort"
              />
              <button
                type="button"
                class="bg-rose-600 hover:bg-rose-700 text-white font-bold px-4 py-2.5 rounded-xl disabled:opacity-50"
                :disabled="expiryWasteLoading || (!String(expiryWasteScanCode || '').trim() && String(expiryWasteShortCode || '').length !== 4)"
                @click="String(expiryWasteShortCode || '').length === 4 ? submitExpiryWasteShort() : submitExpiryWasteScan()"
              >
                {{ expiryWasteLoading ? 'جاري السحب...' : 'سحب هالك' }}
              </button>
            </div>
            <p v-if="expiryWasteError" class="text-sm font-bold text-rose-700">{{ expiryWasteError }}</p>
            <p v-else-if="expiryWasteSuccess" class="text-sm font-bold text-emerald-800">{{ expiryWasteSuccess }}</p>
          </div>

          <div v-if="!(expiryWasteState.groups || []).length" class="text-center text-sm text-gray-500 py-6">
            لا توجد وحدات منتهية متبقية.
          </div>
          <div v-else class="space-y-2">
            <div
              v-for="group in expiryWasteState.groups"
              :key="group.key"
              class="rounded-xl border border-rose-200 bg-white p-3 flex items-center gap-3"
            >
              <div class="shrink-0 w-14 h-14 rounded-xl bg-rose-600 text-white flex flex-col items-center justify-center">
                <span class="text-2xl font-black leading-none tabular-nums">{{ group.quantity }}</span>
                <span class="text-[10px] font-bold mt-0.5">وحدة</span>
              </div>
              <div class="min-w-0 flex-1">
                <div class="font-bold text-gray-900">
                  {{ group.product_name }}
                  <span v-if="group.size" class="text-gray-500 font-medium">· {{ translateSize(group.size) }}</span>
                </div>
                <div class="mt-1 flex flex-wrap gap-2 text-xs">
                  <span class="font-mono bg-gray-50 border rounded px-2 py-0.5">{{ group.coded_at }}</span>
                  <span class="rounded px-2 py-0.5 font-bold bg-rose-100 text-rose-900">
                    {{ group.age_label }} · صلاحية {{ group.shelf_life_days }} يوم عمل
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="p-3 border-t border-rose-100 bg-rose-50 text-center text-sm text-rose-900 font-black">
          متبقي {{ expiryWasteState.remaining_count }} وحدة — لا يمكن الإغلاق قبل سحب الكل
        </div>
      </div>
    </div>

    <!-- تنبيه FIFO: منتج أقدم في التلاجة -->
    <div
      v-if="showFifoWarningModal"
      class="fixed inset-0 bg-black/60 z-[60] flex items-center justify-center p-4"
      @click.self="closeFifoWarningModal"
    >
      <div class="bg-white rounded-2xl shadow-2xl p-5 sm:p-6 w-full max-w-md border-4 border-amber-400" dir="rtl">
        <div class="text-center mb-3">
          <div class="inline-flex items-center justify-center w-14 h-14 rounded-full bg-amber-100 text-3xl mb-2">⚠️</div>
          <h3 class="text-lg font-black text-amber-950">{{ fifoWarning?.title || 'تنبيه من التلاجة' }}</h3>
        </div>
        <p class="text-sm sm:text-base text-gray-800 leading-relaxed text-center font-semibold whitespace-pre-line">
          {{ fifoWarning?.message }}
        </p>
        <div v-if="fifoWarning" class="mt-4 grid grid-cols-2 gap-2 text-center text-xs">
          <div class="rounded-xl bg-rose-50 border border-rose-200 px-2 py-2">
            <div class="text-rose-700 font-bold">أقدم متبقي</div>
            <div class="font-black text-rose-900 text-sm mt-0.5">{{ fifoWarning.oldest_coded_at }}</div>
            <div class="text-rose-800 mt-0.5">{{ fifoWarning.older_count }} وحدة</div>
          </div>
          <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-2 py-2">
            <div class="text-emerald-700 font-bold">الممسوح الآن</div>
            <div class="font-black text-emerald-900 text-sm mt-0.5">{{ fifoWarning.scanned_coded_at }}</div>
            <div class="text-emerald-800 mt-0.5">أحدث من الأقدم</div>
          </div>
        </div>
        <button
          type="button"
          class="mt-5 w-full bg-amber-500 hover:bg-amber-600 text-white font-black py-3 rounded-xl text-base"
          @click="closeFifoWarningModal"
        >
          تمام، فهمت
        </button>
      </div>
    </div>

    <!-- نافذة: المنتج متوفر في التلاجة -->
    <div
      v-if="showFridgeAvailableModal"
      class="fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4"
      @click.self="closeFridgeAvailableModal"
    >
      <div class="bg-white rounded-xl shadow-xl p-6 w-full max-w-md" dir="rtl">
        <h3 class="text-lg font-bold text-cyan-900 mb-2 text-center">🧊 متوفر في التلاجة</h3>
        <p class="text-gray-700 text-sm mb-3 text-center">
          «{{ fridgePromptLabel }}» متوفر في تلاجة الفرع
          <span class="font-bold text-cyan-800">({{ fridgePromptEntry?.fridge_quantity }} وحدة)</span>.
          يُفضَّل البيع من خانة التلاجة لخصم المخزون الصحيح.
        </p>
        <div class="flex flex-col sm:flex-row gap-2">
          <button
            type="button"
            class="flex-1 bg-cyan-600 hover:bg-cyan-700 text-white font-bold py-3 rounded-lg transition"
            @click="goToFridgeFromPrompt"
          >
            الانتقال للتلاجة
          </button>
          <button
            type="button"
            class="flex-1 bg-gray-500 hover:bg-gray-600 text-white font-bold py-3 rounded-lg transition"
            @click="skipFridgePromptAndAdd"
          >
            تخطي والمتابعة
          </button>
        </div>
      </div>
    </div>

    <!-- نافذة بدء الوردية -->
    <div
      v-if="showShiftModal"
      class="fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center"
      @click.self="showShiftModal = false"
    >
      <div class="bg-white rounded-lg shadow-lg p-6 w-96 max-w-md">
        <h3 class="text-lg font-bold text-gray-800 mb-4 text-center">بدء وردية جديدة</h3>
        
        <div class="space-y-4">
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">نوع الوردية</label>
            <select v-model="newShiftType" class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
              <option value="morning">وردية صباحية</option>
              <option value="evening">وردية مسائية</option>
            </select>
          </div>
          
          <div class="flex gap-3">
            <button 
              @click="startShift"
              :disabled="isStartingShift"
              class="flex-1 bg-green-600 hover:bg-green-700 text-white font-bold py-3 rounded-lg transition disabled:bg-gray-400"
            >
              {{ isStartingShift ? 'جاري البدء...' : 'بدء الوردية' }}
            </button>
            <button 
              @click="showShiftModal = false"
              class="flex-1 bg-gray-500 hover:bg-gray-600 text-white font-bold py-3 rounded-lg transition"
            >
              إلغاء
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- نافذة تقفيل الوردية -->
    <div
      v-if="showCloseShiftModal"
      class="fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center"
      @click.self="showCloseShiftModal = false"
    >
      <div class="bg-white rounded-lg shadow-lg p-6 w-96 max-w-md">
        <h3 class="text-lg font-bold text-gray-800 mb-4 text-center">تأكيد تقفيل الوردية</h3>
        
        <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4 mb-4">
          <p class="text-sm text-yellow-800">
            هل أنت متأكد من رغبتك في تقفيل الوردية؟
          </p>
        </div>
        
        <div class="flex gap-3">
          <button 
            @click="confirmCloseShift"
            :disabled="isClosingShift"
            class="flex-1 bg-red-600 hover:bg-red-700 text-white font-bold py-3 rounded-lg transition disabled:bg-gray-400"
          >
            {{ isClosingShift ? 'جاري التقفيل...' : 'تأكيد التقفيل' }}
          </button>
          <button 
            @click="showCloseShiftModal = false"
            class="flex-1 bg-gray-500 hover:bg-gray-600 text-white font-bold py-3 rounded-lg transition"
          >
            إلغاء
          </button>
        </div>
      </div>
    </div>

    <!-- نافذة تفاصيل المبيعات -->
    <div
      v-if="showSalesModal"
      class="fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center"
      @click.self="showSalesModal = false"
    >
      <div class="bg-white rounded-lg shadow-lg p-6 w-[600px] max-h-[80vh] overflow-y-auto">
        <h3 class="text-lg font-bold text-gray-800 mb-4 text-center">
          {{ salesHidden ? 'تقفيل الوردية' : 'تفاصيل المبيعات' }}
          - {{ closedShift?.shift_type === 'morning' ? 'وردية صباحية' : 'وردية مسائية' }}
        </h3>
        
        <div v-if="closedShift" class="space-y-4">
          <div v-if="salesHidden" class="bg-amber-50 border border-amber-200 rounded-lg p-4 space-y-3">
            <p class="text-sm text-amber-900 font-medium">
              {{ salesHiddenReason || 'المبيعات مخفية حتى يتم رفع صور التقفيلة المطلوبة.' }}
            </p>
            <a
              v-if="closingPhotoSubmitUrl"
              :href="closingPhotoSubmitUrl"
              class="inline-flex bg-amber-600 hover:bg-amber-700 text-white px-4 py-2 rounded-lg text-sm"
            >
              رفع صور التقفيلة الآن
            </a>
            <p v-else class="text-xs text-amber-800">
              يجب على المدير رفع صور التقفيلة أولاً حتى تظهر المبيعات.
            </p>
          </div>

          <!-- ملخص المبيعات -->
          <div v-else class="grid grid-cols-2 gap-4">
            <div class="bg-blue-50 p-4 rounded-lg">
              <h4 class="font-semibold text-blue-800">إجمالي المبيعات</h4>
              <p class="text-2xl font-bold text-blue-600">{{ closedShift.total_sales }} جنيه</p>
            </div>
            <div class="bg-green-50 p-4 rounded-lg">
              <h4 class="font-semibold text-green-800">المبلغ المتوقع</h4>
              <p class="text-2xl font-bold text-green-600">{{ closedShift.expected_amount }} جنيه</p>
            </div>
          </div>

          <!-- إدخال المبلغ النقدي -->
          <div class="bg-yellow-50 p-4 rounded-lg">
            <label class="block text-sm font-medium text-yellow-800 mb-2">المبلغ النقدي الموجود في الصندوق</label>
            <input 
              v-model.number="cashAmount" 
              type="number" 
              step="0.01"
              class="w-full p-3 border border-yellow-300 rounded-lg focus:ring-2 focus:ring-yellow-500 focus:border-yellow-500"
              placeholder="أدخل المبلغ النقدي"
            />
            <div v-if="!salesHidden && cashAmount > 0" class="mt-2">
              <p class="text-sm">
                <span class="font-semibold">الفرق:</span> 
                <span :class="getDifferenceClass()">{{ getDifference() }} جنيه</span>
              </p>
            </div>
          </div>

          <!-- ملاحظات -->
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">ملاحظات (اختياري)</label>
            <textarea 
              v-model="shiftNotes" 
              rows="3"
              class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
              placeholder="أضف أي ملاحظات هنا..."
            ></textarea>
          </div>

          <!-- تفاصيل المبيعات -->
          <div v-if="!salesHidden && salesDetails.length > 0">
            <h4 class="font-semibold text-gray-800 mb-2">تفاصيل المبيعات</h4>
            <div class="max-h-60 overflow-y-auto border border-gray-200 rounded-lg">
              <div v-for="order in salesDetails" :key="order.id" class="p-3 border-b border-gray-100">
                <div class="flex justify-between items-center">
                  <span class="font-medium">طلب #{{ order.id }}</span>
                  <span class="text-green-600 font-bold">{{ order.total }} جنيه</span>
                </div>
                <div class="text-sm text-gray-600 mt-1">
                  {{ new Date(order.created_at).toLocaleString('ar-EG') }}
                </div>
              </div>
            </div>
          </div>

          <!-- أزرار التحكم -->
          <div class="flex gap-3 pt-4">
            <button 
              @click="handOverShift"
              :disabled="!cashAmount || isHandingOver"
              class="flex-1 bg-green-600 hover:bg-green-700 text-white font-bold py-3 rounded-lg transition disabled:bg-gray-400"
            >
              {{ isHandingOver ? 'جاري التسليم...' : 'تم التسليم' }}
            </button>
            <button 
              @click="showSalesModal = false"
              class="flex-1 bg-gray-500 hover:bg-gray-600 text-white font-bold py-3 rounded-lg transition"
            >
              إغلاق
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- نافذة المرتجع -->
    <div
      v-if="showRefundModal"
      class="fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4"
      @click.self="closeRefundModal"
    >
      <div class="bg-white rounded-xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col" dir="rtl">
        <div class="p-5 border-b border-gray-200 flex items-center justify-between">
          <h3 class="text-lg font-bold text-gray-800">↩️ مرتجع فاتورة</h3>
          <button type="button" class="text-gray-500 hover:text-gray-700 text-2xl leading-none" @click="closeRefundModal">×</button>
        </div>

        <div class="p-5 overflow-y-auto flex-1 space-y-5">
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">ابحث برقم الفاتورة</label>
            <div class="flex flex-col sm:flex-row gap-2">
              <div class="relative flex-1">
                <input
                  v-model="refundSearchQuery"
                  type="text"
                  class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-amber-500 focus:border-amber-500"
                  placeholder="رقم كامل أو جزء (مثل 260104-042 أو 042)"
                />
                <span
                  v-if="refundLoading"
                  class="absolute left-3 top-1/2 -translate-y-1/2 text-xs text-amber-600 pointer-events-none"
                >
                  جاري البحث...
                </span>
              </div>
            </div>
          </div>

          <div v-if="refundSearchResults.length > 0">
            <h4 class="text-sm font-semibold text-gray-700 mb-2">
              نتائج البحث ({{ refundSearchResults.length }})
            </h4>
            <div class="space-y-2 max-h-52 overflow-y-auto">
              <button
                v-for="order in refundSearchResults"
                :key="'search-' + order.id"
                type="button"
                class="w-full text-right p-3 rounded-lg border transition flex justify-between items-center gap-3"
                :class="selectedRefundOrder?.id === order.id ? 'border-amber-500 bg-amber-50' : 'border-gray-200 hover:bg-gray-50'"
                @click="selectRefundOrder(order)"
              >
                <div>
                  <div class="font-semibold text-gray-800">#{{ order.invoice_number || order.id }}</div>
                  <div class="text-xs text-gray-500">{{ formatRefundDate(order.created_at) }}</div>
                </div>
                <div class="text-left">
                  <div class="font-bold text-green-700">{{ order.total }} جنيه</div>
                  <span v-if="order.is_refunded" class="text-xs text-red-600">مرتجع</span>
                  <span v-else-if="!order.can_refund" class="text-xs text-gray-500">غير قابل للإرجاع</span>
                </div>
              </button>
            </div>
          </div>

          <div>
            <h4 class="text-sm font-semibold text-gray-700 mb-2">فواتير اليوم (الأحدث)</h4>
            <div v-if="refundRecentLoading" class="text-sm text-gray-500 py-4 text-center">جاري التحميل...</div>
            <div v-else-if="refundRecentOrders.length === 0" class="text-sm text-gray-500 py-4 text-center">لا توجد فواتير قابلة للإرجاع اليوم.</div>
            <div v-else class="space-y-2 max-h-44 overflow-y-auto">
              <button
                v-for="order in refundRecentOrders"
                :key="order.id"
                type="button"
                class="w-full text-right p-3 rounded-lg border transition flex justify-between items-center gap-3"
                :class="selectedRefundOrder?.id === order.id ? 'border-amber-500 bg-amber-50' : 'border-gray-200 hover:bg-gray-50'"
                @click="selectRefundOrder(order)"
              >
                <div>
                  <div class="font-semibold text-gray-800">#{{ order.invoice_number || order.id }}</div>
                  <div class="text-xs text-gray-500">{{ formatRefundDate(order.created_at) }}</div>
                </div>
                <div class="text-left">
                  <div class="font-bold text-green-700">{{ order.total }} جنيه</div>
                  <span v-if="order.is_refunded" class="text-xs text-red-600">مرتجع</span>
                </div>
              </button>
            </div>
          </div>

          <div v-if="refundError" class="rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm">
            {{ refundError }}
          </div>

          <div v-if="selectedRefundOrder" class="rounded-xl border border-gray-200 overflow-hidden">
            <div class="bg-gray-50 px-4 py-3 flex flex-wrap justify-between gap-2 items-center">
              <div>
                <div class="font-bold text-gray-800">فاتورة #{{ selectedRefundOrder.invoice_number || selectedRefundOrder.id }}</div>
                <div class="text-xs text-gray-500">{{ formatRefundDate(selectedRefundOrder.created_at) }}</div>
              </div>
              <div class="font-bold text-lg text-green-700">{{ selectedRefundOrder.total }} جنيه</div>
            </div>

            <div class="overflow-x-auto">
              <table class="w-full text-sm">
                <thead class="bg-gray-100">
                  <tr>
                    <th class="p-2 text-right">المنتج</th>
                    <th class="p-2 text-center">الكمية</th>
                    <th class="p-2 text-center">السعر</th>
                    <th class="p-2 text-center">الإجمالي</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(item, idx) in selectedRefundOrder.items" :key="idx" class="border-t">
                    <td class="p-2">
                      {{ item.product_name }}
                      <span v-if="item.from_fridge" class="text-cyan-600 text-xs"> (تلاجة)</span>
                      <span v-if="item.unit_code" class="block text-[10px] font-mono text-gray-500">{{ item.unit_code }}{{ item.coded_at ? ' · ' + item.coded_at : '' }}</span>
                    </td>
                    <td class="p-2 text-center">{{ item.quantity }}</td>
                    <td class="p-2 text-center">{{ item.price }}</td>
                    <td class="p-2 text-center">{{ item.line_total }}</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div v-if="selectedRefundOrder.is_refunded" class="p-4 bg-red-50 text-red-700 text-sm text-center font-medium">
              تم إرجاع هذه الفاتورة مسبقاً
            </div>
          </div>
        </div>

        <div class="p-5 border-t border-gray-200 flex gap-3">
          <button
            type="button"
            class="flex-1 bg-red-600 hover:bg-red-700 text-white font-bold py-3 rounded-lg transition disabled:bg-gray-400"
            :disabled="refundLoading || !selectedRefundOrder || !selectedRefundOrder.can_refund"
            @click="confirmRefund"
          >
            {{ refundLoading ? 'جاري الإرجاع...' : 'تأكيد المرتجع وإعادة المخزون' }}
          </button>
          <button
            type="button"
            class="flex-1 bg-gray-500 hover:bg-gray-600 text-white font-bold py-3 rounded-lg transition"
            @click="closeRefundModal"
          >
            إلغاء
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { applyOffersToCart } from '@/utils/offerMatching';

export default {
  props: {
    products: Array,
    categories: Array,
    fridgeProducts: { type: Array, default: () => [] },
    fridgeSectionEnabled: { type: Boolean, default: false },
    fridgeBarcodeSaleEnabled: { type: Boolean, default: false },
    fridgeExpiryWaste: {
      type: Object,
      default: () => ({ enabled: false, remaining_count: 0, groups: [] }),
    },
    offers: { type: Array, default: () => [] },
  },
  data() {
    return {
      searchQuery: '',
      selectedCategoryId: null,
      showFridgeView: false,
      selectedFridgeCategoryId: null,
      fridgeUnitScanCode: '',
      fridgeUnitShortCode: '',
      fridgeUnitScanLoading: false,
      fridgeUnitScanError: '',
      fridgeUnitScanTimer: null,
      showFifoWarningModal: false,
      fifoWarning: null,
      expiryWasteState: {
        enabled: false,
        remaining_count: 0,
        groups: [],
      },
      showExpiryWasteModal: false,
      expiryWasteScanCode: '',
      expiryWasteShortCode: '',
      expiryWasteLoading: false,
      expiryWasteError: '',
      expiryWasteSuccess: '',
      expiryWasteScanTimer: null,
      rawCart: [],
      orderId: null,
      iframeVisible: false,
      liveProducts: [],
      liveFridgeProducts: [],
      isCheckoutLoading: false,
      pendingClientRequestId: null,
      sizeTranslations: {
        small: 'صغير',
        medium: 'وسط',
        large: 'كبير',
        extra_large: 'كان كبير',
      },
      // متغيرات إدارة الورديات
      currentShift: null,
      showShiftModal: false,
      showCloseShiftModal: false,
      showSalesModal: false,
      showFridgeAvailableModal: false,
      fridgePromptProduct: null,
      fridgePromptEntry: null,
      showAddonModal: false,
      addonModalParent: null,
      addonModalParentSize: null,
      addonModalParentPrice: 0,
      addonModalQuantity: 1,
      addonModalFromFridge: false,
      addonModalGroups: [],
      addonSelections: {}, // groupId -> [productId, ...]
      newShiftType: 'morning',
      isStartingShift: false,

      isClosingShift: false,
      isHandingOver: false,
      closedShift: null,
      cashAmount: 0,
      shiftNotes: '',
      salesDetails: [],
      salesHidden: false,
      salesHiddenReason: null,
      closingPhotoSubmitUrl: null,
      showRefundModal: false,
      refundSearchQuery: '',
      refundRecentOrders: [],
      refundSearchResults: [],
      selectedRefundOrder: null,
      refundLoading: false,
      refundRecentLoading: false,
      refundError: '',
      refundSearchDebounceTimer: null,
      staffNotes: '',
    };
  },
  computed: {
    usesDualPrinters() {
      return this.$page.props.branchContext?.printerSettings?.mode === 'dual';
    },
    filteredProducts() {
      return this.liveProducts
        .filter(p => this.selectedCategoryId === null || p.category_id === this.selectedCategoryId)
        .filter(p => p.name.toLowerCase().includes(this.searchQuery.toLowerCase()));
    },
    filteredFridgeProducts() {
      const q = (this.searchQuery || '').toLowerCase();
      return (this.liveFridgeProducts || [])
        .filter((p) => {
          if (this.selectedFridgeCategoryId === null || this.selectedFridgeCategoryId === '') {
            return true;
          }
          return Number(p.category_id) === Number(this.selectedFridgeCategoryId);
        })
        .filter((p) => !q || (p.name || '').toLowerCase().includes(q));
    },
    fridgeCategories() {
      const ids = new Set(
        (this.liveFridgeProducts || [])
          .map((p) => p.category_id)
          .filter((id) => id != null && id !== '')
          .map((id) => Number(id))
      );
      return (this.categories || []).filter((cat) => ids.has(Number(cat.id)));
    },
    displayProducts() {
      return this.showFridgeView ? this.filteredFridgeProducts : this.filteredProducts;
    },
    cartProcessing() {
      // الإضافات الإجبارية فقط تُستبعد من العروض — المنتج الأب يبقى مؤهلًا للعرض
      const eligible = this.rawCart.filter((i) => i.type !== 'offer' && !i.is_required_addon);
      const addonLines = this.rawCart.filter((i) => !!i.is_required_addon);
      const { applied, remaining } = applyOffersToCart(this.offers, eligible);
      return { applied, remaining: [...remaining, ...addonLines] };
    },
    cart() {
      const { applied, remaining } = this.cartProcessing;
      return [...applied, ...remaining];
    },
    addonSelectionsReady() {
      if (!this.addonModalGroups.length) return false;
      return this.addonModalGroups.every(
        (g) => this.addonSelectionCount(g.id) === Number(g.required_count)
      );
    },
    totalAmount() {
      return this.cart.reduce((total, item) => total + item.price * item.quantity, 0).toFixed(2);
    },
    totalSavings() {
      return this.cartProcessing.applied.reduce((sum, item) => sum + (item.savings || 0) * item.quantity, 0);
    },
    fridgePromptLabel() {
      const p = this.fridgePromptProduct;
      if (!p) return '';
      let label = p.name;
      const size = this.getProductSizeForCart(p);
      if (size) {
        label += ` (${this.translateSize(size)})`;
      }
      return label;
    },
  },
  methods: {
    initializeProducts() {
        this.liveProducts = this.products.map(p => ({
            ...p,
            selectedVariantIndex: (p.size_variants && p.size_variants.length > 0) ? 0 : -1, 
            quantityToAdd: 1,
        }));
    },
    initializeFridgeProducts() {
      const previous = Object.fromEntries(
        (this.liveFridgeProducts || []).map((p) => [p.product_id, p])
      );
      const grouped = {};
      const sizeOrder = ['small', 'medium', 'large', 'extra_large'];

      for (const entry of this.fridgeProducts || []) {
        const productId = entry.product_id;
        if (!grouped[productId]) {
          grouped[productId] = {
            id: productId,
            product_id: productId,
            category_id: entry.category_id,
            name: entry.name,
            image: entry.image,
            from_fridge: true,
            cartKey: `fridge-${productId}`,
            size_variants: [],
            price: null,
            fridge_quantity: 0,
            size: null,
            quantityToAdd: previous[productId]?.quantityToAdd || 1,
            selectedVariantIndex: previous[productId]?.selectedVariantIndex ?? 0,
          };
        }

        if (entry.size) {
          grouped[productId].size_variants.push({
            size: entry.size,
            price: entry.price,
            fridge_quantity: entry.fridge_quantity,
            config_id: entry.config_id,
            require_unit_barcode: !!entry.require_unit_barcode,
          });
        } else {
          grouped[productId].price = entry.price;
          grouped[productId].fridge_quantity = entry.fridge_quantity;
          grouped[productId].config_id = entry.config_id;
          grouped[productId].size = null;
          grouped[productId].require_unit_barcode = !!entry.require_unit_barcode;
        }
      }

      this.liveFridgeProducts = Object.values(grouped).map((product) => {
        if (product.size_variants.length > 1) {
          product.size_variants.sort((a, b) => {
            const ai = sizeOrder.indexOf(a.size);
            const bi = sizeOrder.indexOf(b.size);
            if (ai === -1 && bi === -1) return String(a.size).localeCompare(String(b.size));
            if (ai === -1) return 1;
            if (bi === -1) return -1;
            return ai - bi;
          });
        }

        if (product.size_variants.length === 0) {
          product.selectedVariantIndex = -1;
        } else if (
          product.selectedVariantIndex == null
          || product.selectedVariantIndex < 0
          || product.selectedVariantIndex >= product.size_variants.length
        ) {
          const withStock = product.size_variants.findIndex((v) => parseFloat(v.fridge_quantity) > 0);
          product.selectedVariantIndex = withStock >= 0 ? withStock : 0;
        }

        return product;
      });
    },
    hasVariants(product) {
        return product.size_variants && product.size_variants.length > 0;
    },
    getSelectedFridgeVariant(product) {
      if (!product?.from_fridge || !this.hasVariants(product)) {
        return null;
      }
      const idx = Number(product.selectedVariantIndex);
      if (idx < 0) return null;
      return product.size_variants[idx] || null;
    },
    getFridgeQuantity(product) {
      const variant = this.getSelectedFridgeVariant(product);
      if (variant) {
        return parseFloat(variant.fridge_quantity) || 0;
      }
      return parseFloat(product.fridge_quantity) || 0;
    },
    isFridgeOutOfStock(product) {
      return this.getFridgeQuantity(product) <= 0;
    },
    getProductPrice(product) {
        if (product.from_fridge) {
            const variant = this.getSelectedFridgeVariant(product);
            if (variant) {
              return `${variant.price} جنيه`;
            }
            return `${product.price} جنيه`;
        }
        if (this.hasVariants(product) && Number(product.selectedVariantIndex) !== -1) {
            return `${product.size_variants[Number(product.selectedVariantIndex)].price} جنيه`;
        }
        if (product.price) {
            return `${product.price} جنيه`;
        }
        return 'غير مسعر';
    },
    translateSize(size) {
        return this.sizeTranslations[size] || size;
    },
    selectCategory(id) {
      this.showFridgeView = false;
      this.selectedCategoryId = id;
    },
    selectFridgeView() {
      this.showFridgeView = true;
      this.selectedCategoryId = null;
      this.selectedFridgeCategoryId = null;
    },
    selectFridgeCategory(categoryId) {
      this.selectedFridgeCategoryId = categoryId;
    },
    getProductSizeForCart(product) {
      if (this.hasVariants(product) && Number(product.selectedVariantIndex) >= 0) {
        return product.size_variants[Number(product.selectedVariantIndex)]?.size ?? null;
      }
      return null;
    },
    findFridgeStockForProduct(product) {
      if (!this.fridgeProducts?.length) {
        return null;
      }
      const productId = product.id;
      const size = this.getProductSizeForCart(product) ?? '';
      return this.fridgeProducts.find((fp) => {
        if (fp.product_id !== productId) {
          return false;
        }
        const fpSize = fp.size ?? '';
        return fpSize === size;
      }) || null;
    },
    findProductCategoryId(productId) {
      const fromLive = this.liveProducts.find((p) => p.id === productId);
      if (fromLive?.category_id) {
        return fromLive.category_id;
      }
      const fromFridge = (this.fridgeProducts || []).find((fp) => fp.product_id === productId);
      return fromFridge?.category_id ?? null;
    },
    closeFridgeAvailableModal() {
      this.showFridgeAvailableModal = false;
      this.fridgePromptProduct = null;
      this.fridgePromptEntry = null;
    },
    goToFridgeFromPrompt() {
      this.closeFridgeAvailableModal();
      this.selectFridgeView();
    },
    skipFridgePromptAndAdd() {
      const product = this.fridgePromptProduct;
      this.closeFridgeAvailableModal();
      if (product) {
        this.addToCartDirect(product);
      }
    },
    findFridgeConfigEntry(productId, size) {
      const sizeKey = size == null ? '' : String(size);
      return (this.fridgeProducts || []).find((fp) => {
        if (Number(fp.product_id) !== Number(productId)) return false;
        const fpSize = fp.size == null || fp.size === '' ? '' : String(fp.size);
        return fpSize === sizeKey;
      }) || null;
    },
    fridgeProductRequiresBarcode(product) {
      if (!this.fridgeBarcodeSaleEnabled || !product?.from_fridge) return false;
      const variant = this.getSelectedFridgeVariant(product);
      const size = variant ? (variant.size ?? null) : (product.size ?? null);
      if (variant && typeof variant.require_unit_barcode === 'boolean') {
        return variant.require_unit_barcode;
      }
      if (typeof product.require_unit_barcode === 'boolean') {
        return product.require_unit_barcode;
      }
      const entry = this.findFridgeConfigEntry(product.product_id || product.id, size);
      if (entry && typeof entry.require_unit_barcode === 'boolean') {
        return entry.require_unit_barcode;
      }
      // الخاصية مفعّلة ولم يُستثنَ المنتج صراحةً → إلزام المسح
      return true;
    },
    cartLineRequiresUnitBarcode(item) {
      if (!this.fridgeBarcodeSaleEnabled || !item?.from_fridge || item.type === 'offer') return false;
      if (item.fridge_unit_barcode_id) return false;
      const entry = this.findFridgeConfigEntry(item.product_id, item.size);
      if (entry && typeof entry.require_unit_barcode === 'boolean') {
        return entry.require_unit_barcode;
      }
      return true;
    },
    focusFridgeUnitScan(message = '', source = 'barcode') {
      if (message) this.fridgeUnitScanError = message;
      this.$nextTick(() => {
        const el = source === 'short'
          ? this.$refs.fridgeUnitShortInput
          : this.$refs.fridgeUnitScanInput;
        if (el) {
          el.focus();
          el.select?.();
        }
      });
    },
    clearFridgeUnitScanTimer() {
      if (this.fridgeUnitScanTimer) {
        clearTimeout(this.fridgeUnitScanTimer);
        this.fridgeUnitScanTimer = null;
      }
    },
    onFridgeUnitScanInput() {
      this.clearFridgeUnitScanTimer();
      const code = String(this.fridgeUnitScanCode || '').trim().toUpperCase();
      // الماسح يكتب بسرعة ثم يتوقف — بعد توقف قصير نضيف تلقائياً
      const looksComplete = /^FU[A-Z0-9]{8,}$/i.test(code) || code.length >= 10;
      if (!looksComplete) return;
      this.fridgeUnitScanTimer = setTimeout(() => {
        this.submitFridgeUnitScan();
      }, 120);
    },
    onFridgeUnitShortInput() {
      this.fridgeUnitShortCode = String(this.fridgeUnitShortCode || '').replace(/\D/g, '').slice(0, 4);
      if (this.fridgeUnitShortCode.length === 4) {
        this.submitFridgeUnitShortCode();
      }
    },
    submitFridgeUnitShortCode() {
      const code = String(this.fridgeUnitShortCode || '').replace(/\D/g, '').slice(0, 4);
      if (code.length !== 4) return;
      this.fridgeUnitShortCode = '';
      this.submitFridgeUnitScanWithCode(code, 'short');
    },
    async submitFridgeUnitScan() {
      this.clearFridgeUnitScanTimer();
      const code = String(this.fridgeUnitScanCode || '').trim();
      if (!code) return;
      this.fridgeUnitScanCode = '';
      await this.submitFridgeUnitScanWithCode(code, 'barcode');
    },
    async submitFridgeUnitScanWithCode(code, source = 'barcode') {
      if (!this.fridgeBarcodeSaleEnabled || this.fridgeUnitScanLoading) return;
      const scanCode = String(code || '').trim();
      if (!scanCode) return;
      this.fridgeUnitScanLoading = true;
      this.fridgeUnitScanError = '';
      try {
        const res = await axios.post(route('cashier.scan-fridge-unit'), { unit_code: scanCode });
        const unit = res.data?.unit;
        if (!unit) {
          throw new Error('empty');
        }
        const already = this.rawCart.some(
          (i) => Number(i.fridge_unit_barcode_id) === Number(unit.fridge_unit_barcode_id)
        );
        if (already) {
          this.fridgeUnitScanError = 'هذا الكود موجود بالفعل في السلة.';
          this.focusFridgeUnitScan(this.fridgeUnitScanError, source);
          return;
        }
        this.rawCart.push({
          cartItemId: `fridge-unit-${unit.fridge_unit_barcode_id}`,
          product_id: unit.product_id,
          category_id: unit.category_id,
          name: unit.name,
          size: unit.size || null,
          price: parseFloat(unit.price) || 0,
          quantity: 1,
          from_fridge: true,
          fridge_unit_barcode_id: unit.fridge_unit_barcode_id,
          unit_code: unit.unit_code,
          short_code: unit.short_code || null,
          coded_at: unit.coded_at,
        });
        this.fridgeUnitScanError = '';
        if (res.data?.fifo_warning) {
          this.fifoWarning = res.data.fifo_warning;
          this.showFifoWarningModal = true;
        } else {
          this.focusFridgeUnitScan(null, source);
        }
      } catch (err) {
        this.fridgeUnitScanError = err?.response?.data?.message || 'تعذر قراءة كود الوحدة.';
        this.focusFridgeUnitScan(this.fridgeUnitScanError, source);
      } finally {
        this.fridgeUnitScanLoading = false;
      }
    },
    closeFifoWarningModal() {
      this.showFifoWarningModal = false;
      this.fifoWarning = null;
      this.focusFridgeUnitScan();
    },
    addFridgeToCart(product) {
      if (this.fridgeProductRequiresBarcode(product)) {
        this.selectFridgeView();
        this.focusFridgeUnitScan('هذا المنتج يُباع بمسح باركود الوحدة فقط.');
        return;
      }
      const quantity = product.quantityToAdd || 1;
      const variant = this.getSelectedFridgeVariant(product);
      const size = variant ? (variant.size ?? null) : (product.size ?? null);
      const price = variant
        ? (parseFloat(variant.price) || 0)
        : (parseFloat(product.price) || 0);
      const catalog = this.liveProducts.find((p) => Number(p.id) === Number(product.product_id));
      const groups = this.applicableAddonGroups(catalog, size);
      if (groups.length) {
        this.openAddonModal({
          product: {
            id: product.product_id,
            name: product.name,
            category_id: product.category_id ?? this.findProductCategoryId(product.product_id),
          },
          size,
          price,
          quantity,
          fromFridge: true,
          groups,
        });
        product.quantityToAdd = 1;
        return;
      }
      this.pushCartLine({
        product_id: product.product_id,
        category_id: product.category_id ?? this.findProductCategoryId(product.product_id),
        name: product.name,
        size,
        price,
        quantity,
        from_fridge: true,
      });
      product.quantityToAdd = 1;
    },
    selectVariant(product, variantIndex) {
        product.selectedVariantIndex = variantIndex;
    },
    applicableAddonGroups(product, size) {
      if (!product) return [];
      const groups = product.required_addon_groups || [];
      return groups.filter((g) => {
        if (!g.options?.length) return false;
        if (!g.size) return true;
        return String(g.size) === String(size || '');
      });
    },
    openAddonModal({ product, size, price, quantity, fromFridge, groups }) {
      this.addonModalParent = product;
      this.addonModalParentSize = size || null;
      this.addonModalParentPrice = price;
      this.addonModalQuantity = quantity;
      this.addonModalFromFridge = !!fromFridge;
      this.addonModalGroups = groups;
      const selections = {};
      groups.forEach((g) => { selections[g.id] = []; });
      this.addonSelections = selections;
      this.showAddonModal = true;
    },
    cancelAddonModal() {
      this.showAddonModal = false;
      this.addonModalParent = null;
      this.addonModalGroups = [];
      this.addonSelections = {};
    },
    addonSelectionCount(groupId) {
      return (this.addonSelections[groupId] || []).length;
    },
    isAddonSelected(groupId, productId) {
      return (this.addonSelections[groupId] || []).includes(Number(productId));
    },
    addonOptionPrice(opt) {
      // السعر الإضافي فقط — 0 يعني مشمول في سعر المنتج الأساسي
      return parseFloat(opt.extra_price) || 0;
    },
    toggleAddonSelection(group, opt) {
      const id = Number(opt.addon_product_id);
      const current = [...(this.addonSelections[group.id] || [])];
      const idx = current.indexOf(id);
      if (idx >= 0) {
        current.splice(idx, 1);
      } else {
        if (current.length >= Number(group.required_count)) {
          // استبدال آخر اختيار لو وصل للحد
          current.pop();
        }
        current.push(id);
      }
      this.addonSelections = { ...this.addonSelections, [group.id]: current };
    },
    confirmAddonModal() {
      if (!this.addonSelectionsReady || !this.addonModalParent) return;
      const bundleKey = 'addon-' + this.createClientRequestId().slice(0, 20);
      const parentQty = this.addonModalQuantity;
      const parent = this.addonModalParent;

      this.rawCart.push({
        cartItemId: `${bundleKey}-parent`,
        product_id: parent.id,
        category_id: parent.category_id,
        name: parent.name,
        size: this.addonModalParentSize,
        price: this.addonModalParentPrice,
        quantity: parentQty,
        from_fridge: this.addonModalFromFridge,
        required_addon_bundle_key: bundleKey,
        is_required_addon: false,
      });

      for (const group of this.addonModalGroups) {
        const selectedIds = this.addonSelections[group.id] || [];
        for (const productId of selectedIds) {
          const opt = group.options.find((o) => Number(o.addon_product_id) === Number(productId));
          if (!opt) continue;
          const size = opt.default_size || null;
          const price = this.addonOptionPrice(opt);
          this.rawCart.push({
            cartItemId: `${bundleKey}-addon-${group.id}-${productId}`,
            product_id: opt.addon_product_id,
            category_id: opt.category_id,
            name: opt.name,
            size,
            price,
            quantity: parentQty, // لكل وحدة من المنتج الرئيسي
            from_fridge: false,
            required_addon_bundle_key: bundleKey,
            required_addon_group_id: group.id,
            is_required_addon: true,
          });
        }
      }

      this.cancelAddonModal();
    },
    pushCartLine({ product_id, category_id, name, size, price, quantity, from_fridge, fridge_unit_barcode_id }) {
      if (from_fridge && this.fridgeBarcodeSaleEnabled && !fridge_unit_barcode_id) {
        const entry = this.findFridgeConfigEntry(product_id, size);
        const requires = entry ? entry.require_unit_barcode !== false : true;
        if (requires) {
          this.selectFridgeView();
          this.focusFridgeUnitScan('هذا المنتج يُباع بمسح باركود الوحدة فقط.');
          return;
        }
      }
      const cartItemId = fridge_unit_barcode_id
        ? `fridge-unit-${fridge_unit_barcode_id}`
        : (from_fridge
          ? `fridge-${product_id}-${size || ''}`
          : (size ? `${product_id}-${size}` : `${product_id}`));
      const found = this.rawCart.find(
        (item) => item.cartItemId === cartItemId && !item.required_addon_bundle_key
      );
      if (found) {
        found.quantity += quantity;
        return;
      }
      this.rawCart.push({
        cartItemId,
        product_id,
        category_id,
        name,
        size: size || null,
        price,
        quantity,
        from_fridge: !!from_fridge,
        fridge_unit_barcode_id: fridge_unit_barcode_id || null,
      });
    },
    addToCart(product) {
        if (!this.showFridgeView) {
            const fridgeEntry = this.findFridgeStockForProduct(product);
            if (fridgeEntry && parseFloat(fridgeEntry.fridge_quantity) > 0) {
                this.fridgePromptProduct = product;
                this.fridgePromptEntry = fridgeEntry;
                this.showFridgeAvailableModal = true;
                return;
            }
        }
        this.addToCartDirect(product);
    },
    addToCartDirect(product) {
        const quantity = product.quantityToAdd || 1;
        let size = null;
        let price = parseFloat(product.price) || 0;

        if (this.hasVariants(product)) {
            const variant = product.size_variants[Number(product.selectedVariantIndex)];
            if (!variant) return;
            size = variant.size;
            price = parseFloat(variant.price) || 0;
        }

        const groups = this.applicableAddonGroups(product, size);
        if (groups.length) {
          this.openAddonModal({
            product: { id: product.id, name: product.name, category_id: product.category_id },
            size,
            price,
            quantity,
            fromFridge: false,
            groups,
          });
          product.quantityToAdd = 1;
          return;
        }

        this.pushCartLine({
          product_id: product.id,
          category_id: product.category_id,
          name: product.name,
          size,
          price,
          quantity,
          from_fridge: false,
        });
        product.quantityToAdd = 1;
    },
    removeFromCart(index) {
      const item = this.cart[index];
      if (!item) return;
      if (item.type === 'offer') {
        this.removeOfferComponentsFromRawCart(item.components || []);
        return;
      }
      if (item.required_addon_bundle_key) {
        const key = item.required_addon_bundle_key;
        this.rawCart = this.rawCart.filter((r) => r.required_addon_bundle_key !== key);
        return;
      }
      this.rawCart = this.rawCart.filter((r) => r.cartItemId !== item.cartItemId);
    },
    removeOfferComponentsFromRawCart(components) {
      const remaining = components.map((c) => ({
        product_id: Number(c.product_id),
        size: c.size || null,
        from_fridge: !!c.from_fridge,
        fridge_unit_barcode_id: c.fridge_unit_barcode_id || null,
        quantity: Number(c.quantity) || 0,
      }));

      this.rawCart = this.rawCart
        .map((raw) => {
          // لا تلمس بنود الإضافة الإجبارية نفسها؛ الأب يدخل في إزالة مكوّنات العرض
          if (raw.type === 'offer' || raw.is_required_addon) return raw;
          const match = remaining.find((c) => {
            if (c.quantity <= 0) return false;
            if (c.fridge_unit_barcode_id || raw.fridge_unit_barcode_id) {
              return Number(c.fridge_unit_barcode_id) === Number(raw.fridge_unit_barcode_id);
            }
            return Number(c.product_id) === Number(raw.product_id)
              && (c.size || null) === (raw.size || null)
              && !!c.from_fridge === !!raw.from_fridge;
          });
          if (!match) return raw;
          const take = Math.min(Number(raw.quantity) || 0, match.quantity);
          match.quantity -= take;
          const nextQty = (Number(raw.quantity) || 0) - take;
          if (nextQty <= 0) return null;
          return { ...raw, quantity: nextQty };
        })
        .filter(Boolean);

      // لو اتشال الأب بالكامل من العرض، شيل إضافاته اليتيمة
      const parentBundleKeys = new Set(
        this.rawCart
          .filter((r) => r.required_addon_bundle_key && !r.is_required_addon)
          .map((r) => r.required_addon_bundle_key)
      );
      this.rawCart = this.rawCart.filter((r) => {
        if (!r.is_required_addon || !r.required_addon_bundle_key) return true;
        return parentBundleKeys.has(r.required_addon_bundle_key);
      });
    },
    updateQuantity(index, change) {
      const item = this.cart[index];
      if (!item || item.type === 'offer') return;
      if (item.fridge_unit_barcode_id) return;
      // للحزم ذات الإضافات: غيّر كمية الأب وكل إضافاته معاً
      if (item.required_addon_bundle_key) {
        const key = item.required_addon_bundle_key;
        const parent = this.rawCart.find((r) => r.required_addon_bundle_key === key && !r.is_required_addon);
        if (!parent) return;
        const next = parent.quantity + change;
        if (next <= 0) {
          this.rawCart = this.rawCart.filter((r) => r.required_addon_bundle_key !== key);
          return;
        }
        this.rawCart.forEach((r) => {
          if (r.required_addon_bundle_key === key) r.quantity = next;
        });
        return;
      }
      const raw = this.rawCart.find((r) => r.cartItemId === item.cartItemId);
      if (!raw) return;
      raw.quantity += change;
      if (raw.quantity <= 0) {
        this.rawCart = this.rawCart.filter((r) => r.cartItemId !== item.cartItemId);
      }
    },
    clearCart() {
      this.rawCart = [];
      this.staffNotes = '';
      this.pendingClientRequestId = null;
    },
    createClientRequestId() {
      if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID().replace(/-/g, '');
      }
      return 'req_' + Date.now() + '_' + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2);
    },
    async checkout() {
      // منع الضغط المتكرر أثناء انتظار الرد
      if (this.isCheckoutLoading) {
        console.log('طلب معلق قيد المعالجة...');
        return;
      }

      if (!this.cart.length) {
        return;
      }

      const missingScan = this.rawCart.filter((item) => this.cartLineRequiresUnitBarcode(item));
      if (missingScan.length) {
        const names = missingScan.map((i) => i.name).filter(Boolean).join('، ');
        this.selectFridgeView();
        this.focusFridgeUnitScan(
          `لا يمكن إصدار الفاتورة: «${names}» يتطلب مسح باركود الوحدة. احذف السطر من السلة وامسح كود FU.`
        );
        alert(`منتجات التلاجة التالية تتطلب مسح باركود الوحدة قبل البيع:\n${names}\n\nاحذفها من السلة وامسح كود الوحدة (FU…).`);
        return;
      }

      // عروض تلقائية: تأكد أن مكوّنات التلاجة احتفظت بباركود الوحدة بعد التجميع
      if (this.fridgeBarcodeSaleEnabled) {
        const offerMissing = [];
        for (const item of this.cart) {
          if (item.type !== 'offer') continue;
          for (const component of item.components || []) {
            if (!component.from_fridge || component.fridge_unit_barcode_id) continue;
            const entry = this.findFridgeConfigEntry(component.product_id, component.size);
            const requires = entry ? entry.require_unit_barcode !== false : true;
            if (requires) {
              offerMissing.push(component.product_name || 'منتج ثلاجة');
            }
          }
        }
        if (offerMissing.length) {
          const names = offerMissing.join('، ');
          this.selectFridgeView();
          this.focusFridgeUnitScan(
            `العرض يفتقد باركود الوحدة لـ «${names}». امسح السلة وامسح أكواد FU من جديد.`
          );
          alert(
            `تعذر إصدار الفاتورة لأن العرض لم يحتفظ بباركود وحدات التلاجة:\n${names}\n\nامسح السلة، حدّث الصفحة (Ctrl+Shift+R)، ثم امسح أكواد FU مرة أخرى.`
          );
          return;
        }
      }

      this.isCheckoutLoading = true;

      // معرف ثابت لنفس محاولة البيع — لا يتغير عند إعادة المحاولة بعد ضعف الشبكة
      if (!this.pendingClientRequestId) {
        this.pendingClientRequestId = this.createClientRequestId();
      }
      const clientRequestId = this.pendingClientRequestId;

      const checkoutData = {
        client_request_id: clientRequestId,
        items: this.cart.flatMap((item) => {
          if (item.type === 'offer') {
            return [{
              offer_id: item.offer_id,
              product_id: item.components[0].product_id,
              product_name: item.name,
              quantity: parseInt(item.quantity) || 1,
              price: parseFloat(item.price) || 0,
              size: null,
              from_fridge: false,
              components: item.components,
            }];
          }
          return [{
            product_id: item.product_id,
            product_name: item.name,
            quantity: parseInt(item.quantity) || 0,
            price: parseFloat(item.price) || 0,
            size: item.size,
            from_fridge: !!item.from_fridge,
            fridge_unit_barcode_id: item.fridge_unit_barcode_id || null,
            is_required_addon: !!item.is_required_addon,
            required_addon_bundle_key: item.required_addon_bundle_key || null,
            required_addon_group_id: item.required_addon_group_id || null,
          }];
        }),
        total_price: parseFloat(this.totalAmount) || 0,
        payment_method: 'cash',
        staff_notes: this.usesDualPrinters && this.staffNotes.trim() ? this.staffNotes.trim() : null,
      };

      try {
        console.log('محاولة إنشاء طلب...', clientRequestId);
        const response = await axios.post('/store-order', checkoutData, {
          timeout: 20000,
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Client-Request-ID': clientRequestId,
          },
        });

        if (response.data.success) {
          this.orderId = response.data.order_id;
          this.pendingClientRequestId = null;
          this.clearCart();
          this.printInvoice();
          if (response.data.idempotent_replay) {
            console.log('تم استرجاع فاتورة محفوظة مسبقاً بنفس المفتاح (منع التكرار).');
          }
        } else if (response.data.processing) {
          alert('الطلب قيد المعالجة على السيرفر. انتظر لحظات ثم اضغط إصدار الفاتورة مرة أخرى إن لم تُطبع.');
        } else {
          alert('فشل في إنشاء الطلب: ' + (response.data.message || ''));
        }
      } catch (error) {
        console.error('خطأ أثناء إصدار الفاتورة:', error);

        // إن وصلت استجابة نجاح/إعادة تشغيل من السيرفر رغم الخطأ الشبكي الظاهر
        if (error.response?.data?.success && error.response?.data?.order_id) {
          this.orderId = error.response.data.order_id;
          this.pendingClientRequestId = null;
          this.clearCart();
          this.printInvoice();
          return;
        }

        if (error.response?.data?.processing) {
          alert('الطلب قيد المعالجة. انتظر قليلاً ثم أعد المحاولة — لن تُنشأ فاتورة مكررة.');
          return;
        }

        const networkIssue = !error.response || error.code === 'ECONNABORTED' || error.message?.includes('timeout');
        if (networkIssue) {
          alert('تعذر تأكيد الحفظ بسبب الشبكة. أعد المحاولة بنفس السلة — النظام يمنع تكرار الفاتورة تلقائياً.');
        } else {
          alert('حدث خطأ: ' + (error.response?.data?.message || 'يرجى مراجعة البيانات'));
        }
      } finally {
        this.isCheckoutLoading = false;
      }
    },










    printInvoice() {
      const settings = this.$page.props.branchContext?.printerSettings;

      if (settings?.method === 'qz' && settings?.customer_printer) {
        this.printInvoiceViaQzTray(settings);
        return;
      }

      this.printInvoiceViaBrowser();
    },
    printInvoiceViaBrowser() {
      this.iframeVisible = true;

      this.$nextTick(() => {
        const iframe = document.getElementById('invoice-frame');
        if (iframe) {
          iframe.onload = () => {
            console.log('تم تحميل الفاتورة - الطباعة ستتم تلقائياً');
          };

          iframe.src = `/invoice-html/${this.orderId}?copy=customer`;
        }
      });
    },
    async printInvoiceViaQzTray(settings) {
      try {
        const { printInvoiceViaQz } = await import('@/utils/qzPrint');
        await printInvoiceViaQz(this.orderId, settings);
      } catch (error) {
        console.error('QZ print failed, falling back to browser:', error);
        alert('فشلت الطباعة عبر QZ Tray. تأكد أن البرنامج يعمل. سيتم استخدام طباعة المتصفح.');
        this.printInvoiceViaBrowser();
      }
    },
    closeIframe() {
      this.iframeVisible = false;
    },
    handleEscape(e) {
      if (e.key === 'Escape') {
        if (this.showExpiryWasteModal) {
          return;
        }
        if (this.showRefundModal) {
          this.closeRefundModal();
          return;
        }
        this.closeIframe();
      }
    },
    syncExpiryWasteFromProp(value) {
      const payload = value || { enabled: false, remaining_count: 0, groups: [] };
      this.expiryWasteState = {
        enabled: !!payload.enabled,
        remaining_count: Number(payload.remaining_count || 0),
        groups: payload.groups || [],
      };
      this.showExpiryWasteModal = this.expiryWasteState.enabled && this.expiryWasteState.remaining_count > 0;
      if (this.showExpiryWasteModal) {
        this.$nextTick(() => this.focusExpiryWasteScan());
      }
    },
    focusExpiryWasteScan(source = 'barcode') {
      this.$nextTick(() => {
        const el = source === 'short' ? this.$refs.expiryWasteShortInput : this.$refs.expiryWasteScanInput;
        if (el) {
          el.focus();
          el.select?.();
        }
      });
    },
    clearExpiryWasteScanTimer() {
      if (this.expiryWasteScanTimer) {
        clearTimeout(this.expiryWasteScanTimer);
        this.expiryWasteScanTimer = null;
      }
    },
    onExpiryWasteScanInput() {
      this.clearExpiryWasteScanTimer();
      const code = String(this.expiryWasteScanCode || '').trim().toUpperCase();
      const looksComplete = /^FU[A-Z0-9]{8,}$/i.test(code) || code.length >= 10;
      if (!looksComplete) return;
      this.expiryWasteScanTimer = setTimeout(() => {
        this.submitExpiryWasteScan();
      }, 120);
    },
    onExpiryWasteShortInput() {
      this.expiryWasteShortCode = String(this.expiryWasteShortCode || '').replace(/\D/g, '').slice(0, 4);
      if (this.expiryWasteShortCode.length === 4) {
        this.submitExpiryWasteShort();
      }
    },
    submitExpiryWasteShort() {
      const code = String(this.expiryWasteShortCode || '').replace(/\D/g, '').slice(0, 4);
      if (code.length !== 4) return;
      this.expiryWasteShortCode = '';
      this.submitExpiryWasteWithCode(code, 'short');
    },
    submitExpiryWasteScan() {
      this.clearExpiryWasteScanTimer();
      const code = String(this.expiryWasteScanCode || '').trim();
      if (!code) return;
      this.expiryWasteScanCode = '';
      this.submitExpiryWasteWithCode(code, 'barcode');
    },
    async submitExpiryWasteWithCode(code, source = 'barcode') {
      if (this.expiryWasteLoading) return;
      const scanValue = String(code || '').trim();
      if (!scanValue) return;

      this.expiryWasteLoading = true;
      this.expiryWasteError = '';
      this.expiryWasteSuccess = '';

      try {
        const res = await axios.post(
          route('cashier.fridge-expiry-waste'),
          { unit_code: scanValue },
          { headers: { Accept: 'application/json' } }
        );
        this.expiryWasteSuccess = res.data?.message || 'تم سحب الوحدة كهالك.';
        const next = res.data?.expiry_waste || { enabled: true, remaining_count: 0, groups: [] };
        this.expiryWasteState = {
          enabled: !!next.enabled,
          remaining_count: Number(next.remaining_count || 0),
          groups: next.groups || [],
        };
        if (this.expiryWasteState.remaining_count <= 0) {
          this.showExpiryWasteModal = false;
          this.expiryWasteSuccess = '';
          if (this.fridgeBarcodeSaleEnabled) {
            this.focusFridgeUnitScan();
          }
        } else {
          this.focusExpiryWasteScan(source);
        }
      } catch (err) {
        this.expiryWasteError = err?.response?.data?.message || 'تعذر سحب هذه الوحدة كهالك.';
        this.focusExpiryWasteScan(source);
      } finally {
        this.expiryWasteLoading = false;
      }
    },
    handleIframeMessage(e) {
      if (e.data === 'close-iframe') {
        this.closeIframe();
      }
    },
    // === إدارة الورديات ===
    
    async openRefundModal() {
      this.showRefundModal = true;
      this.refundError = '';
      this.selectedRefundOrder = null;
      this.refundSearchQuery = '';
      this.refundSearchResults = [];
      await this.loadRefundRecentOrders();
    },
    closeRefundModal() {
      this.clearRefundSearchDebounce();
      this.showRefundModal = false;
      this.refundError = '';
      this.selectedRefundOrder = null;
      this.refundSearchQuery = '';
      this.refundSearchResults = [];
    },
    formatRefundDate(dateString) {
      if (!dateString) return '';
      return new Date(dateString).toLocaleString('ar-EG', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
      });
    },
    async loadRefundRecentOrders() {
      this.refundRecentLoading = true;
      try {
        const { data } = await axios.get('/cashier/refunds/recent');
        this.refundRecentOrders = data.orders || [];
      } catch (error) {
        console.error(error);
        this.refundRecentOrders = [];
      } finally {
        this.refundRecentLoading = false;
      }
    },
    selectRefundOrder(order) {
      this.selectedRefundOrder = order;
      this.refundError = '';
    },
    clearRefundSearchDebounce() {
      if (this.refundSearchDebounceTimer) {
        clearTimeout(this.refundSearchDebounceTimer);
        this.refundSearchDebounceTimer = null;
      }
    },
    scheduleRefundSearch() {
      this.clearRefundSearchDebounce();

      const q = this.refundSearchQuery.trim();
      if (!q) {
        this.refundSearchResults = [];
        this.refundError = '';
        return;
      }

      if (q.length < 2) {
        this.refundSearchResults = [];
        this.refundError = '';
        return;
      }

      this.refundSearchDebounceTimer = setTimeout(() => {
        this.searchRefundInvoice();
      }, 400);
    },
    async searchRefundInvoice() {
      const q = this.refundSearchQuery.trim();
      if (!q) return;

      this.refundLoading = true;
      this.refundError = '';
      this.refundSearchResults = [];
      try {
        const { data } = await axios.get('/cashier/refunds/lookup', { params: { q } });
        const orders = data.orders || (data.order ? [data.order] : []);
        this.refundSearchResults = orders;

        if (orders.length === 1) {
          this.selectedRefundOrder = orders[0];
        } else if (orders.length > 1) {
          this.selectedRefundOrder = null;
        }
      } catch (error) {
        this.selectedRefundOrder = null;
        this.refundSearchResults = [];
        this.refundError = error.response?.data?.message || 'لم يتم العثور على الفاتورة في فواتير اليوم.';
      } finally {
        this.refundLoading = false;
      }
    },
    async confirmRefund() {
      if (!this.selectedRefundOrder?.can_refund) return;

      const label = this.selectedRefundOrder.invoice_number || this.selectedRefundOrder.id;
      if (!confirm(`تأكيد مرتجع الفاتورة #${label}؟\n\nسيتم إعادة المكونات والمخزون تلقائياً.`)) {
        return;
      }

      this.refundLoading = true;
      this.refundError = '';
      try {
        const { data } = await axios.post(`/cashier/orders/${this.selectedRefundOrder.id}/refund`);
        this.selectedRefundOrder = data.order;
        this.refundSearchResults = [];
        await this.loadRefundRecentOrders();
        alert(data.message || 'تم الإرجاع بنجاح');
      } catch (error) {
        this.refundError = error.response?.data?.message || 'فشل إرجاع الفاتورة.';
      } finally {
        this.refundLoading = false;
      }
    },

    // === إدارة الورديات (تابع) ===
    
    // بدء وردية جديدة
    async startShift() {
      this.isStartingShift = true;
      
      try {
        const response = await axios.post('/cashier-shifts/start', {
          shift_type: this.newShiftType
        });
        
        if (response.data.success) {
          this.currentShift = response.data.shift;
          this.showShiftModal = false;
          this.newShiftType = 'morning';
          alert('تم بدء الوردية بنجاح!');
        }
      } catch (error) {
        console.error('خطأ في بدء الوردية:', error);
        alert('حدث خطأ: ' + (error.response?.data?.message || 'فشل في بدء الوردية'));
      } finally {
        this.isStartingShift = false;
      }
    },

    // تأكيد تقفيل الوردية
    async confirmCloseShift() {
      this.isClosingShift = true;
      
      try {
        const response = await axios.post('/cashier-shifts/close', {
          cash_amount: 0, // سيتم تحديثه لاحقاً
          notes: ''
        });
        
        if (response.data.success) {
          this.closedShift = response.data.shift;
          this.salesDetails = response.data.sales_details || [];
          this.salesHidden = !!response.data.sales_hidden;
          this.salesHiddenReason = response.data.sales_hidden_reason || null;
          this.closingPhotoSubmitUrl = response.data.closing_photo_submit_url || null;
          this.showCloseShiftModal = false;
          this.showSalesModal = true;
          this.currentShift = null;
        }
      } catch (error) {
        console.error('خطأ في تقفيل الوردية:', error);
        alert('حدث خطأ: ' + (error.response?.data?.message || 'فشل في تقفيل الوردية'));
      } finally {
        this.isClosingShift = false;
      }
    },

    // تسليم الوردية
    async handOverShift() {
      if (!this.cashAmount) {
        alert('يرجى إدخال المبلغ النقدي');
        return;
      }

      this.isHandingOver = true;
      
      try {
        // تحديث الوردية بالمبلغ النقدي أولاً
        await axios.put(`/cashier-shifts/${this.closedShift.id}/update-cash`, {
          cash_amount: this.cashAmount,
          notes: this.shiftNotes
        });

        // تسليم الوردية
        const response = await axios.post('/cashier-shifts/handover');
        
        if (response.data.success) {
          this.showSalesModal = false;
          this.closedShift = null;
          this.cashAmount = 0;
          this.shiftNotes = '';
          this.salesDetails = [];
          this.salesHidden = false;
          this.salesHiddenReason = null;
          this.closingPhotoSubmitUrl = null;
          alert('تم تسليم الوردية بنجاح!');
        }
      } catch (error) {
        console.error('خطأ في تسليم الوردية:', error);
        alert('حدث خطأ: ' + (error.response?.data?.message || 'فشل في تسليم الوردية'));
      } finally {
        this.isHandingOver = false;
      }
    },

    // الحصول على الوردية الحالية
    async getCurrentShift() {
      try {
        const response = await axios.get('/cashier-shifts/current');
        if (response.data.success) {
          this.currentShift = response.data.shift;
        }
      } catch (error) {
        // لا توجد وردية نشطة
        this.currentShift = null;
      }
    },

    // حساب الفرق بين النقدي والمتوقع
    getDifference() {
      if (!this.closedShift || !this.cashAmount) return 0;
      if (this.salesHidden || this.closedShift.expected_amount == null) return 0;
      return (this.cashAmount - this.closedShift.expected_amount).toFixed(2);
    },

    // الحصول على لون الفرق
    getDifferenceClass() {
      const difference = parseFloat(this.getDifference());
      if (difference > 0) return 'text-green-600 font-bold';
      if (difference < 0) return 'text-red-600 font-bold';
      return 'text-gray-600 font-bold';
    },





    // عرض إشعار للمستخدم
    showNotification(message, type = 'info') {
      // إنشاء عنصر الإشعار
      const notification = document.createElement('div');
      notification.className = `fixed top-4 right-4 z-50 p-4 rounded-lg shadow-lg max-w-sm transition-all duration-300 ${
        type === 'success' ? 'bg-green-500 text-white' : 
        type === 'error' ? 'bg-red-500 text-white' : 
        'bg-blue-500 text-white'
      }`;
      notification.innerHTML = `
        <div class="flex items-center justify-between">
          <span>${message}</span>
          <button onclick="this.parentElement.parentElement.remove()" class="ml-2 text-white hover:text-gray-200">×</button>
        </div>
      `;
      
      document.body.appendChild(notification);
      
      // إزالة الإشعار تلقائياً بعد 5 ثوانٍ
      setTimeout(() => {
        if (notification.parentElement) {
          notification.remove();
        }
      }, 5000);
    },




  },
  beforeUnmount() {
    this.clearFridgeUnitScanTimer();
    this.clearExpiryWasteScanTimer();
  },
  mounted() {
    this.initializeProducts();
    this.initializeFridgeProducts();
    this.syncExpiryWasteFromProp(this.fridgeExpiryWaste);
    document.addEventListener('keydown', this.handleEscape);
    window.addEventListener('message', this.handleIframeMessage);
    if (!this.showExpiryWasteModal && this.fridgeBarcodeSaleEnabled) {
      this.focusFridgeUnitScan();
    }

    // الحصول على الوردية الحالية
    this.getCurrentShift();
  },
  beforeDestroy() {
    document.removeEventListener('keydown', this.handleEscape);
    window.removeEventListener('message', this.handleIframeMessage);
    this.clearRefundSearchDebounce();
    this.clearExpiryWasteScanTimer();
  },
  watch: {
      products() {
          this.initializeProducts();
      },
      fridgeProducts: {
          handler() {
              this.initializeFridgeProducts();
          },
          deep: true,
      },
      fridgeExpiryWaste: {
          handler(value) {
              this.syncExpiryWasteFromProp(value);
          },
          deep: true,
      },
      refundSearchQuery() {
          if (this.showRefundModal) {
              this.scheduleRefundSearch();
          }
      },
  }
};
</script>


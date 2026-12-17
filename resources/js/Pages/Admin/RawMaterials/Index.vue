<template>
  <div class="raw-materials-page mx-auto max-w-screen-2xl w-full p-4 sm:p-6" dir="rtl">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-8 gap-4 no-print">
      <h1 class="text-3xl font-bold text-gray-800">🛢️ إدارة المواد الخام</h1>
      <div v-if="isCentralView" class="flex flex-wrap gap-2">
        <a v-if="isSuperAdmin" :href="route('admin.raw-materials.inventory-counts.index')" class="btn-indigo">📊 تقارير الجرد</a>
        <a :href="route('admin.raw-materials.branch-pulls-report')" class="btn-green">📋 مسحوبات الفروع</a>
        <a v-if="canManageRawCategories" :href="route('admin.raw-material-categories.index')" class="btn-gray">📁 فئات المواد الخام</a>
        <a v-if="canAddRaw" :href="route('admin.raw-materials.create')" class="btn-primary">➕ إضافة مادة خام</a>
      </div>
    </div>

    <div class="mb-4 flex flex-wrap gap-2 no-print">
      <button
        type="button"
        class="px-4 py-2 rounded-lg font-semibold transition"
        :class="pageTab === 'materials' ? 'bg-slate-700 text-white' : 'bg-white border border-slate-300 text-gray-700'"
        @click="setPageTab('materials')"
      >
        🛢️ المواد الخام
      </button>
      <button
        type="button"
        class="px-4 py-2 rounded-lg font-semibold transition"
        :class="pageTab === 'fridge' ? 'bg-cyan-700 text-white' : 'bg-white border border-cyan-300 text-cyan-800'"
        @click="setPageTab('fridge')"
      >
        🧊 التلاجة
      </button>
      <a
        v-if="canReceive && !isCentralView"
        :href="route('admin.fridge.pull')"
        class="px-4 py-2 rounded-lg font-semibold bg-cyan-100 text-cyan-900 border border-cyan-300 hover:bg-cyan-200 mr-auto"
      >
        سحب للتلاجة (الفرع)
      </a>
    </div>

    <FridgePanel
      v-if="pageTab === 'fridge'"
      :fridge="fridge"
      :is-central-view="isCentralView"
      :can-manage="canManageFridge"
      :can-direct-assign="canDirectAssign"
      :hub-branches="hubBranches"
      :fridge-barcode-sale-enabled="fridgeBarcodeSaleEnabled"
      :fridge-fifo-cashier-alert-enabled="fridgeFifoCashierAlertEnabled"
      :fridge-expiry-waste-enabled="fridgeExpiryWasteEnabled"
      :view-scope="viewScopeSelect"
    />

    <template v-else-if="pageTab === 'materials'">

    <div class="mb-6 bg-slate-50 border border-slate-200 rounded-xl p-4 flex flex-wrap items-center gap-4 no-print">
      <span class="text-gray-800 font-semibold whitespace-nowrap">عرض المخزون:</span>
      <select
        v-model="viewScopeSelect"
        class="border border-gray-300 rounded-lg p-2.5 min-w-[220px] bg-white font-medium"
        @change="applyViewScope"
      >
        <option value="central">🏢 المخزون المركزي</option>
        <option v-for="b in hubBranches" :key="b.id" :value="String(b.id)">📍 {{ b.name }}</option>
      </select>
      <p v-if="isCentralView" class="text-sm text-gray-600">إدارة المواد، التكويد، والطباعة من المركز.</p>
      <p v-else class="text-sm text-gray-600">مخزون وسحوبات يوم العمل للفرع المحدد فقط.</p>
    </div>

    <template v-if="isCentralView">
    <div v-if="showTableTools" class="mb-4 flex flex-wrap items-center gap-3 no-print">
      <label class="text-gray-700 font-medium whitespace-nowrap">تصفية حسب الفئة:</label>
      <select
        v-model="filterCategoryId"
        class="border border-gray-300 rounded-lg p-2 min-w-[200px]"
        @change="applyFilters"
      >
        <option value="">الكل</option>
        <option v-for="c in rawMaterialCategories" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
      </select>
      <button
        v-if="canPrint"
        type="button"
        class="btn-indigo mr-auto"
        :disabled="pendingLabelsLocal.length < 2"
        @click="openCombineModal"
      >
        🔗 تجميع أكواد ({{ pendingLabelsLocal.length }} معلّق)
      </button>
    </div>

    <!-- Mobile cards (best UX on phones) -->
    <div v-if="!isCashier" class="sm:hidden space-y-3 no-print">
      <div
        v-for="material in rawMaterialsLocal"
        :key="material.id"
        class="shadow rounded-xl border p-4"
        :class="isStockLow(material) ? 'border-red-200 bg-red-100' : 'border-gray-200 bg-white'"
      >
        <div class="flex items-start justify-between gap-3">
          <div class="min-w-0">
            <div class="text-lg font-bold text-gray-800 truncate">{{ material.name }}</div>
            <div class="text-sm text-gray-600 mt-1">
              <span class="font-medium">الفئة:</span>
              <span>{{ material.category?.name || '—' }}</span>
            </div>
          </div>
          <div class="text-sm text-gray-600 whitespace-nowrap">
            <span class="font-medium">حد التنبيه:</span>
            <span>{{ formatAlertThreshold(material) }}</span>
          </div>
        </div>

        <div class="mt-3 grid grid-cols-2 gap-3 text-sm">
          <div class="bg-gray-50 rounded-lg p-3 border border-gray-200">
            <div class="text-gray-600 mb-1">عدد وحدات القطعة</div>
            <div class="font-semibold text-gray-800">
              {{ formatQuantityPerUnit(material) }}
              <span v-if="material.consume_unit" class="text-gray-500 font-normal">{{ material.consume_unit }}</span>
            </div>
          </div>

          <div class="bg-gray-50 rounded-lg p-3 border border-gray-200">
            <div class="text-gray-600 mb-1">سعر المادة الخام</div>
            <div class="font-semibold text-blue-700">
              <template v-if="material.purchase_price != null">
                {{ material.purchase_price }} جنيه
                <span v-if="material.unit" class="text-gray-500 font-normal">/ {{ material.unit }}</span>
              </template>
              <template v-else>لم يتم تحديد السعر</template>
            </div>
          </div>
        </div>

        <div class="mt-3 bg-white rounded-lg p-3 border border-gray-200">
          <div class="text-gray-600 mb-1 text-sm">الكمية الحالية (المخزون المركزي)</div>
          <div class="font-mono font-bold" :class="isStockNegative(material) ? 'text-red-600' : 'text-gray-900'">
            <template v-if="material.quantity_per_unit">
              {{ formatStockUnits(material) }} {{ material.unit }}
              <span class="text-gray-600 font-normal">({{ formatStockConsume(material) }} {{ material.consume_unit }})</span>
              <span v-if="material.pending_pieces > 0" class="block text-amber-800 text-sm font-semibold mt-1">
                تم التكويد: {{ formatPendingPieces(material) }} {{ material.unit }}
              </span>
            </template>
            <template v-else>
              {{ material.stock }} {{ material.consume_unit }}
              <span v-if="material.purchase_unit && material.consume_unit && material.stock" class="text-gray-600 font-normal">
                ({{ (material.stock / ((material.purchase_unit === 'لتر' && material.consume_unit === 'مللي') ? 1000 : (material.purchase_unit === 'كجم' && material.consume_unit === 'جرام') ? 1000 : 1)).toFixed(2) }} {{ material.purchase_unit }})
              </span>
              <span v-if="material.pending_pieces > 0" class="block text-amber-800 text-sm font-semibold mt-1">
                تم التكويد: {{ formatPendingPieces(material) }} {{ material.unit }}
              </span>
            </template>
          </div>
        </div>

        <div class="mt-3 bg-gray-50 rounded-lg p-3 border border-gray-200">
          <div class="text-gray-600 mb-1 text-sm">معلومات التسعير</div>
          <div v-if="material.unit_consume_price" class="text-sm">
            <div class="font-semibold text-green-700">{{ material.unit_consume_price }} جنيه / {{ material.consume_unit }}</div>
            <div class="text-xs text-gray-600 mt-1">سعر وحدة الاستهلاك محسوب تلقائياً</div>
          </div>
          <div v-else class="text-gray-500 text-sm">لم يتم تحديد السعر</div>
        </div>

        <div class="mt-4 flex flex-wrap gap-2 justify-end">
          <button v-if="canPrint" type="button" @click="openPrintModal(material)" class="btn-blue-outline">🏷️ طباعة كود</button>
          <a v-if="canEdit" :href="route('admin.raw-materials.edit', material.id)" class="btn-yellow">✏️ تعديل</a>
          <button v-if="canDelete" @click="deleteMaterial(material.id)" class="btn-red">🗑️ حذف</button>
        </div>
      </div>
    </div>

    <!-- Desktop table -->
    <div v-if="!isCashier" class="hidden sm:block bg-white shadow-lg rounded-xl overflow-x-auto no-print">
      <table class="w-full min-w-[1180px] text-end">
        <thead class="bg-gray-200 hidden sm:table-header-group">
          <tr>
            <th class="p-4">اسم المادة</th>
            <th class="p-4">الفئة</th>
            <th class="p-4">عدد وحدات القطعة</th>
            <th class="p-4 min-w-[320px]">الكمية الحالية (المخزون المركزي)</th>
            <th class="p-4">سعر المادة الخام</th>
            <th class="p-4">معلومات التسعير</th>
            <th class="p-4">حد التنبيه</th>
            <th class="p-4 text-center">الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="material in rawMaterialsLocal" :key="material.id" class="block sm:table-row border-t sm:border-t-0 border-gray-200 hover:bg-gray-50" :class="{'bg-red-100 hover:bg-red-200': isStockLow(material)}">
            <td class="p-4 block sm:table-cell" data-label="اسم المادة">{{ material.name }}</td>
            <td class="p-4 block sm:table-cell text-gray-700" data-label="الفئة">{{ material.category?.name || '—' }}</td>
            <td class="p-4 block sm:table-cell text-gray-700" data-label="عدد وحدات القطعة">
              {{ formatQuantityPerUnit(material) }}
              <span v-if="material.consume_unit" class="text-gray-500">{{ material.consume_unit }}</span>
            </td>
            <td class="p-4 block sm:table-cell font-mono font-bold min-w-[320px]" :class="isStockNegative(material) ? 'text-red-600' : ''" data-label="الكمية الحالية (المخزون المركزي)">
              <template v-if="material.quantity_per_unit">
                {{ formatStockUnits(material) }} {{ material.unit }}
                <span class="text-gray-600 font-normal">({{ formatStockConsume(material) }} {{ material.consume_unit }})</span>
                <span v-if="material.pending_pieces > 0" class="block text-amber-800 text-sm font-semibold mt-1">
                  تم التكويد: {{ formatPendingPieces(material) }} {{ material.unit }}
                </span>
              </template>
              <template v-else>
                {{ material.stock }} {{ material.consume_unit }}
                <span v-if="material.purchase_unit && material.consume_unit && material.stock" class="text-gray-600 font-normal">
                  ({{ (material.stock / ((material.purchase_unit === 'لتر' && material.consume_unit === 'مللي') ? 1000 : (material.purchase_unit === 'كجم' && material.consume_unit === 'جرام') ? 1000 : 1)).toFixed(2) }} {{ material.purchase_unit }})
                </span>
                <span v-if="material.pending_pieces > 0" class="block text-amber-800 text-sm font-semibold mt-1">
                  تم التكويد: {{ formatPendingPieces(material) }} {{ material.unit }}
                </span>
              </template>
            </td>
            <td class="p-4 block sm:table-cell" data-label="سعر المادة الخام">
              <div v-if="material.purchase_price != null" class="font-semibold text-blue-700">
                {{ material.purchase_price }} جنيه
                <span v-if="material.unit" class="text-gray-500 font-normal">/ {{ material.unit }}</span>
              </div>
              <div v-else class="text-gray-500">لم يتم تحديد السعر</div>
            </td>
            <td class="p-4 block sm:table-cell" data-label="معلومات التسعير">
              <div v-if="material.unit_consume_price" class="text-sm">
                <div class="font-semibold text-green-700">{{ material.unit_consume_price }} جنيه / {{ material.consume_unit }}</div>
                <div class="text-xs text-gray-600 mt-1">سعر وحدة الاستهلاك محسوب تلقائياً</div>
              </div>
              <div v-else class="text-gray-500 text-sm">لم يتم تحديد السعر</div>
            </td>
            <td class="p-4 block sm:table-cell" data-label="حد التنبيه">{{ formatAlertThreshold(material) }}</td>
            <td class="p-4 block sm:table-cell" data-label="الإجراءات">
              <div class="flex flex-nowrap justify-center items-center gap-2 whitespace-nowrap">
                <button v-if="canPrint" type="button" @click="openPrintModal(material)" class="btn-blue-outline">🏷️ طباعة كود</button>
                <a v-if="canEdit" :href="route('admin.raw-materials.edit', material.id)" class="btn-yellow">✏️ تعديل</a>
                <button v-if="canDelete" @click="deleteMaterial(material.id)" class="btn-red">🗑️ حذف</button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    </template>

    <template v-else-if="branchDetail">
      <div class="mb-4 flex flex-wrap items-center justify-between gap-3 no-print">
        <div>
          <h2 class="text-xl font-bold text-gray-800">فرع: {{ branchDetail.branch_name }}</h2>
          <p class="text-sm text-gray-600 mt-1">مخزون المواد الخام وسحوبات يوم العمل لهذا الفرع.</p>
          <p v-if="branchDetail.can_edit_stock" class="text-sm text-amber-800 mt-1 font-medium">
            كسوبر أدمن: عدّل مخزون الفرع بالقطع أو بالوحدة الاستهلاكية — يُحدَّث الحقل الآخر تلقائياً.
          </p>
          <p
            v-if="branchDetail.active_inventory_count"
            class="text-sm text-indigo-800 mt-1 font-medium bg-indigo-50 border border-indigo-100 rounded-lg px-3 py-1.5 inline-block"
          >
            يوجد جرد قيد التنفيذ:
            {{ branchDetail.active_inventory_count.counted_items_count }}/{{ branchDetail.active_inventory_count.items_count }}
            — بدأ {{ branchDetail.active_inventory_count.started_at }}
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <template v-if="isSuperAdmin">
            <a
              v-if="branchDetail.active_inventory_count"
              :href="route('admin.raw-materials.inventory-counts.show', branchDetail.active_inventory_count.id)"
              class="px-4 py-2 rounded-lg bg-indigo-700 hover:bg-indigo-800 text-white font-bold shadow-sm"
            >
              ▶️ متابعة الجرد
            </a>
            <button
              v-else
              type="button"
              class="px-4 py-2 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white font-bold shadow-sm disabled:opacity-50"
              :disabled="startingInventory"
              @click="startInventoryCount"
            >
              📦 بدأ الجرد
            </button>
            <a
              :href="route('admin.raw-materials.inventory-counts.index', { branch_id: branchDetail.branch_id })"
              class="px-3 py-2 rounded-lg bg-white border border-gray-300 text-gray-800 font-semibold hover:bg-gray-50"
            >
              📊 تقارير الجرد
            </a>
          </template>
          <div v-if="showTableTools" class="flex flex-wrap items-center gap-2">
            <label class="text-gray-700 font-medium whitespace-nowrap">الفئة:</label>
            <select
              v-model="filterCategoryId"
              class="border border-gray-300 rounded-lg p-2 min-w-[180px]"
              @change="applyFilters"
            >
              <option value="">الكل</option>
              <option v-for="c in rawMaterialCategories" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
            </select>
          </div>
        </div>
      </div>

      <!-- جوال: كارت لكل مادة -->
      <div class="sm:hidden space-y-3 mb-8 no-print">
        <p
          v-if="!branchDetail.materials?.length"
          class="text-center text-gray-500 p-6 bg-white rounded-xl shadow border border-gray-200"
        >
          لا توجد مواد خام في هذا العرض.
        </p>
        <div
          v-for="m in branchDetail.materials"
          :key="'branch-card-' + m.id"
          class="shadow rounded-xl border p-4"
          :class="m.is_low ? 'border-red-200 bg-red-50' : 'border-gray-200 bg-white'"
        >
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <div class="text-lg font-bold text-gray-800">{{ m.name }}</div>
              <div class="text-sm text-gray-600 mt-1">
                <span class="font-medium">الفئة:</span>
                {{ m.category?.name || '—' }}
              </div>
            </div>
            <div v-if="m.is_low" class="text-xs font-bold text-red-700 bg-red-100 px-2 py-1 rounded shrink-0">
              مخزون منخفض
            </div>
          </div>

          <div class="mt-3 grid grid-cols-2 gap-3 text-sm">
            <div class="bg-gray-50 rounded-lg p-3 border border-gray-200">
              <div class="text-gray-600 mb-1">مخزون الفرع (قطع)</div>
              <template v-if="branchStockEdit.productId === m.id">
                <input
                  :value="branchStockEdit.pieces"
                  type="number"
                  min="0"
                  step="any"
                  class="w-full border border-amber-400 rounded p-2 text-center font-mono font-bold"
                  @input="onBranchPiecesInput(m, $event)"
                />
                <span class="text-gray-500 text-xs mt-1 block text-center">{{ m.unit }}</span>
              </template>
              <div v-else class="font-mono font-bold text-gray-900">
                {{ m.branch_stock_pieces }} {{ m.unit }}
              </div>
            </div>
            <div class="bg-gray-50 rounded-lg p-3 border border-gray-200">
              <div class="text-gray-600 mb-1">بالوحدة الاستهلاكية</div>
              <template v-if="branchStockEdit.productId === m.id">
                <input
                  :value="branchStockEdit.consume"
                  type="number"
                  min="0"
                  step="any"
                  class="w-full border border-amber-400 rounded p-2 text-center font-mono font-bold"
                  @input="onBranchConsumeInput(m, $event)"
                />
                <span class="text-gray-500 text-xs mt-1 block text-center">{{ m.consume_unit }}</span>
              </template>
              <div v-else class="font-mono font-bold text-gray-800">
                {{ m.branch_stock_consume }} {{ m.consume_unit }}
              </div>
            </div>
          </div>

          <div class="mt-3 text-sm text-gray-600">
            <span class="font-medium">حد التنبيه:</span>
            {{ m.alert_pieces != null ? m.alert_pieces + ' ' + (m.unit || '') : '—' }}
          </div>

          <div v-if="branchDetail.can_edit_stock" class="mt-4 flex flex-wrap gap-2 justify-end">
            <template v-if="branchStockEdit.productId === m.id">
              <button type="button" class="btn-primary text-sm py-2 px-3" @click="saveBranchStock(m)">حفظ</button>
              <button type="button" class="btn-gray text-sm py-2 px-3" @click="cancelBranchStockEdit">إلغاء</button>
            </template>
            <button v-else type="button" class="btn-yellow text-sm py-2 px-3" @click="startBranchStockEdit(m)">تعديل المخزون</button>
          </div>
        </div>
      </div>

      <!-- سطح المكتب: جدول -->
      <div class="hidden sm:block bg-white shadow-lg rounded-xl overflow-x-auto mb-8 no-print">
        <table class="w-full min-w-[900px] text-end text-sm">
          <thead class="bg-gray-200">
            <tr>
              <th class="p-3">المادة</th>
              <th class="p-3">الفئة</th>
              <th class="p-3">مخزون الفرع (قطع)</th>
              <th class="p-3">بالوحدة الاستهلاكية</th>
              <th class="p-3">حد التنبيه</th>
              <th v-if="branchDetail.can_edit_stock" class="p-3 text-center">تعديل المخزون</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="!branchDetail.materials?.length">
              <td :colspan="branchDetail.can_edit_stock ? 6 : 5" class="p-6 text-center text-gray-500">لا توجد مواد خام في هذا العرض.</td>
            </tr>
            <tr
              v-for="m in branchDetail.materials"
              :key="m.id"
              :class="m.is_low ? 'bg-red-50' : ''"
            >
              <td class="p-3 font-semibold">{{ m.name }}</td>
              <td class="p-3">{{ m.category?.name || '—' }}</td>
              <td class="p-3 font-mono font-bold">
                <template v-if="branchStockEdit.productId === m.id">
                  <input
                    :value="branchStockEdit.pieces"
                    type="number"
                    min="0"
                    step="any"
                    class="w-24 border border-amber-400 rounded p-1 text-center"
                    @input="onBranchPiecesInput(m, $event)"
                  />
                  <span class="text-gray-600 font-normal text-xs mr-1">{{ m.unit }}</span>
                </template>
                <template v-else>{{ m.branch_stock_pieces }} {{ m.unit }}</template>
              </td>
              <td class="p-3 text-gray-600">
                <template v-if="branchStockEdit.productId === m.id">
                  <input
                    :value="branchStockEdit.consume"
                    type="number"
                    min="0"
                    step="any"
                    class="w-24 border border-amber-400 rounded p-1 text-center font-mono font-bold text-gray-800"
                    @input="onBranchConsumeInput(m, $event)"
                  />
                  <span class="text-gray-600 font-normal text-xs mr-1">{{ m.consume_unit }}</span>
                </template>
                <template v-else>{{ m.branch_stock_consume }} {{ m.consume_unit }}</template>
              </td>
              <td class="p-3">{{ m.alert_pieces != null ? m.alert_pieces + ' ' + (m.unit || '') : '—' }}</td>
              <td v-if="branchDetail.can_edit_stock" class="p-3 text-center whitespace-nowrap">
                <template v-if="branchStockEdit.productId === m.id">
                  <button type="button" class="btn-primary text-xs py-1 px-2" @click="saveBranchStock(m)">حفظ</button>
                  <button type="button" class="btn-gray text-xs py-1 px-2 mr-1" @click="cancelBranchStockEdit">إلغاء</button>
                </template>
                <button v-else type="button" class="btn-yellow text-xs py-1 px-2" @click="startBranchStockEdit(m)">تعديل</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="no-print">
        <h3 class="text-lg font-bold text-gray-800 mb-2">سحوبات اليوم — {{ branchDetail.branch_name }}</h3>
        <p v-if="branchDetail.businessDayLabel" class="text-sm text-blue-700 bg-blue-50 rounded-lg px-3 py-2 mb-4 inline-block">
          {{ branchDetail.businessDayLabel }}
        </p>
        <div class="sm:hidden space-y-3">
          <p
            v-if="!branchDetail.todayPulls?.length"
            class="text-center text-gray-500 p-6 bg-white rounded-xl border border-gray-200"
          >
            لا توجد سحوبات لهذا اليوم.
          </p>
          <div
            v-for="pull in branchDetail.todayPulls"
            :key="'pull-card-' + pull.id"
            class="bg-white border border-gray-200 rounded-xl p-4 shadow-sm"
          >
            <div class="font-semibold text-gray-800">{{ pull.product_name }}</div>
            <div class="mt-2 grid grid-cols-2 gap-2 text-sm">
              <div>
                <span class="text-gray-500">الوقت</span>
                <div class="font-medium">{{ pull.received_at }}</div>
              </div>
              <div>
                <span class="text-gray-500">القطع</span>
                <div class="font-medium">{{ pull.piece_count }} {{ pull.unit }}</div>
              </div>
            </div>
            <div class="mt-2 text-sm">
              <span class="text-gray-500">الكود</span>
              <div class="font-mono text-xs mt-0.5 break-all">{{ pull.label_code }}</div>
            </div>
          </div>
        </div>

        <div class="hidden sm:block overflow-x-auto border border-gray-200 rounded-xl bg-white">
          <table class="w-full text-sm border-collapse">
            <thead class="bg-gray-100">
              <tr>
                <th class="border border-gray-200 p-2">الوقت</th>
                <th class="border border-gray-200 p-2">المادة</th>
                <th class="border border-gray-200 p-2">القطع</th>
                <th class="border border-gray-200 p-2">الكود</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!branchDetail.todayPulls?.length">
                <td colspan="4" class="text-center p-6 text-gray-500">لا توجد سحوبات لهذا اليوم.</td>
              </tr>
              <tr v-for="pull in branchDetail.todayPulls" :key="pull.id">
                <td class="border border-gray-200 p-2 text-center">{{ pull.received_at }}</td>
                <td class="border border-gray-200 p-2 text-center">{{ pull.product_name }}</td>
                <td class="border border-gray-200 p-2 text-center">{{ pull.piece_count }} {{ pull.unit }}</td>
                <td class="border border-gray-200 p-2 text-center font-mono text-xs">{{ pull.label_code }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>

    </template>

    <div
      v-if="pageTab === 'materials' && isCentralView && printModal.open"
      class="sticker-print-modal fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
      @click.self="closePrintModal"
    >
      <div class="bg-white rounded-xl shadow-xl max-w-md w-full p-6" dir="rtl">
        <h3 class="no-print text-lg font-bold text-gray-800 mb-2">طباعة كود — {{ printModal.materialName }}</h3>

        <p v-if="!printModal.created" class="no-print text-sm text-gray-600 mb-4">
          أدخل عدد القطع المراد تكويدها (تُسحب لاحقاً من الفرع عبر الباركود).
        </p>

        <p v-else-if="printModal.assigned" class="no-print text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-lg py-2 px-3 mb-4">
          تم تحويل الكود إلى مخزون فرع {{ printModal.assignedBranchName }}.
        </p>
        <p v-else class="no-print text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg py-2 px-3 mb-4">
          تم تكويد {{ printModal.piece_count }} {{ printModal.unit || 'قطعة' }} — اطبعه أو حوّله مباشرة لفرع.
        </p>

        <div v-if="!printModal.created" class="no-print">
          <label class="block text-gray-700 text-sm mb-1">عدد القطع</label>
          <input
            v-model.number="printModal.piece_count"
            type="number"
            step="any"
            min="0.001"
            class="w-full border rounded-lg p-3 mb-4"
          />
        </div>

        <div v-else>
          <div class="no-print border border-gray-200 rounded-lg p-3 mb-3 bg-gray-50">
            <p class="text-sm text-gray-700 mb-1">
              الكود: <span class="font-mono break-all">{{ printModal.label_code }}</span>
            </p>
            <div class="flex justify-center mb-2">
              <svg ref="barcodeSvgPreview" class="max-w-full h-auto"></svg>
            </div>
          </div>

          <div v-if="canDirectAssign && !printModal.assigned" class="no-print mb-4 space-y-2 border border-emerald-200 rounded-lg p-3 bg-emerald-50/50">
            <label class="block text-sm font-semibold text-gray-800">تحويل مباشر لمخزون فرع</label>
            <select v-model="printModal.assignBranchId" class="w-full border rounded-lg p-2.5 text-sm bg-white">
              <option value="">اختر الفرع...</option>
              <option v-for="b in hubBranches" :key="b.id" :value="String(b.id)">{{ b.name }}</option>
            </select>
            <button
              type="button"
              class="w-full rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2.5 text-sm font-bold disabled:opacity-50"
              :disabled="!printModal.assignBranchId || printModal.assigning"
              @click="assignPrintLabelToBranch"
            >
              {{ printModal.assigning ? 'جاري التحويل...' : 'تحويل للفرع الآن' }}
            </button>
          </div>
          <p v-else-if="!printModal.assigned" class="no-print text-xs text-gray-600 mb-4">
            يُسحب الكود من الفرع لإضافة الكمية لمخزون ذلك الفرع.
          </p>
        </div>

        <div class="no-print flex gap-2 justify-end">
          <button type="button" class="px-4 py-2 rounded-lg bg-gray-200 hover:bg-gray-300" @click="closePrintModal">
            إغلاق
          </button>
          <button
            v-if="!printModal.created"
            type="button"
            class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-700"
            @click="submitPrintLabel"
          >
            متابعة للطباعة
          </button>
          <button
            v-else-if="!printModal.assigned"
            type="button"
            class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-700"
            @click="doPrint"
          >
            طباعة
          </button>
        </div>
      </div>
    </div>

    <!-- تجميع أكواد معلّقة -->
    <div
      v-if="pageTab === 'materials' && isCentralView && combineModal.open"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 no-print"
      @click.self="closeCombineModal"
    >
      <div class="bg-white rounded-xl shadow-xl max-w-2xl w-full max-h-[90vh] flex flex-col p-6" dir="rtl">
        <h3 class="text-lg font-bold text-gray-800 mb-2">🔗 تجميع أكواد في كود واحد</h3>
        <p class="text-sm text-gray-600 mb-4">
          اختر الأكواد المكوّدة والمعلّقة (لم تُسحَب بعد). عند مسح الكود المجمّع في الفرع تُضاف كل المواد كأن كل كود مُسح على حدة.
        </p>

        <template v-if="!combineModal.created">
          <div v-if="pendingLabelsLocal.length === 0" class="text-center text-gray-500 py-8">
            لا توجد أكواد معلّقة للتجميع.
          </div>
          <template v-else>
            <div class="mb-3">
              <input
                v-model="combineModal.searchQuery"
                type="text"
                placeholder="بحث بالكود أو اسم المادة..."
                class="w-full border border-gray-300 rounded-lg p-2.5 text-sm font-mono"
                autocomplete="off"
              />
              <p v-if="combineModal.searchQuery.trim()" class="text-xs text-gray-500 mt-1">
                عرض {{ filteredPendingLabelsForCombine.length }} من {{ pendingLabelsLocal.length }} كود
              </p>
            </div>
            <div v-if="filteredPendingLabelsForCombine.length === 0" class="text-center text-gray-500 py-8 border rounded-lg mb-4">
              لا توجد نتائج مطابقة للبحث.
            </div>
            <div v-else class="overflow-y-auto border rounded-lg mb-4 flex-1 min-h-0 max-h-[50vh]">
            <table class="w-full text-sm">
              <thead class="bg-gray-100 sticky top-0">
                <tr>
                  <th class="p-2 w-10"></th>
                  <th class="p-2 text-right">الكود</th>
                  <th class="p-2 text-right">المادة</th>
                  <th class="p-2 text-right">القطع</th>
                  <th class="p-2 text-right">التاريخ</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="row in filteredPendingLabelsForCombine"
                  :key="row.id"
                  class="border-t hover:bg-gray-50 cursor-pointer"
                  @click="toggleCombineSelection(row.id)"
                >
                  <td class="p-2 text-center">
                    <input
                      type="checkbox"
                      :checked="combineModal.selectedIds.includes(row.id)"
                      class="rounded"
                      @click.stop
                      @change="toggleCombineSelection(row.id)"
                    />
                  </td>
                  <td class="p-2 font-mono text-xs">{{ row.label_code }}</td>
                  <td class="p-2">{{ row.product_name }}</td>
                  <td class="p-2">{{ row.piece_count }} {{ row.unit }}</td>
                  <td class="p-2 text-gray-500">{{ row.created_at }}</td>
                </tr>
              </tbody>
            </table>
            </div>
          </template>
          <template v-if="pendingLabelsLocal.length > 0">
          <p class="text-sm text-indigo-800 mb-4">
            المحدد: {{ combineModal.selectedIds.length }} كود
            <span v-if="combineModal.selectedIds.length > 0 && combineModal.selectedIds.length < 2" class="text-red-600"> (اختر كودين على الأقل)</span>
          </p>
          <div class="flex gap-2 justify-end">
            <button type="button" class="btn-gray" @click="closeCombineModal">إلغاء</button>
            <button
              type="button"
              class="btn-indigo"
              :disabled="combineModal.selectedIds.length < 2 || combineModal.processing"
              @click="submitCombinedLabel"
            >
              {{ combineModal.processing ? 'جاري الإنشاء...' : 'إنشاء الكود المجمّع' }}
            </button>
          </div>
          </template>
        </template>

        <template v-else>
          <ul class="text-sm mb-4 space-y-2 border rounded-lg p-3 bg-gray-50 max-h-48 overflow-y-auto">
            <li v-for="(item, i) in combineModal.resultItems" :key="i" class="flex justify-between gap-2">
              <span>{{ item.product_name }} — {{ item.piece_count }} {{ item.unit }}</span>
              <span class="font-mono text-xs text-gray-500">{{ item.source_label_code }}</span>
            </li>
          </ul>
          <div class="flex justify-center mb-2">
            <svg ref="combinedBarcodeSvgPreview" class="max-w-full h-auto"></svg>
          </div>
          <p class="font-mono text-center text-sm break-all mb-4">{{ combineModal.label_code }}</p>

          <div v-if="combineModal.assigned" class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900 font-semibold">
            تم تحويل الكود إلى مخزون فرع {{ combineModal.assignedBranchName }}.
          </div>
          <div v-else-if="canDirectAssign" class="mb-4 space-y-2 border border-emerald-200 rounded-lg p-3 bg-emerald-50/50">
            <label class="block text-sm font-semibold text-gray-800">تحويل مباشر لمخزون فرع</label>
            <select v-model="combineModal.assignBranchId" class="w-full border rounded-lg p-2.5 text-sm bg-white">
              <option value="">اختر الفرع...</option>
              <option v-for="b in hubBranches" :key="b.id" :value="String(b.id)">{{ b.name }}</option>
            </select>
            <button
              type="button"
              class="w-full rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2.5 text-sm font-bold disabled:opacity-50"
              :disabled="!combineModal.assignBranchId || combineModal.assigning"
              @click="assignCombinedLabelToBranch"
            >
              {{ combineModal.assigning ? 'جاري التحويل...' : 'تحويل للفرع الآن' }}
            </button>
          </div>

          <div class="flex gap-2 justify-end flex-wrap">
            <a
              v-if="combineModal.labelId && !combineModal.assigned"
              :href="route('admin.raw-materials.labels.print', combineModal.labelId)"
              target="_blank"
              class="btn-indigo"
            >🖨️ صفحة طباعة</a>
            <button v-if="!combineModal.assigned" type="button" class="btn-blue-outline" @click="doPrintCombined">طباعة</button>
            <button type="button" class="btn-gray" @click="closeCombineModal">إغلاق</button>
          </div>
        </template>
      </div>
    </div>

    <!-- ورقة طباعة منفصلة (خارج المودال) لتجنب مشاكل المعاينة -->
    <div
      v-if="pageTab === 'materials' && printModal.open && printModal.created && printModal.label_code"
      class="sticker-print-sheet print-only sticker-label"
      dir="rtl"
    >
      <p class="sticker-title">{{ printModal.materialName }}</p>
      <p class="sticker-qty">{{ printModal.piece_count }} {{ printModal.unit || 'قطعة' }}</p>
      <div class="sticker-barcode-wrap">
        <svg ref="barcodeSvgPrint" class="sticker-barcode"></svg>
      </div>
      <p class="sticker-code">{{ printModal.label_code }}</p>
    </div>

    <div
      v-if="pageTab === 'materials' && combineModal.open && combineModal.created && combineModal.label_code"
      class="sticker-print-sheet print-only sticker-label"
      dir="rtl"
    >
      <p class="sticker-title">كود مجمّع ({{ combineModal.resultItems.length }} مواد)</p>
      <div class="sticker-barcode-wrap">
        <svg ref="combinedBarcodeSvgPrint" class="sticker-barcode"></svg>
      </div>
      <p class="sticker-code">{{ combineModal.label_code }}</p>
    </div>
  </div>
</template>

<script>
import { router } from '@inertiajs/vue3';
import { renderPreviewBarcode, renderPrintBarcode } from '@/utils/barcodeLabel';
import AppLayout from '@/Layouts/AppLayout.vue';
import FridgePanel from '@/Components/Admin/FridgePanel.vue';

export default {
  layout: AppLayout,
  components: { FridgePanel },
  props: {
    rawMaterials: Array,
    pendingLabelsForBundle: {
      type: Array,
      default: () => [],
    },
    rawMaterialCategories: {
      type: Array,
      default: () => [],
    },
    filters: {
      type: Object,
      default: () => ({ category_id: '' }),
    },
    hubBranches: {
      type: Array,
      default: () => [],
    },
    branchDetail: {
      type: Object,
      default: null,
    },
    fridge: {
      type: Object,
      default: () => ({ configs: [], finishedProducts: [], stocks: [] }),
    },
    fridgeBarcodeSaleEnabled: {
      type: Boolean,
      default: false,
    },
    fridgeFifoCashierAlertEnabled: {
      type: Boolean,
      default: false,
    },
    fridgeExpiryWasteEnabled: {
      type: Boolean,
      default: false,
    },
  },
  computed: {
    canManageFridge() {
      return this.isAdmin || this.isSuperAdmin;
    },
    isCentralView() {
      return this.viewScopeSelect === 'central';
    },
    userRoles() {
      return this.$page?.props?.auth?.user?.roles || [];
    },
    isSuperAdmin() {
      return this.userRoles.includes('super admin');
    },
    isAdmin() {
      return this.userRoles.includes('admin');
    },
    isCashier() {
      return this.userRoles.includes('cashier');
    },
    canReceive() {
      return this.isCashier || this.isAdmin || this.isSuperAdmin;
    },
    canAddRaw() {
      return this.isSuperAdmin;
    },
    canPrint() {
      return this.isAdmin || this.isSuperAdmin;
    },
    canEdit() {
      return this.isAdmin || this.isSuperAdmin;
    },
    canDelete() {
      return this.isSuperAdmin;
    },
    canManageRawCategories() {
      return this.isSuperAdmin;
    },
    userPermissions() {
      return this.$page?.props?.auth?.user?.permissions || [];
    },
    canDirectAssign() {
      return this.isCentralView && (
        this.isSuperAdmin
        || this.userPermissions.includes('inventory.direct_branch_transfer')
      );
    },
    showTableTools() {
      return !this.isCashier && (this.isAdmin || this.isSuperAdmin);
    },
    filteredPendingLabelsForCombine() {
      const q = (this.combineModal.searchQuery || '').trim().toLowerCase();
      if (!q) {
        return this.pendingLabelsLocal;
      }
      return this.pendingLabelsLocal.filter((row) => {
        const code = (row.label_code || '').toLowerCase();
        const name = (row.product_name || '').toLowerCase();
        return code.includes(q) || name.includes(q);
      });
    },
  },
  data() {
    return {
      pageTab: this.filters?.tab === 'fridge' ? 'fridge' : 'materials',
      viewScopeSelect: this.filters?.view_scope != null ? String(this.filters.view_scope) : 'central',
      filterCategoryId: this.filters?.category_id != null && this.filters.category_id !== '' ? String(this.filters.category_id) : '',
      rawMaterialsLocal: this.rawMaterials,
      pendingLabelsLocal: this.pendingLabelsForBundle || [],
      printModal: {
        open: false,
        materialId: null,
        materialName: '',
        piece_count: 1,
        created: false,
        labelId: null,
        label_code: '',
        assignBranchId: '',
        assigning: false,
        assigned: false,
        assignedBranchName: '',
      },
      branchStockEdit: {
        productId: null,
        pieces: 0,
        consume: 0,
      },
      branchStockSaving: false,
      startingInventory: false,
      combineModal: {
        open: false,
        selectedIds: [],
        searchQuery: '',
        processing: false,
        created: false,
        labelId: null,
        label_code: '',
        resultItems: [],
        assignBranchId: '',
        assigning: false,
        assigned: false,
        assignedBranchName: '',
      },
    };
  },
  watch: {
    rawMaterials: {
      deep: true,
      handler(val) {
        this.rawMaterialsLocal = val;
      },
    },
    pendingLabelsForBundle: {
      deep: true,
      handler(val) {
        this.pendingLabelsLocal = val || [];
      },
    },
    filters: {
      deep: true,
      handler(val) {
        const id = val?.category_id;
        this.filterCategoryId = id != null && id !== '' ? String(id) : '';
        if (val?.view_scope != null) {
          this.viewScopeSelect = String(val.view_scope);
        }
        if (val?.tab === 'fridge' || val?.tab === 'materials') {
          this.pageTab = val.tab;
        }
      },
    },
  },
  methods: {
    filterQueryParams() {
      const params = { view_scope: this.viewScopeSelect, tab: this.pageTab };
      if (this.filterCategoryId) {
        params.category_id = this.filterCategoryId;
      }
      const salesMode = this.filters?.sales_mode || this.fridge?.sales_period?.mode;
      if (salesMode && salesMode !== 'week') {
        params.sales_mode = salesMode;
        if (salesMode === 'day' && (this.filters?.sales_date || this.fridge?.sales_period?.date)) {
          params.sales_date = this.filters?.sales_date || this.fridge?.sales_period?.date;
        }
        if (salesMode === 'range') {
          const from = this.filters?.sales_from || this.fridge?.sales_period?.from;
          const to = this.filters?.sales_to || this.fridge?.sales_period?.to;
          if (from) params.sales_from = from;
          if (to) params.sales_to = to;
        }
      }
      return params;
    },
    setPageTab(tab) {
      this.pageTab = tab;
      router.get(route('admin.raw-materials.index'), this.filterQueryParams(), {
        preserveState: true,
        replace: true,
      });
    },
    applyViewScope() {
      if (this.viewScopeSelect !== 'central') {
        this.filterCategoryId = this.filterCategoryId || '';
      }
      const params = this.filterQueryParams();
      if (this.pageTab === 'fridge') {
        params.tab = 'fridge';
      }
      router.get(route('admin.raw-materials.index'), params, {
        preserveState: true,
        replace: true,
      });
    },
    applyFilters() {
      router.get(route('admin.raw-materials.index'), this.filterQueryParams(), {
        preserveState: true,
        replace: true,
      });
    },
    openPrintModal(material) {
      this.printModal = {
        open: true,
        materialId: material.id,
        materialName: material.name,
        piece_count: 1,
        created: false,
        labelId: null,
        label_code: '',
        assignBranchId: '',
        assigning: false,
        assigned: false,
        assignedBranchName: '',
      };
    },
    closePrintModal() {
      this.printModal.open = false;
    },
    openCombineModal() {
      this.combineModal = {
        open: true,
        selectedIds: [],
        searchQuery: '',
        processing: false,
        created: false,
        labelId: null,
        label_code: '',
        resultItems: [],
        assignBranchId: '',
        assigning: false,
        assigned: false,
        assignedBranchName: '',
      };
    },
    closeCombineModal() {
      this.combineModal.open = false;
    },
    assignPrintLabelToBranch() {
      if (!this.printModal.labelId || !this.printModal.assignBranchId || this.printModal.assigning) return;
      this.printModal.assigning = true;
      window.axios
        .post(route('admin.raw-materials.labels.assign-to-branch'), {
          label_id: this.printModal.labelId,
          branch_id: Number(this.printModal.assignBranchId),
        })
        .then((res) => {
          const d = res.data || {};
          this.printModal.assigned = true;
          this.printModal.assignedBranchName = d.branch_name || '';
          this.pendingLabelsLocal = this.pendingLabelsLocal.filter((row) => row.id !== this.printModal.labelId);
          const m = this.rawMaterialsLocal.find((x) => x.id === this.printModal.materialId);
          if (m) {
            const n = parseFloat(this.printModal.piece_count) || 0;
            m.pending_pieces = Math.max(0, (parseFloat(m.pending_pieces) || 0) - n);
          }
          alert(d.message || 'تم التحويل بنجاح.');
        })
        .catch((err) => {
          alert(err?.response?.data?.message || 'تعذر تحويل الكود للفرع.');
        })
        .finally(() => {
          this.printModal.assigning = false;
        });
    },
    assignCombinedLabelToBranch() {
      if (!this.combineModal.labelId || !this.combineModal.assignBranchId || this.combineModal.assigning) return;
      this.combineModal.assigning = true;
      window.axios
        .post(route('admin.raw-materials.labels.assign-to-branch'), {
          label_id: this.combineModal.labelId,
          branch_id: Number(this.combineModal.assignBranchId),
        })
        .then((res) => {
          const d = res.data || {};
          this.combineModal.assigned = true;
          this.combineModal.assignedBranchName = d.branch_name || '';
          alert(d.message || 'تم التحويل بنجاح.');
        })
        .catch((err) => {
          alert(err?.response?.data?.message || 'تعذر تحويل الكود للفرع.');
        })
        .finally(() => {
          this.combineModal.assigning = false;
        });
    },
    toggleCombineSelection(id) {
      const idx = this.combineModal.selectedIds.indexOf(id);
      if (idx >= 0) {
        this.combineModal.selectedIds.splice(idx, 1);
      } else {
        this.combineModal.selectedIds.push(id);
      }
    },
    submitCombinedLabel() {
      if (this.combineModal.selectedIds.length < 2) {
        alert('اختر كودين على الأقل.');
        return;
      }

      this.combineModal.processing = true;

      window.axios
        .post(route('admin.raw-materials.combined-labels.store'), {
          label_ids: this.combineModal.selectedIds,
        })
        .then((res) => {
          const d = res.data || {};
          const bundledIds = [...this.combineModal.selectedIds];

          this.pendingLabelsLocal = this.pendingLabelsLocal.filter(
            (row) => !bundledIds.includes(row.id)
          );

          this.combineModal.created = true;
          this.combineModal.labelId = d.id;
          this.combineModal.label_code = d.label_code || '';
          this.combineModal.resultItems = d.items || [];
          this.combineModal.selectedIds = [];
          this.combineModal.assignBranchId = '';
          this.combineModal.assigned = false;
          this.combineModal.assignedBranchName = '';

          this.$nextTick(() => {
            if (!this.combineModal.label_code) return;
            renderPreviewBarcode(this.$refs.combinedBarcodeSvgPreview, this.combineModal.label_code);
            renderPrintBarcode(this.$refs.combinedBarcodeSvgPrint, this.combineModal.label_code);
          });
        })
        .catch((err) => {
          const msg = err?.response?.data?.message || 'حدث خطأ أثناء تجميع الأكواد.';
          alert(msg);
        })
        .finally(() => {
          this.combineModal.processing = false;
        });
    },
    doPrintCombined() {
      window.print();
    },
    doPrint() {
      window.print();
    },
    submitPrintLabel() {
      const n = parseFloat(this.printModal.piece_count);
      if (!this.printModal.materialId || !n || n < 0.001) {
        alert('أدخل عدد قطع صالحاً.');
        return;
      }

      // AJAX call to avoid redirect to another page (easy UX for testing).
      window.axios
        .post(route('admin.raw-materials.labels.store', this.printModal.materialId), {
          piece_count: n,
        })
        .then((res) => {
          const d = res.data || {};
          this.printModal.created = true;
          this.printModal.labelId = d.id || null;
          this.printModal.label_code = d.label_code || '';
          this.printModal.consume_amount = d.consume_amount || null;
          this.printModal.unit = d.unit || '';
          this.printModal.assignBranchId = '';
          this.printModal.assigned = false;
          this.printModal.assignedBranchName = '';

          // Update pending pieces immediately on the list.
          const m = this.rawMaterialsLocal.find((x) => x.id === this.printModal.materialId);
          if (m) {
            m.pending_pieces = (parseFloat(m.pending_pieces) || 0) + n;
          }

          this.pendingLabelsLocal.unshift({
            id: d.id,
            label_code: d.label_code,
            product_id: this.printModal.materialId,
            product_name: d.product_name || this.printModal.materialName,
            piece_count: parseFloat(d.piece_count) || n,
            consume_amount: parseFloat(d.consume_amount) || 0,
            unit: d.unit || '',
            consume_unit: d.consume_unit || '',
            created_at: new Date().toLocaleString('ar-EG'),
          });

          this.$nextTick(() => {
            if (!this.printModal.label_code) return;
            const previewEl = this.$refs.barcodeSvgPreview;
            const printEl = this.$refs.barcodeSvgPrint;

            if (previewEl) {
              renderPreviewBarcode(previewEl, this.printModal.label_code);
            }
            if (printEl) {
              renderPrintBarcode(printEl, this.printModal.label_code);
            }
          });
        })
        .catch((err) => {
          const msg = err?.response?.data?.message || 'حدث خطأ أثناء تكويد الباركود.';
          alert(msg);
        });
    },
    deleteMaterial(id) {
      if (confirm("هل أنت متأكد من حذف هذه المادة الخام؟")) {
        router.delete(route("admin.raw-materials.destroy", id));
      }
    },
    formatBranchStockNum(n) {
      if (Number.isNaN(n)) return '';
      return n % 1 === 0 ? n : parseFloat(n.toFixed(4));
    },
    branchQpu(m) {
      const qpu = parseFloat(m.quantity_per_unit);
      return qpu > 0 ? qpu : 1;
    },
    startBranchStockEdit(m) {
      const pieces = parseFloat(m.branch_stock_pieces) || 0;
      const consume = parseFloat(m.branch_stock_consume) || 0;
      this.branchStockEdit = {
        productId: m.id,
        pieces: this.formatBranchStockNum(pieces),
        consume: this.formatBranchStockNum(consume),
      };
    },
    cancelBranchStockEdit() {
      this.branchStockEdit = { productId: null, pieces: 0, consume: 0 };
    },
    onBranchPiecesInput(m, event) {
      const raw = event.target.value;
      const pieces = raw === '' ? NaN : parseFloat(raw);
      this.branchStockEdit.pieces = raw === '' ? '' : pieces;
      if (Number.isNaN(pieces)) {
        this.branchStockEdit.consume = '';
        return;
      }
      this.branchStockEdit.consume = this.formatBranchStockNum(pieces * this.branchQpu(m));
    },
    onBranchConsumeInput(m, event) {
      const raw = event.target.value;
      const consume = raw === '' ? NaN : parseFloat(raw);
      this.branchStockEdit.consume = raw === '' ? '' : consume;
      if (Number.isNaN(consume)) {
        this.branchStockEdit.pieces = '';
        return;
      }
      const qpu = this.branchQpu(m);
      this.branchStockEdit.pieces = this.formatBranchStockNum(consume / qpu);
    },
    saveBranchStock(m) {
      if (!this.branchDetail?.branch_id) return;
      const consume = parseFloat(this.branchStockEdit.consume);
      if (Number.isNaN(consume) || consume < 0) {
        alert('أدخل كمية استهلاكية صالحة (0 أو أكثر).');
        return;
      }
      this.branchStockSaving = true;
      router.put(
        route('admin.raw-materials.branch-stock.update', {
          branch: this.branchDetail.branch_id,
          raw_material: m.id,
        }),
        {
          stock_consume: consume,
          category_id: this.filterCategoryId || undefined,
        },
        {
          preserveScroll: true,
          onFinish: () => {
            this.branchStockSaving = false;
            this.cancelBranchStockEdit();
          },
        }
      );
    },
    startInventoryCount() {
      if (!this.isSuperAdmin || !this.branchDetail?.branch_id || this.startingInventory) return;
      if (
        !confirm(
          `بدء جرد لمخزون فرع «${this.branchDetail.branch_name}»؟\n\nسيتم تصوير أرصدة النظام الحالية ثم تدخل الكميات الفعلية.`
        )
      ) {
        return;
      }
      this.startingInventory = true;
      router.post(
        route('admin.raw-materials.inventory-counts.start', this.branchDetail.branch_id),
        {},
        {
          onFinish: () => {
            this.startingInventory = false;
          },
        }
      );
    },
    isStockLow(material) {
        if (!material.stock_alert_threshold) return false;
        return parseFloat(material.stock) <= parseFloat(material.stock_alert_threshold);
    },
    isStockNegative(material) {
      return parseFloat(material.stock) < 0;
    },
    formatStockUnits(material) {
      if (!material.quantity_per_unit) return material.stock;
      const u = parseFloat(material.stock) / parseFloat(material.quantity_per_unit);
      return u % 1 === 0 ? u : parseFloat(u).toFixed(2);
    },
    formatStockConsume(material) {
      const s = parseFloat(material.stock);
      return s % 1 === 0 ? s : s.toFixed(2);
    },
    formatPendingPieces(material) {
      const p = parseFloat(material.pending_pieces);
      if (Number.isNaN(p)) return '0';
      return p % 1 === 0 ? p : p.toFixed(2);
    },
    formatQuantityPerUnit(material) {
      const q = parseFloat(material.quantity_per_unit);
      if (!q && q !== 0) return '—';
      return q % 1 === 0 ? q : q.toFixed(2);
    },
    formatAlertThreshold(material) {
      if (material.stock_alert_threshold == null || material.stock_alert_threshold === '') return 'لم يحدد';
      const t = parseFloat(material.stock_alert_threshold);
      if (material.quantity_per_unit) {
        const qpu = parseFloat(material.quantity_per_unit);
        const units = t / qpu;
        const u = units % 1 === 0 ? units : parseFloat(units).toFixed(2);
        return u + ' ' + (material.unit || 'قطعة');
      }
      return t + ' ' + (material.consume_unit || '');
    },
  },
};
</script>

<style scoped>
.btn-primary {
  @apply bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-lg transition shadow-md;
}
.btn-gray {
  @apply bg-gray-500 hover:bg-gray-600 text-white font-bold py-2 px-4 rounded-lg transition shadow-md;
}
.btn-blue {
  @apply bg-sky-600 hover:bg-sky-700 text-white font-bold py-2 px-4 rounded-lg transition shadow-md;
}
.btn-blue-outline {
  @apply border-2 border-sky-600 text-sky-700 hover:bg-sky-50 font-bold py-2 px-4 rounded-lg transition;
}
.btn-indigo {
  @apply bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded-lg transition shadow-md disabled:opacity-50 disabled:cursor-not-allowed;
}
.btn-yellow {
  @apply bg-yellow-500 hover:bg-yellow-600 text-white font-bold py-2 px-4 rounded-lg transition;
}
.btn-green {
  @apply bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-4 rounded-lg transition;
}
.btn-red {
  @apply bg-red-600 hover:bg-red-700 text-white font-bold py-2 px-4 rounded-lg transition;
}

/* Styles for responsive table */
@media (max-width: 640px) {
  td[data-label]::before {
    content: attr(data-label) " :";
    font-weight: bold;
    display: inline-block;
    margin-right: 0.5rem; /* Equivalent to mr-2 in Tailwind */
    min-width: 140px; /* Adjust as needed */
    text-align: right;
  }

  td.p-4 {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-top: 0.75rem;
    padding-bottom: 0.75rem;
    border-bottom: 1px solid #e5e7eb; /* gray-200 */
  }
  
  td > * {
    flex-grow: 1;
    text-align: left;
  }
  
  td > .flex {
      justify-content: flex-end;
  }

  tr.block:last-child td:last-child {
    border-bottom: none;
  }
}
</style>
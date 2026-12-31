<script setup>
import { ref, computed, watch, nextTick } from 'vue';
import { useForm, usePage, router } from '@inertiajs/vue3';
import JsBarcode from 'jsbarcode';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import { translateSize } from '@/utils/productSizes';

const props = defineProps({
    fridge: { type: Object, required: true },
    isCentralView: { type: Boolean, default: true },
    canManage: { type: Boolean, default: false },
    canDirectAssign: { type: Boolean, default: false },
    hubBranches: { type: Array, default: () => [] },
    fridgeBarcodeSaleEnabled: { type: Boolean, default: false },
    fridgeFifoCashierAlertEnabled: { type: Boolean, default: false },
    fridgeExpiryWasteEnabled: { type: Boolean, default: false },
    viewScope: { type: String, default: 'central' },
});

const page = usePage();
const configs = ref([...(props.fridge?.configs || [])]);
const archivedConfigs = ref([...(props.fridge?.archivedConfigs || [])]);
const shelfLifeModal = ref({
    open: false,
    configId: null,
    productName: '',
    days: '',
    enabled: false,
});
const stockAlertModal = ref({
    open: false,
    configId: null,
    productName: '',
    qty: '',
    enabled: false,
});
const stockAlertRecipientsModal = ref({
    open: false,
    userIds: [],
});
const showConfigForm = ref(false);
const editingConfig = ref(null);
const printModal = ref({
    open: false,
    configId: null,
    labelId: null,
    productName: '',
    unit_count: 1,
    ingredient_mode: 'custom',
    label_code: '',
    created: false,
    assignBranchId: '',
    assigning: false,
    assigned: false,
    assignedBranchName: '',
});
const barcodeSvg = ref(null);

/** @type {import('vue').Ref<Record<number, { selected: boolean, unit_count: number }>>} */
const rowSelection = ref({});

const combinedModal = ref({
    open: false,
    created: false,
    label_code: '',
    labelId: null,
    resultLines: [],
    ingredient_mode: 'custom',
    assignBranchId: '',
    assigning: false,
    assigned: false,
    assignedBranchName: '',
});
const combinedBarcodeSvg = ref(null);
const branchStockEdit = ref({ configId: null, quantity: '' });
const branchStockSaving = ref(false);

const selectedRows = computed(() =>
    configs.value.filter((c) => rowSelection.value[c.id]?.selected)
);

const allRowsSelected = computed(() => {
    if (!configs.value.length) return false;
    return configs.value.every((c) => rowSelection.value[c.id]?.selected);
});

function initRowSelection() {
    const next = { ...rowSelection.value };
    configs.value.forEach((c) => {
        if (!next[c.id]) {
            next[c.id] = { selected: false, unit_count: 1 };
        }
    });
    rowSelection.value = next;
}

watch(configs, () => initRowSelection(), { immediate: true });

function toggleSelectAll() {
    const select = !allRowsSelected.value;
    const next = { ...rowSelection.value };
    configs.value.forEach((c) => {
        next[c.id] = { ...next[c.id], selected: select, unit_count: next[c.id]?.unit_count ?? 1 };
    });
    rowSelection.value = next;
}

function openCombinedModal() {
    if (selectedRows.value.length < 2) {
        alert('اختر منتجين على الأقل من الجدول (مربع الاختيار).');
        return;
    }
    combinedModal.value = {
        open: true,
        created: false,
        label_code: '',
        labelId: null,
        resultLines: [],
        ingredient_mode: 'custom',
        assignBranchId: '',
        assigning: false,
        assigned: false,
        assignedBranchName: '',
    };
}

function submitCombinedPrint() {
    const items = selectedRows.value.map((c) => ({
        fridge_product_config_id: c.id,
        unit_count: parseFloat(rowSelection.value[c.id]?.unit_count) || 1,
        ingredient_mode: combinedIngredientMode(c),
    }));

    window.axios
        .post(route('admin.fridge.combined-labels.store'), { items })
        .then((res) => {
            const d = res.data || {};
            combinedModal.value.created = true;
            combinedModal.value.label_code = d.label_code || '';
            combinedModal.value.labelId = d.id || null;
            combinedModal.value.resultLines = d.items || [];
            combinedModal.value.assignBranchId = '';
            combinedModal.value.assigned = false;
            combinedModal.value.assignedBranchName = '';

            items.forEach((item) => {
                const c = configs.value.find((x) => x.id === item.fridge_product_config_id);
                if (c) {
                    c.pending_units = (parseFloat(c.pending_units) || 0) + item.unit_count;
                }
            });

            const next = { ...rowSelection.value };
            selectedRows.value.forEach((c) => {
                next[c.id] = { selected: false, unit_count: 1 };
            });
            rowSelection.value = next;

            nextTick(() => renderBarcode(combinedBarcodeSvg.value, combinedModal.value.label_code));
        })
        .catch((err) => alert(err?.response?.data?.message || 'حدث خطأ.'));
}

function assignFridgeLabel(modalRef) {
    if (!modalRef.value.labelId || !modalRef.value.assignBranchId || modalRef.value.assigning) return;
    modalRef.value.assigning = true;
    window.axios
        .post(route('admin.fridge.labels.assign-to-branch'), {
            label_id: modalRef.value.labelId,
            branch_id: Number(modalRef.value.assignBranchId),
        })
        .then((res) => {
            const d = res.data || {};
            modalRef.value.assigned = true;
            modalRef.value.assignedBranchName = d.branch_name || '';
            if (modalRef === printModal) {
                const c = configs.value.find((x) => x.id === printModal.value.configId);
                if (c) {
                    const n = parseFloat(printModal.value.unit_count) || 0;
                    c.pending_units = Math.max(0, (parseFloat(c.pending_units) || 0) - n);
                }
            } else if (modalRef === combinedModal) {
                (combinedModal.value.resultLines || []).forEach((row) => {
                    const c = configs.value.find((x) => x.id === row.fridge_product_config_id);
                    if (c) {
                        const n = parseFloat(row.unit_count) || 0;
                        c.pending_units = Math.max(0, (parseFloat(c.pending_units) || 0) - n);
                    }
                });
            }
            alert(d.message || 'تم التحويل بنجاح.');
        })
        .catch((err) => {
            alert(err?.response?.data?.message || 'تعذر تحويل الكود للفرع.');
        })
        .finally(() => {
            modalRef.value.assigning = false;
        });
}

function assignPrintLabelToBranch() {
    assignFridgeLabel(printModal);
}

function assignCombinedLabelToBranch() {
    assignFridgeLabel(combinedModal);
}

const deductModes = [
    { value: 'none', label: 'بدون سحب مقادير' },
    { value: 'all', label: 'كل المقادير' },
    { value: 'custom', label: 'مقادير محددة' },
];

function defaultIngredientMode(cfg) {
    if (cfg?.deduct_on_sale === 'all' || cfg?.deduct_on_sale === 'custom' || cfg?.deduct_on_sale === 'none') {
        return cfg.deduct_on_sale;
    }
    return 'custom';
}

function combinedIngredientMode(cfg) {
    if (combinedModal.value.ingredient_mode === 'all') return 'all';
    return defaultIngredientMode(cfg);
}

function ingredientModeLabel(mode) {
    if (mode === 'all') return 'كل مقادير المنتج';
    if (mode === 'custom') return 'المقادير المحددة';
    if (mode === 'none') return 'بدون خصم مقادير';
    return 'حسب إعداد المنتج';
}

const selectedCategoryId = ref('');

const configForm = useForm({
    product_id: '',
    size: '',
    deduct_on_sale: 'none',
    ingredient_rules: [],
});

watch(() => props.fridge?.configs, (v) => {
    if (v) configs.value = [...v];
}, { deep: true });

watch(() => props.fridge?.archivedConfigs, (v) => {
    if (v) archivedConfigs.value = [...v];
}, { deep: true });

const selectedProduct = computed(() =>
    (props.fridge?.finishedProducts || []).find((p) => String(p.id) === String(configForm.product_id))
);

const categorySelectOptions = computed(() =>
    (props.fridge?.categories || []).map((c) => ({
        value: c.id,
        label: c.name,
    }))
);

const productsInCategory = computed(() => {
    if (!selectedCategoryId.value) {
        return [];
    }
    return (props.fridge?.finishedProducts || []).filter(
        (p) => String(p.category_id) === String(selectedCategoryId.value)
    );
});

const productSelectOptions = computed(() =>
    productsInCategory.value.map((p) => ({
        value: p.id,
        label: p.name,
    }))
);

const sizeSelectOptions = computed(() =>
    (selectedProduct.value?.sizes || []).map((s) => ({
        value: s,
        label: translateSize(s),
    }))
);

async function loadIngredients() {
    if (!configForm.product_id) {
        configForm.ingredient_rules = [];
        return;
    }
    const res = await window.axios.get(route('admin.fridge.ingredients'), {
        params: { product_id: configForm.product_id, size: configForm.size || '' },
    });
    const list = res.data?.ingredients || [];
    const prev = {};
    configForm.ingredient_rules.forEach((r) => {
        prev[r.raw_material_id] = r;
    });
    configForm.ingredient_rules = list.map((ing) => ({
        raw_material_id: ing.raw_material_id,
        name: ing.name,
        quantity_consumed: ing.quantity_consumed,
        consume_unit: ing.consume_unit || '',
        deduct_on_sale: !!prev[ing.raw_material_id]?.deduct_on_sale,
        show_on_coding: !!prev[ing.raw_material_id]?.show_on_coding,
    }));
}

watch(selectedCategoryId, () => {
    if (!editingConfig.value) {
        configForm.product_id = '';
        configForm.size = '';
        configForm.ingredient_rules = [];
    }
});

watch(
    () => configForm.product_id,
    () => {
        if (!editingConfig.value && selectedProduct.value) {
            const sizes = selectedProduct.value.sizes || [];
            configForm.size = sizes.length ? sizes[0] : '';
        }
    }
);

watch([() => configForm.product_id, () => configForm.size], () => {
    if (showConfigForm.value && configForm.product_id) {
        loadIngredients();
    }
});

watch(
    () => configForm.deduct_on_sale,
    () => {
        if (showConfigForm.value && configForm.product_id) {
            loadIngredients();
        }
    }
);

function openNewConfig() {
    editingConfig.value = null;
    selectedCategoryId.value = '';
    configForm.reset();
    configForm.deduct_on_sale = 'none';
    configForm.ingredient_rules = [];
    showConfigForm.value = true;
}

async function openEditConfig(cfg) {
    editingConfig.value = cfg;
    const product = (props.fridge?.finishedProducts || []).find((p) => p.id === cfg.product_id);
    selectedCategoryId.value = product?.category_id ? String(product.category_id) : '';
    configForm.product_id = cfg.product_id;
    configForm.size = cfg.size || '';
    configForm.deduct_on_sale = cfg.deduct_on_sale;
    showConfigForm.value = true;

    await loadIngredients();
    const existing = {};
    (cfg.ingredient_rules || []).forEach((r) => {
        existing[r.raw_material_id] = r;
    });
    configForm.ingredient_rules = configForm.ingredient_rules.map((ing) => ({
        ...ing,
        deduct_on_sale: !!existing[ing.raw_material_id]?.deduct_on_sale,
        show_on_coding: !!existing[ing.raw_material_id]?.show_on_coding,
    }));
}

function buildIngredientRulesPayload() {
    return configForm.ingredient_rules
        .filter((r) => r.show_on_coding || (configForm.deduct_on_sale === 'custom' && r.deduct_on_sale))
        .map((r) => ({
            raw_material_id: r.raw_material_id,
            deduct_on_sale: configForm.deduct_on_sale === 'custom' && !!r.deduct_on_sale,
            show_on_coding: !!r.show_on_coding,
        }));
}

function submitConfig() {
    if (!editingConfig.value && !selectedCategoryId.value) {
        alert('اختر الفئة أولاً.');
        return;
    }
    if (!editingConfig.value && !configForm.product_id) {
        alert('اختر المنتج.');
        return;
    }
    if (!editingConfig.value && sizeSelectOptions.value.length && !configForm.size) {
        alert('اختر المقاس.');
        return;
    }
    if (configForm.deduct_on_sale === 'custom') {
        const any = configForm.ingredient_rules.some((r) => r.deduct_on_sale);
        if (!configForm.ingredient_rules.length || !any) {
            alert('اختر مقاديراً واحدة على الأقل تُخصم عند البيع.');
            return;
        }
    }
    const payload = {
        product_id: configForm.product_id,
        size: configForm.size || '',
        deduct_on_sale: configForm.deduct_on_sale,
        ingredient_rules: buildIngredientRulesPayload(),
    };
    if (editingConfig.value) {
        router.put(route('admin.fridge.configs.update', editingConfig.value.id), payload, {
            preserveScroll: true,
            onSuccess: () => {
                showConfigForm.value = false;
            },
        });
    } else {
        router.post(route('admin.fridge.configs.store'), payload, {
            preserveScroll: true,
            onSuccess: () => {
                showConfigForm.value = false;
            },
        });
    }
}

const showConfigIngredients = computed(() => !!configForm.product_id);

function archiveConfig(id) {
    if (!confirm('أرشفة هذا المنتج؟ لن يظهر في جدول المخزون ولا في خانة التلاجة بالكاشير.')) return;
    router.post(route('admin.fridge.configs.archive', id), {}, { preserveScroll: true });
}

function restoreConfig(id) {
    if (!confirm('استعادة هذا المنتج من الأرشيف؟')) return;
    router.post(route('admin.fridge.configs.restore', id), {}, { preserveScroll: true });
}

function deleteArchivedConfig(id) {
    if (!confirm('حذف هذا المنتج نهائياً من الأرشيف؟ لا يمكن التراجع.')) return;
    router.delete(route('admin.fridge.configs.destroy', id), { preserveScroll: true });
}

function toggleClosingCountExclusion(cfg) {
    const next = !cfg.exclude_from_closing_count;
    const msg = next
        ? 'استثناء هذا المنتج من جرد التلاجة في التقفيلة؟ سيبقى ظاهراً في المخزون والكاشير.'
        : 'إعادة إدراج هذا المنتج في جرد التلاجة في التقفيلة؟';
    if (!confirm(msg)) return;
    router.post(route('admin.fridge.configs.closing-count-exclusion', cfg.id), {}, { preserveScroll: true });
}

function toggleBarcodeSaleExclusion(cfg) {
    const next = !cfg.exclude_from_barcode_sale;
    const msg = next
        ? 'استثناء هذا المنتج من البيع بالباركود؟ سيُضاف يدوياً من الكاشير بدون مسح.'
        : 'إلزام هذا المنتج بمسح باركود الوحدة عند البيع؟';
    if (!confirm(msg)) return;
    router.post(route('admin.fridge.configs.barcode-sale-exclusion', cfg.id), {}, { preserveScroll: true });
}

function toggleFifoCashierAlert(cfg) {
    const next = !cfg.fifo_cashier_alert_enabled;
    const msg = next
        ? 'تفعيل تنبيه FIFO لهذا المنتج عند مسح وحدة أحدث ووجود وحدات أقدم؟'
        : 'إيقاف تنبيه FIFO لهذا المنتج في الكاشير؟';
    if (!confirm(msg)) return;
    router.post(route('admin.fridge.configs.fifo-cashier-alert', cfg.id), {}, { preserveScroll: true });
}

function openShelfLifeModal(cfg) {
    const days = cfg.shelf_life_days != null ? Number(cfg.shelf_life_days) : null;
    shelfLifeModal.value = {
        open: true,
        configId: cfg.id,
        productName: cfg.product_name + (cfg.size ? ` (${translateSize(cfg.size)})` : ''),
        days: days ? String(days) : '2',
        enabled: !!days,
    };
}

function closeShelfLifeModal() {
    shelfLifeModal.value.open = false;
}

function stockAlertLabel(cfg) {
    if (cfg?.stock_alert_qty === null || cfg?.stock_alert_qty === undefined || cfg?.stock_alert_qty === '') {
        return 'بدون تنبيه كمية';
    }
    return `تنبيه عند ${formatSalesQty(cfg.stock_alert_qty)}`;
}

function openStockAlertModal(cfg) {
    const qty = cfg.stock_alert_qty != null ? Number(cfg.stock_alert_qty) : null;
    stockAlertModal.value = {
        open: true,
        configId: cfg.id,
        productName: cfg.product_name + (cfg.size ? ` (${translateSize(cfg.size)})` : ''),
        qty: qty !== null && Number.isFinite(qty) ? String(qty) : '5',
        enabled: qty !== null,
    };
}

function closeStockAlertModal() {
    stockAlertModal.value.open = false;
}

function saveStockAlertFromModal() {
    const modal = stockAlertModal.value;
    if (!modal.configId) return;

    let next = null;
    if (modal.enabled) {
        next = parseFloat(String(modal.qty || '').trim());
        if (!Number.isFinite(next) || next < 0) {
            alert('أدخل كمية تنبيه صحيحة.');
            return;
        }
    }

    router.post(
        route('admin.fridge.configs.stock-alert', modal.configId),
        { stock_alert_qty: next },
        {
            preserveScroll: true,
            onSuccess: () => {
                stockAlertModal.value.open = false;
            },
        }
    );
}

function openStockAlertRecipientsModal() {
    stockAlertRecipientsModal.value = {
        open: true,
        userIds: [...(props.fridge?.stock_alert_recipient_ids || [])].map((id) => Number(id)),
    };
}

function toggleStockAlertRecipient(userId) {
    const id = Number(userId);
    const current = stockAlertRecipientsModal.value.userIds;
    stockAlertRecipientsModal.value.userIds = current.includes(id)
        ? current.filter((x) => x !== id)
        : [...current, id];
}

function saveStockAlertRecipients() {
    router.post(
        route('admin.fridge.stock-alert-recipients'),
        { user_ids: stockAlertRecipientsModal.value.userIds },
        {
            preserveScroll: true,
            onSuccess: () => {
                stockAlertRecipientsModal.value.open = false;
            },
        }
    );
}

function saveShelfLifeFromModal() {
    const modal = shelfLifeModal.value;
    if (!modal.configId) return;

    let next = null;
    if (modal.enabled) {
        next = parseInt(String(modal.days || '').trim(), 10);
        if (!Number.isFinite(next) || next < 1 || next > 90) {
            alert('أدخل عدد أيام بين 1 و 90.');
            return;
        }
    }

    router.post(
        route('admin.fridge.configs.shelf-life', modal.configId),
        { shelf_life_days: next },
        {
            preserveScroll: true,
            onSuccess: () => {
                shelfLifeModal.value.open = false;
            },
        }
    );
}

function openPrint(cfg) {
    printModal.value = {
        open: true,
        configId: cfg.id,
        labelId: null,
        productName: cfg.product_name + (cfg.size ? ` (${translateSize(cfg.size)})` : ''),
        unit_count: 1,
        ingredient_mode: defaultIngredientMode(cfg),
        label_code: '',
        created: false,
        assignBranchId: '',
        assigning: false,
        assigned: false,
        assignedBranchName: '',
    };
}

function submitPrint() {
    const n = parseFloat(printModal.value.unit_count);
    if (!printModal.value.configId || !n || n < 0.001) {
        alert('أدخل عدداً صالحاً.');
        return;
    }
    window.axios
        .post(route('admin.fridge.labels.store', printModal.value.configId), {
            unit_count: n,
            ingredient_mode: printModal.value.ingredient_mode,
        })
        .then((res) => {
            printModal.value.created = true;
            printModal.value.label_code = res.data?.label_code || '';
            printModal.value.labelId = res.data?.id || null;
            if (res.data?.unit_count != null) {
                printModal.value.unit_count = parseFloat(res.data.unit_count) || n;
            }
            printModal.value.assignBranchId = '';
            printModal.value.assigned = false;
            printModal.value.assignedBranchName = '';
            const c = configs.value.find((x) => x.id === printModal.value.configId);
            if (c) {
                c.pending_units = (parseFloat(c.pending_units) || 0) + n;
            }
            nextTick(() => renderBarcode(barcodeSvg.value, printModal.value.label_code));
        })
        .catch((err) => {
            alert(err?.response?.data?.message || 'حدث خطأ.');
        });
}

function renderBarcode(el, code) {
    if (!el || !code) return;
    try {
        while (el.firstChild) el.removeChild(el.firstChild);
        JsBarcode(el, code, { format: 'CODE128', width: 2, height: 72, displayValue: false, margin: 8 });
    } catch (e) {
        console.error(e);
    }
}

function saleModeLabel(mode) {
    return deductModes.find((m) => m.value === mode)?.label || mode;
}

function formatIngredientQty(qty) {
    const n = parseFloat(qty);
    if (Number.isNaN(n)) return '—';
    return n % 1 === 0 ? String(n) : n.toFixed(2);
}

function codingIngredientsFor(cfg, unitCount, mode) {
    if (!cfg || mode === 'none') return [];
    const n = parseFloat(unitCount);
    if (!n || n < 0.001) return [];
    const recipe = cfg.recipe_ingredients || [];
    const shown = recipe.filter((row) => row.show_on_coding);
    if (!shown.length) return [];

    let allowedIds = null;
    if (mode === 'custom') {
        const customIds = recipe.filter((row) => row.deduct_on_sale).map((row) => row.raw_material_id);
        if (!(customIds.length === 0 && cfg.deduct_on_sale === 'all')) {
            allowedIds = new Set(customIds);
        }
    }

    return shown
        .filter((row) => !allowedIds || allowedIds.has(row.raw_material_id))
        .map((row) => ({
            ...row,
            total: n * (parseFloat(row.quantity_consumed) || 0),
        }));
}

function codingIngredientLine(ing) {
    const unit = ing.consume_unit ? ` ${ing.consume_unit}` : '';
    return `${ing.name}: ${formatIngredientQty(ing.total)}${unit}`;
}

const printModalConfig = computed(() =>
    configs.value.find((x) => x.id === printModal.value.configId) || null
);

const printModalCodingIngredients = computed(() =>
    codingIngredientsFor(printModalConfig.value, printModal.value.unit_count, printModal.value.ingredient_mode)
);

function stockForConfig(cfg) {
    const row = (props.fridge?.stocks || []).find(
        (s) => s.product_id === cfg.product_id && (s.size || '') === (cfg.size || '')
    );
    return row ? row.quantity : 0;
}

function stockQtyClass(qty) {
    const n = parseFloat(qty);
    if (Number.isNaN(n) || n > 0) return 'text-cyan-800 font-semibold';
    if (n === 0) return 'text-amber-700 font-semibold';
    return 'text-red-600 font-semibold';
}

function expiredQtyOf(row) {
    const n = parseFloat(row?.expired_qty ?? 0);
    return Number.isNaN(n) ? 0 : n;
}

const canEditBranchStock = computed(() => {
    const roles = page.props?.auth?.user?.roles || [];
    return !props.isCentralView && roles.includes('super admin');
});

function canManuallyEditStock(cfg) {
    // مع تفعيل البيع بالباركود: المخزون يُحسب من وحدات in_stock ولا يُعدَّل يدويًا
    if (props.fridgeBarcodeSaleEnabled && !cfg?.exclude_from_barcode_sale) {
        return false;
    }
    return true;
}

const canToggleClosingExclusion = computed(() => {
    const roles = page.props?.auth?.user?.roles || [];
    return props.isCentralView && roles.includes('super admin');
});

function startBranchStockEdit(cfg) {
    branchStockEdit.value = {
        configId: cfg.id,
        quantity: stockForConfig(cfg),
    };
}

function cancelBranchStockEdit() {
    branchStockEdit.value = { configId: null, quantity: '' };
}

function saveBranchStock(cfg) {
    const branchId = parseInt(props.viewScope, 10);
    const quantity = parseFloat(branchStockEdit.value.quantity);
    if (!branchId || Number.isNaN(quantity)) {
        alert('أدخل كمية صحيحة.');
        return;
    }

    branchStockSaving.value = true;
    router.put(route('admin.fridge.branch-stock.update', { branch: branchId, config: cfg.id }), {
        quantity,
    }, {
        preserveScroll: true,
        onFinish: () => {
            branchStockSaving.value = false;
            cancelBranchStockEdit();
        },
    });
}

function goToBranchScope(branchId) {
    router.get(route('admin.raw-materials.index'), {
        tab: 'fridge',
        view_scope: String(branchId),
        ...salesQueryParams(),
    }, { preserveState: false });
}

const salesMode = ref(props.fridge?.sales_period?.mode || 'week');
const salesDate = ref(props.fridge?.sales_period?.date || '');
const salesFrom = ref(props.fridge?.sales_period?.from || '');
const salesTo = ref(props.fridge?.sales_period?.to || '');

watch(() => props.fridge?.sales_period, (period) => {
    if (!period) return;
    salesMode.value = period.mode || 'week';
    salesDate.value = period.date || '';
    salesFrom.value = period.from || '';
    salesTo.value = period.to || '';
}, { deep: true });

const salesPeriodLabel = computed(() => props.fridge?.sales_period?.label || 'آخر 7 أيام');

function salesQueryParams() {
    const params = { sales_mode: salesMode.value };
    if (salesMode.value === 'day' && salesDate.value) {
        params.sales_date = salesDate.value;
    }
    if (salesMode.value === 'range') {
        if (salesFrom.value) params.sales_from = salesFrom.value;
        if (salesTo.value) params.sales_to = salesTo.value;
    }
    return params;
}

function applySalesPeriod() {
    router.get(route('admin.raw-materials.index'), {
        tab: 'fridge',
        view_scope: props.viewScope || 'central',
        ...salesQueryParams(),
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function formatSalesQty(n) {
    const x = Number(n) || 0;
    return Number.isInteger(x) ? String(x) : x.toFixed(2);
}
</script>

<template>
    <div class="space-y-6">
        <div v-if="page.props.flash?.success" class="bg-green-100 border border-green-300 text-green-900 px-4 py-3 rounded-lg text-sm no-print">
            {{ page.props.flash.success }}
        </div>
        <div v-if="page.props.errors?.fridge" class="bg-red-100 border border-red-300 text-red-900 px-4 py-3 rounded-lg text-sm no-print">
            {{ page.props.errors.fridge }}
        </div>

        <div class="flex flex-wrap justify-between items-center gap-3 no-print">
            <p class="text-gray-600 text-sm max-w-2xl">
                التكويد يُنشئ ملصقاً؛ عند مسحه في الفرع تُضاف الوحدات للتلاجة فقط (بدون خصم مقادير). عند البيع من الكاشير يُخصم من التلاجة حسب اختيار التكويد: المقادير المحددة أو كل مقادير المنتج.
                <span v-if="isCentralView" class="block mt-1 text-cyan-800 font-medium">
                    لمخزون فرع واحد بالتفصيل: اختر اسم الفرع من قائمة «عرض المخزون» أعلى الصفحة.
                </span>
            </p>
            <div v-if="canManage && isCentralView" class="flex flex-wrap gap-2">
                <button type="button" class="btn-amber" @click="openStockAlertRecipientsModal">
                    مستلمو تنبيه الكمية
                    <span v-if="(fridge.stock_alert_recipient_ids || []).length">({{ fridge.stock_alert_recipient_ids.length }})</span>
                </button>
                <button type="button" class="btn-primary" @click="openNewConfig">
                    ➕ إضافة منتج للتلاجة
                </button>
            </div>
        </div>

        <!-- مركزي: ملخص كل الفروع — كل المنتجات النشطة بما فيها الصفر والسالب -->
        <div v-if="isCentralView" class="bg-white border border-cyan-200 rounded-xl shadow-sm overflow-hidden">
            <div class="bg-cyan-700 text-white px-4 py-3 font-bold">مخزون التلاجة — كل الفروع</div>
            <div v-if="!fridge.stocksByBranch?.length" class="p-6 text-center text-gray-500 text-sm">لا توجد فروع.</div>
            <div v-else-if="!configs.length" class="p-6 text-center text-gray-500 text-sm">لا توجد منتجات مفعّلة للتلاجة حالياً.</div>
            <div v-else class="divide-y divide-gray-100">
                <div v-for="branch in fridge.stocksByBranch" :key="branch.branch_id" class="p-4">
                    <div class="flex flex-wrap justify-between items-center gap-2 mb-2">
                        <h4 class="font-bold text-gray-800">📍 {{ branch.branch_name }}</h4>
                        <div class="flex items-center gap-3 text-sm">
                            <span class="text-cyan-800 font-semibold">الإجمالي: {{ branch.total_units }} وحدة</span>
                            <button
                                type="button"
                                class="text-cyan-700 hover:text-cyan-900 underline text-xs"
                                @click="goToBranchScope(branch.branch_id)"
                            >
                                عرض تفصيلي
                            </button>
                        </div>
                    </div>
                    <p v-if="!branch.items.length" class="text-sm text-gray-500">لا توجد منتجات مفعّلة للتلاجة.</p>
                    <table v-else class="w-full text-sm border border-gray-200 rounded-lg overflow-hidden">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="p-2 text-right border-b">المنتج</th>
                                <th class="p-2 text-right border-b">المقاس</th>
                                <th class="p-2 text-center border-b">الكمية</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in branch.items" :key="item.product_id + '-' + item.size" class="border-b last:border-0">
                                <td class="p-2">{{ item.product_name }}</td>
                                <td class="p-2 text-gray-600">{{ translateSize(item.size) }}</td>
                                <td class="p-2 text-center" :class="stockQtyClass(item.quantity)">{{ item.quantity }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div v-else-if="fridge.stocks?.length" class="bg-cyan-50 border border-cyan-200 rounded-xl p-4">
            <h3 class="font-bold text-cyan-900 mb-3">مخزون التلاجة في هذا الفرع</h3>
            <ul class="space-y-2 text-sm">
                <li v-for="s in fridge.stocks" :key="s.product_id + '-' + s.size" class="flex justify-between">
                    <span>{{ s.product_name }} <span v-if="s.size" class="text-gray-500">({{ translateSize(s.size) }})</span></span>
                    <span class="font-bold" :class="stockQtyClass(s.quantity)">{{ s.quantity }} وحدة</span>
                </li>
            </ul>
        </div>
        <div v-else-if="!isCentralView" class="bg-gray-50 border border-gray-200 rounded-xl p-4 text-sm text-gray-600 text-center">
            لا يوجد مخزون في تلاجة هذا الفرع حالياً.
        </div>

        <div class="bg-white border border-slate-200 rounded-xl p-4 no-print space-y-3">
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">فترة المتوسط اليومي (بيع / هالك / تكويد)</label>
                    <select v-model="salesMode" class="border border-gray-300 rounded-lg p-2 text-sm bg-white min-w-[160px]">
                        <option value="week">آخر أسبوع</option>
                        <option value="yesterday">أمس</option>
                        <option value="day">يوم محدد</option>
                        <option value="range">من تاريخ → إلى تاريخ</option>
                    </select>
                </div>
                <div v-if="salesMode === 'day'">
                    <label class="block text-xs font-semibold text-gray-600 mb-1">اليوم</label>
                    <input v-model="salesDate" type="date" class="border border-gray-300 rounded-lg p-2 text-sm" />
                </div>
                <template v-if="salesMode === 'range'">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">من</label>
                        <input v-model="salesFrom" type="date" class="border border-gray-300 rounded-lg p-2 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">إلى</label>
                        <input v-model="salesTo" type="date" class="border border-gray-300 rounded-lg p-2 text-sm" />
                    </div>
                </template>
                <button type="button" class="btn-primary text-sm" @click="applySalesPeriod">تطبيق</button>
                <p class="text-sm text-gray-600 pb-2">{{ salesPeriodLabel }}</p>
            </div>
        </div>

        <div
            v-if="canManage && isCentralView && configs.length"
            class="flex flex-wrap items-center gap-3 mb-3 no-print"
        >
            <button
                type="button"
                class="bg-cyan-600 hover:bg-cyan-700 text-white font-bold py-2 px-4 rounded-lg disabled:opacity-40"
                :disabled="selectedRows.length < 2"
                @click="openCombinedModal"
            >
                🖨️ طباعة كود مجمّع
                <span v-if="selectedRows.length >= 2">({{ selectedRows.length }} منتجات)</span>
            </button>
            <span class="text-sm text-gray-600">حدّد منتجين أو أكثر من الجدول، ثم اضبط الكمية واطبع باركوداً واحداً.</span>
        </div>

        <div class="sm:hidden space-y-3">
            <div
                v-for="cfg in configs"
                :key="'mobile-' + cfg.id"
                class="bg-white border border-gray-200 rounded-xl shadow p-4"
                :class="{ 'ring-2 ring-cyan-200': rowSelection[cfg.id]?.selected }"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <div class="font-bold text-gray-900">{{ cfg.product_name }}</div>
                        <div class="text-sm text-gray-600 mt-1">المقاس: {{ translateSize(cfg.size) }}</div>
                        <div v-if="canToggleClosingExclusion" class="mt-2 flex flex-wrap gap-1.5">
                            <button
                                type="button"
                                class="fridge-flag"
                                :class="cfg.exclude_from_closing_count ? 'fridge-flag--muted' : 'fridge-flag--indigo'"
                                :title="cfg.exclude_from_closing_count ? 'معاد للجرد' : 'استثناء من الجرد'"
                                @click="toggleClosingCountExclusion(cfg)"
                            >
                                {{ cfg.exclude_from_closing_count ? 'مستثنى جرد' : 'في الجرد' }}
                            </button>
                            <button
                                v-if="fridgeBarcodeSaleEnabled"
                                type="button"
                                class="fridge-flag"
                                :class="cfg.exclude_from_barcode_sale ? 'fridge-flag--muted' : 'fridge-flag--cyan'"
                                :title="cfg.exclude_from_barcode_sale ? 'إلزام الباركود' : 'استثناء من الباركود'"
                                @click="toggleBarcodeSaleExclusion(cfg)"
                            >
                                {{ cfg.exclude_from_barcode_sale ? 'بيع يدوي' : 'باركود' }}
                            </button>
                            <button
                                v-if="fridgeFifoCashierAlertEnabled"
                                type="button"
                                class="fridge-flag"
                                :class="cfg.fifo_cashier_alert_enabled !== false ? 'fridge-flag--amber' : 'fridge-flag--muted'"
                                :title="cfg.fifo_cashier_alert_enabled !== false ? 'إيقاف تنبيه FIFO' : 'تفعيل تنبيه FIFO'"
                                @click="toggleFifoCashierAlert(cfg)"
                            >
                                {{ cfg.fifo_cashier_alert_enabled !== false ? 'FIFO' : 'بدون FIFO' }}
                            </button>
                            <button
                                v-if="fridgeExpiryWasteEnabled"
                                type="button"
                                class="fridge-flag"
                                :class="cfg.shelf_life_days ? 'fridge-flag--rose' : 'fridge-flag--muted'"
                                title="تعديل صلاحية المنتج"
                                @click="openShelfLifeModal(cfg)"
                            >
                                {{ cfg.shelf_life_days ? `صلاحية ${cfg.shelf_life_days} يوم عمل` : 'بدون صلاحية' }}
                            </button>
                        </div>
                        <div v-if="canManage && isCentralView" class="mt-2 flex flex-wrap gap-1.5">
                            <button
                                type="button"
                                class="fridge-flag"
                                :class="cfg.stock_alert_qty != null ? 'fridge-flag--amber' : 'fridge-flag--muted'"
                                title="تنبيه عند وصول كمية التلاجة في أي فرع"
                                @click="openStockAlertModal(cfg)"
                            >
                                {{ stockAlertLabel(cfg) }}
                            </button>
                        </div>
                        <div v-else class="mt-2 flex flex-wrap gap-1.5">
                            <span v-if="cfg.exclude_from_closing_count" class="fridge-flag fridge-flag--muted">مستثنى جرد</span>
                            <span
                                v-if="fridgeBarcodeSaleEnabled"
                                class="fridge-flag"
                                :class="cfg.exclude_from_barcode_sale ? 'fridge-flag--muted' : 'fridge-flag--cyan'"
                            >
                                {{ cfg.exclude_from_barcode_sale ? 'بيع يدوي' : 'باركود' }}
                            </span>
                            <span
                                v-if="fridgeFifoCashierAlertEnabled"
                                class="fridge-flag"
                                :class="cfg.fifo_cashier_alert_enabled !== false ? 'fridge-flag--amber' : 'fridge-flag--muted'"
                            >
                                {{ cfg.fifo_cashier_alert_enabled !== false ? 'FIFO' : 'بدون FIFO' }}
                            </span>
                            <span
                                v-if="fridgeExpiryWasteEnabled"
                                class="fridge-flag"
                                :class="cfg.shelf_life_days ? 'fridge-flag--rose' : 'fridge-flag--muted'"
                            >
                                {{ cfg.shelf_life_days ? `صلاحية ${cfg.shelf_life_days} يوم عمل` : 'بدون صلاحية' }}
                            </span>
                        </div>
                    </div>
                    <div v-if="canManage && isCentralView">
                        <input v-model="rowSelection[cfg.id].selected" type="checkbox" class="rounded mt-1" />
                    </div>
                </div>

                <div class="mt-3 text-sm">
                    <div class="font-medium text-gray-800">{{ saleModeLabel(cfg.deduct_on_sale) }}</div>
                    <ul v-if="cfg.sale_ingredients?.length" class="mt-1 space-y-0.5 text-xs text-gray-700">
                        <li v-for="ing in cfg.sale_ingredients" :key="'m-' + cfg.id + '-' + ing.raw_material_id" class="flex flex-wrap items-baseline gap-1">
                            <span class="font-semibold text-gray-800">{{ ing.name }}</span>
                            <span class="text-gray-500">
                                {{ formatIngredientQty(ing.quantity_consumed) }} {{ ing.consume_unit }}
                                <span class="text-gray-400">/ وحدة</span>
                            </span>
                        </li>
                    </ul>
                    <p v-else-if="cfg.deduct_on_sale !== 'none'" class="mt-1 text-xs text-amber-700">
                        لا توجد مقادير مربوطة بهذا المنتج/المقاس.
                    </p>
                </div>

                <div class="mt-3 text-sm">
                    <div class="text-xs text-gray-500 mb-1">{{ salesPeriodLabel }}</div>
                    <div class="space-y-0.5 font-semibold text-gray-800">
                        <div>
                            بيع: {{ formatSalesQty(cfg.sales_avg_daily) }}
                            <span class="text-xs font-normal text-gray-500">/ يوم</span>
                        </div>
                        <div class="text-rose-800">
                            هالك: {{ formatSalesQty(cfg.waste_avg_daily) }}
                            <span class="text-xs font-normal text-rose-600/80">/ يوم</span>
                        </div>
                        <div class="text-cyan-900">
                            تكويد: {{ formatSalesQty(cfg.coded_avg_daily) }}
                            <span class="text-xs font-normal text-cyan-700/80">/ يوم</span>
                        </div>
                    </div>
                    <div v-if="!isCentralView" class="text-xs mt-0.5 flex flex-wrap gap-x-2 gap-y-0.5">
                        <span :class="stockQtyClass(cfg.stock_qty ?? 0)">متبقي: {{ formatSalesQty(cfg.stock_qty ?? 0) }}</span>
                        <span v-if="expiredQtyOf(cfg) > 0" class="text-rose-700 font-semibold">منتهي: {{ formatSalesQty(expiredQtyOf(cfg)) }}</span>
                    </div>
                    <ul v-if="isCentralView && cfg.sales_by_branch?.length" class="mt-1 space-y-1 text-xs text-gray-700">
                        <li v-for="row in cfg.sales_by_branch" :key="'ms-' + cfg.id + '-' + row.branch_id" class="space-y-0.5">
                            <div class="font-medium">{{ row.branch_name }}:</div>
                            <div class="flex flex-wrap gap-x-1.5 ps-1">
                                <span>بيع {{ formatSalesQty(row.avg_daily) }}</span>
                                <span class="text-rose-700">· هالك {{ formatSalesQty(row.waste_avg_daily) }}</span>
                                <span class="text-cyan-800">· تكويد {{ formatSalesQty(row.coded_avg_daily) }}</span>
                                <span :class="stockQtyClass(row.stock_qty)">· متبقي {{ formatSalesQty(row.stock_qty) }}</span>
                                <span v-if="expiredQtyOf(row) > 0" class="text-rose-700 font-semibold">· منتهي {{ formatSalesQty(expiredQtyOf(row)) }}</span>
                            </div>
                        </li>
                    </ul>
                    <p
                        v-else-if="isCentralView && !(cfg.sales_avg_daily > 0) && !(cfg.waste_avg_daily > 0) && !(cfg.coded_avg_daily > 0)"
                        class="text-xs text-gray-400 mt-0.5"
                    >
                        لا حركة في الفترة
                    </p>
                </div>

                <div v-if="canManage && isCentralView && rowSelection[cfg.id]?.selected" class="mt-3">
                    <label class="text-xs text-gray-600">كمية التكويد:</label>
                    <input
                        v-model.number="rowSelection[cfg.id].unit_count"
                        type="number"
                        min="0.001"
                        step="1"
                        class="w-20 border rounded p-1 text-center text-xs mr-1"
                    />
                </div>

                <div v-if="canManage && isCentralView" class="mt-3 flex flex-wrap gap-2 justify-end">
                    <button type="button" class="btn-green text-xs" @click="openPrint(cfg)">تكويد</button>
                    <button type="button" class="btn-yellow text-xs" @click="openEditConfig(cfg)">تعديل</button>
                    <button type="button" class="btn-amber text-xs" @click="archiveConfig(cfg.id)">أرشفة</button>
                </div>

                <div v-if="canEditBranchStock && canManuallyEditStock(cfg)" class="mt-3 flex flex-wrap gap-2 justify-end">
                    <template v-if="branchStockEdit.configId === cfg.id">
                        <input
                            v-model.number="branchStockEdit.quantity"
                            type="number"
                            step="any"
                            class="w-24 border rounded p-1 text-center text-xs"
                        />
                        <button type="button" class="btn-primary text-xs" :disabled="branchStockSaving" @click="saveBranchStock(cfg)">حفظ</button>
                        <button type="button" class="btn-gray text-xs" @click="cancelBranchStockEdit">إلغاء</button>
                    </template>
                    <button v-else type="button" class="btn-yellow text-xs" @click="startBranchStockEdit(cfg)">تعديل المخزون</button>
                </div>
                <p
                    v-else-if="canEditBranchStock && !canManuallyEditStock(cfg)"
                    class="mt-2 text-[11px] text-cyan-800 font-semibold text-left"
                >
                    المخزون من باركود الوحدات (تلقائي)
                </p>
            </div>
            <div v-if="!configs.length" class="p-8 text-center text-gray-500 bg-white rounded-xl border border-gray-200">لا توجد منتجات مُعرَّفة للتلاجة بعد.</div>
        </div>

        <div class="hidden sm:block overflow-x-auto">
            <table class="min-w-full bg-white shadow rounded-xl text-sm">
                <thead class="bg-cyan-700 text-white">
                    <tr>
                        <th v-if="canManage && isCentralView" class="p-3 text-center w-12">
                            <input
                                type="checkbox"
                                class="rounded"
                                :checked="allRowsSelected"
                                title="تحديد الكل"
                                @change="toggleSelectAll"
                            />
                        </th>
                        <th class="p-3 text-right">المنتج</th>
                        <th class="p-3 text-right">المقاس</th>
                        <th class="p-3 text-right">مقادير عند البيع</th>
                        <th class="p-3 text-right min-w-[200px]">متوسط يومي (بيع / هالك / تكويد)</th>
                        <th v-if="canManage && isCentralView" class="p-3 text-center">إجراءات</th>
                        <th v-if="canEditBranchStock" class="p-3 text-center">تعديل مخزون الفرع</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="cfg in configs" :key="cfg.id" class="border-t hover:bg-gray-50" :class="{ 'bg-cyan-50': rowSelection[cfg.id]?.selected }">
                        <td v-if="canManage && isCentralView" class="p-3 text-center">
                            <input v-model="rowSelection[cfg.id].selected" type="checkbox" class="rounded" />
                        </td>
                        <td class="p-3">
                            <div class="font-semibold text-gray-900">{{ cfg.product_name }}</div>
                            <div v-if="canToggleClosingExclusion" class="mt-1.5 flex flex-wrap gap-1.5">
                                <button
                                    type="button"
                                    class="fridge-flag"
                                    :class="cfg.exclude_from_closing_count ? 'fridge-flag--muted' : 'fridge-flag--indigo'"
                                    :title="cfg.exclude_from_closing_count ? 'إعادة للمنتج للجرد' : 'استثناء من الجرد'"
                                    @click="toggleClosingCountExclusion(cfg)"
                                >
                                    {{ cfg.exclude_from_closing_count ? 'مستثنى جرد' : 'في الجرد' }}
                                </button>
                                <button
                                    v-if="fridgeBarcodeSaleEnabled"
                                    type="button"
                                    class="fridge-flag"
                                    :class="cfg.exclude_from_barcode_sale ? 'fridge-flag--muted' : 'fridge-flag--cyan'"
                                    :title="cfg.exclude_from_barcode_sale ? 'إلزام الباركود' : 'استثناء من الباركود'"
                                    @click="toggleBarcodeSaleExclusion(cfg)"
                                >
                                    {{ cfg.exclude_from_barcode_sale ? 'بيع يدوي' : 'باركود' }}
                                </button>
                                <button
                                    v-if="fridgeFifoCashierAlertEnabled"
                                    type="button"
                                    class="fridge-flag"
                                    :class="cfg.fifo_cashier_alert_enabled !== false ? 'fridge-flag--amber' : 'fridge-flag--muted'"
                                    :title="cfg.fifo_cashier_alert_enabled !== false ? 'إيقاف تنبيه FIFO' : 'تفعيل تنبيه FIFO'"
                                    @click="toggleFifoCashierAlert(cfg)"
                                >
                                    {{ cfg.fifo_cashier_alert_enabled !== false ? 'FIFO' : 'بدون FIFO' }}
                                </button>
                                    <button
                                    v-if="fridgeExpiryWasteEnabled"
                                    type="button"
                                    class="fridge-flag"
                                    :class="cfg.shelf_life_days ? 'fridge-flag--rose' : 'fridge-flag--muted'"
                                    title="تعديل صلاحية المنتج"
                                    @click="openShelfLifeModal(cfg)"
                                >
                                    {{ cfg.shelf_life_days ? `صلاحية ${cfg.shelf_life_days} يوم عمل` : 'بدون صلاحية' }}
                                </button>
                            </div>
                            <div v-if="canManage && isCentralView" class="mt-1.5 flex flex-wrap gap-1.5">
                                <button
                                    type="button"
                                    class="fridge-flag"
                                    :class="cfg.stock_alert_qty != null ? 'fridge-flag--amber' : 'fridge-flag--muted'"
                                    title="تنبيه عند وصول كمية التلاجة في أي فرع"
                                    @click="openStockAlertModal(cfg)"
                                >
                                    {{ stockAlertLabel(cfg) }}
                                </button>
                            </div>
                            <div v-else class="mt-1.5 flex flex-wrap gap-1.5">
                                <span v-if="cfg.exclude_from_closing_count" class="fridge-flag fridge-flag--muted">مستثنى جرد</span>
                                <span
                                    v-if="fridgeBarcodeSaleEnabled"
                                    class="fridge-flag"
                                    :class="cfg.exclude_from_barcode_sale ? 'fridge-flag--muted' : 'fridge-flag--cyan'"
                                >
                                    {{ cfg.exclude_from_barcode_sale ? 'بيع يدوي' : 'باركود' }}
                                </span>
                                <span
                                    v-if="fridgeFifoCashierAlertEnabled"
                                    class="fridge-flag"
                                    :class="cfg.fifo_cashier_alert_enabled !== false ? 'fridge-flag--amber' : 'fridge-flag--muted'"
                                >
                                    {{ cfg.fifo_cashier_alert_enabled !== false ? 'FIFO' : 'بدون FIFO' }}
                                </span>
                                <span
                                    v-if="fridgeExpiryWasteEnabled"
                                    class="fridge-flag"
                                    :class="cfg.shelf_life_days ? 'fridge-flag--rose' : 'fridge-flag--muted'"
                                >
                                    {{ cfg.shelf_life_days ? `صلاحية ${cfg.shelf_life_days} يوم عمل` : 'بدون صلاحية' }}
                                </span>
                            </div>
                        </td>
                        <td class="p-3">{{ translateSize(cfg.size) }}</td>
                        <td class="p-3">
                            <div class="font-medium">{{ saleModeLabel(cfg.deduct_on_sale) }}</div>
                            <ul
                                v-if="cfg.sale_ingredients?.length"
                                class="mt-1.5 space-y-0.5 text-xs text-gray-700"
                            >
                                <li
                                    v-for="ing in cfg.sale_ingredients"
                                    :key="ing.raw_material_id"
                                    class="flex flex-wrap items-baseline gap-1"
                                >
                                    <span class="font-semibold text-gray-800">{{ ing.name }}</span>
                                    <span class="text-gray-500">
                                        {{ formatIngredientQty(ing.quantity_consumed) }} {{ ing.consume_unit }}
                                        <span class="text-gray-400">/ وحدة</span>
                                    </span>
                                </li>
                            </ul>
                            <p
                                v-else-if="cfg.deduct_on_sale !== 'none'"
                                class="mt-1 text-xs text-amber-700"
                            >
                                لا توجد مقادير مربوطة بهذا المنتج/المقاس.
                            </p>
                        </td>
                        <td class="p-3 align-top">
                            <div class="text-xs text-gray-500">{{ salesPeriodLabel }}</div>
                            <div class="mt-1 space-y-0.5 text-sm font-bold">
                                <div class="text-cyan-900">
                                    بيع: {{ formatSalesQty(cfg.sales_avg_daily) }}
                                    <span class="text-xs font-normal text-gray-500">/ يوم</span>
                                </div>
                                <div class="text-rose-800">
                                    هالك: {{ formatSalesQty(cfg.waste_avg_daily) }}
                                    <span class="text-xs font-normal text-rose-600/80">/ يوم</span>
                                </div>
                                <div class="text-teal-800">
                                    تكويد: {{ formatSalesQty(cfg.coded_avg_daily) }}
                                    <span class="text-xs font-normal text-teal-700/80">/ يوم</span>
                                </div>
                            </div>
                            <div v-if="!isCentralView" class="text-xs mt-1 flex flex-wrap gap-x-2 gap-y-0.5 font-semibold">
                                <span :class="stockQtyClass(cfg.stock_qty ?? 0)">متبقي: {{ formatSalesQty(cfg.stock_qty ?? 0) }}</span>
                                <span v-if="expiredQtyOf(cfg) > 0" class="text-rose-700">منتهي: {{ formatSalesQty(expiredQtyOf(cfg)) }}</span>
                            </div>
                            <ul v-if="isCentralView && cfg.sales_by_branch?.length" class="mt-1.5 space-y-1 text-xs text-gray-700">
                                <li v-for="row in cfg.sales_by_branch" :key="'s-' + cfg.id + '-' + row.branch_id" class="space-y-0.5">
                                    <div class="font-semibold">{{ row.branch_name }}:</div>
                                    <div class="flex flex-wrap gap-x-1.5 ps-1">
                                        <span>بيع {{ formatSalesQty(row.avg_daily) }}</span>
                                        <span class="text-rose-700">· هالك {{ formatSalesQty(row.waste_avg_daily) }}</span>
                                        <span class="text-teal-800">· تكويد {{ formatSalesQty(row.coded_avg_daily) }}</span>
                                        <span :class="stockQtyClass(row.stock_qty)">· متبقي {{ formatSalesQty(row.stock_qty) }}</span>
                                        <span v-if="expiredQtyOf(row) > 0" class="text-rose-700 font-semibold">· منتهي {{ formatSalesQty(expiredQtyOf(row)) }}</span>
                                    </div>
                                </li>
                            </ul>
                            <p
                                v-else-if="isCentralView && !(cfg.sales_avg_daily > 0) && !(cfg.waste_avg_daily > 0) && !(cfg.coded_avg_daily > 0) && !(cfg.stock_qty > 0) && !(expiredQtyOf(cfg) > 0)"
                                class="text-xs text-gray-400 mt-1"
                            >
                                —
                            </p>
                        </td>
                        <td v-if="canManage && isCentralView" class="p-3 text-center whitespace-nowrap">
                            <div v-if="rowSelection[cfg.id]?.selected" class="mb-2">
                                <label class="text-xs text-gray-600">كمية التكويد:</label>
                                <input
                                    v-model.number="rowSelection[cfg.id].unit_count"
                                    type="number"
                                    min="0.001"
                                    step="1"
                                    class="w-16 border rounded p-1 text-center text-xs mr-1"
                                />
                            </div>
                            <div class="inline-flex flex-wrap items-center justify-center gap-1.5">
                                <button type="button" class="btn-green text-xs" @click="openPrint(cfg)">تكويد</button>
                                <button type="button" class="btn-yellow text-xs" @click="openEditConfig(cfg)">تعديل</button>
                                <button type="button" class="btn-amber text-xs" @click="archiveConfig(cfg.id)">أرشفة</button>
                            </div>
                        </td>
                        <td v-if="canEditBranchStock" class="p-3 text-center whitespace-nowrap">
                            <template v-if="canManuallyEditStock(cfg) && branchStockEdit.configId === cfg.id">
                                <input
                                    v-model.number="branchStockEdit.quantity"
                                    type="number"
                                    step="any"
                                    class="w-24 border rounded p-1 text-center text-xs ml-2"
                                />
                                <button
                                    type="button"
                                    class="btn-primary text-xs"
                                    :disabled="branchStockSaving"
                                    @click="saveBranchStock(cfg)"
                                >
                                    حفظ
                                </button>
                                <button type="button" class="btn-gray text-xs mr-1" @click="cancelBranchStockEdit">إلغاء</button>
                            </template>
                            <button
                                v-else-if="canManuallyEditStock(cfg)"
                                type="button"
                                class="btn-yellow text-xs"
                                @click="startBranchStockEdit(cfg)"
                            >
                                تعديل
                            </button>
                            <span v-else class="text-[11px] text-cyan-800 font-semibold">من الباركود</span>
                        </td>
                    </tr>
                    <tr v-if="!configs.length">
                        <td :colspan="canManage && isCentralView ? 6 : (canEditBranchStock ? 6 : 5)" class="p-8 text-center text-gray-500">لا توجد منتجات مُعرَّفة للتلاجة بعد.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- أرشيف منتجات التلاجة -->
        <div v-if="canManage && isCentralView" class="space-y-3 no-print">
            <div class="bg-amber-700 text-white px-4 py-3 font-bold rounded-t-xl">
                أرشيف منتجات التلاجة
                <span class="font-normal text-amber-100 text-sm mr-2">(لا تظهر في المخزون ولا في الكاشير)</span>
            </div>

            <div class="sm:hidden space-y-3">
                <div
                    v-for="cfg in archivedConfigs"
                    :key="'archived-mobile-' + cfg.id"
                    class="bg-white border border-amber-200 rounded-xl shadow p-4"
                >
                    <div class="font-bold text-gray-900">{{ cfg.product_name }}</div>
                    <div class="text-sm text-gray-600 mt-1">المقاس: {{ translateSize(cfg.size) }}</div>
                    <div class="mt-2 text-sm text-gray-700">{{ saleModeLabel(cfg.deduct_on_sale) }}</div>
                    <div class="mt-3 flex flex-wrap gap-2 justify-end">
                        <button type="button" class="btn-green text-xs" @click="restoreConfig(cfg.id)">استعادة</button>
                        <button type="button" class="btn-red text-xs" @click="deleteArchivedConfig(cfg.id)">حذف نهائي</button>
                    </div>
                </div>
                <div v-if="!archivedConfigs.length" class="p-6 text-center text-gray-500 bg-white rounded-xl border border-amber-100 text-sm">
                    لا توجد منتجات مؤرشفة.
                </div>
            </div>

            <div class="hidden sm:block overflow-x-auto">
                <table class="min-w-full bg-white shadow rounded-b-xl text-sm border border-amber-200">
                    <thead class="bg-amber-50 text-amber-950">
                        <tr>
                            <th class="p-3 text-right">المنتج</th>
                            <th class="p-3 text-right">المقاس</th>
                            <th class="p-3 text-right">مقادير عند البيع</th>
                            <th class="p-3 text-center">إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="cfg in archivedConfigs" :key="'archived-' + cfg.id" class="border-t hover:bg-amber-50/40">
                            <td class="p-3 font-semibold">{{ cfg.product_name }}</td>
                            <td class="p-3">{{ translateSize(cfg.size) }}</td>
                            <td class="p-3">
                                <div class="font-medium">{{ saleModeLabel(cfg.deduct_on_sale) }}</div>
                                <ul
                                    v-if="cfg.sale_ingredients?.length"
                                    class="mt-1.5 space-y-0.5 text-xs text-gray-700"
                                >
                                    <li
                                        v-for="ing in cfg.sale_ingredients"
                                        :key="'arch-' + cfg.id + '-' + ing.raw_material_id"
                                        class="flex flex-wrap items-baseline gap-1"
                                    >
                                        <span class="font-semibold text-gray-800">{{ ing.name }}</span>
                                        <span class="text-gray-500">
                                            {{ formatIngredientQty(ing.quantity_consumed) }} {{ ing.consume_unit }}
                                            <span class="text-gray-400">/ وحدة</span>
                                        </span>
                                    </li>
                                </ul>
                            </td>
                            <td class="p-3 text-center whitespace-nowrap">
                                <button type="button" class="btn-green text-xs" @click="restoreConfig(cfg.id)">استعادة</button>
                                <button type="button" class="btn-red text-xs mr-1" @click="deleteArchivedConfig(cfg.id)">حذف نهائي</button>
                            </td>
                        </tr>
                        <tr v-if="!archivedConfigs.length">
                            <td colspan="4" class="p-8 text-center text-gray-500">لا توجد منتجات مؤرشفة.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div
            v-if="stockAlertModal.open"
            class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4"
            @click.self="closeStockAlertModal"
        >
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-5 space-y-4" dir="rtl">
                <div>
                    <h3 class="text-lg font-black text-gray-900">تنبيه كمية التلاجة</h3>
                    <p class="text-sm text-gray-600 mt-1">{{ stockAlertModal.productName }}</p>
                </div>
                <label class="flex items-start gap-3 text-sm text-gray-800">
                    <input v-model="stockAlertModal.enabled" type="checkbox" class="rounded border-amber-400 mt-0.5" />
                    <span>
                        <span class="font-bold block">تفعيل تنبيه لهذا المنتج</span>
                        <span class="text-gray-500">لما المتبقي في تلاجة أي فرع يوصل للعدد ده أو أقل، يوصل إشعار للمستلمين المحددين.</span>
                    </span>
                </label>
                <div v-if="stockAlertModal.enabled">
                    <label class="block text-sm font-bold text-gray-800 mb-1">نبّه عندما يصل المتبقي إلى</label>
                    <input
                        v-model="stockAlertModal.qty"
                        type="number"
                        min="0"
                        step="1"
                        class="w-full rounded-xl border-amber-300 text-center text-lg font-black"
                        @keydown.enter.prevent="saveStockAlertFromModal"
                    />
                </div>
                <div class="flex gap-2 justify-end pt-1">
                    <button type="button" class="btn-gray text-sm" @click="closeStockAlertModal">إلغاء</button>
                    <button type="button" class="bg-amber-600 hover:bg-amber-700 text-white font-bold py-2 px-4 rounded-lg text-sm" @click="saveStockAlertFromModal">
                        حفظ
                    </button>
                </div>
            </div>
        </div>

        <div
            v-if="stockAlertRecipientsModal.open"
            class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4"
            @click.self="stockAlertRecipientsModal.open = false"
        >
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-5 space-y-4" dir="rtl">
                <div>
                    <h3 class="text-lg font-black text-gray-900">مستلمو تنبيه كمية التلاجة</h3>
                    <p class="text-sm text-gray-600 mt-1">
                        يظهر هنا المستخدمون الذين وافقوا على الإشعارات من صفحة الأجهزة المسجّلة.
                    </p>
                </div>
                <p v-if="!fridge.web_push_enabled" class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg p-2">
                    إشعارات الدفع غير مفعّلة لهذا الحساب. التنبيه يُحفظ في صندوق الإشعارات بعد تفعيل الخاصية.
                </p>
                <p v-if="!(fridge.stock_alert_users || []).length" class="text-sm text-gray-600">
                    لا يوجد مستخدم وافق على الإشعارات بعد. افتح صفحة أجهزة الإشعارات واطلب منهم تفعيلها.
                </p>
                <div v-else class="max-h-64 overflow-y-auto space-y-2 border rounded-lg p-3">
                    <label
                        v-for="user in fridge.stock_alert_users"
                        :key="user.id"
                        class="flex items-start gap-2 text-sm cursor-pointer"
                    >
                        <input
                            type="checkbox"
                            class="rounded mt-0.5"
                            :checked="stockAlertRecipientsModal.userIds.includes(user.id)"
                            @change="toggleStockAlertRecipient(user.id)"
                        />
                        <span>
                            <span class="font-semibold text-gray-900">{{ user.name }}</span>
                            <span class="block text-xs text-gray-500">{{ user.email }} — {{ user.device_count }} جهاز</span>
                        </span>
                    </label>
                </div>
                <div class="flex gap-2 justify-end pt-1">
                    <button type="button" class="btn-gray text-sm" @click="stockAlertRecipientsModal.open = false">إلغاء</button>
                    <button type="button" class="btn-primary text-sm" @click="saveStockAlertRecipients">حفظ</button>
                </div>
            </div>
        </div>

        <div
            v-if="shelfLifeModal.open"
            class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4"
            @click.self="closeShelfLifeModal"
        >
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-5 space-y-4" dir="rtl">
                <div>
                    <h3 class="text-lg font-black text-gray-900">صلاحية منتج التلاجة</h3>
                    <p class="text-sm text-gray-600 mt-1">{{ shelfLifeModal.productName }}</p>
                </div>

                <label class="flex items-start gap-3 text-sm text-gray-800">
                    <input v-model="shelfLifeModal.enabled" type="checkbox" class="rounded border-rose-400 mt-0.5" />
                    <span>
                        <span class="font-bold block">تفعيل صلاحية لهذا المنتج</span>
                        <span class="text-gray-500">إذا أوقفت الخيار يبقى بدون صلاحية كما كان.</span>
                    </span>
                </label>

                <div v-if="shelfLifeModal.enabled">
                    <label class="block text-sm font-bold text-gray-800 mb-1">عدد أيام العمل من التكويد</label>
                    <input
                        v-model="shelfLifeModal.days"
                        type="number"
                        min="1"
                        max="90"
                        class="w-full rounded-xl border-rose-300 text-center text-lg font-black"
                        @keydown.enter.prevent="saveShelfLifeFromModal"
                    />
                    <p class="text-xs text-gray-500 mt-1">
                        يوم العمل من 7 صباحًا إلى 7 صباحًا. مثال: صلاحية 2 = يوم التكويد كامل + يوم العمل التالي كامل، وتنتهي عند الساعة 7 صباحًا بعدهما.
                    </p>
                </div>

                <div class="flex gap-2 justify-end pt-1">
                    <button type="button" class="btn-gray text-sm" @click="closeShelfLifeModal">إلغاء</button>
                    <button type="button" class="bg-rose-600 hover:bg-rose-700 text-white font-bold py-2 px-4 rounded-lg text-sm" @click="saveShelfLifeFromModal">
                        حفظ
                    </button>
                </div>
            </div>
        </div>

        <div v-if="showConfigForm" class="fixed inset-0 bg-black/40 z-40 flex items-center justify-center p-4" @click.self="showConfigForm = false">
            <div class="bg-white rounded-xl shadow-xl max-w-lg w-full p-6 max-h-[90vh] overflow-y-auto" dir="rtl">
                <h3 class="text-lg font-bold mb-4">{{ editingConfig ? 'تعديل منتج التلاجة' : 'منتج جديد للتلاجة' }}</h3>
                <form class="space-y-4" @submit.prevent="submitConfig">
                    <div v-if="!editingConfig">
                        <label class="block font-medium mb-1">الفئة</label>
                        <SearchableSelect
                            v-model="selectedCategoryId"
                            :options="categorySelectOptions"
                            placeholder="ابحث عن فئة..."
                            empty-text="لا توجد فئة"
                            required
                        />
                    </div>
                    <div v-if="!editingConfig">
                        <label class="block font-medium mb-1">المنتج</label>
                        <SearchableSelect
                            v-model="configForm.product_id"
                            :options="productSelectOptions"
                            :placeholder="selectedCategoryId ? 'ابحث عن منتج...' : 'اختر الفئة أولاً'"
                            empty-text="لا يوجد منتج في هذه الفئة"
                            :required="!!selectedCategoryId"
                        />
                        <p v-if="selectedCategoryId && !productSelectOptions.length" class="text-xs text-amber-700 mt-1">
                            لا توجد منتجات منشورة في هذه الفئة.
                        </p>
                    </div>
                    <div v-if="!editingConfig && configForm.product_id && sizeSelectOptions.length">
                        <label class="block font-medium mb-1">المقاس</label>
                        <p class="text-xs text-gray-500 mb-2">اختر أحد المقاسات المتاحة لهذا المنتج:</p>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="opt in sizeSelectOptions"
                                :key="opt.value"
                                type="button"
                                class="px-4 py-2 rounded-lg font-semibold text-sm border-2 transition"
                                :class="
                                    configForm.size === opt.value
                                        ? 'bg-cyan-600 text-white border-cyan-700'
                                        : 'bg-white text-gray-800 border-gray-300 hover:border-cyan-400'
                                "
                                @click="configForm.size = opt.value"
                            >
                                {{ opt.label }}
                            </button>
                        </div>
                    </div>
                    <p
                        v-else-if="!editingConfig && configForm.product_id && !sizeSelectOptions.length"
                        class="text-sm text-gray-500"
                    >
                        هذا المنتج بدون مقاسات — يُضاف كوحدة واحدة.
                    </p>
                    <div>
                        <label class="block font-medium mb-1">عند البيع من الكاشير (التلاجة)</label>
                        <p class="text-xs text-gray-500 mb-2">
                            يُخصم عدد الوحدات من التلاجة دائماً. هنا تحدد إن كان يُخصم أيضاً من مقادير الفرع (مثل الكوب).
                        </p>
                        <select v-model="configForm.deduct_on_sale" class="w-full border rounded-lg p-2">
                            <option v-for="m in deductModes" :key="m.value" :value="m.value">{{ m.label }}</option>
                        </select>
                    </div>
                    <div
                        v-if="showConfigIngredients"
                        class="border border-amber-200 bg-amber-50 rounded-lg p-3 space-y-2 max-h-64 overflow-y-auto"
                    >
                        <p v-if="!configForm.ingredient_rules.length" class="text-sm text-gray-600">لا توجد مقادير مربوطة بهذا المنتج/المقاس.</p>
                        <template v-else>
                            <p v-if="configForm.deduct_on_sale === 'custom'" class="text-xs font-semibold text-amber-900 mb-1">المقادير التي تُخصم من مخزون الفرع عند البيع:</p>
                            <p class="text-xs font-semibold text-amber-900 mb-1">علّم المقدار ليظهر إجماليه جنب عدد الوحدات في شاشة التكويد والباركود.</p>
                            <div
                                v-for="(ing, idx) in configForm.ingredient_rules"
                                :key="ing.raw_material_id"
                                class="flex items-start gap-2 text-sm py-1.5 border-b border-amber-100 last:border-0"
                            >
                                <input
                                    v-if="configForm.deduct_on_sale === 'custom'"
                                    v-model="configForm.ingredient_rules[idx].deduct_on_sale"
                                    type="checkbox"
                                    class="rounded mt-0.5"
                                    title="يُخصم عند البيع"
                                />
                                <div class="flex-1 min-w-0">
                                    <p class="font-medium">{{ ing.name }}</p>
                                    <p class="text-gray-500 text-xs">({{ ing.quantity_consumed }} لكل وحدة)</p>
                                    <label class="mt-1 flex items-center gap-2 text-xs text-amber-950 cursor-pointer">
                                        <input v-model="configForm.ingredient_rules[idx].show_on_coding" type="checkbox" class="rounded" />
                                        <span>يظهر في شاشة الكود</span>
                                    </label>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div class="flex gap-2 justify-end">
                        <button type="button" class="btn-gray" @click="showConfigForm = false">إلغاء</button>
                        <button type="submit" class="btn-primary" :disabled="configForm.processing">حفظ</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- كود مجمّع من الجدول -->
        <div v-if="combinedModal.open" class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4" @click.self="combinedModal.open = false">
            <div class="bg-white rounded-xl shadow-xl max-w-md w-full p-6" dir="rtl">
                <h3 class="text-lg font-bold mb-3">كود مجمّع للتلاجة</h3>
                <template v-if="!combinedModal.created">
                    <div class="mb-4 space-y-2">
                        <p class="text-sm font-semibold text-gray-800">خصم المقادير عند بيع الوحدات دي</p>
                        <label class="flex items-start gap-2 text-sm cursor-pointer">
                            <input v-model="combinedModal.ingredient_mode" type="radio" value="custom" class="mt-1" />
                            <span>المقادير المحددة في الجدول</span>
                        </label>
                        <label class="flex items-start gap-2 text-sm cursor-pointer">
                            <input v-model="combinedModal.ingredient_mode" type="radio" value="all" class="mt-1" />
                            <span>كل مقادير المنتج</span>
                        </label>
                    </div>
                    <ul class="text-sm mb-4 space-y-2 border rounded-lg p-3 bg-gray-50">
                        <li v-for="cfg in selectedRows" :key="cfg.id" class="flex justify-between gap-2">
                            <span>
                                {{ cfg.product_name }}
                                <span class="text-gray-500">({{ translateSize(cfg.size) }})</span>
                                <span
                                    v-for="ing in codingIngredientsFor(cfg, rowSelection[cfg.id]?.unit_count, combinedIngredientMode(cfg))"
                                    :key="'cpre-' + cfg.id + '-' + ing.raw_material_id"
                                    class="block text-[11px] text-gray-600"
                                >{{ codingIngredientLine(ing) }}</span>
                            </span>
                            <strong class="text-left">
                                {{ rowSelection[cfg.id]?.unit_count }} وحدة
                                <span class="block text-[11px] font-normal text-gray-500">{{ ingredientModeLabel(combinedIngredientMode(cfg)) }}</span>
                            </strong>
                        </li>
                    </ul>
                    <button type="button" class="btn-primary w-full" @click="submitCombinedPrint">إنشاء الباركود المجمّع</button>
                </template>
                <template v-else>
                    <ul class="text-sm mb-3 space-y-1 text-right">
                        <li v-for="(row, i) in combinedModal.resultLines" :key="i">
                            {{ row.product_name }}
                            <span v-if="row.size" class="text-gray-500">({{ translateSize(row.size) }})</span>
                            — {{ row.unit_count }} وحدة
                            <span
                                v-for="ing in (row.coding_ingredients || [])"
                                :key="'cres-' + i + '-' + ing.raw_material_id"
                                class="block text-[11px] text-gray-600"
                            >{{ codingIngredientLine(ing) }}</span>
                        </li>
                    </ul>
                    <svg ref="combinedBarcodeSvg" class="mx-auto mb-2"></svg>
                    <p class="font-mono text-center text-sm break-all mb-3">{{ combinedModal.label_code }}</p>

                    <div v-if="combinedModal.assigned" class="mb-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900 font-semibold">
                        تم تحويل الكود إلى تلاجة فرع {{ combinedModal.assignedBranchName }}.
                    </div>
                    <div v-else-if="canDirectAssign" class="mb-3 space-y-2 border border-emerald-200 rounded-lg p-3 bg-emerald-50/50">
                        <label class="block text-sm font-semibold text-gray-800">تحويل مباشر لتلاجة فرع</label>
                        <select v-model="combinedModal.assignBranchId" class="w-full border rounded-lg p-2.5 text-sm bg-white">
                            <option value="">اختر الفرع...</option>
                            <option v-for="b in hubBranches" :key="b.id" :value="String(b.id)">{{ b.name }}</option>
                        </select>
                        <button
                            type="button"
                            class="w-full rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2.5 text-sm font-bold disabled:opacity-50"
                            :disabled="!combinedModal.assignBranchId || combinedModal.assigning"
                            @click="assignCombinedLabelToBranch"
                        >
                            {{ combinedModal.assigning ? 'جاري التحويل...' : 'تحويل للفرع الآن' }}
                        </button>
                    </div>

                    <a
                        v-if="combinedModal.labelId && !combinedModal.assigned"
                        :href="route('admin.fridge.labels.print', combinedModal.labelId)"
                        target="_blank"
                        class="btn-primary w-full block text-center"
                    >🖨️ صفحة طباعة</a>
                </template>
                <button type="button" class="btn-gray w-full mt-3" @click="combinedModal.open = false">إغلاق</button>
            </div>
        </div>

        <div v-if="printModal.open" class="fixed inset-0 bg-black/40 z-40 flex items-center justify-center p-4" @click.self="printModal.open = false">
            <div class="bg-white rounded-xl shadow-xl max-w-md w-full p-6" dir="rtl">
                <h3 class="font-bold mb-2">
                    تكويد — {{ printModal.productName }}
                    <span v-if="printModal.created" class="text-gray-700"> — {{ printModal.unit_count }} وحدة</span>
                </h3>
                <ul v-if="printModalCodingIngredients.length" class="text-sm text-gray-700 mb-3 space-y-0.5">
                    <li v-for="ing in printModalCodingIngredients" :key="'print-ing-' + ing.raw_material_id">
                        {{ codingIngredientLine(ing) }}
                    </li>
                </ul>
                <template v-if="!printModal.created">
                    <label class="block text-sm font-semibold text-gray-800 mb-1">عدد الوحدات</label>
                    <input v-model.number="printModal.unit_count" type="number" min="0.001" step="1" class="w-full border rounded-lg p-2 mb-3" />
                    <div class="mb-4 space-y-2">
                        <p class="text-sm font-semibold text-gray-800">خصم المقادير عند بيع الوحدات دي</p>
                        <label class="flex items-start gap-2 text-sm cursor-pointer">
                            <input v-model="printModal.ingredient_mode" type="radio" value="custom" class="mt-1" />
                            <span>المقادير المحددة في الجدول</span>
                        </label>
                        <label class="flex items-start gap-2 text-sm cursor-pointer">
                            <input v-model="printModal.ingredient_mode" type="radio" value="all" class="mt-1" />
                            <span>كل مقادير المنتج</span>
                        </label>
                        <label v-if="printModal.ingredient_mode === 'none'" class="flex items-start gap-2 text-sm cursor-pointer">
                            <input v-model="printModal.ingredient_mode" type="radio" value="none" class="mt-1" />
                            <span>بدون خصم مقادير</span>
                        </label>
                    </div>
                    <button type="button" class="btn-primary w-full" @click="submitPrint">إنشاء باركود</button>
                </template>
                <template v-else>
                    <p v-if="printModal.assigned" class="text-emerald-800 bg-emerald-50 border border-emerald-200 rounded p-2 text-sm mb-3">
                        تم تحويل الكود إلى تلاجة فرع {{ printModal.assignedBranchName }}.
                    </p>
                    <p v-else class="text-amber-800 bg-amber-50 border border-amber-200 rounded p-2 text-sm mb-3">
                        تم التكويد — اطبعه أو حوّله مباشرة لفرع.
                    </p>
                    <svg ref="barcodeSvg" class="mx-auto"></svg>
                    <p class="font-mono text-center text-sm mt-2 break-all">{{ printModal.label_code }}</p>

                    <div v-if="canDirectAssign && !printModal.assigned" class="mt-3 mb-2 space-y-2 border border-emerald-200 rounded-lg p-3 bg-emerald-50/50">
                        <label class="block text-sm font-semibold text-gray-800">تحويل مباشر لتلاجة فرع</label>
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

                    <a
                        v-if="printModal.labelId && !printModal.assigned"
                        :href="route('admin.fridge.labels.print', printModal.labelId)"
                        target="_blank"
                        class="btn-primary w-full mt-4 block text-center"
                    >
                        🖨️ صفحة طباعة
                    </a>
                </template>
            </div>
        </div>
    </div>
</template>

<style scoped>
.btn-primary { @apply bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-lg; }
.btn-gray { @apply bg-gray-500 hover:bg-gray-600 text-white font-bold py-2 px-4 rounded-lg; }
.btn-green { @apply bg-green-600 hover:bg-green-700 text-white font-bold py-1 px-3 rounded-lg; }
.btn-yellow { @apply bg-yellow-500 hover:bg-yellow-600 text-white font-bold py-1 px-3 rounded-lg; }
.btn-amber { @apply bg-amber-600 hover:bg-amber-700 text-white font-bold py-1 px-3 rounded-lg; }
.btn-red { @apply bg-red-600 hover:bg-red-700 text-white font-bold py-1 px-3 rounded-lg; }
.fridge-flag {
    @apply inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-bold leading-none transition;
}
button.fridge-flag {
    @apply cursor-pointer hover:opacity-90;
}
.fridge-flag--indigo {
    @apply border-indigo-200 bg-indigo-50 text-indigo-800;
}
.fridge-flag--cyan {
    @apply border-cyan-200 bg-cyan-50 text-cyan-800;
}
.fridge-flag--amber {
    @apply border-amber-200 bg-amber-50 text-amber-900;
}
.fridge-flag--muted {
    @apply border-slate-200 bg-slate-100 text-slate-600;
}
.fridge-flag--rose {
    @apply border-rose-200 bg-rose-50 text-rose-900;
}
</style>

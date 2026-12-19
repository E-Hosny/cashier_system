<script setup>
import { ref, watch } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    tenantName: String,
    logoUrl: { type: String, default: null },
    qzKeysConfigured: { type: Boolean, default: false },
    fixedSalaryWithdrawLimit: {
        type: Object,
        default: () => ({
            enabled: false,
            early_percent: 20,
            full_unlock_day: 29,
        }),
    },
    salesReportShowRefunds: { type: Boolean, default: false },
    fridgeBarcodeSaleEnabled: { type: Boolean, default: false },
    fridgeFifoCashierAlertEnabled: { type: Boolean, default: false },
    fridgeWasteEnabled: { type: Boolean, default: false },
    fridgeExpiryWasteEnabled: { type: Boolean, default: false },
    webPushEnabled: { type: Boolean, default: false },
    categories: { type: Array, default: () => [] },
    branches: { type: Array, default: () => [] },
});

const page = usePage();
const previewUrl = ref(props.logoUrl);
const fileInput = ref(null);
const branchForms = ref({});
const qzStatus = ref({});
const qzPrinters = ref({});

const form = useForm({
    logo: null,
});

const qzKeysForm = useForm({
    certificate: null,
    private_key: null,
});

const salaryLimitForm = useForm({
    enabled: !!props.fixedSalaryWithdrawLimit?.enabled,
    early_percent: Number(props.fixedSalaryWithdrawLimit?.early_percent ?? 20),
    full_unlock_day: Number(props.fixedSalaryWithdrawLimit?.full_unlock_day ?? 29),
});

const salesReportRefundsForm = useForm({
    enabled: !!props.salesReportShowRefunds,
});

const webPushForm = useForm({
    enabled: !!props.webPushEnabled,
});

const fridgeBarcodeSaleForm = useForm({
    enabled: !!props.fridgeBarcodeSaleEnabled,
    fifo_cashier_alert: !!props.fridgeFifoCashierAlertEnabled,
    fridge_waste: !!props.fridgeWasteEnabled,
    fridge_expiry_waste: !!props.fridgeExpiryWasteEnabled,
});

watch(() => props.fixedSalaryWithdrawLimit, (value) => {
    if (!value || salaryLimitForm.processing) {
        return;
    }
    salaryLimitForm.enabled = !!value.enabled;
    salaryLimitForm.early_percent = Number(value.early_percent ?? 20);
    salaryLimitForm.full_unlock_day = Number(value.full_unlock_day ?? 29);
}, { deep: true });

watch(() => props.salesReportShowRefunds, (value) => {
    if (salesReportRefundsForm.processing) {
        return;
    }
    salesReportRefundsForm.enabled = !!value;
});

watch(() => props.webPushEnabled, (value) => {
    if (webPushForm.processing) {
        return;
    }
    webPushForm.enabled = !!value;
});

watch(() => props.fridgeBarcodeSaleEnabled, (value) => {
    if (fridgeBarcodeSaleForm.processing) {
        return;
    }
    fridgeBarcodeSaleForm.enabled = !!value;
    if (!value) {
        fridgeBarcodeSaleForm.fifo_cashier_alert = false;
        fridgeBarcodeSaleForm.fridge_waste = false;
        fridgeBarcodeSaleForm.fridge_expiry_waste = false;
    }
});

watch(() => props.fridgeFifoCashierAlertEnabled, (value) => {
    if (fridgeBarcodeSaleForm.processing) {
        return;
    }
    fridgeBarcodeSaleForm.fifo_cashier_alert = !!value;
});

watch(() => props.fridgeWasteEnabled, (value) => {
    if (fridgeBarcodeSaleForm.processing) {
        return;
    }
    fridgeBarcodeSaleForm.fridge_waste = !!value;
});

watch(() => props.fridgeExpiryWasteEnabled, (value) => {
    if (fridgeBarcodeSaleForm.processing) {
        return;
    }
    fridgeBarcodeSaleForm.fridge_expiry_waste = !!value;
});

function submitSalaryWithdrawLimit() {
    salaryLimitForm.put(route('admin.tenant-settings.fixed-salary-withdraw-limit.update'), {
        preserveScroll: true,
    });
}

function submitSalesReportShowRefunds() {
    salesReportRefundsForm.put(route('admin.tenant-settings.sales-report-show-refunds.update'), {
        preserveScroll: true,
    });
}

function submitWebPush() {
    webPushForm.put(route('admin.tenant-settings.web-push.update'), {
        preserveScroll: true,
    });
}

function submitFridgeBarcodeSale() {
    fridgeBarcodeSaleForm.put(route('admin.tenant-settings.fridge-barcode-sale.update'), {
        preserveScroll: true,
    });
}

function initBranchForms() {
    const next = {};
    props.branches.forEach((branch) => {
        const s = branch.printer_settings || {};
        next[branch.id] = {
            mode: s.mode || 'single',
            method: s.method || 'browser',
            customer_printer: s.customer_printer || '',
            staff_printer: s.staff_printer || '',
            staff_category_ids: Array.isArray(s.staff_category_ids) ? s.staff_category_ids : [],
            processing: false,
            error: '',
        };
    });
    branchForms.value = next;
}

initBranchForms();

watch(() => props.branches, () => initBranchForms(), { deep: true });

watch(() => props.logoUrl, (url) => {
    if (!form.logo) {
        previewUrl.value = url;
    }
});

function onFileChange(e) {
    const file = e.target.files?.[0];
    if (!file) {
        return;
    }

    form.logo = file;
    previewUrl.value = URL.createObjectURL(file);
}

function submitLogo() {
    if (!form.logo) {
        return;
    }

    form.post(route('admin.tenant-settings.logo.update'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            if (fileInput.value) {
                fileInput.value.value = '';
            }
        },
    });
}

function removeLogo() {
    if (!confirm('هل تريد حذف الشعار الحالي؟')) {
        return;
    }

    router.delete(route('admin.tenant-settings.logo.destroy'), {
        preserveScroll: true,
        onSuccess: () => {
            previewUrl.value = null;
            form.reset();
        },
    });
}

async function loadQzPrinters(branchId) {
    qzStatus.value[branchId] = 'loading';
    branchForms.value[branchId].error = '';
    try {
        const { listQzPrinters } = await import('@/utils/qzPrint');
        const printers = await listQzPrinters();
        qzPrinters.value[branchId] = printers;
        qzStatus.value[branchId] = 'ok';
    } catch (error) {
        qzStatus.value[branchId] = 'error';
        branchForms.value[branchId].error = 'تعذر الاتصال بـ QZ Tray. تأكد أن البرنامج يعمل على هذا الجهاز.';
        console.error(error);
    }
}

function onQzCertificateChange(e) {
    qzKeysForm.certificate = e.target.files?.[0] || null;
}

function onQzPrivateKeyChange(e) {
    qzKeysForm.private_key = e.target.files?.[0] || null;
}

function submitQzKeys() {
    if (!qzKeysForm.certificate || !qzKeysForm.private_key) {
        return;
    }

    qzKeysForm.post(route('admin.tenant-settings.qz-keys.upload'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => qzKeysForm.reset(),
    });
}

function saveBranchPrinters(branch) {
    const row = branchForms.value[branch.id];
    if (!row) return;

    row.error = '';
    row.processing = true;

    router.put(route('admin.tenant-settings.branches.printers.update', branch.id), {
        mode: row.mode,
        method: row.method,
        customer_printer: row.customer_printer || null,
        staff_printer: row.staff_printer || null,
        staff_category_ids: row.staff_category_ids || [],
    }, {
        preserveScroll: true,
        onError: (errors) => {
            row.error = Object.values(errors).flat().join(' ');
        },
        onFinish: () => {
            row.processing = false;
        },
    });
}
</script>

<template>
    <AppLayout title="الإعدادات">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">⚙️ إعدادات النظام</h2>
        </template>

        <div class="py-12" dir="rtl">
            <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <div v-if="page.props.flash?.success" class="rounded-lg bg-green-50 border border-green-200 text-green-800 px-4 py-3 text-sm">
                    {{ page.props.flash.success }}
                </div>

                <!-- شعار البراند -->
                <div class="bg-white shadow-xl sm:rounded-lg p-6 space-y-6">
                    <div>
                        <h3 class="text-lg font-bold text-gray-900">شعار النظام</h3>
                        <p class="text-sm text-gray-600 mt-1">
                            يظهر الشعار في لوحة التحكم والكاشير والفواتير لحساب <strong>{{ tenantName }}</strong>.
                        </p>
                    </div>

                    <div class="flex flex-col sm:flex-row items-center gap-6 p-4 rounded-xl border border-dashed border-gray-300 bg-gray-50">
                        <div class="w-40 h-28 flex items-center justify-center bg-white rounded-lg border border-gray-200 overflow-hidden">
                            <img
                                v-if="previewUrl"
                                :src="previewUrl"
                                alt="معاينة الشعار"
                                class="max-w-full max-h-full object-contain p-2"
                            />
                            <span v-else class="text-gray-400 text-sm text-center px-2">لا يوجد شعار</span>
                        </div>

                        <div class="flex-1 w-full space-y-3">
                            <input
                                ref="fileInput"
                                type="file"
                                accept="image/jpeg,image/jpg,image/png,image/webp,image/gif"
                                class="block w-full text-sm text-gray-600 file:me-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100"
                                @change="onFileChange"
                            />
                            <p class="text-xs text-gray-500">PNG أو JPG أو WebP — بحد أقصى 2 ميجابايت.</p>
                            <div v-if="form.errors.logo" class="text-sm text-red-600">{{ form.errors.logo }}</div>

                            <div class="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-sm font-medium disabled:opacity-50"
                                    :disabled="form.processing || !form.logo"
                                    @click="submitLogo"
                                >
                                    حفظ الشعار
                                </button>
                                <button
                                    v-if="logoUrl"
                                    type="button"
                                    class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-lg text-sm font-medium disabled:opacity-50"
                                    :disabled="form.processing"
                                    @click="removeLogo"
                                >
                                    حذف الشعار
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- باركود بيع منتجات التلاجة -->
                <div class="bg-white shadow-xl sm:rounded-lg p-6 space-y-4">
                    <div>
                        <h3 class="text-lg font-bold text-gray-900">تفعيل الباركود لمنتجات التلاجة</h3>
                        <p class="text-sm text-gray-600 mt-1">
                            عند التفعيل تُباع منتجات التلاجة عبر مسح باركود الوحدة في الكاشير،
                            وتُنشأ أكواد الوحدات تلقائياً عند سحب/تحويل كود التلاجة للفرع.
                            يمكن استثناء منتجات معيّنة من جدول التلاجة.
                        </p>
                    </div>

                    <label class="flex items-center gap-3 text-sm text-gray-800">
                        <input v-model="fridgeBarcodeSaleForm.enabled" type="checkbox" class="rounded border-gray-300" />
                        تفعيل البيع بالباركود لمنتجات التلاجة
                    </label>

                    <div
                        v-if="fridgeBarcodeSaleForm.enabled"
                        class="rounded-xl border border-amber-200 bg-amber-50 p-4 space-y-2"
                    >
                        <label class="flex items-start gap-3 text-sm text-amber-950">
                            <input
                                v-model="fridgeBarcodeSaleForm.fifo_cashier_alert"
                                type="checkbox"
                                class="rounded border-amber-400 mt-0.5"
                            />
                            <span>
                                <span class="font-bold block">إشعار الكاشير بوجود منتج أقدم</span>
                                <span class="text-amber-900/80">
                                    عند التفعيل يمكنك من شاشة التلاجة تحديد المنتجات التي يظهر لها التنبيه عند مسح وحدة أحدث ووجود وحدات أقدم بنفس الصنف/المقاس.
                                </span>
                            </span>
                        </label>

                        <label class="flex items-start gap-3 text-sm text-rose-950 pt-2 border-t border-amber-200/80">
                            <input
                                v-model="fridgeBarcodeSaleForm.fridge_waste"
                                type="checkbox"
                                class="rounded border-rose-400 mt-0.5"
                            />
                            <span>
                                <span class="font-bold block">تفعيل كارت هالك أو هدر التلاجة</span>
                                <span class="text-rose-900/80">
                                    يظهر كارت الهالك في لوحة الفرع (لمن له الصلاحية) لتسجيل الهالك بالتواريخ وخصمه من مخزون التلاجة. غير مفعّل افتراضياً.
                                </span>
                            </span>
                        </label>

                        <label class="flex items-start gap-3 text-sm text-rose-950 pt-2 border-t border-amber-200/80">
                            <input
                                v-model="fridgeBarcodeSaleForm.fridge_expiry_waste"
                                type="checkbox"
                                class="rounded border-rose-400 mt-0.5"
                            />
                            <span>
                                <span class="font-bold block">هالك منتجات التلاجة المنتهية الصلاحية</span>
                                <span class="text-rose-900/80">
                                    عند التفعيل يمكنك من شاشة التلاجة تحديد مدة صلاحية بأيام العمل (من 7 ص إلى 7 ص) لكل منتج. إذا وُجدت وحدات منتهية في الفرع، يُجبر الكاشير عند فتح الشاشة على سحبها كهالك قبل البيع.
                                </span>
                            </span>
                        </label>
                    </div>

                    <div v-if="fridgeBarcodeSaleForm.errors.enabled" class="text-sm text-red-600">
                        {{ fridgeBarcodeSaleForm.errors.enabled }}
                    </div>

                    <div class="flex justify-end">
                        <button
                            type="button"
                            class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-lg text-sm font-medium disabled:opacity-50"
                            :disabled="fridgeBarcodeSaleForm.processing"
                            @click="submitFridgeBarcodeSale"
                        >
                            {{ fridgeBarcodeSaleForm.processing ? 'جاري الحفظ...' : 'حفظ إعداد الباركود' }}
                        </button>
                    </div>
                </div>

                <!-- إشعارات الجوال Web Push -->
                <div class="bg-white shadow-xl sm:rounded-lg p-6 space-y-4">
                    <div>
                        <h3 class="text-lg font-bold text-gray-900">إشعارات الجوال (Web Push)</h3>
                        <p class="text-sm text-gray-600 mt-1">
                            عند التفعيل تظهر صلاحيات الإشعارات في صفحة الأدوار، ويُطلب من المستخدمين المصرّح لهم السماح بالإشعارات عند أول دخول.
                            صفحة تجربة الإرسال تظهر فقط لمن لديه صلاحية التجربة مع تفعيل هذا الإعداد.
                        </p>
                    </div>

                    <label class="flex items-center gap-3 text-sm text-gray-800">
                        <input v-model="webPushForm.enabled" type="checkbox" class="rounded border-gray-300" />
                        تفعيل إشعارات الجوال لهذا البراند
                    </label>

                    <div v-if="webPushForm.errors.enabled" class="text-sm text-red-600">
                        {{ webPushForm.errors.enabled }}
                    </div>

                    <div class="flex justify-end">
                        <button
                            type="button"
                            class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-lg text-sm font-medium disabled:opacity-50"
                            :disabled="webPushForm.processing"
                            @click="submitWebPush"
                        >
                            {{ webPushForm.processing ? 'جاري الحفظ...' : 'حفظ إعداد الإشعارات' }}
                        </button>
                    </div>
                </div>

                <!-- عرض المرتجعات في تقرير المبيعات -->
                <div class="bg-white shadow-xl sm:rounded-lg p-6 space-y-4">
                    <div>
                        <h3 class="text-lg font-bold text-gray-900">المرتجعات في تقرير المبيعات</h3>
                        <p class="text-sm text-gray-600 mt-1">
                            عند التفعيل يظهر كارت «إجمالي قيم الفواتير المرتجعة» في صفحة تقارير المبيعات
                            حسب وقت الإرجاع خلال الفترة المختارة. الإعداد مغلق افتراضياً.
                        </p>
                    </div>

                    <label class="flex items-center gap-3 text-sm text-gray-800">
                        <input v-model="salesReportRefundsForm.enabled" type="checkbox" class="rounded border-gray-300" />
                        إظهار إجمالي المرتجعات في تقرير المبيعات
                    </label>

                    <div v-if="salesReportRefundsForm.errors.enabled" class="text-sm text-red-600">
                        {{ salesReportRefundsForm.errors.enabled }}
                    </div>

                    <div class="flex justify-end">
                        <button
                            type="button"
                            class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-lg text-sm font-medium disabled:opacity-50"
                            :disabled="salesReportRefundsForm.processing"
                            @click="submitSalesReportShowRefunds"
                        >
                            {{ salesReportRefundsForm.processing ? 'جاري الحفظ...' : 'حفظ إعداد المرتجعات' }}
                        </button>
                    </div>
                </div>

                <!-- حد سحب الراتب الثابت خلال الشهر -->
                <div class="bg-white shadow-xl sm:rounded-lg p-6 space-y-4">
                    <div>
                        <h3 class="text-lg font-bold text-gray-900">حد سحب الراتب الثابت</h3>
                        <p class="text-sm text-gray-600 mt-1">
                            يمنع الموظفين ذوي الراتب الثابت من سحب أكثر من نسبة محددة من الراتب خلال الشهر،
                            حتى يوم فتح الراتب الكامل الذي تحدده أنت.
                        </p>
                    </div>

                    <label class="flex items-center gap-3 text-sm text-gray-800">
                        <input v-model="salaryLimitForm.enabled" type="checkbox" class="rounded border-gray-300" />
                        تفعيل حد السحب المبكر
                    </label>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" :class="{ 'opacity-50 pointer-events-none': !salaryLimitForm.enabled }">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">أقصى نسبة سحب قبل الفتح (%)</label>
                            <input
                                v-model.number="salaryLimitForm.early_percent"
                                type="number"
                                min="0"
                                max="100"
                                step="0.01"
                                class="w-full border rounded-lg p-2.5"
                            />
                            <div v-if="salaryLimitForm.errors.early_percent" class="text-red-600 text-xs mt-1">
                                {{ salaryLimitForm.errors.early_percent }}
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">يوم فتح الراتب الكامل (من الشهر)</label>
                            <input
                                v-model.number="salaryLimitForm.full_unlock_day"
                                type="number"
                                min="1"
                                max="31"
                                step="1"
                                class="w-full border rounded-lg p-2.5"
                            />
                            <div v-if="salaryLimitForm.errors.full_unlock_day" class="text-red-600 text-xs mt-1">
                                {{ salaryLimitForm.errors.full_unlock_day }}
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <button
                            type="button"
                            class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-lg text-sm font-medium disabled:opacity-50"
                            :disabled="salaryLimitForm.processing"
                            @click="submitSalaryWithdrawLimit"
                        >
                            {{ salaryLimitForm.processing ? 'جاري الحفظ...' : 'حفظ إعدادات حد السحب' }}
                        </button>
                    </div>
                </div>

                <!-- ثقة QZ Tray (مرة واحدة على جهاز الكاشير) -->
                <div class="bg-white shadow-xl sm:rounded-lg p-6 space-y-4">
                    <div>
                        <h3 class="text-lg font-bold text-gray-900">🔐 ثقة QZ Tray (إيقاف نافذة الموافقة)</h3>
                        <p class="text-sm text-gray-600 mt-1">
                            التوقيع يعمل لكن QZ يظهر «Untrusted website» حتى تثبّت الشهادة على <strong>جهاز الكاشير</strong> — مرة واحدة فقط.
                        </p>
                    </div>

                    <div class="text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3 space-y-2">
                        <p class="font-semibold">الطريقة الموصى بها:</p>
                        <ol class="list-decimal list-inside space-y-1">
                            <li>حمّل حزمة التثبيت أدناه وافك الضغط على جهاز الكاشير</li>
                            <li>شغّل <code class="bg-white px-1 rounded text-xs">install-qz-trust.bat</code> كمسؤول (Run as administrator)</li>
                            <li>أعد تشغيل QZ Tray (Exit ثم افتحه من جديد)</li>
                        </ol>
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <a
                            v-if="qzKeysConfigured"
                            :href="route('admin.tenant-settings.qz-trust-package.download')"
                            class="inline-flex items-center px-4 py-2 bg-cyan-700 text-white rounded-lg text-sm hover:bg-cyan-800"
                        >
                            ⬇️ تحميل حزمة تثبيت الثقة (ZIP)
                        </a>
                        <span v-else class="text-sm text-red-600">مفاتيح QZ غير موجودة على السيرفر. نفّذ: php artisan qz:generate-keys</span>
                    </div>

                    <details class="text-sm text-gray-700 border border-gray-200 rounded-lg p-4">
                        <summary class="cursor-pointer font-medium">بديل: مفاتيح من Site Manager</summary>
                        <ol class="list-decimal list-inside mt-3 space-y-1 text-gray-600">
                            <li>QZ Tray → Advanced → Site Manager → + → Create New → Yes لكل الخيارات</li>
                            <li>من مجلد «QZ Tray Demo Cert» على سطح المكتب ارفع الملفين هنا:</li>
                        </ol>
                        <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium mb-1">digital-certificate.txt</label>
                                <input type="file" accept=".txt,.pem,.crt" class="w-full text-sm" @change="onQzCertificateChange" />
                                <div v-if="qzKeysForm.errors.certificate" class="text-red-600 text-xs mt-1">{{ qzKeysForm.errors.certificate }}</div>
                            </div>
                            <div>
                                <label class="block text-sm font-medium mb-1">private-key.pem</label>
                                <input type="file" accept=".pem,.key" class="w-full text-sm" @change="onQzPrivateKeyChange" />
                                <div v-if="qzKeysForm.errors.private_key" class="text-red-600 text-xs mt-1">{{ qzKeysForm.errors.private_key }}</div>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="mt-3 px-4 py-2 bg-gray-800 text-white rounded-lg text-sm hover:bg-gray-900 disabled:opacity-50"
                            :disabled="qzKeysForm.processing || !qzKeysForm.certificate || !qzKeysForm.private_key"
                            @click="submitQzKeys"
                        >
                            {{ qzKeysForm.processing ? 'جاري الرفع...' : 'رفع مفاتيح QZ' }}
                        </button>
                    </details>
                </div>

                <!-- إعدادات الطباعة لكل فرع -->
                <div class="bg-white shadow-xl sm:rounded-lg p-6 space-y-6">
                    <div>
                        <h3 class="text-lg font-bold text-gray-900">🖨️ إعدادات الطباعة (QZ Tray)</h3>
                        <p class="text-sm text-gray-600 mt-1">
                            حدّد لكل فرع طابعة واحدة أو طابعتين (زبون + عامل). يجب تثبيت
                            <a href="https://qz.io/download/" target="_blank" rel="noopener" class="text-blue-600 underline">QZ Tray</a>
                            على جهاز الكاشير.
                        </p>
                    </div>

                    <div v-if="!branches.length" class="text-sm text-gray-500 text-center py-6">
                        لا توجد فروع نشطة. أنشئ فرعاً أولاً من صفحة الفروع.
                    </div>

                    <div
                        v-for="branch in branches"
                        :key="branch.id"
                        class="border border-gray-200 rounded-xl p-5 space-y-4"
                    >
                        <div class="flex flex-wrap justify-between items-center gap-2">
                            <h4 class="font-bold text-gray-800">📍 {{ branch.name }}</h4>
                            <button
                                type="button"
                                class="text-sm text-cyan-700 hover:text-cyan-900 underline"
                                @click="loadQzPrinters(branch.id)"
                            >
                                {{ qzStatus[branch.id] === 'loading' ? 'جاري الاتصال...' : 'جلب أسماء الطابعات من QZ' }}
                            </button>
                        </div>

                        <div v-if="branchForms[branch.id]" class="space-y-4">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">طريقة الطباعة</label>
                                    <select v-model="branchForms[branch.id].method" class="w-full border rounded-lg p-2.5">
                                        <option value="browser">متصفح (الوضع الحالي)</option>
                                        <option value="qz">QZ Tray (طابعة محددة)</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">عدد الطابعات</label>
                                    <select v-model="branchForms[branch.id].mode" class="w-full border rounded-lg p-2.5">
                                        <option value="single">طابعة واحدة (زبون فقط)</option>
                                        <option value="dual">طابعتان (زبون + عامل)</option>
                                    </select>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">طابعة الزبون</label>
                                    <input
                                        v-if="!qzPrinters[branch.id]?.length"
                                        v-model="branchForms[branch.id].customer_printer"
                                        type="text"
                                        class="w-full border rounded-lg p-2.5"
                                        placeholder="اسم الطابعة كما يظهر في Windows"
                                        :disabled="branchForms[branch.id].method !== 'qz'"
                                    />
                                    <select
                                        v-else
                                        v-model="branchForms[branch.id].customer_printer"
                                        class="w-full border rounded-lg p-2.5"
                                        :disabled="branchForms[branch.id].method !== 'qz'"
                                    >
                                        <option value="">— اختر طابعة —</option>
                                        <option v-for="p in qzPrinters[branch.id]" :key="'c-' + p" :value="p">{{ p }}</option>
                                    </select>
                                </div>
                                <div v-if="branchForms[branch.id].mode === 'dual'">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">طابعة العامل</label>
                                    <input
                                        v-if="!qzPrinters[branch.id]?.length"
                                        v-model="branchForms[branch.id].staff_printer"
                                        type="text"
                                        class="w-full border rounded-lg p-2.5"
                                        placeholder="اسم الطابعة الثانية"
                                        :disabled="branchForms[branch.id].method !== 'qz'"
                                    />
                                    <select
                                        v-else
                                        v-model="branchForms[branch.id].staff_printer"
                                        class="w-full border rounded-lg p-2.5"
                                        :disabled="branchForms[branch.id].method !== 'qz'"
                                    >
                                        <option value="">— اختر طابعة —</option>
                                        <option v-for="p in qzPrinters[branch.id]" :key="'s-' + p" :value="p">{{ p }}</option>
                                    </select>
                                </div>
                            </div>

                            <div v-if="branchForms[branch.id].mode === 'dual'" class="space-y-2">
                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                    فئات منتجات نسخة العامل (بدون أسعار)
                                </label>
                                <p class="text-xs text-gray-500">
                                    اتركها فارغة = طباعة كل الفئات في نسخة العامل.
                                    منتجات التلاجة لا تُطبع للعامل تلقائياً.
                                </p>

                                <div class="border border-gray-200 rounded-lg p-3 bg-gray-50 max-h-40 overflow-auto">
                                    <label
                                        v-for="cat in categories"
                                        :key="cat.id"
                                        class="flex items-center gap-2 text-sm text-gray-800 mb-2"
                                    >
                                        <input
                                            type="checkbox"
                                            class="rounded"
                                            :value="Number(cat.id)"
                                            v-model="branchForms[branch.id].staff_category_ids"
                                            :disabled="branchForms[branch.id].method !== 'qz'"
                                        />
                                        <span>{{ cat.name }}</span>
                                    </label>
                                </div>
                            </div>

                            <p v-if="branchForms[branch.id].mode === 'dual'" class="text-xs text-gray-500">
                                عند إصدار الفاتورة: تُطبع «نسخة الزبون» على الطابعة الأولى و«نسخة العامل» على الثانية.
                            </p>

                            <div v-if="branchForms[branch.id].error" class="text-sm text-red-600">
                                {{ branchForms[branch.id].error }}
                            </div>

                            <div class="flex justify-end">
                                <button
                                    type="button"
                                    class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-lg text-sm font-medium disabled:opacity-50"
                                    :disabled="branchForms[branch.id].processing"
                                    @click="saveBranchPrinters(branch)"
                                >
                                    {{ branchForms[branch.id].processing ? 'جاري الحفظ...' : 'حفظ إعدادات الفرع' }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

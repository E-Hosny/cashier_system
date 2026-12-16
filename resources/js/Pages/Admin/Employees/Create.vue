<template>
  <AppLayout title="إضافة موظف جديد">
    <template #header>
      <h2 class="font-semibold text-xl text-gray-800 leading-tight">
        👥 إضافة موظف جديد
      </h2>
    </template>

    <div class="py-12" dir="rtl">
      <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6">
          <!-- رأس الصفحة -->
          <div class="mb-6">
            <h3 class="text-lg font-semibold text-gray-900">معلومات الموظف الجديد</h3>
            <p class="text-sm text-gray-600">أدخل بيانات الموظف الجديد</p>
          </div>

          <!-- نموذج إضافة موظف -->
          <form @submit.prevent="submitForm">
            <!-- اسم الموظف -->
            <div class="mb-4">
              <label class="block text-gray-700 text-sm font-bold mb-2">
                اسم الموظف *
              </label>
              <input
                v-model="form.name"
                type="text"
                required
                class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
                placeholder="أدخل اسم الموظف"
              />
              <div v-if="errors.name" class="text-red-500 text-sm mt-1">{{ errors.name }}</div>
            </div>

            <!-- نوع الراتب -->
            <div v-if="canManageSchedule" class="mb-4">
              <label class="block text-gray-700 text-sm font-bold mb-2">
                نوع الراتب *
              </label>
              <div class="flex flex-wrap gap-4">
                <label class="inline-flex items-center gap-2 cursor-pointer">
                  <input v-model="form.salary_type" type="radio" value="hourly" class="text-blue-600" />
                  <span>بالساعة (افتراضي)</span>
                </label>
                <label class="inline-flex items-center gap-2 cursor-pointer">
                  <input v-model="form.salary_type" type="radio" value="daily" class="text-blue-600" />
                  <span>ساعات بقبض يومي ثابت</span>
                </label>
                <label class="inline-flex items-center gap-2 cursor-pointer">
                  <input v-model="form.salary_type" type="radio" value="fixed" class="text-blue-600" />
                  <span>راتب شهري ثابت</span>
                </label>
              </div>
              <div v-if="errors.salary_type" class="text-red-500 text-sm mt-1">{{ errors.salary_type }}</div>
            </div>

            <!-- سعر الساعة -->
            <div v-if="form.salary_type === 'hourly'" class="mb-4">
              <label class="block text-gray-700 text-sm font-bold mb-2">
                سعر الساعة (جنيه) *
              </label>
              <input
                v-model="form.hourly_rate"
                type="number"
                step="0.01"
                min="0"
                required
                class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
                placeholder="أدخل سعر الساعة"
              />
              <div v-if="errors.hourly_rate" class="text-red-500 text-sm mt-1">{{ errors.hourly_rate }}</div>
            </div>

            <div v-if="form.salary_type === 'hourly' && canSetPayoutCap" class="mb-4">
              <label class="block text-gray-700 text-sm font-bold mb-2">
                الحد الأقصى للقبض في يوم العمل (جنيه)
              </label>
              <input
                v-model="form.hourly_payout_cap"
                type="number"
                step="0.01"
                min="0"
                class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
                placeholder="اتركه فارغاً بدون حد"
              />
              <p class="text-xs text-gray-500 mt-1">
                لو قيمة الساعات بعد الخصم أكبر من هذا المبلغ، يُقبض الموظف هذا الحد فقط في يوم العمل.
              </p>
              <div v-if="errors.hourly_payout_cap" class="text-red-500 text-sm mt-1">{{ errors.hourly_payout_cap }}</div>
            </div>

            <div v-if="form.salary_type === 'daily'" class="mb-4">
              <label class="block text-gray-700 text-sm font-bold mb-2">
                القبض اليومي الثابت (جنيه) *
              </label>
              <input
                v-model="form.daily_salary"
                type="number"
                step="0.01"
                min="0.01"
                required
                class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
                placeholder="أدخل مبلغ اليوم"
              />
              <p class="text-xs text-gray-500 mt-1">
                يُسجَّل الحضور والانصراف كالمعتاد. الموظف يقبض هذا المبلغ حتى لو لم تكتمل ساعات اليوم. خصم التأخير والخصم اليدوي يُخصمان من المبلغ.
              </p>
              <div v-if="errors.daily_salary" class="text-red-500 text-sm mt-1">{{ errors.daily_salary }}</div>
            </div>

            <!-- الراتب الثابت -->
            <div v-if="form.salary_type === 'fixed'" class="mb-4">
              <label class="block text-gray-700 text-sm font-bold mb-2">
                الراتب الشهري الثابت (جنيه) *
              </label>
              <input
                v-model="form.fixed_salary"
                type="number"
                step="0.01"
                min="0.01"
                required
                class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
                placeholder="أدخل الراتب الشهري"
              />
              <p class="text-xs text-gray-500 mt-1">لا يعتمد على ساعات العمل. يمكن سحب جزء منه خلال الشهر.</p>
              <div v-if="errors.fixed_salary" class="text-red-500 text-sm mt-1">{{ errors.fixed_salary }}</div>
            </div>

            <!-- أيام الأجازة المسموحة -->
            <div v-if="form.salary_type === 'fixed'" class="mb-4">
              <label class="block text-gray-700 text-sm font-bold mb-2">
                أيام الأجازة المسموحة شهرياً
              </label>
              <input
                v-model.number="form.allowed_vacation_days"
                type="number"
                min="0"
                max="31"
                step="1"
                class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
                placeholder="مثال: 2"
              />
              <p class="text-xs text-gray-500 mt-1">
                الغياب ضمن هذا الحد لا يُخصم. أي يوم زيادة يُخصم بقيمة الراتب ÷ 30 من صفحة مسحوبات الرواتب.
              </p>
              <div v-if="errors.allowed_vacation_days" class="text-red-500 text-sm mt-1">{{ errors.allowed_vacation_days }}</div>
            </div>

            <!-- رقم الهاتف -->
            <div class="mb-4">
              <label class="block text-gray-700 text-sm font-bold mb-2">
                رقم الهاتف
              </label>
              <input
                v-model="form.phone"
                type="tel"
                class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
                placeholder="أدخل رقم الهاتف"
              />
              <div v-if="errors.phone" class="text-red-500 text-sm mt-1">{{ errors.phone }}</div>
            </div>

            <!-- الوظيفة -->
            <div class="mb-4">
              <label class="block text-gray-700 text-sm font-bold mb-2">
                الوظيفة <span class="text-red-500">*</span>
              </label>
              <select
                v-model="form.position"
                required
                class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
              >
                <option value="" disabled>اختر الوظيفة</option>
                <option v-for="position in positions" :key="position" :value="position">
                  {{ position }}
                </option>
              </select>
              <p v-if="canManagePositions" class="text-xs text-gray-500 mt-1">
                يمكنك إضافة وظائف جديدة من صفحة
                <Link :href="route('admin.employees.positions.index')" class="text-blue-600 hover:underline">وظائف الموظفين</Link>.
              </p>
              <p v-else-if="positions.length === 0" class="text-xs text-amber-600 mt-1">
                لا توجد وظائف بعد. اطلب من المسؤول إضافتها من شاشة وظائف الموظفين.
              </p>
              <div v-if="errors.position" class="text-red-500 text-sm mt-1">{{ errors.position }}</div>
            </div>

            <!-- ملاحظات -->
            <div class="mb-6">
              <label class="block text-gray-700 text-sm font-bold mb-2">
                ملاحظات
              </label>
              <textarea
                v-model="form.notes"
                rows="3"
                class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
                placeholder="أدخل أي ملاحظات إضافية"
              ></textarea>
              <div v-if="errors.notes" class="text-red-500 text-sm mt-1">{{ errors.notes }}</div>
            </div>

            <EmployeeWorkScheduleFields
              v-if="canManageSchedule"
              :form="form"
              :errors="errors"
              class="mb-6"
            />

            <div v-if="canManageAttendanceDependency" class="mb-6">
              <label class="block text-gray-700 text-sm font-bold mb-2">
                ربط الحضور بموظف آخر (اختياري)
              </label>
              <select
                v-model="form.attendance_dependency_employee_id"
                class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
              >
                <option :value="null">بدون ربط</option>
                <option v-for="item in employees" :key="item.id" :value="item.id">{{ item.name }}</option>
              </select>
              <p class="text-xs text-gray-500 mt-1">
                عند الربط، لا يمكن تسجيل حضور هذا الموظف إذا كان الموظف المرتبط ما زال في العمل.
              </p>
              <div v-if="errors.attendance_dependency_employee_id" class="text-red-500 text-sm mt-1">{{ errors.attendance_dependency_employee_id }}</div>
            </div>

            <div v-if="canManageAttendanceDependency" class="mb-6">
              <label class="block text-gray-700 text-sm font-bold mb-2">
                مجموعة الحضور (اختياري)
              </label>
              <select
                v-model="form.attendance_group_id"
                class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
              >
                <option :value="null">بدون مجموعة</option>
                <option v-for="group in attendanceGroups" :key="group.id" :value="group.id">
                  {{ group.name }} (حد: {{ group.max_present }})
                </option>
              </select>
              <p class="text-xs text-gray-500 mt-1">يمكنك إنشاء مجموعة جديدة من صفحة "مجموعات الحضور".</p>
              <div v-if="errors.attendance_group_id" class="text-red-500 text-sm mt-1">{{ errors.attendance_group_id }}</div>
            </div>

            <!-- أزرار الإجراءات -->
            <div class="flex gap-4">
              <button
                type="submit"
                :disabled="loading"
                class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 px-6 rounded-lg disabled:opacity-50 flex items-center gap-2"
              >
                <span v-if="loading">⏳</span>
                <span v-else>💾</span>
                {{ loading ? 'جاري الحفظ...' : 'حفظ الموظف' }}
              </button>
              
              <Link
                :href="route('admin.employees.index')"
                class="bg-gray-500 hover:bg-gray-600 text-white font-bold py-3 px-6 rounded-lg flex items-center gap-2"
              >
                ❌ إلغاء
              </Link>
            </div>
          </form>

          <!-- ملاحظات -->
          <div class="mt-6 p-4 bg-blue-50 rounded-lg">
            <h4 class="font-semibold text-blue-800 mb-2">📋 ملاحظات:</h4>
            <ul class="text-sm text-blue-700 space-y-1">
              <li>• الحقول المطلوبة: اسم الموظف ونوع الراتب</li>
              <li>• الافتراضي: راتب بالساعة</li>
              <li>• القبض اليومي الثابت يُصرف مع الحضور، والخصومات تُنقص منه</li>
              <li>• الراتب الشهري الثابت يمكن سحبه على دفعات خلال الشهر</li>
              <li>• يمكنك إضافة معلومات إضافية مثل رقم الهاتف واختيار الوظيفة من القائمة</li>
              <li>• بعد الإضافة يمكنك تسجيل الحضور والانصراف للموظف</li>
            </ul>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script>
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import EmployeeWorkScheduleFields, { defaultWorkSchedules } from '@/Components/Admin/EmployeeWorkScheduleFields.vue';

export default {
  layout: AppLayout,
  components: {
    Link,
    EmployeeWorkScheduleFields,
  },
  setup() {
    const form = useForm({
      name: '',
      salary_type: 'hourly',
      hourly_rate: '',
      hourly_payout_cap: '',
      fixed_salary: '',
      daily_salary: '',
      allowed_vacation_days: 0,
      phone: '',
      position: '',
      notes: '',
      attendance_dependency_employee_id: null,
      attendance_group_id: null,
      expected_checkin_time: '',
      expected_checkout_time: '',
      grace_minutes: 0,
      late_deductions_enabled: true,
      use_weekly_schedule: false,
      work_schedules: defaultWorkSchedules(),
    });

    return { form };
  },
  props: {
    errors: Object,
    employees: {
      type: Array,
      default: () => [],
    },
    positions: {
      type: Array,
      default: () => [],
    },
    canManagePositions: {
      type: Boolean,
      default: false,
    },
    canManageAttendanceDependency: {
      type: Boolean,
      default: false,
    },
    canManageSchedule: {
      type: Boolean,
      default: false,
    },
    canSetPayoutCap: {
      type: Boolean,
      default: false,
    },
    attendanceGroups: {
      type: Array,
      default: () => [],
    },
  },
  computed: {
    loading() {
      return this.form.processing;
    },
  },
  methods: {
    submitForm() {
      this.form.post(route('admin.employees.store'));
    },
  },
};
</script> 
<template>
  <AppLayout title="وظائف الموظفين">
    <template #header>
      <h2 class="font-semibold text-xl text-gray-800 leading-tight">وظائف الموظفين</h2>
    </template>

    <div class="py-12" dir="rtl">
      <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white shadow-xl sm:rounded-lg p-6">
          <div class="mb-6">
            <h3 class="text-lg font-semibold text-gray-900">إضافة وظيفة جديدة</h3>
            <p class="text-sm text-gray-600">
              الوظائف المضافة هنا تظهر كقائمة اختيار عند إضافة أو تعديل موظف.
            </p>
          </div>

          <form @submit.prevent="createPosition" class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-8">
            <input
              v-model="createForm.name"
              type="text"
              class="border rounded-lg p-3 md:col-span-2"
              placeholder="اسم الوظيفة (مثال: كاشير، باريستا، مشرف)"
            />
            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-3">
              إضافة وظيفة
            </button>
          </form>
          <div v-if="createForm.errors.name" class="text-red-500 text-sm mb-4">{{ createForm.errors.name }}</div>

          <div class="overflow-x-auto">
            <table class="w-full text-right">
              <thead class="bg-gray-100">
                <tr>
                  <th class="p-3">اسم الوظيفة</th>
                  <th class="p-3">عدد الموظفين</th>
                  <th class="p-3">الإجراءات</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="position in positions" :key="position.id" class="border-b">
                  <td class="p-3">
                    <input v-model="position.name" class="border rounded p-2 w-full" />
                  </td>
                  <td class="p-3">{{ position.employees_count }}</td>
                  <td class="p-3 flex gap-2">
                    <button
                      type="button"
                      class="bg-green-600 hover:bg-green-700 text-white rounded px-3 py-2 text-sm"
                      @click="updatePosition(position)"
                    >
                      حفظ
                    </button>
                    <button
                      type="button"
                      class="bg-red-600 hover:bg-red-700 text-white rounded px-3 py-2 text-sm"
                      @click="deletePosition(position)"
                    >
                      حذف
                    </button>
                  </td>
                </tr>
                <tr v-if="positions.length === 0">
                  <td colspan="3" class="p-4 text-center text-gray-500">لا توجد وظائف بعد. أضف وظيفة لتظهر في قائمة الموظفين.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script>
import AppLayout from '@/Layouts/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';

export default {
  layout: AppLayout,
  props: {
    positions: { type: Array, default: () => [] },
  },
  data() {
    return {
      createForm: useForm({
        name: '',
      }),
    };
  },
  methods: {
    createPosition() {
      this.createForm.post(route('admin.employees.positions.store'), {
        preserveScroll: true,
        onSuccess: () => this.createForm.reset('name'),
      });
    },
    updatePosition(position) {
      router.put(route('admin.employees.positions.update', position.id), {
        name: position.name,
      }, { preserveScroll: true });
    },
    deletePosition(position) {
      if (!confirm(`حذف وظيفة «${position.name}»؟ سيتم مسحها من الموظفين المرتبطين بها.`)) return;
      router.delete(route('admin.employees.positions.destroy', position.id), {
        preserveScroll: true,
      });
    },
  },
};
</script>

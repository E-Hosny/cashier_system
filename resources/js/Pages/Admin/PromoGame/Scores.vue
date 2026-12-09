<template>
  <AppLayout title="نتائج لعبة عم حسني">
    <template #header>
      <h2 class="text-xl font-semibold leading-tight text-gray-800">نتائج اللعبة — التحقق من الفائزين</h2>
    </template>

    <div class="py-8" dir="rtl">
      <div class="mx-auto max-w-6xl space-y-6 px-4 sm:px-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h3 class="text-lg font-bold text-gray-900">{{ game.title }}</h3>
            <p class="text-sm text-gray-500">قارن كود الجلسة وكود التحقق والوقت مع صورة الاسكرين شوت.</p>
          </div>
          <Link
            :href="route('admin.promo-game.edit')"
            class="rounded-lg bg-gray-800 px-4 py-2 text-sm font-semibold text-white"
          >
            إعدادات اللعبة
          </Link>
        </div>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
          <div class="rounded-xl bg-white p-4 shadow">
            <div class="text-2xl font-bold text-gray-900">{{ stats.total }}</div>
            <div class="text-xs text-gray-500">إجمالي الجولات</div>
          </div>
          <div class="rounded-xl bg-sky-50 p-4 shadow ring-1 ring-sky-100">
            <div class="text-2xl font-bold text-sky-700">{{ stats.devices ?? 0 }}</div>
            <div class="text-xs text-sky-800">أجهزة دخلت اللعبة</div>
          </div>
          <div class="rounded-xl bg-emerald-50 p-4 shadow ring-1 ring-emerald-100">
            <div class="text-2xl font-bold text-emerald-700">{{ stats.winners }}</div>
            <div class="text-xs text-emerald-800">فائزون (وصلوا جائزة)</div>
          </div>
        </div>

        <div class="flex flex-col gap-3 rounded-2xl bg-white p-4 shadow sm:flex-row sm:items-end">
          <div class="flex gap-2">
            <button
              type="button"
              class="rounded-lg px-4 py-2 text-sm font-semibold"
              :class="filter === 'winners' ? 'bg-emerald-600 text-white' : 'bg-gray-100 text-gray-700'"
              @click="setFilter('winners')"
            >
              الفايزين فقط
            </button>
            <button
              type="button"
              class="rounded-lg px-4 py-2 text-sm font-semibold"
              :class="filter === 'all' ? 'bg-gray-900 text-white' : 'bg-gray-100 text-gray-700'"
              @click="setFilter('all')"
            >
              كل النتائج
            </button>
          </div>
          <form class="flex flex-1 gap-2" @submit.prevent="search">
            <input
              v-model="q"
              type="search"
              placeholder="بحث بكود الجلسة / الجهاز / كود التحقق / الجائزة"
              class="w-full rounded-lg border px-3 py-2 text-sm"
            />
            <button type="submit" class="rounded-lg bg-teal-600 px-4 py-2 text-sm font-semibold text-white">
              بحث
            </button>
          </form>
        </div>

        <div v-if="!runs.data.length" class="rounded-2xl bg-white p-10 text-center text-gray-500 shadow">
          لا توجد نتائج بهذا الفلتر بعد.
        </div>

        <div v-else class="overflow-x-auto rounded-2xl bg-white shadow">
          <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-gray-600">
              <tr>
                <th class="px-4 py-3 text-right font-semibold">الوقت</th>
                <th class="px-4 py-3 text-right font-semibold">النقاط</th>
                <th class="px-4 py-3 text-right font-semibold">الجائزة</th>
                <th class="px-4 py-3 text-right font-semibold">الجهاز</th>
                <th class="px-4 py-3 text-right font-semibold">كود الجلسة</th>
                <th class="px-4 py-3 text-right font-semibold">كود التحقق</th>
                <th class="px-4 py-3 text-right font-semibold">الحالة</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="run in runs.data"
                :key="run.id"
                class="border-t"
                :class="run.is_winner ? 'bg-emerald-50/60' : ''"
              >
                <td class="px-4 py-3 whitespace-nowrap">
                  <div class="font-medium text-gray-900">{{ run.played_at_ar }}</div>
                  <div class="text-xs text-gray-400 font-mono">{{ run.played_at }}</div>
                </td>
                <td class="px-4 py-3 font-bold text-gray-900">{{ run.score }}</td>
                <td class="px-4 py-3">
                  <span v-if="run.prize_name">
                    {{ run.prize_emoji || '🎁' }} {{ run.prize_name }}
                  </span>
                  <span v-else class="text-gray-400">—</span>
                </td>
                <td class="px-4 py-3 whitespace-nowrap">
                  <template v-if="run.device_short">
                    <button
                      type="button"
                      class="font-mono text-xs sm:text-sm tracking-wide text-sky-800 underline-offset-2 hover:underline"
                      :title="run.device_id"
                      @click="filterByDevice(run.device_id)"
                    >
                      {{ run.device_short }}
                    </button>
                    <div class="text-xs text-gray-500 mt-0.5">
                      {{ run.device_runs }} جلسة لهذا الجهاز
                    </div>
                  </template>
                  <span v-else class="text-gray-400 text-xs">قديم / غير معروف</span>
                </td>
                <td class="px-4 py-3 font-mono text-xs sm:text-sm tracking-wide">{{ run.session_code }}</td>
                <td class="px-4 py-3 font-mono text-xs sm:text-sm tracking-wide font-bold text-teal-800">
                  {{ run.verify_code }}
                </td>
                <td class="px-4 py-3">
                  <span
                    class="rounded-full px-2.5 py-1 text-xs font-semibold"
                    :class="run.is_winner ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600'"
                  >
                    {{ run.is_winner ? 'فايز' : 'بدون جائزة' }}
                  </span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="runs.links?.length > 3" class="flex flex-wrap justify-center gap-2">
          <template v-for="(link, idx) in runs.links" :key="idx">
            <button
              v-if="link.url"
              type="button"
              class="rounded-lg px-3 py-1.5 text-sm"
              :class="link.active ? 'bg-gray-900 text-white' : 'bg-white text-gray-700 shadow'"
              v-html="link.label"
              @click="go(link.url)"
            />
            <span
              v-else
              class="rounded-lg px-3 py-1.5 text-sm text-gray-400"
              v-html="link.label"
            />
          </template>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  game: { type: Object, required: true },
  filter: { type: String, default: 'winners' },
  search: { type: String, default: '' },
  stats: { type: Object, required: true },
  runs: { type: Object, required: true },
});

const q = ref(props.search || '');

function setFilter(next) {
  router.get(route('admin.promo-game.scores'), {
    filter: next,
    q: q.value || undefined,
  }, { preserveState: true, replace: true });
}

function search() {
  router.get(route('admin.promo-game.scores'), {
    filter: props.filter,
    q: q.value || undefined,
  }, { preserveState: true, replace: true });
}

function filterByDevice(deviceId) {
  if (!deviceId) return;
  q.value = deviceId;
  router.get(route('admin.promo-game.scores'), {
    filter: 'all',
    q: deviceId,
  }, { preserveState: true, replace: true });
}

function go(url) {
  router.get(url, {}, { preserveState: true });
}
</script>

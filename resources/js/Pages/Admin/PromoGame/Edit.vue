<template>
  <AppLayout title="لعبة عم حسني">
    <template #header>
      <h2 class="text-xl font-semibold leading-tight text-gray-800">لعبة تحدي أكواب عم حسني</h2>
    </template>

    <div class="py-8" dir="rtl">
      <div class="mx-auto max-w-4xl space-y-6 px-4 sm:px-6">
        <div v-if="flash.success" class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
          {{ flash.success }}
        </div>

        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950">
          <div class="font-semibold">اللينك العام للعبة</div>
          <div class="mt-2 flex flex-wrap items-center gap-2">
            <code class="rounded-lg bg-white px-3 py-2 text-xs sm:text-sm">{{ form.public_url }}</code>
            <button type="button" class="rounded-lg bg-gray-900 px-3 py-2 text-xs font-semibold text-white" @click="copyLink">
              نسخ اللينك
            </button>
            <a :href="form.public_url" target="_blank" class="rounded-lg bg-teal-600 px-3 py-2 text-xs font-semibold text-white">
              فتح اللعبة
            </a>
            <Link
              :href="route('admin.promo-game.scores')"
              class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white"
            >
              نتائج / الفايزين
            </Link>
          </div>
        </div>

        <form class="space-y-6 rounded-2xl bg-white p-6 shadow" @submit.prevent="submit">
          <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div class="md:col-span-2">
              <label class="mb-1 block text-sm font-medium text-gray-700">عنوان اللعبة</label>
              <input v-model="form.title" type="text" required class="w-full rounded-lg border px-3 py-2" />
            </div>
            <div class="md:col-span-2">
              <label class="mb-1 block text-sm font-medium text-gray-700">عنوان فرعي</label>
              <input v-model="form.subtitle" type="text" class="w-full rounded-lg border px-3 py-2" />
            </div>
            <div class="md:col-span-2">
              <label class="mb-1 block text-sm font-medium text-gray-700">نص القوانين قبل البداية</label>
              <textarea
                v-model="form.rules_intro"
                rows="4"
                class="w-full rounded-lg border px-3 py-2"
                placeholder="اشرح اللعبة للاعب قبل ما يبدأ..."
              />
            </div>
            <div>
              <label class="mb-1 block text-sm font-medium text-gray-700">تبدأ من</label>
              <input v-model="form.starts_at" type="datetime-local" class="w-full rounded-lg border px-3 py-2" />
            </div>
            <div>
              <label class="mb-1 block text-sm font-medium text-gray-700">تنتهي في</label>
              <input v-model="form.ends_at" type="datetime-local" class="w-full rounded-lg border px-3 py-2" />
            </div>
            <div class="md:col-span-2">
              <label class="inline-flex items-center gap-2 text-sm">
                <input v-model="form.is_active" type="checkbox" class="rounded" />
                اللعبة مفعّلة
              </label>
            </div>
          </div>

          <div class="rounded-xl border border-violet-200 bg-violet-50 p-4 space-y-3">
            <div>
              <h3 class="font-semibold text-violet-950">موسيقى أثناء اللعب</h3>
              <p class="text-sm text-violet-900/80 mt-1">
                مقطع صوتي يشتغل أثناء الجولة فقط. تقدر ترفعه، تستبدله، أو تحذفه في أي وقت.
                الصيغ: mp3 / wav / ogg / m4a — حتى 12 ميجا.
              </p>
            </div>

            <div v-if="musicUrl" class="space-y-2 rounded-lg border border-violet-200 bg-white p-3">
              <p class="text-xs font-semibold text-violet-800">المقطع الحالي</p>
              <audio :key="musicUrl" :src="musicUrl" controls class="w-full max-w-md" />
              <button
                type="button"
                class="rounded-lg bg-red-600 px-3 py-2 text-xs font-semibold text-white disabled:opacity-50"
                :disabled="musicBusy"
                @click="removeMusic"
              >
                إزالة المقطع
              </button>
            </div>
            <p v-else class="text-sm text-violet-800">لا يوجد مقطع مرفوع حالياً.</p>

            <div class="flex flex-col gap-2 sm:flex-row sm:items-end">
              <div class="flex-1 min-w-0">
                <label class="mb-1 block text-xs font-medium text-violet-900">
                  {{ musicUrl ? 'استبدال بمقطع جديد' : 'رفع مقطع جديد' }}
                </label>
                <input
                  ref="musicInput"
                  type="file"
                  accept="audio/*,.mp3,.wav,.ogg,.m4a,.aac"
                  class="block w-full text-sm text-violet-950 file:mr-3 file:rounded-lg file:border-0 file:bg-violet-700 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-white"
                  @change="onMusicPicked"
                />
              </div>
              <button
                type="button"
                class="rounded-lg bg-violet-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50 shrink-0"
                :disabled="musicBusy || !musicFile"
                @click="uploadMusic"
              >
                {{ musicBusy ? 'جاري الرفع...' : (musicUrl ? 'استبدال المقطع' : 'رفع المقطع') }}
              </button>
            </div>
            <p v-if="musicFile" class="text-xs text-violet-800">الملف المختار: {{ musicFile.name }}</p>
            <p v-if="musicError" class="text-sm font-semibold text-red-700">{{ musicError }}</p>
          </div>

          <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 space-y-3">
            <div>
              <h3 class="font-semibold text-rose-950">صوت الخسارة / الاصطدام</h3>
              <p class="text-sm text-rose-900/80 mt-1">
                مقطع قصير يشتغل فقط لما اللاعب يخسر أو يصطدم. تقدر ترفعه، تستبدله، أو تحذفه.
                لو مفيش مقطع، اللعبة تستخدم الصوت الافتراضي. الصيغ: mp3 / wav / ogg / m4a — حتى 6 ميجا.
              </p>
            </div>

            <div v-if="lossSoundUrl" class="space-y-2 rounded-lg border border-rose-200 bg-white p-3">
              <p class="text-xs font-semibold text-rose-800">المقطع الحالي</p>
              <audio :key="lossSoundUrl" :src="lossSoundUrl" controls class="w-full max-w-md" />
              <button
                type="button"
                class="rounded-lg bg-red-600 px-3 py-2 text-xs font-semibold text-white disabled:opacity-50"
                :disabled="lossSoundBusy"
                @click="removeLossSound"
              >
                إزالة صوت الخسارة
              </button>
            </div>
            <p v-else class="text-sm text-rose-800">لا يوجد صوت خسارة مرفوع حالياً (هيُستخدم الافتراضي).</p>

            <div class="flex flex-col gap-2 sm:flex-row sm:items-end">
              <div class="flex-1 min-w-0">
                <label class="mb-1 block text-xs font-medium text-rose-900">
                  {{ lossSoundUrl ? 'استبدال بمقطع جديد' : 'رفع مقطع جديد' }}
                </label>
                <input
                  ref="lossSoundInput"
                  type="file"
                  accept="audio/*,.mp3,.wav,.ogg,.m4a,.aac"
                  class="block w-full text-sm text-rose-950 file:mr-3 file:rounded-lg file:border-0 file:bg-rose-700 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-white"
                  @change="onLossSoundPicked"
                />
              </div>
              <button
                type="button"
                class="rounded-lg bg-rose-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50 shrink-0"
                :disabled="lossSoundBusy || !lossSoundFile"
                @click="uploadLossSound"
              >
                {{ lossSoundBusy ? 'جاري الرفع...' : (lossSoundUrl ? 'استبدال المقطع' : 'رفع المقطع') }}
              </button>
            </div>
            <p v-if="lossSoundFile" class="text-xs text-rose-800">الملف المختار: {{ lossSoundFile.name }}</p>
            <p v-if="lossSoundError" class="text-sm font-semibold text-red-700">{{ lossSoundError }}</p>
          </div>

          <hr />

          <div class="flex items-center justify-between gap-3">
            <div>
              <h3 class="text-lg font-semibold text-gray-900">جوائز النقاط ورسائل الفوز</h3>
              <p class="text-sm text-gray-500">
                لكل منتج رسائل فوز خاصة. تقدر تعدّل النص الافتراضي. استخدم
                <code class="rounded bg-gray-100 px-1">{score}</code>
                و
                <code class="rounded bg-gray-100 px-1">{prize}</code>
                لو حابب القيم تتظبط تلقائي.
              </p>
            </div>
            <button type="button" class="rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white" @click="addReward">
              إضافة جائزة
            </button>
          </div>

          <div v-if="!form.rewards.length" class="rounded-xl border border-dashed py-8 text-center text-gray-500">
            أضف جائزة واحدة على الأقل.
          </div>

          <div
            v-for="(reward, index) in form.rewards"
            :key="index"
            class="space-y-4 rounded-xl border bg-gray-50 p-4"
          >
            <div class="grid grid-cols-1 items-end gap-3 sm:grid-cols-12">
              <div class="sm:col-span-3">
                <label class="mb-1 block text-xs font-medium text-gray-600">النقاط المطلوبة</label>
                <input v-model.number="reward.points_required" type="number" min="1" required class="w-full rounded-lg border px-3 py-2" />
              </div>
              <div class="sm:col-span-5">
                <label class="mb-1 block text-xs font-medium text-gray-600">اسم الجائزة</label>
                <input
                  v-model="reward.prize_name"
                  type="text"
                  required
                  class="w-full rounded-lg border px-3 py-2"
                  placeholder="مانجا / وافل..."
                  @change="syncWinMessageFromPrize(reward)"
                />
              </div>
              <div class="sm:col-span-2">
                <label class="mb-1 block text-xs font-medium text-gray-600">إيموجي</label>
                <input v-model="reward.prize_emoji" type="text" maxlength="8" class="w-full rounded-lg border px-3 py-2" placeholder="🥭" />
              </div>
              <div class="sm:col-span-2">
                <button type="button" class="w-full rounded-lg bg-red-50 px-3 py-2 text-sm font-semibold text-red-700" @click="removeReward(index)">
                  حذف
                </button>
              </div>
            </div>

            <div class="grid grid-cols-1 gap-3 rounded-xl border border-emerald-100 bg-white p-3 md:grid-cols-2">
              <div class="md:col-span-2 flex items-center justify-between gap-2">
                <div class="text-sm font-semibold text-emerald-800">رسائل الفوز لهذا المنتج</div>
                <button
                  type="button"
                  class="text-xs font-semibold text-emerald-700 underline"
                  @click="resetRewardMessages(reward)"
                >
                  رجّع الافتراضي
                </button>
              </div>
              <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">عنوان البوب أب أثناء اللعب</label>
                <input v-model="reward.win_title" type="text" class="w-full rounded-lg border px-3 py-2 text-sm" />
              </div>
              <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">عنوان شاشة النهاية</label>
                <input v-model="reward.over_title" type="text" class="w-full rounded-lg border px-3 py-2 text-sm" />
              </div>
              <div class="md:col-span-2">
                <label class="mb-1 block text-xs font-medium text-gray-600">نص الفوز الرئيسي</label>
                <input v-model="reward.win_message" type="text" class="w-full rounded-lg border px-3 py-2 text-sm" />
              </div>
              <div class="md:col-span-2">
                <label class="mb-1 block text-xs font-medium text-gray-600">نص التشجيع (أثناء اللعب)</label>
                <input v-model="reward.win_subtitle" type="text" class="w-full rounded-lg border px-3 py-2 text-sm" />
              </div>
              <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">عنوان تعليمات الاستلام</label>
                <input v-model="reward.claim_title" type="text" class="w-full rounded-lg border px-3 py-2 text-sm" />
              </div>
              <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">نص الاسكرين شوت / الاستلام</label>
                <textarea v-model="reward.claim_message" rows="2" class="w-full rounded-lg border px-3 py-2 text-sm" />
              </div>
            </div>
          </div>

          <div class="flex gap-3 border-t pt-4">
            <button
              type="submit"
              :disabled="submitting"
              class="rounded-lg bg-green-600 px-6 py-2.5 font-semibold text-white hover:bg-green-700 disabled:opacity-50"
            >
              {{ submitting ? 'جاري الحفظ...' : 'حفظ الإعدادات' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  game: { type: Object, required: true },
});

const page = usePage();
const flash = computed(() => page.props.flash || {});
const submitting = ref(false);
const musicInput = ref(null);
const musicFile = ref(null);
const musicBusy = ref(false);
const musicError = ref('');
const musicUrl = ref(props.game.music_url || null);
watch(
  () => props.game.music_url,
  (url) => {
    musicUrl.value = url || null;
  }
);

const lossSoundInput = ref(null);
const lossSoundFile = ref(null);
const lossSoundBusy = ref(false);
const lossSoundError = ref('');
const lossSoundUrl = ref(props.game.loss_sound_url || null);
watch(
  () => props.game.loss_sound_url,
  (url) => {
    lossSoundUrl.value = url || null;
  }
);
const defaults = props.game.message_defaults || {
  win_title: 'مبروك من عم حسني!',
  win_message: 'كسبت اسم الجائزة',
  win_subtitle: 'وصلت {score} نقطة — كمّل عشان تكسب أكبر!',
  claim_title: 'عشان تستلم الجايزة',
  claim_message: 'خد الصورة اسكرين شوت وابعتها لعم حسني في كومنتات البوست',
  over_title: 'مبروك! كسبت 🎉',
};

function messagesFor(prizeName) {
  const name = (prizeName || '').trim() || 'الجائزة';
  return {
    win_title: defaults.win_title,
    win_message: `كسبت ${name}`,
    win_subtitle: defaults.win_subtitle,
    claim_title: defaults.claim_title,
    claim_message: defaults.claim_message,
    over_title: defaults.over_title,
  };
}

function mapReward(r) {
  const msgs = messagesFor(r.prize_name);
  return {
    points_required: r.points_required,
    prize_name: r.prize_name,
    prize_emoji: r.prize_emoji || '',
    win_title: r.win_title || msgs.win_title,
    win_message: r.win_message || msgs.win_message,
    win_subtitle: r.win_subtitle || msgs.win_subtitle,
    claim_title: r.claim_title || msgs.claim_title,
    claim_message: r.claim_message || msgs.claim_message,
    over_title: r.over_title || msgs.over_title,
  };
}

const form = reactive({
  title: props.game.title,
  subtitle: props.game.subtitle || '',
  rules_intro: props.game.rules_intro || '',
  is_active: !!props.game.is_active,
  starts_at: props.game.starts_at || '',
  ends_at: props.game.ends_at || '',
  public_url: props.game.public_url,
  rewards: (props.game.rewards || []).map(mapReward),
});

if (!form.rewards.length) {
  form.rewards.push(
    mapReward({ points_required: 400, prize_name: 'مانجا', prize_emoji: '🥭' }),
    mapReward({ points_required: 500, prize_name: 'وافل', prize_emoji: '🧇' }),
  );
}

function addReward() {
  const last = form.rewards[form.rewards.length - 1];
  const prizeName = '';
  form.rewards.push({
    points_required: (last?.points_required || 300) + 100,
    prize_name: prizeName,
    prize_emoji: '🥤',
    ...messagesFor(prizeName),
  });
}

function removeReward(index) {
  form.rewards.splice(index, 1);
}

function resetRewardMessages(reward) {
  Object.assign(reward, messagesFor(reward.prize_name));
}

function syncWinMessageFromPrize(reward) {
  const prev = (reward._lastPrizeName || '').trim() || 'الجائزة';
  const next = (reward.prize_name || '').trim() || 'الجائزة';
  if (!reward.win_message || reward.win_message === `كسبت ${prev}`) {
    reward.win_message = `كسبت ${next}`;
  }
  reward._lastPrizeName = reward.prize_name;
}

function copyLink() {
  navigator.clipboard?.writeText(form.public_url);
  alert('تم نسخ اللينك');
}

function onMusicPicked(event) {
  musicError.value = '';
  musicFile.value = event?.target?.files?.[0] || null;
}

function uploadMusic() {
  if (!musicFile.value) {
    musicError.value = 'اختَر ملف صوتي أولاً.';
    return;
  }
  musicBusy.value = true;
  musicError.value = '';
  router.post(route('admin.promo-game.music.upload'), {
    music: musicFile.value,
  }, {
    forceFormData: true,
    preserveScroll: true,
    onError: (errors) => {
      musicError.value = errors?.music || 'تعذر رفع الملف.';
    },
    onFinish: () => {
      musicBusy.value = false;
      musicFile.value = null;
      if (musicInput.value) musicInput.value.value = '';
      musicUrl.value = props.game.music_url || null;
    },
  });
}

function removeMusic() {
  if (!confirm('إزالة مقطع الصوت من اللعبة؟')) return;
  musicBusy.value = true;
  musicError.value = '';
  router.delete(route('admin.promo-game.music.destroy'), {
    preserveScroll: true,
    onFinish: () => {
      musicBusy.value = false;
      musicUrl.value = null;
      musicFile.value = null;
      if (musicInput.value) musicInput.value.value = '';
    },
  });
}

function onLossSoundPicked(event) {
  lossSoundError.value = '';
  lossSoundFile.value = event?.target?.files?.[0] || null;
}

function uploadLossSound() {
  if (!lossSoundFile.value) {
    lossSoundError.value = 'اختَر ملف صوت الخسارة أولاً.';
    return;
  }
  lossSoundBusy.value = true;
  lossSoundError.value = '';
  router.post(route('admin.promo-game.loss-sound.upload'), {
    loss_sound: lossSoundFile.value,
  }, {
    forceFormData: true,
    preserveScroll: true,
    onError: (errors) => {
      lossSoundError.value = errors?.loss_sound || 'تعذر رفع الملف.';
    },
    onFinish: () => {
      lossSoundBusy.value = false;
      lossSoundFile.value = null;
      if (lossSoundInput.value) lossSoundInput.value.value = '';
      lossSoundUrl.value = props.game.loss_sound_url || null;
    },
  });
}

function removeLossSound() {
  if (!confirm('إزالة صوت الخسارة من اللعبة؟')) return;
  lossSoundBusy.value = true;
  lossSoundError.value = '';
  router.delete(route('admin.promo-game.loss-sound.destroy'), {
    preserveScroll: true,
    onFinish: () => {
      lossSoundBusy.value = false;
      lossSoundUrl.value = null;
      lossSoundFile.value = null;
      if (lossSoundInput.value) lossSoundInput.value.value = '';
    },
  });
}

function submit() {
  if (!form.rewards.length) {
    alert('أضف جائزة واحدة على الأقل');
    return;
  }
  submitting.value = true;
  router.put(route('admin.promo-game.update'), {
    title: form.title,
    subtitle: form.subtitle,
    rules_intro: form.rules_intro,
    is_active: form.is_active,
    starts_at: form.starts_at || null,
    ends_at: form.ends_at || null,
    rewards: form.rewards.map(({ points_required, prize_name, prize_emoji, win_title, win_message, win_subtitle, claim_title, claim_message, over_title }) => ({
      points_required,
      prize_name,
      prize_emoji,
      win_title,
      win_message,
      win_subtitle,
      claim_title,
      claim_message,
      over_title,
    })),
  }, {
    preserveScroll: true,
    onFinish: () => { submitting.value = false; },
  });
}
</script>

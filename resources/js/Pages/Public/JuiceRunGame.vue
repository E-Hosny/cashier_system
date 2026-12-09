<template>
  <div class="game-shell" :class="{ 'is-playing': screen === 'play' }" dir="rtl">
    <Head :title="game?.title || 'تحدي أكواب عم حسني'" />
    <div class="ambient" />

    <header class="topbar">
      <img :src="logoSrc" alt="عم حسني" class="logo" />
      <div class="brand-text">
        <div class="brand-name">عم حسني</div>
        <div class="brand-tag">تحدي الأكواب</div>
      </div>
    </header>

    <!-- Unavailable -->
    <section v-if="unavailableReason" class="panel center-panel">
      <img :src="logoSrc" alt="عم حسني" class="logo-lg" />
      <h1>{{ game?.title || 'تحدي أكواب عم حسني' }}</h1>
      <p class="muted">{{ unavailableReason }}</p>
    </section>

    <!-- Intro / Rules -->
    <section v-else-if="screen === 'intro'" class="panel intro-panel">
      <img :src="logoSrc" alt="عم حسني" class="logo-lg pulse" />
      <h1>{{ game.title }}</h1>
      <p v-if="game.subtitle" class="subtitle">{{ game.subtitle }}</p>

      <div class="rules-box">
        <h2>قبل ما تبدأ</h2>
        <p class="rules-intro">{{ game.rules_intro || 'اجري واجمع الأكواب وتفادى العقبات!' }}</p>
        <ul class="reward-list">
          <li v-for="reward in game.rewards" :key="reward.id">
            <span class="emoji">{{ reward.prize_emoji || '🎁' }}</span>
            <span>
              لو جمعت <strong>{{ reward.points_required }}</strong> نقطة تكسب
              <strong class="prize">{{ reward.prize_name }}</strong>
            </span>
          </li>
        </ul>
        <div class="howto">
          <span>🕹️ ضغطة واحدة = قفزة عادية</span>
          <span>🚀 ضغطتين ورا بعض = قفزة عالية</span>
          <span>🥤 اجمع الأكواب — الكوب الذهبي = نقاط أكثر</span>
          <span>🚧 ابعد عن الصناديق والعقبات</span>
        </div>
      </div>

      <button type="button" class="btn-play" @click="startGame">يلا نلعب 🏃</button>
    </section>

    <!-- Playing -->
    <section v-else class="play-wrap">
      <div ref="stageRef" class="stage" @pointerdown.prevent="jump">
        <canvas ref="canvasRef" />
        <div v-if="countdown !== null" class="countdown">{{ countdown }}</div>
      </div>
      <div class="play-controls">
        <button type="button" class="btn-jump" @pointerdown.prevent="jump">
          <span class="btn-jump-title">اقفز</span>
          <span class="btn-jump-sub">ضغطة = قفزة · ضغطتين = قفزة عالية</span>
        </button>
        <p class="hint">ضغطة واحدة قفزة عادية · ضغطتين ورا بعض قفزة عالية</p>
      </div>
    </section>

    <!-- Reward toast / modal -->
    <div v-if="rewardPopup" class="modal-backdrop" @click="continueAfterReward">
      <div class="modal celebrate" @click.stop>
        <div class="confetti" aria-hidden="true">✨🎉✨</div>
        <img :src="logoSrc" alt="" class="logo-md" />
        <h2>{{ fillMessage(rewardPopup.win_title, rewardPopup, lastRewardScore) }}</h2>
        <p class="big-prize">
          <span class="emoji-lg">{{ rewardPopup.prize_emoji || '🎁' }}</span>
          {{ fillMessage(rewardPopup.win_message, rewardPopup, lastRewardScore) }}
        </p>
        <p class="muted">{{ fillMessage(rewardPopup.win_subtitle, rewardPopup, lastRewardScore) }}</p>
        <button type="button" class="btn-play small" @click="continueAfterReward">كمّل اللعب</button>
      </div>
    </div>

    <!-- Game over -->
    <div v-if="overStats" class="modal-backdrop">
      <div class="modal" :class="{ 'modal-win': !!overStats.highestReward }">
        <img :src="logoSrc" alt="" class="logo-md" />
        <h2>
          {{
            overStats.highestReward
              ? fillMessage(overStats.highestReward.over_title, overStats.highestReward, overStats.score)
              : 'انتهت الجولة'
          }}
        </h2>
        <p class="score-line">نقاطك: <strong>{{ overStats.score }}</strong></p>
        <div v-if="overStats.highestReward" class="won-box">
          <div class="emoji-lg">{{ overStats.highestReward.prize_emoji || '🎁' }}</div>
          <div>
            أعلى جائزة وصلت لها
            <div class="prize">{{ overStats.highestReward.prize_name }}</div>
          </div>
        </div>
        <p v-else class="muted">قربت! حاول تاني وتعدّي أول مستوى جوائز.</p>

        <div v-if="overStats.highestReward" class="shot-box">
          <p class="shot-title">
            {{ fillMessage(overStats.highestReward.claim_title, overStats.highestReward, overStats.score) }}
          </p>
          <p class="shot-text">
            {{ fillMessage(overStats.highestReward.claim_message, overStats.highestReward, overStats.score) }}
          </p>
        </div>

        <div class="verify-box">
          <div class="verify-row">
            <span>الوقت</span>
            <strong>{{ runMeta?.played_at_ar || '...' }}</strong>
          </div>
          <div class="verify-row">
            <span>كود الجلسة</span>
            <strong class="mono">{{ sessionCode }}</strong>
          </div>
          <div class="verify-row">
            <span>كود التحقق</span>
            <strong class="mono">{{ runMeta?.verify_code || (savingScore ? '...' : '—') }}</strong>
          </div>
          <p v-if="scoreError" class="verify-error">{{ scoreError }}</p>
        </div>

        <div class="actions">
          <button type="button" class="btn-play" @click="restart">العب تاني</button>
          <button type="button" class="btn-ghost" @click="backToRules">القوانين</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { createJuiceRunGame } from '@/games/juiceRunEngine';

const props = defineProps({
  game: { type: Object, default: null },
  unavailableReason: { type: String, default: null },
});

const logoSrc = computed(() => props.game?.logo_url || '/images/am-hosny-logo.png');
const screen = ref(props.unavailableReason ? 'unavailable' : 'intro');
const canvasRef = ref(null);
const stageRef = ref(null);
const rewardPopup = ref(null);
const lastRewardScore = ref(0);
const overStats = ref(null);
const countdown = ref(null);
const sessionCode = ref(makeSessionCode());
const deviceId = ref(ensureDeviceId());
const runMeta = ref(null);
const savingScore = ref(false);
const scoreError = ref(null);
let engine = null;
let countdownTimer = null;

function makeSessionCode() {
  const part = () => Math.random().toString(36).slice(2, 6).toUpperCase();
  return `${part()}${part()}`.slice(0, 10);
}

function ensureDeviceId() {
  const key = 'juice-run-device-id';
  try {
    let id = localStorage.getItem(key);
    if (!id || id.length < 8) {
      id = `d_${Date.now().toString(36)}_${Math.random().toString(36).slice(2, 12)}`;
      localStorage.setItem(key, id);
    }
    return id.slice(0, 64);
  } catch {
    return `d_${Date.now().toString(36)}_${Math.random().toString(36).slice(2, 12)}`.slice(0, 64);
  }
}

function fillMessage(template, reward, score) {
  if (!template) return '';
  return String(template)
    .replaceAll('{score}', String(score ?? ''))
    .replaceAll('{prize}', reward?.prize_name || '')
    .replaceAll('{prize_name}', reward?.prize_name || '');
}

function ensureSessionCode() {
  if (!sessionCode.value) {
    sessionCode.value = makeSessionCode();
  }
  return sessionCode.value;
}

async function submitRun(stats) {
  runMeta.value = null;
  scoreError.value = null;
  savingScore.value = true;
  const code = ensureSessionCode();
  const device = deviceId.value || ensureDeviceId();
  deviceId.value = device;
  try {
    const slug = props.game?.slug || 'juice-run';
    const { data } = await window.axios.post(`/play/${slug}/score`, {
      score: stats.score,
      session_code: code,
      device_id: device,
    });
    if (data?.ok && data.run) {
      runMeta.value = data.run;
    } else {
      scoreError.value = 'تعذر حفظ النتيجة، حاول مرة أخرى.';
    }
  } catch (e) {
    scoreError.value = 'تعذر حفظ النتيجة، حاول مرة أخرى.';
  } finally {
    savingScore.value = false;
  }
}

function clearCountdown() {
  if (countdownTimer) {
    clearInterval(countdownTimer);
    countdownTimer = null;
  }
  countdown.value = null;
}

let bgMusic = null;

function stopBackgroundMusic() {
  if (!bgMusic) return;
  try {
    bgMusic.pause();
    bgMusic.currentTime = 0;
  } catch (_) {
    // ignore
  }
  bgMusic = null;
}

function pauseBackgroundMusic() {
  try {
    bgMusic?.pause();
  } catch (_) {
    // ignore
  }
}

function resumeBackgroundMusic() {
  if (!bgMusic) return;
  bgMusic.play().catch(() => {});
}

function startBackgroundMusic() {
  stopBackgroundMusic();
  const url = props.game?.music_url;
  if (!url) return;
  const audio = new Audio(url);
  audio.loop = true;
  audio.preload = 'auto';
  audio.volume = 0.7;
  bgMusic = audio;
  audio.play().catch(() => {});
}

function startGame() {
  overStats.value = null;
  rewardPopup.value = null;
  runMeta.value = null;
  scoreError.value = null;
  sessionCode.value = makeSessionCode();
  screen.value = 'play';
  clearCountdown();
  stopBackgroundMusic();
  // Double rAF so flex layout has real stage height before canvas resize.
  requestAnimationFrame(() => {
    requestAnimationFrame(() => {
      if (!canvasRef.value) return;
      engine?.destroy();
      engine = createJuiceRunGame(canvasRef.value, {
        rewards: props.game?.rewards || [],
        onReward: (reward, score) => {
          lastRewardScore.value = score;
          rewardPopup.value = reward;
          engine?.pause();
          pauseBackgroundMusic();
        },
        onGameOver: (stats) => {
          stopBackgroundMusic();
          overStats.value = stats;
          submitRun(stats);
        },
      });
      engine.prepare();
      engine.resize?.();
      let n = 3;
      countdown.value = n;
      countdownTimer = setInterval(() => {
        n -= 1;
        if (n <= 0) {
          clearCountdown();
          countdown.value = 'انطلق!';
          setTimeout(() => {
            countdown.value = null;
            engine?.start();
            startBackgroundMusic();
          }, 350);
          return;
        }
        countdown.value = n;
      }, 700);
    });
  });
}

function jump() {
  if (rewardPopup.value) return;
  engine?.jump();
}

function continueAfterReward() {
  rewardPopup.value = null;
  engine?.resume();
  resumeBackgroundMusic();
}

function restart() {
  overStats.value = null;
  rewardPopup.value = null;
  runMeta.value = null;
  scoreError.value = null;
  stopBackgroundMusic();
  startGame();
}

function backToRules() {
  overStats.value = null;
  rewardPopup.value = null;
  runMeta.value = null;
  scoreError.value = null;
  clearCountdown();
  stopBackgroundMusic();
  engine?.stop();
  screen.value = 'intro';
}

function onKey(e) {
  if (e.code === 'Space' || e.code === 'ArrowUp') {
    e.preventDefault();
    jump();
  }
}

onMounted(() => {
  window.addEventListener('keydown', onKey);
});

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKey);
  clearCountdown();
  stopBackgroundMusic();
  engine?.destroy();
});
</script>

<style scoped>
@import url('https://fonts.googleapis.com/css2?family=Cairo:wght@500;700;900&display=swap');

.game-shell {
  --yellow: #f5d547;
  --green: #1f8a3d;
  --green-dark: #0f5c26;
  --green-mid: #168a3a;
  --black: #070a08;
  --cream: #fff8e7;
  min-height: 100vh;
  min-height: 100dvh;
  background:
    radial-gradient(900px 480px at 90% -5%, #f5d54755, transparent 55%),
    radial-gradient(700px 420px at 5% 100%, #0a3d1c, transparent 50%),
    linear-gradient(165deg, #249447 0%, #1a7a38 38%, #0f5c26 100%);
  color: var(--cream);
  font-family: Cairo, Tahoma, sans-serif;
  overflow-x: hidden;
  position: relative;
}

.ambient {
  pointer-events: none;
  position: fixed;
  inset: 0;
  background-image:
    radial-gradient(circle at 18% 22%, #fff8e722 0 2px, transparent 3px),
    radial-gradient(circle at 72% 48%, #f5d54733 0 2px, transparent 3px),
    radial-gradient(circle at 40% 80%, #ffffff18 0 1.5px, transparent 2px);
  background-size: 42px 42px, 56px 56px, 28px 28px;
  opacity: 0.7;
}

.topbar {
  position: relative;
  z-index: 2;
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 14px 18px;
}

.logo {
  width: 56px;
  height: 56px;
  object-fit: contain;
  border-radius: 14px;
  background: #000;
  box-shadow: 0 0 0 2px var(--yellow);
}

.logo-md {
  width: 72px;
  height: 72px;
  object-fit: contain;
  margin: 0 auto 8px;
  display: block;
}

.logo-lg {
  width: 120px;
  height: 120px;
  object-fit: contain;
  margin: 0 auto 12px;
  display: block;
  filter: drop-shadow(0 8px 24px #f5d54755);
}

.pulse {
  animation: pulse 2s ease-in-out infinite;
}

@keyframes pulse {
  0%, 100% { transform: scale(1); }
  50% { transform: scale(1.05); }
}

.brand-name {
  font-weight: 900;
  font-size: 1.2rem;
  color: var(--yellow);
}

.brand-tag {
  font-size: 0.8rem;
  color: #e7f8ea;
}

.panel {
  position: relative;
  z-index: 2;
  max-width: 560px;
  margin: 8px auto 40px;
  padding: 20px;
}

.center-panel {
  text-align: center;
  margin-top: 10vh;
}

.intro-panel {
  text-align: center;
}

h1 {
  font-size: clamp(1.6rem, 4vw, 2.2rem);
  font-weight: 900;
  color: var(--yellow);
  margin: 0 0 8px;
}

.subtitle {
  color: #d5e6da;
  margin-bottom: 18px;
}

.rules-box {
  text-align: right;
  background: linear-gradient(180deg, rgba(7, 20, 12, 0.55), rgba(7, 20, 12, 0.72));
  border: 2px solid #f5d54799;
  border-radius: 22px;
  padding: 18px;
  box-shadow: 0 16px 40px rgba(0, 0, 0, 0.28), inset 0 0 0 1px rgba(255, 255, 255, 0.06);
}

.rules-box h2 {
  margin: 0 0 8px;
  color: var(--yellow);
  font-size: 1.1rem;
}

.rules-intro {
  white-space: pre-line;
  color: #e8f5ec;
  line-height: 1.7;
  margin-bottom: 14px;
}

.reward-list {
  list-style: none;
  padding: 0;
  margin: 0 0 14px;
  display: grid;
  gap: 10px;
}

.reward-list li {
  display: flex;
  gap: 10px;
  align-items: center;
  background: rgba(0, 0, 0, 0.35);
  border-radius: 14px;
  padding: 10px 12px;
  border: 1px solid #f5d54733;
}

.emoji {
  font-size: 1.4rem;
}

.prize {
  color: var(--yellow);
}

.howto {
  display: grid;
  gap: 6px;
  color: #d8f0de;
  font-size: 0.9rem;
}

.btn-play {
  margin-top: 18px;
  border: 0;
  border-radius: 999px;
  padding: 14px 34px;
  font-size: 1.15rem;
  font-weight: 900;
  font-family: inherit;
  color: #111;
  background: linear-gradient(135deg, var(--yellow), #ffe98a 45%, var(--yellow));
  box-shadow: 0 10px 30px #f5d54755, 0 0 0 3px #1f8a3d;
  cursor: pointer;
  transition: transform 0.15s ease;
}

.btn-play:active {
  transform: scale(0.97);
}

.btn-play.small {
  padding: 10px 22px;
  font-size: 1rem;
}

.btn-ghost {
  border: 1px solid #ffffff44;
  background: transparent;
  color: #fff;
  border-radius: 999px;
  padding: 12px 22px;
  font-family: inherit;
  font-weight: 700;
  cursor: pointer;
}

.play-wrap {
  position: relative;
  z-index: 2;
  max-width: 980px;
  margin: 0 auto;
  padding: 0 12px 28px;
}

.stage {
  width: 100%;
  border-radius: 22px;
  overflow: hidden;
  border: 2px solid var(--yellow);
  box-shadow: 0 0 0 4px #1f8a3d66, 0 20px 50px #000000aa;
  background: #000;
  min-height: 360px;
  position: relative;
}

.stage canvas {
  display: block;
  width: 100%;
  height: 100%;
  touch-action: none;
}

.play-controls {
  margin-top: 12px;
}

.btn-jump {
  display: none;
  width: 100%;
  border: 0;
  border-radius: 18px;
  padding: 14px 16px;
  font-family: inherit;
  background: linear-gradient(180deg, #2aa34a, var(--green-dark));
  color: var(--yellow);
  box-shadow: 0 8px 24px #1f8a3d66, inset 0 1px 0 #ffffff33;
  -webkit-tap-highlight-color: transparent;
  touch-action: manipulation;
  user-select: none;
  line-height: 1.25;
}

.btn-jump-title {
  display: block;
  font-size: 1.35rem;
  font-weight: 900;
}

.btn-jump-sub {
  display: block;
  margin-top: 4px;
  font-size: 0.78rem;
  font-weight: 700;
  color: #fff8e7;
  opacity: 0.95;
}

.btn-jump:active {
  transform: scale(0.98);
}

.hint {
  text-align: center;
  color: #e6f7ea;
  font-size: 0.85rem;
  margin: 10px 0 0;
  text-shadow: 0 1px 2px rgba(0, 0, 0, 0.35);
}

@media (max-width: 768px) {
  .game-shell.is-playing {
    height: 100vh;
    height: 100dvh;
    min-height: 100dvh;
    display: flex;
    flex-direction: column;
    overflow: hidden;
  }

  .game-shell.is-playing .topbar {
    flex-shrink: 0;
    padding: 8px 12px;
    gap: 8px;
  }

  .game-shell.is-playing .logo {
    width: 40px;
    height: 40px;
    border-radius: 10px;
  }

  .game-shell.is-playing .brand-name {
    font-size: 1rem;
  }

  .game-shell.is-playing .brand-tag {
    font-size: 0.72rem;
  }

  .play-wrap {
    flex: 1;
    display: flex;
    flex-direction: column;
    min-height: 0;
    max-width: none;
    width: 100%;
    margin: 0;
    padding: 0 8px calc(10px + env(safe-area-inset-bottom, 0px));
  }

  .stage {
    flex: 1 1 auto;
    min-height: 0;
    height: auto;
    border-radius: 16px;
    box-shadow: 0 0 0 3px #1f8a3d66, 0 12px 28px #00000088;
  }

  .play-controls {
    flex-shrink: 0;
    margin-top: 10px;
  }

  .btn-jump {
    display: block;
    padding: 14px 16px;
    min-height: 68px;
    border-radius: 18px;
  }

  .btn-jump-title {
    font-size: 1.4rem;
  }

  .btn-jump-sub {
    font-size: 0.74rem;
  }

  .hint {
    margin-top: 6px;
    font-size: 0.72rem;
    opacity: 0.9;
  }
}

.modal-backdrop {
  position: fixed;
  inset: 0;
  z-index: 50;
  background: rgba(0, 0, 0, 0.72);
  display: grid;
  place-items: center;
  padding: 16px;
  backdrop-filter: blur(4px);
}

.modal {
  width: min(420px, 100%);
  background: linear-gradient(180deg, #1a6b32, #0f4a22 55%, #0a3018);
  border: 2px solid var(--yellow);
  border-radius: 24px;
  padding: 22px;
  text-align: center;
  box-shadow: 0 20px 60px #000;
  max-height: min(92vh, 720px);
  overflow-y: auto;
}

.modal-win {
  background: linear-gradient(180deg, #1f8a3d, #146b2e 50%, #0d4a20);
}

.modal h2 {
  color: var(--yellow);
  margin: 0 0 8px;
}

.celebrate {
  animation: pop 0.35s ease;
}

@keyframes pop {
  from { transform: scale(0.85); opacity: 0; }
  to { transform: scale(1); opacity: 1; }
}

.confetti {
  font-size: 1.4rem;
  letter-spacing: 8px;
  margin-bottom: 4px;
}

.big-prize {
  font-size: 1.35rem;
  font-weight: 900;
  color: #fff;
  margin: 10px 0;
}

.emoji-lg {
  font-size: 2rem;
  display: inline-block;
}

.score-line {
  font-size: 1.2rem;
}

.won-box {
  display: flex;
  gap: 12px;
  align-items: center;
  justify-content: center;
  background: rgba(245, 213, 71, 0.18);
  border-radius: 16px;
  padding: 12px;
  margin: 14px 0;
  border: 1px solid #f5d54766;
}

.shot-box {
  margin: 12px 0;
  padding: 12px 14px;
  border-radius: 16px;
  background: #f5d547;
  color: #111;
  text-align: center;
}

.shot-title {
  margin: 0 0 4px;
  font-weight: 900;
  font-size: 0.95rem;
}

.shot-text {
  margin: 0;
  font-weight: 800;
  font-size: 1.02rem;
  line-height: 1.55;
}

.verify-box {
  margin-top: 10px;
  padding: 12px;
  border-radius: 14px;
  background: rgba(0, 0, 0, 0.35);
  border: 1px dashed #f5d54799;
  text-align: right;
}

.verify-row {
  display: flex;
  justify-content: space-between;
  gap: 10px;
  align-items: center;
  padding: 4px 0;
  font-size: 0.9rem;
  color: #e8f5ec;
}

.verify-row strong {
  color: var(--yellow);
  word-break: break-all;
}

.mono {
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  letter-spacing: 0.04em;
}

.verify-error {
  margin: 8px 0 0;
  color: #ffb4b4;
  font-size: 0.82rem;
  text-align: center;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  justify-content: center;
  margin-top: 12px;
}

.muted {
  color: #dff3e4;
}

.countdown {
  position: absolute;
  inset: 0;
  display: grid;
  place-items: center;
  font-size: clamp(4rem, 18vw, 7rem);
  font-weight: 900;
  color: var(--yellow);
  text-shadow: 0 8px 30px rgba(0, 0, 0, 0.45);
  pointer-events: none;
  z-index: 5;
  animation: countPop 0.45s ease;
}

@keyframes countPop {
  from { transform: scale(0.6); opacity: 0; }
  to { transform: scale(1); opacity: 1; }
}
</style>

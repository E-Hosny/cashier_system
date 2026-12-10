/**
 * عم حسني Juice Run — polished endless runner.
 * Brand: green / yellow / black.
 */

const BRAND = {
  yellow: '#F5D547',
  green: '#1F8A3D',
  greenDark: '#0F5C26',
  greenDeep: '#08361A',
  cream: '#FFF8E7',
  danger: '#FF5A5A',
  skyTop: '#146333',
  skyBottom: '#0B3D20',
};

function clamp(n, min, max) {
  return Math.max(min, Math.min(max, n));
}

function rand(min, max) {
  return min + Math.random() * (max - min);
}

function beep(ctx, freq, duration = 0.08, type = 'square', gain = 0.045) {
  if (!ctx) return;
  const t = ctx.currentTime;
  const osc = ctx.createOscillator();
  const g = ctx.createGain();
  osc.type = type;
  osc.frequency.value = freq;
  g.gain.setValueAtTime(gain, t);
  g.gain.exponentialRampToValueAtTime(0.0001, t + duration);
  osc.connect(g);
  g.connect(ctx.destination);
  osc.start(t);
  osc.stop(t + duration);
}

export function createJuiceRunGame(canvas, options = {}) {
  const rewards = [...(options.rewards || [])].sort((a, b) => a.points_required - b.points_required);
  const onReward = options.onReward || (() => {});
  const onGameOver = options.onGameOver || (() => {});
  const onScore = options.onScore || (() => {});
  let lossSoundUrl = options.lossSoundUrl || null;

  const ctx2d = canvas.getContext('2d');
  let audioCtx = null;
  let musicEl = null;
  let musicSource = null;
  let musicGain = null;
  let lossSoundEl = null;
  let raf = 0;
  let running = false;
  let lastTs = 0;

  const state = {
    w: 800,
    h: 450,
    groundY: 0,
    score: 0,
    distance: 0,
    speed: 300,
    combo: 0,
    comboTimer: 0,
    alive: true,
    time: 0,
    shake: 0,
    flash: 0,
    hitFlash: 0,
    magnetTimer: 0,
    unlockedRewardIds: new Set(),
    highestReward: null,
    player: null,
    entities: [],
    particles: [],
    floatTexts: [],
    clouds: [],
    stalls: [],
    palms: [],
    spawnTimer: 0,
    cupTimer: 0,
    powerTimer: 0,
    bgOffset: 0,
    midOffset: 0,
  };

  function ensureAudio() {
    if (!audioCtx) {
      const AC = window.AudioContext || window.webkitAudioContext;
      if (AC) audioCtx = new AC();
    }
    if (audioCtx?.state === 'suspended') audioCtx.resume();
  }

  function sfxGainBoost() {
    // لو فيه موسيقى خلفية، زوّد مؤثرات اللعبة شوية عشان متتغطيش
    return musicEl && !musicEl.paused ? 1.55 : 1;
  }

  function playBeep(freq, duration = 0.08, type = 'square', gain = 0.045) {
    ensureAudio();
    beep(audioCtx, freq, duration, type, gain * sfxGainBoost());
  }

  /** نغمة ممتدة لجرس الخسارة — تفضل شغّالة حتى بعد فتح المودال */
  function playSustainedTone(freq, duration, type = 'sawtooth', gain = 0.1) {
    ensureAudio();
    if (!audioCtx) return;
    const t = audioCtx.currentTime;
    const osc = audioCtx.createOscillator();
    const g = audioCtx.createGain();
    const vol = Math.max(0.001, gain * sfxGainBoost());
    osc.type = type;
    osc.frequency.setValueAtTime(freq, t);
    osc.frequency.exponentialRampToValueAtTime(Math.max(35, freq * 0.52), t + duration);
    g.gain.setValueAtTime(vol, t);
    g.gain.setValueAtTime(vol * 0.9, t + duration * 0.25);
    g.gain.exponentialRampToValueAtTime(0.0001, t + duration);
    osc.connect(g);
    g.connect(audioCtx.destination);
    osc.start(t);
    osc.stop(t + duration + 0.08);
  }

  function stopMusic() {
    if (musicEl) {
      try {
        musicEl.pause();
        musicEl.removeAttribute('src');
        musicEl.load();
      } catch (_) {
        // ignore
      }
    }
    musicEl = null;
    musicSource = null;
    musicGain = null;
  }

  function pauseMusic() {
    try {
      musicEl?.pause();
    } catch (_) {
      // ignore
    }
  }

  function resumeMusic() {
    if (!musicEl) return;
    ensureAudio();
    musicEl.play().catch(() => {});
  }

  function startMusic(url) {
    stopMusic();
    if (!url) return;
    ensureAudio();
    if (!audioCtx) return;

    const el = new Audio(url);
    el.loop = true;
    el.preload = 'auto';
    el.crossOrigin = 'anonymous';

    try {
      // نفس AudioContext بتاع مؤثرات الأكواب/القفز عشان الاتنين يشتغلوا مع بعض
      musicSource = audioCtx.createMediaElementSource(el);
      musicGain = audioCtx.createGain();
      musicGain.gain.value = 0.26;
      musicSource.connect(musicGain);
      musicGain.connect(audioCtx.destination);
      el.volume = 1;
    } catch (_) {
      // بعض المتصفحات تمنع MediaElementSource؛ نكمّل بصوت أهدى مباشرة
      el.volume = 0.26;
    }

    musicEl = el;
    el.play().catch(() => {});
  }

  function setLossSound(url) {
    lossSoundUrl = url || null;
  }

  function stopLossSound() {
    if (lossSoundEl) {
      try {
        lossSoundEl.pause();
        lossSoundEl.removeAttribute('src');
        lossSoundEl.load();
      } catch (_) {
        // ignore
      }
    }
    lossSoundEl = null;
  }

  /** صوت مرفوع من الإدارة — يشتغل عند الاصطدام فقط */
  function playCustomLossSound() {
    if (!lossSoundUrl) return false;
    ensureAudio();
    stopLossSound();
    try {
      const el = new Audio(lossSoundUrl);
      el.preload = 'auto';
      el.crossOrigin = 'anonymous';
      el.loop = false;
      if (audioCtx) {
        try {
          const src = audioCtx.createMediaElementSource(el);
          const gain = audioCtx.createGain();
          gain.gain.value = 0.95;
          src.connect(gain);
          gain.connect(audioCtx.destination);
          el.volume = 1;
        } catch (_) {
          el.volume = 0.95;
        }
      } else {
        el.volume = 0.95;
      }
      lossSoundEl = el;
      el.play().catch(() => {});
      return true;
    } catch (_) {
      return false;
    }
  }

  function resize() {
    const parent = canvas.parentElement;
    const cssW = Math.max(1, parent?.clientWidth || window.innerWidth);
    // Prefer the stage box height (mobile full-screen layout), else fall back.
    const parentH = parent?.clientHeight || 0;
    const isMobile = window.matchMedia('(max-width: 768px)').matches;
    let cssH;
    if (parentH > 120) {
      cssH = parentH;
    } else if (isMobile) {
      cssH = Math.max(280, Math.floor(window.innerHeight * 0.62));
    } else {
      cssH = Math.min(window.innerHeight * 0.72, Math.max(380, 500));
    }
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    canvas.style.width = `${cssW}px`;
    canvas.style.height = `${cssH}px`;
    canvas.width = Math.floor(cssW * dpr);
    canvas.height = Math.floor(cssH * dpr);
    ctx2d.setTransform(dpr, 0, 0, dpr, 0, 0);
    // الصفحة RTL؛ لو الـ canvas ورث الاتجاه النص بيترسم شمال النقطة ويطلع بره الصندوق
    ctx2d.direction = 'ltr';
    ctx2d.textAlign = 'left';
    ctx2d.textBaseline = 'alphabetic';
    state.w = cssW;
    state.h = cssH;
    state.groundY = cssH * 0.78;
    if (state.player) state.player.y = Math.min(state.player.y, state.groundY);
  }

  function resetWorldDecor() {
    state.clouds = Array.from({ length: 6 }, () => ({
      x: rand(0, state.w),
      y: rand(24, state.h * 0.32),
      s: rand(0.7, 1.5),
      speed: rand(10, 26),
    }));
    state.palms = Array.from({ length: 4 }, (_, i) => ({
      x: state.w * (0.2 + i * 0.25) + rand(-40, 40),
      h: rand(70, 120),
    }));
    state.stalls = [
      { x: state.w * 0.55, w: 90 },
      { x: state.w * 1.35, w: 110 },
    ];
  }

  function reset() {
    state.score = 0;
    state.distance = 0;
    state.speed = 300;
    state.combo = 0;
    state.comboTimer = 0;
    state.alive = true;
    state.time = 0;
    state.shake = 0;
    state.flash = 0;
    state.hitFlash = 0;
    state.magnetTimer = 0;
    state.unlockedRewardIds = new Set();
    state.highestReward = null;
    state.entities = [];
    state.particles = [];
    state.floatTexts = [];
    state.spawnTimer = 1.4;
    state.cupTimer = 0.55;
    state.powerTimer = 6;
    state.bgOffset = 0;
    state.midOffset = 0;
    state.player = {
      x: state.w * 0.18,
      y: state.groundY,
      w: 48,
      h: 64,
      vy: 0,
      onGround: true,
      jumpsLeft: 2,
      anim: 0,
      squish: 1,
    };
    resetWorldDecor();
    onScore({ score: 0, combo: 0, highestReward: null });
  }

  function floatText(x, y, text, color = BRAND.yellow, opts = {}) {
    const life = opts.life ?? 0.85;
    state.floatTexts.push({
      x,
      y,
      text,
      color,
      life,
      max: life,
      vy: opts.vy ?? -50,
      size: opts.size ?? 16,
      bold: opts.bold !== false,
    });
  }

  function isMobileClient() {
    return window.matchMedia('(max-width: 768px)').matches
      || /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent || '');
  }

  function vibrateCrash() {
    try {
      if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
        navigator.vibrate([50, 40, 70, 40, 120, 30, 160]);
      }
    } catch (_) {
      // ignore
    }
  }

  function jump() {
    if (!running || !state.alive) return;
    const p = state.player;
    if (p.jumpsLeft <= 0) return;
    // ضغطة = قفزة عادية من الأرض، ضغطتين = قفزة عالية في الهواء
    const fromGround = p.onGround;
    p.vy = fromGround ? -580 : -760;
    p.onGround = false;
    p.jumpsLeft -= 1;
    p.squish = fromGround ? 1.16 : 1.24;
    playBeep(fromGround ? 440 : 620, 0.07, 'triangle', fromGround ? 0.05 : 0.06);
    burst(p.x, p.y, BRAND.yellow, fromGround ? 8 : 12);
    if (!fromGround) {
      floatText(p.x, p.y - 70, 'قفزة عالية!', BRAND.yellow);
    }
  }

  function burst(x, y, color, n = 10) {
    for (let i = 0; i < n; i++) {
      state.particles.push({
        x,
        y,
        vx: rand(-160, 160),
        vy: rand(-240, -30),
        life: rand(0.25, 0.75),
        max: 0.75,
        color,
        size: rand(2, 6),
      });
    }
  }

  function difficultyLevel() {
    // يفضل يزيد تدريجياً مع المسافة والنقاط بدون سقف مبكر.
    const byDist = state.distance / 22000;
    const byScore = state.score / 1800;
    return Math.min(3, byDist * 1.15 + byScore * 0.55);
  }

  function spawnObstacle(xOffset = 0) {
    const diff = difficultyLevel();
    const roll = Math.random();
    let type = 'crate';
    // مع الوقت: عقبات أصعب بتزيد نسبتها
    if (roll > 0.58 - diff * 0.06) type = 'puddle';
    if (roll > 0.78 - diff * 0.08) type = 'scooter';
    if (roll > 0.9 - diff * 0.05) type = 'banana';
    const grow = 1 + Math.min(0.28, diff * 0.1);
    const dims = {
      crate: { w: 42 * grow, h: 42 * grow },
      puddle: { w: 78 * grow, h: 18 },
      scooter: { w: 74 * grow, h: 44 * grow },
      banana: { w: 46, h: 24 },
    }[type];
    state.entities.push({
      kind: 'obstacle',
      type,
      x: state.w + 50 + xOffset,
      y: state.groundY,
      w: dims.w,
      h: dims.h,
    });
  }

  function spawnObstacleWave() {
    spawnObstacle(0);
    const diff = difficultyLevel();
    // مجموعات عقبات كل ما الصعوبة تزيد
    if (diff > 0.55 && Math.random() < 0.22 + diff * 0.12) {
      spawnObstacle(rand(70, 110));
    }
    if (diff > 1.4 && Math.random() < 0.18 + (diff - 1.4) * 0.1) {
      spawnObstacle(rand(145, 200));
    }
  }

  function spawnCup(forceGolden = false) {
    const golden = forceGolden || Math.random() < 0.14;
    const floatY = state.groundY - rand(75, 165);
    state.entities.push({
      kind: 'cup',
      golden,
      x: state.w + 30,
      y: floatY,
      w: golden ? 36 : 28,
      h: golden ? 42 : 34,
      bob: rand(0, Math.PI * 2),
      points: golden ? 50 : 10,
    });
  }

  function spawnMagnet() {
    state.entities.push({
      kind: 'magnet',
      x: state.w + 40,
      y: state.groundY - rand(90, 150),
      w: 30,
      h: 30,
      bob: rand(0, Math.PI * 2),
    });
  }

  function hitTest(a, b) {
    const ax = a.x - a.w * 0.32;
    const ay = a.y - a.h * 0.95;
    const aw = a.w * 0.64;
    const ah = a.h * 0.82;
    const bx = b.x - b.w / 2;
    const by = (b.drawY ?? b.y) - b.h;
    return ax < bx + b.w && ax + aw > bx && ay < by + b.h && ay + ah > by;
  }

  function checkRewards() {
    for (const reward of rewards) {
      if (state.score < reward.points_required) continue;
      if (state.unlockedRewardIds.has(reward.id)) continue;
      state.unlockedRewardIds.add(reward.id);
      state.highestReward = reward;
      state.flash = 0.45;
      playBeep(660, 0.1, 'sine', 0.06);
      setTimeout(() => playBeep(880, 0.12, 'sine', 0.06), 90);
      setTimeout(() => playBeep(1180, 0.18, 'sine', 0.07), 180);
      onReward(reward, state.score);
    }
  }

  function collectCup(e) {
    e.dead = true;
    const comboBonus = Math.min(40, state.combo * 3);
    const gain = e.points + comboBonus;
    state.score += gain;
    state.combo += 1;
    state.comboTimer = 1.7;
    playBeep(e.golden ? 980 : 760, 0.08, 'sine', 0.05);
    burst(e.x, e.drawY ?? e.y, e.golden ? BRAND.yellow : '#2ECC71', e.golden ? 18 : 11);
    floatText(e.x, (e.drawY ?? e.y) - 20, `+${gain}`, e.golden ? BRAND.yellow : '#B8F5C8');
    onScore({ score: state.score, combo: state.combo, highestReward: state.highestReward });
    checkRewards();
  }

  function playCrashSound(mobileBoost = false) {
    // جرس خسارة طويل (~2.3ث) — يستمر بعد فتح المودال ومش بينقطع فجأة
    const m = mobileBoost ? 1.85 : 1.35;

    // ضربة أولى قوية
    playBeep(110, 0.35, 'sawtooth', 0.2 * m);
    playBeep(55, 0.55, 'square', 0.14 * m);

    // جرس ممتد ينزل تدريجياً (ده اللي يطول الصوت)
    playSustainedTone(180, 1.35, 'sawtooth', 0.13 * m);
    playSustainedTone(90, 1.8, 'triangle', 0.11 * m);
    playSustainedTone(52, 2.25, 'sawtooth', 0.1 * m);

    // صدى / رنين بعد فتح المودال عشان الإحساس ميكملش فجأة
    setTimeout(() => playBeep(140, 0.35, 'square', 0.1 * m), 420);
    setTimeout(() => playSustainedTone(120, 1.1, 'triangle', 0.09 * m), 650);
    setTimeout(() => playBeep(70, 0.4, 'sawtooth', 0.1 * m), 900);
    setTimeout(() => playSustainedTone(64, 1.2, 'sawtooth', 0.08 * m), 1100);
    setTimeout(() => playBeep(48, 0.55, 'triangle', 0.09 * m), 1450);
    setTimeout(() => playBeep(40, 0.7, 'sawtooth', 0.07 * m), 1800);
  }

  function die() {
    if (!state.alive) return;
    state.alive = false;
    const mobile = isMobileClient();
    state.shake = mobile ? 42 : 34;
    state.hitFlash = mobile ? 1.35 : 1.05;
    state.flash = 0.35; // ومضة صفراء قصيرة مع الأحمر
    stopMusic();
    // صوت الاصطدام الافتراضي دايمًا، والمقطع المرفوع من الإدارة يشتغل معاه لو موجود
    playCrashSound(mobile);
    playCustomLossSound();
    vibrateCrash();

    const px = state.player.x;
    const py = state.player.y - 30;
    burst(px, py, BRAND.danger, mobile ? 52 : 40);
    burst(px, py - 12, '#FF8A8A', mobile ? 28 : 20);
    burst(px, py + 10, '#111111', mobile ? 16 : 12);
    burst(px, py - 4, '#FFFFFF', mobile ? 14 : 10);
    floatText(px, py - 70, 'اصطدمت!', '#FFE4E4', {
      life: mobile ? 1.4 : 1.15,
      size: mobile ? 28 : 24,
      vy: -35,
    });
    floatText(px, py - 42, 'انتهت الجولة', BRAND.danger, {
      life: mobile ? 1.25 : 1.0,
      size: mobile ? 18 : 16,
      vy: -22,
    });

    // تأخير ظهور شاشة النتيجة عشان تأثير الخسارة يتشاف (خصوصاً على الموبايل)
    const delayMs = mobile ? 950 : 700;
    setTimeout(() => {
      onGameOver({
        score: state.score,
        highestReward: state.highestReward,
        unlocked: [...state.unlockedRewardIds].map((id) => rewards.find((r) => r.id === id)).filter(Boolean),
      });
    }, delayMs);
  }

  function update(dt) {
    if (!state.alive) {
      // اهتزاز ووميض يفضلوا ظاهرين أوضح بعد الخسارة
      state.shake = Math.max(0, state.shake - dt * 14);
      state.flash = Math.max(0, state.flash - dt * 1.4);
      state.hitFlash = Math.max(0, state.hitFlash - dt * 0.7);
      updateFx(dt);
      return;
    }

    state.time += dt;
    state.distance += state.speed * dt;
    const diff = difficultyLevel();
    // سرعة بتفضل تزيد لفترة أطول (سقف أعلى بكتير من قبل)
    const speedFromDist = 300 + state.distance * 0.02;
    const speedFromDiff = diff * 55;
    state.speed = Math.min(1080, speedFromDist + speedFromDiff);
    state.bgOffset = (state.bgOffset + state.speed * dt * 0.28) % (state.w * 2);
    state.midOffset = (state.midOffset + state.speed * dt * 0.55) % (state.w * 2);
    state.comboTimer = Math.max(0, state.comboTimer - dt);
    state.magnetTimer = Math.max(0, state.magnetTimer - dt);
    state.flash = Math.max(0, state.flash - dt);
    if (state.comboTimer <= 0) state.combo = 0;

    const p = state.player;
    p.anim += dt * (p.onGround ? 12 : 5);
    p.squish += (1 - p.squish) * Math.min(1, dt * 10);
    p.vy += 1900 * dt;
    p.y += p.vy * dt;
    if (p.y >= state.groundY) {
      if (!p.onGround) {
        p.squish = 0.82;
        burst(p.x, p.y, '#ffffff55', 4);
      }
      p.y = state.groundY;
      p.vy = 0;
      p.onGround = true;
      p.jumpsLeft = 2;
    }

    state.spawnTimer -= dt;
    state.cupTimer -= dt;
    state.powerTimer -= dt;
    // المسافات بين العقبات تضيق أكتر مع الوقت
    const gapScale = clamp(1.18 - diff * 0.32, 0.26, 1.18);
    if (state.spawnTimer <= 0) {
      spawnObstacleWave();
      state.spawnTimer = rand(0.75, 1.35) * gapScale;
    }
    if (state.cupTimer <= 0) {
      spawnCup();
      if (Math.random() < 0.35 + diff * 0.08) spawnCup(Math.random() < 0.22 + diff * 0.05);
      state.cupTimer = rand(0.35, 0.8) * Math.max(0.45, gapScale);
    }
    if (state.powerTimer <= 0) {
      spawnMagnet();
      // المغناطيس أقل شوية في المستويات العالية عشان الصعوبة
      state.powerTimer = rand(9, 16) + diff * 1.5;
    }

    for (const cloud of state.clouds) {
      cloud.x -= cloud.speed * dt;
      if (cloud.x < -90) {
        cloud.x = state.w + rand(20, 140);
        cloud.y = rand(24, state.h * 0.32);
      }
    }
    for (const palm of state.palms) {
      palm.x -= state.speed * dt * 0.35;
      if (palm.x < -40) palm.x = state.w + rand(40, 180);
    }
    for (const stall of state.stalls) {
      stall.x -= state.speed * dt * 0.45;
      if (stall.x < -140) stall.x = state.w + rand(120, 280);
    }

    for (const e of state.entities) {
      e.x -= state.speed * dt;
      if (e.kind === 'cup' || e.kind === 'magnet') {
        e.bob += dt * 4.2;
        e.drawY = e.y + Math.sin(e.bob) * 7;

        if (e.kind === 'cup' && state.magnetTimer > 0) {
          const dx = p.x - e.x;
          const dy = p.y - 40 - (e.drawY ?? e.y);
          const dist = Math.hypot(dx, dy) || 1;
          if (dist < 220) {
            e.x += (dx / dist) * 280 * dt;
            e.y += (dy / dist) * 280 * dt;
          }
        }

        if (hitTest(p, e)) {
          if (e.kind === 'cup') collectCup(e);
          else {
            e.dead = true;
            state.magnetTimer = 5.5;
            state.flash = 0.2;
            playBeep(520, 0.1, 'triangle', 0.05);
            floatText(e.x, e.drawY - 10, 'مغناطيس!', BRAND.yellow);
            burst(e.x, e.drawY, BRAND.yellow, 14);
          }
        }
      } else if (hitTest(p, e)) {
        die();
      } else if (!e.nearMiss && e.x < p.x && e.x > p.x - 40) {
        // near miss sparkle
        const py = p.y - p.h * 0.5;
        const ey = e.y - e.h * 0.5;
        if (Math.abs(py - ey) < 55) {
          e.nearMiss = true;
          floatText(p.x + 20, p.y - 70, 'يا سلام!', '#9CFFB5');
          burst(p.x + 10, p.y - 20, '#9CFFB5', 5);
        }
      }
    }

    state.entities = state.entities.filter((e) => !e.dead && e.x > -140);
    updateFx(dt);
    state.shake = Math.max(0, state.shake - dt * 26);
  }

  function updateFx(dt) {
    for (const pt of state.particles) {
      pt.life -= dt;
      pt.x += pt.vx * dt;
      pt.y += pt.vy * dt;
      pt.vy += 520 * dt;
    }
    state.particles = state.particles.filter((pt) => pt.life > 0);

    for (const t of state.floatTexts) {
      t.life -= dt;
      t.y += t.vy * dt;
    }
    state.floatTexts = state.floatTexts.filter((t) => t.life > 0);
  }

  function drawRoundedRect(x, y, w, h, r, fill) {
    ctx2d.beginPath();
    ctx2d.moveTo(x + r, y);
    ctx2d.arcTo(x + w, y, x + w, y + h, r);
    ctx2d.arcTo(x + w, y + h, x, y + h, r);
    ctx2d.arcTo(x, y + h, x, y, r);
    ctx2d.arcTo(x, y, x + w, y, r);
    ctx2d.closePath();
    ctx2d.fillStyle = fill;
    ctx2d.fill();
  }

  function drawBackground() {
    const g = ctx2d.createLinearGradient(0, 0, 0, state.h);
    g.addColorStop(0, BRAND.skyTop);
    g.addColorStop(0.55, '#117039');
    g.addColorStop(1, BRAND.skyBottom);
    ctx2d.fillStyle = g;
    ctx2d.fillRect(0, 0, state.w, state.h);

    // sun
    ctx2d.fillStyle = '#F5D54755';
    ctx2d.beginPath();
    ctx2d.arc(state.w * 0.82, state.h * 0.18, 42, 0, Math.PI * 2);
    ctx2d.fill();
    ctx2d.fillStyle = BRAND.yellow;
    ctx2d.beginPath();
    ctx2d.arc(state.w * 0.82, state.h * 0.18, 26, 0, Math.PI * 2);
    ctx2d.fill();

    for (const cloud of state.clouds) {
      ctx2d.globalAlpha = 0.22;
      ctx2d.fillStyle = BRAND.cream;
      ctx2d.beginPath();
      ctx2d.ellipse(cloud.x, cloud.y, 36 * cloud.s, 16 * cloud.s, 0, 0, Math.PI * 2);
      ctx2d.ellipse(cloud.x + 24 * cloud.s, cloud.y + 3, 28 * cloud.s, 14 * cloud.s, 0, 0, Math.PI * 2);
      ctx2d.fill();
      ctx2d.globalAlpha = 1;
    }

    // far hills
    ctx2d.fillStyle = '#0E4A26';
    ctx2d.beginPath();
    ctx2d.moveTo(0, state.groundY);
    for (let x = 0; x <= state.w; x += 28) {
      const y = state.groundY - 34 - Math.sin((x + state.bgOffset * 0.35) / 65) * 20;
      ctx2d.lineTo(x, y);
    }
    ctx2d.lineTo(state.w, state.h);
    ctx2d.lineTo(0, state.h);
    ctx2d.fill();

    // palms
    for (const palm of state.palms) {
      ctx2d.strokeStyle = '#5C3A1A';
      ctx2d.lineWidth = 6;
      ctx2d.beginPath();
      ctx2d.moveTo(palm.x, state.groundY);
      ctx2d.quadraticCurveTo(palm.x + 8, state.groundY - palm.h * 0.5, palm.x - 4, state.groundY - palm.h);
      ctx2d.stroke();
      ctx2d.fillStyle = '#1F8A3D';
      for (let i = 0; i < 5; i++) {
        const ang = -Math.PI / 2 + (i - 2) * 0.45;
        ctx2d.beginPath();
        ctx2d.ellipse(
          palm.x - 4 + Math.cos(ang) * 18,
          state.groundY - palm.h + Math.sin(ang) * 10,
          18, 7, ang, 0, Math.PI * 2
        );
        ctx2d.fill();
      }
    }

    // juice stalls
    for (const stall of state.stalls) {
      drawRoundedRect(stall.x, state.groundY - 70, stall.w, 70, 6, '#0B2F18');
      drawRoundedRect(stall.x, state.groundY - 78, stall.w, 14, 4, BRAND.yellow);
      ctx2d.fillStyle = BRAND.green;
      ctx2d.font = 'bold 11px Cairo, Tahoma, sans-serif';
      ctx2d.fillText('عم حسني', stall.x + 12, state.groundY - 68);
      ctx2d.fillStyle = '#fff';
      drawRoundedRect(stall.x + 12, state.groundY - 52, 14, 18, 2, '#FFFDF5');
      drawRoundedRect(stall.x + 32, state.groundY - 52, 14, 18, 2, '#FFFDF5');
      ctx2d.fillStyle = '#2ECC71';
      ctx2d.fillRect(stall.x + 13, state.groundY - 46, 12, 6);
      ctx2d.fillStyle = '#FF9F1C';
      ctx2d.fillRect(stall.x + 33, state.groundY - 46, 12, 6);
    }

    // ground
    ctx2d.fillStyle = BRAND.greenDeep;
    ctx2d.fillRect(0, state.groundY, state.w, state.h - state.groundY);
    ctx2d.fillStyle = BRAND.yellow;
    ctx2d.fillRect(0, state.groundY, state.w, 5);
    ctx2d.fillStyle = BRAND.green;
    ctx2d.fillRect(0, state.groundY + 5, state.w, 4);

    const dash = 36;
    const gap = 20;
    let x = -((state.midOffset) % (dash + gap));
    ctx2d.fillStyle = '#F5D547AA';
    while (x < state.w) {
      ctx2d.fillRect(x, state.groundY + 22, dash, 4);
      x += dash + gap;
    }
  }

  function drawCup(e) {
    const y = e.drawY ?? e.y;
    const x = e.x;
    const w = e.w;
    const h = e.h;
    ctx2d.save();
    ctx2d.translate(x, y);
    if (e.golden) {
      ctx2d.shadowColor = BRAND.yellow;
      ctx2d.shadowBlur = 16;
    }
    ctx2d.fillStyle = e.golden ? BRAND.yellow : '#FFFDF5';
    ctx2d.beginPath();
    ctx2d.moveTo(-w * 0.35, -h);
    ctx2d.lineTo(w * 0.35, -h);
    ctx2d.lineTo(w * 0.28, -8);
    ctx2d.lineTo(-w * 0.28, -8);
    ctx2d.closePath();
    ctx2d.fill();
    ctx2d.shadowBlur = 0;
    ctx2d.strokeStyle = e.golden ? '#C9A227' : BRAND.green;
    ctx2d.lineWidth = 2;
    ctx2d.stroke();
    ctx2d.fillStyle = e.golden ? '#FF9F1C' : '#2ECC71';
    ctx2d.fillRect(-w * 0.28, -h * 0.55, w * 0.56, h * 0.28);
    ctx2d.strokeStyle = BRAND.greenDark;
    ctx2d.beginPath();
    ctx2d.moveTo(4, -h - 8);
    ctx2d.lineTo(10, -h * 0.45);
    ctx2d.stroke();
    if (e.golden) {
      ctx2d.fillStyle = '#fff';
      ctx2d.font = 'bold 12px Cairo, Tahoma, sans-serif';
      ctx2d.fillText('★', -5, -h - 12);
    }
    ctx2d.restore();
  }

  function drawMagnet(e) {
    const y = e.drawY ?? e.y;
    ctx2d.save();
    ctx2d.translate(e.x, y);
    ctx2d.strokeStyle = BRAND.yellow;
    ctx2d.lineWidth = 5;
    ctx2d.beginPath();
    ctx2d.arc(0, -10, 12, Math.PI * 0.15, Math.PI * 0.85);
    ctx2d.stroke();
    ctx2d.fillStyle = BRAND.green;
    ctx2d.fillRect(-14, -10, 8, 14);
    ctx2d.fillRect(6, -10, 8, 14);
    ctx2d.restore();
  }

  function drawObstacle(e) {
    const x = e.x;
    const y = e.y;
    if (e.type === 'puddle') {
      ctx2d.fillStyle = 'rgba(46, 204, 113, 0.6)';
      ctx2d.beginPath();
      ctx2d.ellipse(x, y - 6, e.w / 2, 11, 0, 0, Math.PI * 2);
      ctx2d.fill();
      ctx2d.strokeStyle = '#B8F5C8';
      ctx2d.stroke();
      return;
    }
    if (e.type === 'banana') {
      ctx2d.strokeStyle = BRAND.yellow;
      ctx2d.lineWidth = 6;
      ctx2d.lineCap = 'round';
      ctx2d.beginPath();
      ctx2d.arc(x, y - 8, 16, 0.2 * Math.PI, 0.95 * Math.PI);
      ctx2d.stroke();
      return;
    }
    if (e.type === 'scooter') {
      drawRoundedRect(x - e.w / 2, y - 28, e.w, 16, 6, '#1a1a1a');
      ctx2d.fillStyle = BRAND.yellow;
      ctx2d.beginPath();
      ctx2d.arc(x - 18, y - 8, 8, 0, Math.PI * 2);
      ctx2d.arc(x + 18, y - 8, 8, 0, Math.PI * 2);
      ctx2d.fill();
      ctx2d.fillStyle = BRAND.green;
      ctx2d.fillRect(x + 10, y - 50, 6, 26);
      return;
    }
    drawRoundedRect(x - e.w / 2, y - e.h, e.w, e.h, 4, '#8B5A2B');
    ctx2d.strokeStyle = '#5C3A1A';
    ctx2d.strokeRect(x - e.w / 2 + 4, y - e.h + 4, e.w - 8, e.h - 8);
    ctx2d.beginPath();
    ctx2d.moveTo(x - e.w / 2, y - e.h / 2);
    ctx2d.lineTo(x + e.w / 2, y - e.h / 2);
    ctx2d.stroke();
  }

  function drawPlayer() {
    const p = state.player;
    const leg = Math.sin(p.anim) * (p.onGround ? 9 : 2);
    const sx = p.squish;
    const sy = 2 - p.squish;
    ctx2d.save();
    ctx2d.translate(p.x, p.y);
    ctx2d.scale(sx, sy);

    ctx2d.fillStyle = 'rgba(0,0,0,0.28)';
    ctx2d.beginPath();
    ctx2d.ellipse(0, 0, 24, 7, 0, 0, Math.PI * 2);
    ctx2d.fill();

    if (p.onGround) {
      ctx2d.fillStyle = '#ffffff33';
      ctx2d.fillRect(-28 - leg, -4, 10, 3);
    }

    ctx2d.strokeStyle = BRAND.greenDark;
    ctx2d.lineWidth = 5;
    ctx2d.lineCap = 'round';
    ctx2d.beginPath();
    ctx2d.moveTo(-7, -18);
    ctx2d.lineTo(-7 - leg, 0);
    ctx2d.moveTo(7, -18);
    ctx2d.lineTo(7 + leg, 0);
    ctx2d.stroke();

    drawRoundedRect(-17, -54, 34, 38, 11, BRAND.green);
    drawRoundedRect(-17, -40, 34, 11, 0, BRAND.yellow);

    ctx2d.fillStyle = '#F2C9A0';
    ctx2d.beginPath();
    ctx2d.arc(0, -64, 14, 0, Math.PI * 2);
    ctx2d.fill();

    ctx2d.fillStyle = '#111';
    ctx2d.beginPath();
    ctx2d.ellipse(0, -72, 15, 8, 0, Math.PI, Math.PI * 2);
    ctx2d.fill();
    ctx2d.fillStyle = BRAND.yellow;
    ctx2d.fillRect(-15, -74, 30, 5);

    ctx2d.fillStyle = '#111';
    ctx2d.beginPath();
    ctx2d.arc(-5, -64, 2.2, 0, Math.PI * 2);
    ctx2d.arc(5, -64, 2.2, 0, Math.PI * 2);
    ctx2d.fill();
    ctx2d.strokeStyle = '#111';
    ctx2d.lineWidth = 1.6;
    ctx2d.beginPath();
    ctx2d.arc(0, -60, 5, 0.15 * Math.PI, 0.85 * Math.PI);
    ctx2d.stroke();

    ctx2d.fillStyle = '#FFFDF5';
    ctx2d.fillRect(15, -46, 13, 17);
    ctx2d.fillStyle = '#2ECC71';
    ctx2d.fillRect(16, -42, 11, 6);

    if (state.magnetTimer > 0) {
      ctx2d.strokeStyle = `${BRAND.yellow}99`;
      ctx2d.lineWidth = 2;
      ctx2d.beginPath();
      ctx2d.arc(0, -40, 38 + Math.sin(state.time * 8) * 3, 0, Math.PI * 2);
      ctx2d.stroke();
    }

    ctx2d.restore();
  }

  function drawFx() {
    for (const pt of state.particles) {
      ctx2d.globalAlpha = clamp(pt.life / pt.max, 0, 1);
      ctx2d.fillStyle = pt.color;
      ctx2d.beginPath();
      ctx2d.arc(pt.x, pt.y, pt.size, 0, Math.PI * 2);
      ctx2d.fill();
    }
    ctx2d.globalAlpha = 1;

    for (const t of state.floatTexts) {
      ctx2d.globalAlpha = clamp(t.life / t.max, 0, 1);
      ctx2d.fillStyle = t.color;
      const size = t.size || 16;
      ctx2d.font = `${t.bold === false ? '600' : '900'} ${size}px Cairo, Tahoma, sans-serif`;
      ctx2d.textAlign = 'center';
      ctx2d.textBaseline = 'middle';
      // حد أسود خفيف عشان النص يبان على الموبايل
      ctx2d.lineWidth = Math.max(2, size / 10);
      ctx2d.strokeStyle = 'rgba(0,0,0,0.55)';
      ctx2d.strokeText(t.text, t.x, t.y);
      ctx2d.fillText(t.text, t.x, t.y);
    }
    ctx2d.globalAlpha = 1;
    ctx2d.textAlign = 'left';
    ctx2d.textBaseline = 'alphabetic';
  }

  function drawHudText(text, x, y, align = 'left') {
    ctx2d.direction = 'ltr';
    ctx2d.textAlign = align;
    ctx2d.textBaseline = 'middle';
    ctx2d.fillText(text, x, y);
  }

  function drawHud() {
    ctx2d.direction = 'ltr';
    ctx2d.textAlign = 'left';
    ctx2d.textBaseline = 'middle';

    // ابعد الـ HUD عن الزوايا المستديرة، وكل النص جوّه الصندوق
    const pad = state.w < 520 ? 20 : 16;
    const scoreStr = String(Math.floor(state.score));
    const scoreFont = state.w < 400 ? 'bold 22px Cairo, Tahoma, sans-serif' : 'bold 26px Cairo, Tahoma, sans-serif';
    const labelFont = 'bold 13px Cairo, Tahoma, sans-serif';
    const innerPad = 16;

    ctx2d.font = scoreFont;
    const scoreW = ctx2d.measureText(scoreStr).width;
    ctx2d.font = labelFont;
    const labelW = ctx2d.measureText('النقاط').width;
    const scoreBoxW = Math.ceil(Math.max(scoreW, labelW) + innerPad * 2);
    const scoreBoxH = 64;
    const scoreBoxX = pad;
    const scoreBoxY = pad;

    drawRoundedRect(scoreBoxX, scoreBoxY, scoreBoxW, scoreBoxH, 16, 'rgba(0,0,0,0.55)');
    ctx2d.fillStyle = BRAND.yellow;
    ctx2d.font = labelFont;
    drawHudText('النقاط', scoreBoxX + innerPad, scoreBoxY + 20);
    ctx2d.fillStyle = '#fff';
    ctx2d.font = scoreFont;
    drawHudText(scoreStr, scoreBoxX + innerPad, scoreBoxY + 44);

    const sideX = scoreBoxX + scoreBoxW + 10;
    if (state.combo > 1) {
      const comboText = `كومبو ×${state.combo}`;
      ctx2d.font = 'bold 15px Cairo, Tahoma, sans-serif';
      const comboW = Math.ceil(ctx2d.measureText(comboText).width + 24);
      drawRoundedRect(sideX, scoreBoxY + 4, comboW, 34, 14, 'rgba(31,138,61,0.95)');
      ctx2d.fillStyle = BRAND.yellow;
      drawHudText(comboText, sideX + 12, scoreBoxY + 21);
    }

    if (state.magnetTimer > 0) {
      const magnetText = `مغناطيس ${state.magnetTimer.toFixed(1)}ث`;
      ctx2d.font = 'bold 13px Cairo, Tahoma, sans-serif';
      const magnetW = Math.ceil(ctx2d.measureText(magnetText).width + 24);
      drawRoundedRect(sideX, scoreBoxY + scoreBoxH - 32, magnetW, 28, 12, 'rgba(245,213,71,0.95)');
      ctx2d.fillStyle = '#111';
      drawHudText(magnetText, sideX + 12, scoreBoxY + scoreBoxH - 18);
    }

    const rightPad = pad;
    if (state.highestReward) {
      const label = `${state.highestReward.prize_emoji || '🎁'} ${state.highestReward.prize_name}`;
      ctx2d.font = 'bold 14px Cairo, Tahoma, sans-serif';
      const tw = Math.ceil(ctx2d.measureText(label).width + 28);
      const rx = Math.max(pad, state.w - tw - rightPad);
      drawRoundedRect(rx, pad, tw, 38, 14, 'rgba(245,213,71,0.95)');
      ctx2d.fillStyle = '#111';
      drawHudText(label, rx + tw / 2, pad + 19, 'center');
    }

    // next reward hint — وبعد آخر جائزة هدف سكور لا نهائي
    const next = rewards.find((r) => state.score < r.points_required);
    let hint = null;
    if (next) {
      hint = `باقي ${next.points_required - state.score} لـ ${next.prize_name}`;
    } else if (rewards.length) {
      const step = 250;
      const nextGoal = Math.ceil((state.score + 1) / step) * step;
      hint = `لا نهائي · الهدف ${nextGoal}`;
    }
    if (hint) {
      ctx2d.font = 'bold 12px Cairo, Tahoma, sans-serif';
      const tw = Math.ceil(ctx2d.measureText(hint).width + 28);
      const maxTw = Math.max(80, state.w - pad * 2);
      const hintW = Math.min(tw, maxTw);
      const hx = Math.max(pad, state.w - hintW - rightPad);
      const hy = pad + (state.highestReward ? 46 : 0);
      drawRoundedRect(hx, hy, hintW, 30, 12, 'rgba(0,0,0,0.45)');
      ctx2d.fillStyle = '#E7F8EA';
      drawHudText(hint, hx + hintW / 2, hy + 15, 'center');
    }
  }

  function draw() {
    const sx = state.shake ? rand(-state.shake, state.shake) : 0;
    const sy = state.shake ? rand(-state.shake, state.shake) : 0;
    ctx2d.save();
    ctx2d.translate(sx, sy);
    drawBackground();
    for (const e of state.entities) {
      if (e.kind === 'cup') drawCup(e);
      else if (e.kind === 'magnet') drawMagnet(e);
      else drawObstacle(e);
    }
    drawPlayer();
    drawFx();
    ctx2d.restore();
    drawHud();

    if (state.flash > 0) {
      ctx2d.fillStyle = `rgba(245,213,71,${0.18 * state.flash})`;
      ctx2d.fillRect(0, 0, state.w, state.h);
    }
    if (state.hitFlash > 0) {
      const a = Math.min(0.72, 0.78 * state.hitFlash);
      ctx2d.fillStyle = `rgba(255,20,20,${a})`;
      ctx2d.fillRect(0, 0, state.w, state.h);
      ctx2d.fillStyle = `rgba(0,0,0,${0.28 * state.hitFlash})`;
      ctx2d.fillRect(0, 0, state.w, state.h);
      // نبضة بيضا في أول لحظة الاصطدام
      if (state.hitFlash > 0.95) {
        ctx2d.fillStyle = `rgba(255,255,255,${0.35 * (state.hitFlash - 0.95) * 8})`;
        ctx2d.fillRect(0, 0, state.w, state.h);
      }
    }
  }

  function frame(ts) {
    if (!running) return;
    if (!lastTs) lastTs = ts;
    let dt = (ts - lastTs) / 1000;
    lastTs = ts;
    dt = clamp(dt, 0, 0.033);
    update(dt);
    draw();
    raf = requestAnimationFrame(frame);
  }

  function prepare() {
    stop();
    resize();
    reset();
    draw();
  }

  function start() {
    ensureAudio();
    resize();
    if (!state.player) reset();
    state.alive = true;
    running = true;
    lastTs = 0;
    cancelAnimationFrame(raf);
    raf = requestAnimationFrame(frame);
  }

  function stop() {
    running = false;
    cancelAnimationFrame(raf);
  }

  function pause() {
    running = false;
    cancelAnimationFrame(raf);
  }

  function resume() {
    if (!state.alive) return;
    running = true;
    lastTs = 0;
    cancelAnimationFrame(raf);
    raf = requestAnimationFrame(frame);
  }

  function destroy() {
    stop();
    stopMusic();
    stopLossSound();
    window.removeEventListener('resize', resize);
  }

  window.addEventListener('resize', resize);
  resize();

  return {
    prepare,
    start,
    stop,
    pause,
    resume,
    destroy,
    jump,
    resize,
    startMusic,
    pauseMusic,
    resumeMusic,
    stopMusic,
    setLossSound,
    getScore: () => state.score,
  };
}

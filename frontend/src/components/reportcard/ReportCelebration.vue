<template>
  <!-- The moment a learner's reports are released, pitched by their term average:
       70% and up: sparkler fountains (like the ones on a celebration cake), then "Tusome recognises you
       for outstanding performance"; 50-69%: falling confetti and stars (as on an honours assessment result) and a warm well done;
       below 50%: a sunrise over a seedling that grows and opens its leaves (a new start), then the climb from
       where they are to the next goal and a 3-step plan. -->
  <Teleport to="body">
    <Transition name="rc-fade" appear>
      <div v-if="open" class="rc-overlay" :class="`rc-${tier}`" role="dialog" aria-modal="true" :aria-label="headline">
        <canvas v-if="tier === 'top'" ref="canvasEl" class="rc-canvas" aria-hidden="true"></canvas>

        <!-- below 50%: soft lights drift up behind the card (the sunrise and the seedling are in the card) -->
        <div v-if="tier === 'grow'" class="rc-rise" aria-hidden="true">
          <span v-for="(l, i) in lights" :key="i" class="rc-light" :style="l"></span>
          <span v-for="(e, i) in floaters" :key="`e${i}`" class="rc-float" :style="e.style">{{ e.char }}</span>
        </div>

        <Transition name="rc-pop">
          <div v-if="showCard" ref="cardEl" class="rc-card" tabindex="-1">
            <!-- below 50%: the sun comes up and a seedling grows and opens its leaves: a new start -->
            <div v-if="tier === 'grow'" class="rc-hero" aria-hidden="true">
              <svg viewBox="0 0 400 150" preserveAspectRatio="xMidYMax slice">
                <rect width="400" height="150" fill="#0c1a3a" />
                <circle cx="60" cy="30" r="1.5" fill="#e0e7ff" /><circle cx="330" cy="22" r="1.2" fill="#e0e7ff" /><circle cx="300" cy="60" r="1" fill="#e0e7ff" /><circle cx="110" cy="70" r="1" fill="#e0e7ff" />
                <g class="rc-sun">
                  <circle cx="200" cy="120" r="64" fill="#fde68a" opacity="0.16" />
                  <circle cx="200" cy="120" r="44" fill="#fcd34d" opacity="0.32" />
                  <circle cx="200" cy="120" r="28" fill="#fbbf24" />
                </g>
                <path d="M0 122 Q100 110 200 120 T400 116 V150 H0 Z" fill="#166534" />
                <ellipse cx="200" cy="124" rx="24" ry="5" fill="#422006" />
                <path class="rc-stem" d="M200 122 C200 102 196 86 202 64" stroke="#22c55e" stroke-width="5" stroke-linecap="round" fill="none" />
                <path class="rc-leaf rc-leaf-l" d="M200 96 C184 92 172 80 170 66 C186 68 198 80 200 96 Z" fill="#4ade80" />
                <path class="rc-leaf rc-leaf-r" d="M201 82 C216 76 228 64 232 50 C216 52 204 64 201 82 Z" fill="#86efac" />
                <circle class="rc-bud" cx="202" cy="62" r="6" fill="#fde047" />
                <!-- sorry: a sad little cloud rains on the seedling, then drifts aside and smiles -->
                <g transform="translate(0 16)">
                <g class="rc-rain">
                  <line x1="180" y1="44" x2="176" y2="56" /><line x1="194" y1="48" x2="190" y2="60" /><line x1="208" y1="44" x2="204" y2="56" /><line x1="222" y1="48" x2="218" y2="60" />
                  <line x1="187" y1="62" x2="183" y2="74" /><line x1="215" y1="64" x2="211" y2="76" />
                </g>
                <g class="rc-cloud">
                  <ellipse cx="200" cy="30" rx="34" ry="14" fill="#94a3b8" />
                  <circle cx="186" cy="22" r="13" fill="#94a3b8" />
                  <circle cx="208" cy="18" r="16" fill="#a3b1c6" />
                  <circle cx="191" cy="29" r="1.8" fill="#1e293b" />
                  <circle cx="209" cy="29" r="1.8" fill="#1e293b" />
                  <path class="rc-frown" d="M193 38 Q200 33 207 38" stroke="#1e293b" stroke-width="1.8" fill="none" stroke-linecap="round" />
                  <path class="rc-smile" d="M193 35 Q200 41 207 35" stroke="#1e293b" stroke-width="1.8" fill="none" stroke-linecap="round" />
                  <path class="rc-tear" d="M211 32 q-2 4 0 6 q2 -2 0 -6 Z" fill="#60a5fa" />
                </g>
                </g>
              </svg>
            </div>
            <div v-else class="rc-badge" aria-hidden="true">
              <span v-if="tier === 'top'">🏆</span>
              <span v-else>🌟</span>
            </div>
            <p class="rc-kicker">{{ kicker }}</p>
            <h2 class="rc-title">{{ headline }}</h2>
            <p class="rc-line">{{ line }}</p>

            <!-- below 50%: where they are now, the next goal and the top, on one track -->
            <div v-if="tier === 'grow' && average !== null" class="rc-climb">
              <div class="rc-climb-track">
                <span class="rc-climb-fill" :style="{ width: `${shownScore}%` }"></span>
                <span class="rc-climb-mark rc-climb-now" :style="{ left: `${shownScore}%` }"><b>{{ shownScore }}%</b><i>You now</i></span>
                <span class="rc-climb-mark rc-climb-goal" style="left: 50%"><b>🚩 50%</b><i>Next goal</i></span>
                <span class="rc-climb-mark rc-climb-top" style="left: 70%"><b>⭐ 70%</b><i>Outstanding</i></span>
              </div>
              <p class="rc-climb-note">🎯 Just <b>{{ Math.max(1, 50 - Math.round(average)) }} more points</b> takes you to your next goal. 🚀</p>
            </div>

            <div v-else-if="average !== null" class="rc-score">
              <svg viewBox="0 0 120 120" class="rc-ring" aria-hidden="true">
                <circle cx="60" cy="60" r="52" class="rc-ring-bg" />
                <circle cx="60" cy="60" r="52" class="rc-ring-fg" :style="{ strokeDashoffset: ringOffset }" />
              </svg>
              <div class="rc-score-text">
                <span class="rc-score-num">{{ shownScore }}%</span>
                <span class="rc-score-label">term average</span>
              </div>
            </div>

            <div v-if="tier === 'grow'" class="rc-plan">
              <p class="rc-plan-title">Your 3-step plan</p>
              <ol>
                <li><span class="rc-step">🔍</span><span><b>Find your focus.</b> Open your report and look at the topics under "Needs attention".</span></li>
                <li><span class="rc-step">🙋</span><span><b>Get help early.</b> Ask your teachers about the parts that felt hard.</span></li>
                <li><span class="rc-step">📚</span><span><b>Practise a little every day.</b> 20 minutes on Tusome adds up fast.</span></li>
              </ol>
            </div>

            <div class="rc-actions">
              <button type="button" class="rc-btn-primary" @click="openReport">{{ actionLabel }}</button>
              <button type="button" class="rc-btn-ghost" @click="close">Later</button>
            </div>
          </div>
        </Transition>
      </div>
    </Transition>
  </Teleport>
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { confetti } from '@/utils/motion'

const props = defineProps<{
  name: string
  average: number | null
  reportLabel: string // "report card", "reports" ...
  period: string // "Term 3 2026"
}>()
const emit = defineEmits<{ (e: 'open'): void; (e: 'close'): void }>()

type Tier = 'top' | 'good' | 'grow'
// no marks yet: a plain, happy well done
const tier = computed<Tier>(() => (props.average === null ? 'good' : props.average >= 70 ? 'top' : props.average >= 50 ? 'good' : 'grow'))

const who = computed(() => (props.name ? `, ${props.name}` : ''))
const kicker = computed(() => ({ top: 'Outstanding performance', good: 'Well done', grow: `😔 Sorry${who.value}` })[tier.value])
const headline = computed(() => ({
  top: `Tusome recognises you for outstanding performance${who.value}!`,
  good: `Congratulations${who.value}! You did good work this term.`,
  grow: 'This term did not go well. Work hard, you can do better! 💪',
})[tier.value])
const line = computed(() => ({
  top: `Your ${props.period} ${props.reportLabel} shows excellent work. Keep shining, you are an example to others.`,
  good: `Your ${props.period} ${props.reportLabel} is ready. You are on the right track, a little more effort will take you to the top.`,
  grow: `We are sorry your ${props.period} results were low, but a low mark is not the end. Your ${props.reportLabel} is ready. Every expert was once a beginner, and we believe in you. Like a seed after the rain, you will grow. 🌱`,
})[tier.value])
const actionLabel = computed(() => (tier.value === 'grow' ? 'See my report and start my plan ✨' : `Open my ${props.reportLabel}`))

const open = ref(true)
const showCard = ref(false)
const cardEl = ref<HTMLElement | null>(null)
const canvasEl = ref<HTMLCanvasElement | null>(null)
const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches

// ---- the score ring counts up when the card shows
const shownScore = ref(0)
const ringOffset = computed(() => 327 - (327 * Math.min(100, shownScore.value)) / 100)
let countTimer = 0
const countUp = () => {
  const target = Math.round(props.average ?? 0)
  if (reduced) { shownScore.value = target; return }
  const start = performance.now()
  const step = (now: number) => {
    const p = Math.min(1, (now - start) / 1100)
    shownScore.value = Math.round(target * (1 - Math.pow(1 - p, 3)))
    if (p < 1) countTimer = requestAnimationFrame(step)
  }
  countTimer = requestAnimationFrame(step)
}

// ---- sparkler fountains: bright sparks shoot up from a few points along the bottom, arc and fade
interface Spark { x: number; y: number; vx: number; vy: number; life: number; max: number; hue: number; size: number }
let raf = 0
let stopAt = 0
let onResize: (() => void) | null = null
const runSparks = () => {
  const canvas = canvasEl.value
  if (!canvas) return
  const ctx = canvas.getContext('2d')
  if (!ctx) return
  const dpr = Math.min(2, window.devicePixelRatio || 1)
  const resize = () => {
    canvas.width = window.innerWidth * dpr
    canvas.height = window.innerHeight * dpr
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0)
  }
  resize()
  onResize = resize
  window.addEventListener('resize', resize)
  const sparks: Spark[] = []
  const top = tier.value === 'top'
  const fountains = () => {
    const w = window.innerWidth
    const h = window.innerHeight
    // the outstanding tier gets four fountains plus bursts high up; the good tier two gentler ones
    return (top ? [0.12, 0.36, 0.64, 0.88] : [0.2, 0.8]).map(f => ({ x: w * f, y: h + 4 }))
  }
  const burst = (x: number, y: number, n: number) => {
    for (let i = 0; i < n; i++) {
      const a = Math.random() * Math.PI * 2
      const s = 1.5 + Math.random() * 4.5
      sparks.push({ x, y, vx: Math.cos(a) * s, vy: Math.sin(a) * s, life: 0, max: 50 + Math.random() * 40, hue: 38 + Math.random() * 22, size: 1 + Math.random() * 1.6 })
    }
  }
  let last = performance.now()
  let nextBurst = last + 600
  const began = last
  stopAt = began + (top ? 5200 : 3600)
  const frame = (now: number) => {
    const dt = Math.min(2.5, (now - last) / 16.7)
    last = now
    const emitting = now < stopAt
    if (emitting) {
      const h = window.innerHeight
      for (const f of fountains()) {
        const n = top ? 7 : 4
        for (let i = 0; i < n; i++) {
          const spread = (Math.random() - 0.5) * 0.55
          const speed = (h / 70) * (0.75 + Math.random() * 0.45) * (top ? 1 : 0.85)
          sparks.push({ x: f.x + (Math.random() - 0.5) * 6, y: f.y, vx: Math.sin(spread) * speed, vy: -Math.cos(spread) * speed, life: 0, max: 55 + Math.random() * 45, hue: 40 + Math.random() * 20, size: 0.8 + Math.random() * 1.5 })
        }
      }
      if (top && now > nextBurst) {
        burst(window.innerWidth * (0.2 + Math.random() * 0.6), window.innerHeight * (0.15 + Math.random() * 0.3), 70)
        nextBurst = now + 700 + Math.random() * 500
      }
    }
    ctx.globalCompositeOperation = 'source-over'
    ctx.clearRect(0, 0, canvas.width, canvas.height)
    ctx.globalCompositeOperation = 'lighter'
    for (let i = sparks.length - 1; i >= 0; i--) {
      const s = sparks[i]
      s.life += dt
      if (s.life > s.max) { sparks.splice(i, 1); continue }
      const px = s.x
      const py = s.y
      s.vy += 0.12 * dt
      s.vx *= 0.99
      s.x += s.vx * dt
      s.y += s.vy * dt
      const fade = 1 - s.life / s.max
      // a short bright streak (white hot at the start, gold as it cools) with a soft glow
      ctx.strokeStyle = `hsla(${s.hue}, 100%, ${60 + fade * 35}%, ${fade})`
      ctx.lineWidth = s.size
      ctx.beginPath()
      ctx.moveTo(px, py)
      ctx.lineTo(s.x, s.y)
      ctx.stroke()
      if (Math.random() < 0.08 * fade) {
        // the crackle: a tiny spark splits off
        sparks.push({ x: s.x, y: s.y, vx: (Math.random() - 0.5) * 3, vy: (Math.random() - 0.5) * 3, life: 0, max: 12 + Math.random() * 10, hue: 48, size: 0.7 })
      }
    }
    if (emitting || sparks.length) raf = requestAnimationFrame(frame)
    else window.removeEventListener('resize', resize)
  }
  raf = requestAnimationFrame(frame)
}

// ---- below 50%: a few emojis float up behind the card, a sorry face first, then the hopeful ones
const EMOJIS = ['😔', '💪', '🌱', '📚', '🎯', '✨', '🚀', '🙂', '⭐', '🙋']
const floaters = EMOJIS.map((char, i) => ({
  char,
  style: {
    left: `${i % 2 ? 72 + ((i * 7) % 24) : 2 + ((i * 7) % 24)}%`,
    animationDelay: `${0.3 + i * 0.7}s`,
    animationDuration: `${7 + (i % 3) * 1.5}s`,
    fontSize: `${1.5 + (i % 3) * 0.4}rem`,
  },
}))

// ---- below 50%: soft lights drifting up through the sunrise
const lights = Array.from({ length: 18 }, (_, i) => ({
  left: `${3 + ((i * 53) % 94)}%`,
  width: `${4 + (i % 3) * 3}px`,
  height: `${4 + (i % 3) * 3}px`,
  animationDelay: `${(i % 9) * 0.45}s`,
  animationDuration: `${6 + (i % 5)}s`,
}))

let cardTimer = 0
let confettiTimer = 0
const reveal = async () => {
  showCard.value = true
  await nextTick()
  cardEl.value?.focus()
  countUp()
}

const close = () => {
  open.value = false
  emit('close')
}
const openReport = () => {
  open.value = false
  emit('open')
}
const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape' && open.value) close() }

onMounted(async () => {
  window.addEventListener('keydown', onKey)
  await nextTick()
  if (reduced) { reveal(); return }
  if (tier.value === 'top') runSparks()
  // 50-69%: the same gold and blue confetti with stars as an honours assessment result, in two waves
  if (tier.value === 'good') {
    confetti(160, 1001)
    confettiTimer = window.setTimeout(() => confetti(120, 1001), 1500)
  }
  // the outstanding tier lets the sparks play a moment before the recognition shows
  cardTimer = window.setTimeout(reveal, tier.value === 'top' ? 2200 : tier.value === 'good' ? 1300 : 400)
})
onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKey)
  if (onResize) window.removeEventListener('resize', onResize)
  cancelAnimationFrame(raf)
  cancelAnimationFrame(countTimer)
  window.clearTimeout(cardTimer)
  window.clearTimeout(confettiTimer)
})
</script>

<style scoped>
.rc-overlay {
  position: fixed;
  inset: 0;
  z-index: 1000;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  overflow: hidden;
}
.rc-top { background: rgba(8, 10, 30, 0.86); }
.rc-good { background: rgba(10, 20, 45, 0.78); }
.rc-grow { background: #0c1a3a; }
.rc-canvas { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; }

.rc-card {
  position: relative;
  width: min(30rem, 100%);
  max-height: calc(100vh - 2rem);
  overflow-y: auto;
  border-radius: 1.5rem;
  background: #ffffff;
  padding: 2rem 1.75rem 1.5rem;
  text-align: center;
  box-shadow: 0 30px 80px rgba(0, 0, 0, 0.45);
  outline: none;
}
:global(html.dark) .rc-card { background: #111827; }
.rc-top .rc-card { border: 2px solid #fbbf24; box-shadow: 0 0 0 6px rgba(251, 191, 36, 0.18), 0 30px 80px rgba(0, 0, 0, 0.5); }
.rc-good .rc-card { border: 2px solid #34d399; }
.rc-grow .rc-card { border: 2px solid #93c5fd; }

.rc-badge {
  width: 4.5rem;
  height: 4.5rem;
  margin: -3.75rem auto 0.75rem;
  border-radius: 9999px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 2.25rem;
  background: #ffffff;
  box-shadow: 0 8px 24px rgba(0, 0, 0, 0.25);
}
.rc-top .rc-badge { background: #fef3c7; animation: rc-bob 2.4s ease-in-out infinite; }
.rc-good .rc-badge { background: #d1fae5; }
.rc-grow .rc-badge { background: #dbeafe; }

.rc-kicker { font-size: 0.72rem; font-weight: 800; letter-spacing: 0.14em; text-transform: uppercase; }
.rc-top .rc-kicker { color: #b45309; }
.rc-good .rc-kicker { color: #047857; }
.rc-grow .rc-kicker { color: #1d4ed8; }
.rc-title { margin-top: 0.35rem; font-size: 1.35rem; line-height: 1.3; font-weight: 800; color: #0f172a; }
:global(html.dark) .rc-title { color: #ffffff; }
.rc-line { margin-top: 0.6rem; font-size: 0.92rem; line-height: 1.55; color: #475569; }
:global(html.dark) .rc-line { color: #cbd5e1; }

.rc-score { position: relative; width: 7.5rem; height: 7.5rem; margin: 1.25rem auto 0.25rem; }
.rc-ring { width: 100%; height: 100%; transform: rotate(-90deg); }
.rc-ring-bg { fill: none; stroke: #e2e8f0; stroke-width: 10; }
:global(html.dark) .rc-ring-bg { stroke: #334155; }
.rc-ring-fg { fill: none; stroke-width: 10; stroke-linecap: round; stroke-dasharray: 327; }
.rc-top .rc-ring-fg { stroke: #f59e0b; }
.rc-good .rc-ring-fg { stroke: #10b981; }
.rc-grow .rc-ring-fg { stroke: #3b82f6; }
.rc-score-text { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; }
.rc-score-num { font-size: 1.6rem; font-weight: 800; color: #0f172a; font-variant-numeric: tabular-nums; }
:global(html.dark) .rc-score-num { color: #ffffff; }
.rc-score-label { font-size: 0.68rem; color: #64748b; text-transform: uppercase; letter-spacing: 0.08em; }


.rc-actions { margin-top: 1.4rem; display: flex; flex-direction: column; gap: 0.5rem; }
.rc-btn-primary { padding: 0.75rem 1rem; border-radius: 0.9rem; font-weight: 700; color: #ffffff; transition: transform 0.15s ease, filter 0.15s ease; }
.rc-btn-primary:hover { transform: translateY(-1px); filter: brightness(1.07); }
.rc-top .rc-btn-primary { background: #d97706; }
.rc-good .rc-btn-primary { background: #059669; }
.rc-grow .rc-btn-primary { background: #2563eb; }
.rc-btn-ghost { padding: 0.5rem; border-radius: 0.75rem; font-size: 0.85rem; font-weight: 600; color: #64748b; }
.rc-btn-ghost:hover { background: #f1f5f9; }
:global(html.dark) .rc-btn-ghost:hover { background: #1f2937; }


@keyframes rc-bob { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-5px); } }

.rc-fade-enter-active, .rc-fade-leave-active { transition: opacity 0.35s ease; }
.rc-fade-enter-from, .rc-fade-leave-to { opacity: 0; }
.rc-pop-enter-active { transition: opacity 0.45s ease, transform 0.55s cubic-bezier(0.34, 1.56, 0.64, 1); }
.rc-pop-enter-from { opacity: 0; transform: scale(0.85) translateY(20px); }

@media (prefers-reduced-motion: reduce) {
  .rc-top .rc-badge, .rc-light, .rc-sun, .rc-stem, .rc-leaf, .rc-bud { animation: none; }
  .rc-stem { stroke-dashoffset: 0; }
  .rc-leaf, .rc-bud { opacity: 1; transform: none; }
  .rc-sun { transform: none; }
}

/* ---- below 50%: the sunrise and the seedling */
.rc-rise { position: absolute; inset: 0; pointer-events: none; }
.rc-hero { margin: -2rem -1.75rem 1.1rem; height: 150px; overflow: hidden; border-radius: 1.4rem 1.4rem 0 0; }
.rc-hero svg { display: block; width: 100%; height: 100%; }
.rc-sun { transform: translateY(70px); animation: rc-sunrise 2.4s cubic-bezier(0.22, 1, 0.36, 1) 2s forwards; }
.rc-stem { stroke-dasharray: 80; stroke-dashoffset: 80; animation: rc-draw 1.2s ease-out 0.6s forwards; }
.rc-leaf { opacity: 0; transform-box: fill-box; transform: scale(0); animation: rc-unfold 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) forwards; }
.rc-leaf-l { transform-origin: 100% 100%; animation-delay: 2.7s; }
.rc-leaf-r { transform-origin: 0% 100%; animation-delay: 3s; }
.rc-bud { opacity: 0; transform-box: fill-box; transform-origin: center; transform: scale(0); animation: rc-unfold 0.6s ease-out 3.4s forwards; }
.rc-light { position: absolute; bottom: 10vh; border-radius: 9999px; background: #fde68a; box-shadow: 0 0 10px 3px rgba(253, 230, 138, 0.6); opacity: 0; animation-name: rc-drift; animation-timing-function: ease-out; animation-iteration-count: infinite; }
@keyframes rc-sunrise { to { transform: translateY(0); } }
@keyframes rc-draw { to { stroke-dashoffset: 0; } }
@keyframes rc-unfold { to { opacity: 1; transform: scale(1); } }
@keyframes rc-drift {
  0% { transform: translateY(0); opacity: 0; }
  20% { opacity: 0.9; }
  100% { transform: translateY(-70vh); opacity: 0; }
}

/* the climb: you now, the next goal, outstanding */
.rc-climb { margin: 1.25rem 0.5rem 0.25rem; }
.rc-climb-track { position: relative; height: 10px; border-radius: 9999px; background: #e2e8f0; margin: 2.6rem 0 2.6rem; }
:global(html.dark) .rc-climb-track { background: #334155; }
.rc-climb-fill { position: absolute; left: 0; top: 0; bottom: 0; border-radius: 9999px; background: #3b82f6; }
.rc-climb-mark { position: absolute; display: flex; flex-direction: column; align-items: center; white-space: nowrap; transform: translateX(-50%); }
.rc-climb-mark b { font-size: 0.78rem; font-weight: 800; line-height: 1.1; }
.rc-climb-mark i { font-style: normal; font-size: 0.6rem; text-transform: uppercase; letter-spacing: 0.06em; color: #64748b; }
/* you now: a dot on the track with the score above it */
.rc-climb-now { bottom: -4px; }
.rc-climb-now b { color: #1d4ed8; }
.rc-climb-now i { order: -1; }
.rc-climb-now b { order: 0; }
.rc-climb-now::after { content: ''; order: 1; width: 18px; height: 18px; margin-top: 2px; border-radius: 9999px; background: #2563eb; border: 3px solid #ffffff; box-shadow: 0 2px 6px rgba(37, 99, 235, 0.5); }
/* the goals: a tick on the track with the label below */
.rc-climb-goal, .rc-climb-top { top: -2px; }
.rc-climb-goal::before, .rc-climb-top::before { content: ''; width: 2px; height: 16px; background: #94a3b8; margin-bottom: 2px; }
.rc-climb-goal b { color: #b91c1c; }
.rc-climb-top b { color: #b45309; }
.rc-climb-note { font-size: 0.85rem; color: #334155; }
:global(html.dark) .rc-climb-note { color: #e2e8f0; }

.rc-plan { margin-top: 1rem; text-align: left; border-radius: 1rem; background: #eff6ff; padding: 0.85rem 0.95rem; }
:global(html.dark) .rc-plan { background: rgba(30, 58, 138, 0.3); }
.rc-plan-title { font-size: 0.7rem; font-weight: 800; letter-spacing: 0.12em; text-transform: uppercase; color: #1d4ed8; margin-bottom: 0.5rem; }
:global(html.dark) .rc-plan-title { color: #93c5fd; }
.rc-plan ol { margin: 0; padding: 0; list-style: none; display: grid; gap: 0.5rem; }
.rc-plan li { display: flex; gap: 0.65rem; align-items: flex-start; font-size: 0.84rem; line-height: 1.45; color: #1e3a8a; }
:global(html.dark) .rc-plan li { color: #dbeafe; }
.rc-step { flex-shrink: 0; width: 1.6rem; height: 1.6rem; border-radius: 9999px; background: #dbeafe; color: #ffffff; font-size: 0.9rem; font-weight: 800; display: flex; align-items: center; justify-content: center; }

/* sorry: the sad cloud and its rain, then it moves aside and smiles */
.rc-cloud { animation: rc-cloud-away 1.4s ease-in-out 2.2s forwards; }
.rc-rain line { stroke: #93c5fd; stroke-width: 2; stroke-linecap: round; animation: rc-drop 0.7s linear infinite; }
.rc-rain line:nth-child(2n) { animation-delay: 0.35s; }
.rc-rain { animation: rc-rain-stop 0.4s ease 2.2s forwards; }
.rc-smile { opacity: 0; animation: rc-show 0.4s ease 3.2s forwards; }
.rc-frown { animation: rc-hide 0.4s ease 3.2s forwards; }
.rc-tear { animation: rc-tear 1.1s ease-in 0.3s 2, rc-hide 0.3s ease 2.4s forwards; }
@keyframes rc-cloud-away { to { transform: translate(125px, 2px) scale(0.8); } }
@keyframes rc-drop { 0% { transform: translateY(-6px); opacity: 0; } 30% { opacity: 1; } 100% { transform: translateY(10px); opacity: 0; } }
@keyframes rc-rain-stop { to { opacity: 0; } }
@keyframes rc-show { to { opacity: 1; } }
@keyframes rc-hide { to { opacity: 0; } }
@keyframes rc-tear { 0% { transform: translateY(0); opacity: 1; } 100% { transform: translateY(14px); opacity: 0; } }
.rc-cloud { transform-box: view-box; }
@media (prefers-reduced-motion: reduce) {
  .rc-cloud, .rc-rain, .rc-rain line, .rc-smile, .rc-frown, .rc-tear { animation: none; }
}

/* below 50%: the emojis that float up beside the card */
.rc-float { position: absolute; bottom: -3rem; opacity: 0; animation-name: rc-float-up; animation-timing-function: ease-in-out; animation-iteration-count: infinite; }
@keyframes rc-float-up {
  0% { transform: translateY(0) rotate(-6deg); opacity: 0; }
  12% { opacity: 0.95; }
  50% { transform: translateY(-55vh) rotate(6deg); }
  85% { opacity: 0.85; }
  100% { transform: translateY(-110vh) rotate(-4deg); opacity: 0; }
}
@media (prefers-reduced-motion: reduce) {
  .rc-float { display: none; }
}
</style>

<template>
  <!-- A rosette medal for the learner's performance level (Exceptional gold, Outstanding silver,
       Satisfactory bronze, Basic blue, Elementary green), at the foot of the report card. -->
  <svg :width="size" :height="size * 1.22" viewBox="0 0 120 146" role="img" :aria-label="`${medal.name} medal: ${level}`">
    <defs>
      <radialGradient :id="`${uid}-disc`" cx="40%" cy="35%" r="70%">
        <stop offset="0%" :stop-color="medal.shine" />
        <stop offset="55%" :stop-color="medal.mid" />
        <stop offset="100%" :stop-color="medal.dark" />
      </radialGradient>
      <linearGradient :id="`${uid}-rim`" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0%" :stop-color="medal.shine" />
        <stop offset="50%" :stop-color="medal.dark" />
        <stop offset="100%" :stop-color="medal.mid" />
      </linearGradient>
    </defs>
    <!-- ribbons -->
    <path d="M38 78 L20 138 L34 130 L42 144 L58 86 Z" :fill="medal.ribbon" />
    <path d="M82 78 L100 138 L86 130 L78 144 L62 86 Z" :fill="medal.ribbon" />
    <path d="M38 78 L20 138 L34 130 L42 144 L58 86 Z" fill="#000" opacity="0.12" transform="translate(4 0)" />
    <!-- serrated rim, disc, inner ring -->
    <polygon :points="rim" :fill="`url(#${uid}-rim)`" />
    <circle cx="60" cy="58" r="37" :fill="`url(#${uid}-disc)`" :stroke="medal.dark" stroke-width="1.5" />
    <circle cx="60" cy="58" r="30" fill="none" :stroke="medal.shine" stroke-width="1.2" opacity="0.8" />
    <!-- stars by level: 5 for Exceptional down to 1 for Elementary -->
    <g :fill="medal.ink">
      <path v-for="(x, i) in starXs" :key="i" :d="star(x, stars > 3 ? 50 : 52, stars > 3 ? 5 : 6.5)" />
    </g>
    <text x="60" y="76" text-anchor="middle" :fill="medal.ink" :font-size="short.length > 10 ? 7 : short.length > 8 ? 8 : 9" font-weight="800" font-family="Georgia, 'Times New Roman', serif" letter-spacing="0.5">{{ short }}</text>
  </svg>
</template>

<script setup lang="ts">
import { computed } from 'vue'

const props = withDefaults(defineProps<{ level: string; size?: number }>(), { size: 96 })

type Medal = { name: string; shine: string; mid: string; dark: string; ribbon: string; ink: string; stars: number }
const MEDALS: Record<string, Medal> = {
  exceptional: { name: 'Gold', shine: '#fff3b0', mid: '#f5b81c', dark: '#b7790f', ribbon: '#c81e1e', ink: '#7a4a05', stars: 5 },
  outstanding: { name: 'Silver', shine: '#ffffff', mid: '#c7ced8', dark: '#7c8796', ribbon: '#1d4ed8', ink: '#374151', stars: 4 },
  satisfactory: { name: 'Bronze', shine: '#ffd9b0', mid: '#cd7f32', dark: '#8a4b14', ribbon: '#047857', ink: '#4a2508', stars: 3 },
  basic: { name: 'Blue', shine: '#dbeafe', mid: '#60a5fa', dark: '#1e40af', ribbon: '#6d28d9', ink: '#1e3a8a', stars: 2 },
  elementary: { name: 'Green', shine: '#dcfce7', mid: '#4ade80', dark: '#15803d', ribbon: '#0f766e', ink: '#14532d', stars: 1 },
}
const medal = computed(() => MEDALS[props.level.trim().toLowerCase()] ?? MEDALS.satisfactory)
const stars = computed(() => medal.value.stars)
const short = computed(() => props.level.trim().toUpperCase())
const uid = `medal-${Math.random().toString(36).slice(2, 8)}`

// a 24-point serrated rim around the disc
const rim = Array.from({ length: 48 }, (_, i) => {
  const a = (Math.PI * 2 * i) / 48 - Math.PI / 2
  const r = i % 2 ? 41 : 47
  return `${(60 + r * Math.cos(a)).toFixed(1)},${(58 + r * Math.sin(a)).toFixed(1)}`
}).join(' ')

const starXs = computed(() => {
  const n = stars.value
  const gap = n > 3 ? 11 : 14
  return Array.from({ length: n }, (_, i) => 60 + (i - (n - 1) / 2) * gap)
})
const star = (cx: number, cy: number, r: number) => {
  const pts = Array.from({ length: 10 }, (_, i) => {
    const a = (Math.PI * i) / 5 - Math.PI / 2
    const rr = i % 2 ? r * 0.45 : r
    return `${(cx + rr * Math.cos(a)).toFixed(2)},${(cy + rr * Math.sin(a)).toFixed(2)}`
  })
  return `M${pts.join('L')}Z`
}
</script>

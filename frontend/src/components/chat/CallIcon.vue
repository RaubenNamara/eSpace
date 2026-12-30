<template>
  <svg fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
    <path v-if="name === 'phone'" :d="HANDSET" />
    <path v-else-if="name === 'end'" :d="HANDSET" transform="rotate(135 12 12)" />
    <template v-else-if="name === 'small'"><path d="M14 4v6h6M20 4l-6 6M10 20v-6H4M4 20l6-6" /></template>
    <template v-else>
      <path d="M12 3a3 3 0 00-3 3v5a3 3 0 006 0V6a3 3 0 00-3-3zM5.5 11a6.5 6.5 0 0013 0M12 17.5V21M9 21h6" />
      <path v-if="name === 'mic-off'" d="M4 4l16 16" />
    </template>
  </svg>
</template>

<script setup lang="ts">
defineProps<{ name: 'phone' | 'end' | 'mic' | 'mic-off' | 'small' }>()
const HANDSET = 'M3 5a2 2 0 012-2h2.6a1 1 0 01.95.68l1.2 3.6a1 1 0 01-.5 1.2l-1.8.9a11 11 0 005.17 5.17l.9-1.8a1 1 0 011.2-.5l3.6 1.2a1 1 0 01.68.95V19a2 2 0 01-2 2h-1C9.16 21 3 14.84 3 7.24V5z'
</script>

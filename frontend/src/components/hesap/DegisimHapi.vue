<script setup lang="ts">
import { computed } from 'vue'
import { yuzde as yuzdeMetni } from '@/utils/bicim'

/**
 * Yüzde değişim hapı (hesap detayı dili): artışta yeşil, düşüşte kırmızı, değişim yoksa gri zemin; ok simgesiyle.
 * Açık ve koyu kart üstünde aynı görünür. Yüzde bilinmiyorsa "—".
 */
const props = defineProps<{ yuzde: number | null | undefined }>()

const yon = computed(() => {
  const y = props.yuzde
  if (y === null || y === undefined || Math.abs(y) < 0.005) return 0
  return y > 0 ? 1 : -1
})
</script>

<template>
  <span
    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-bold whitespace-nowrap tabular-nums"
    :class="
      yon > 0
        ? 'bg-emerald-50 text-emerald-700'
        : yon < 0
          ? 'bg-red-50 text-red-600'
          : 'bg-surface-100 text-surface-600'
    "
    data-test="degisim-hapi"
  >
    <i v-if="yon !== 0" :class="yon > 0 ? 'pi pi-caret-up' : 'pi pi-caret-down'" class="text-xs" />
    {{ yuzdeMetni(yuzde) }}
  </span>
</template>

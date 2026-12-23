<script setup lang="ts">
/** Ana sayfa ayrıntı akordiyonunun başlığı: solda ikon kutusu, ad (altında kısa not), sağda değer. */
defineProps<{
  ikon: string
  renk: string
  baslik: string
  not?: string | null
  deger?: string | null
}>()
</script>

<template>
  <span class="flex min-w-0 flex-1 items-center gap-3 pr-2">
    <span
      class="ikon-kutusu size-9 rounded-xl text-sm"
      :style="{ '--ikon-renk': `var(--p-${renk}-500)` }"
      aria-hidden="true"
      ><i :class="ikon"
    /></span>
    <span class="min-w-0 flex-1 text-left">
      <span class="block truncate font-bold text-surface-900">{{ baslik }}</span>
      <span v-if="not" class="block truncate text-xs font-normal text-surface-500">{{ not }}</span>
    </span>
    <span v-if="deger" class="shrink-0 font-bold text-surface-900 tabular-nums">{{ deger }}</span>
  </span>
</template>

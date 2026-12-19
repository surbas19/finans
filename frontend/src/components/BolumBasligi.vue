<script setup lang="ts">
/**
 * Kart içi bölüm başlığı (tasarım dili): solda degrade ikon kutusu, kalın başlık, sağda isteğe bağlı yuva.
 * Renk `renk` ile verilir (CSS değişkeni, ör. `var(--p-amber-500)`); verilmezse turkuaz.
 */
defineProps<{ ikon: string; baslik: string; renk?: string }>()
</script>

<template>
  <header class="flex items-center gap-2.5">
    <span
      class="ikon-kutusu size-8 shrink-0 rounded-xl text-sm"
      :style="renk ? { '--ikon-renk': renk } : undefined"
      ><i :class="ikon" aria-hidden="true"
    /></span>
    <h2 class="min-w-0 flex-1 truncate text-base font-extrabold text-surface-900">
      {{ baslik }}
    </h2>
    <slot />
  </header>
</template>

<script setup lang="ts">
/** Özet kartlarındaki not kutusu (işlem / tasarruf): not yoksa "Not eklenmemiş", düzenlenebilirse nereden ekleneceği. */
defineProps<{ not: string | null | undefined; duzenlenebilir?: boolean }>()
</script>

<template>
  <section class="rounded-2xl bg-surface-100 p-3.5" data-test="ozet-not">
    <p class="mb-0.5 flex items-center gap-1.5 text-xs font-semibold text-surface-500">
      <i class="pi pi-file-edit" aria-hidden="true" /> Not
    </p>
    <p v-if="not" class="text-sm whitespace-pre-line text-surface-800">{{ not }}</p>
    <p v-else class="text-sm text-surface-500">
      Not eklenmemiş.<template v-if="duzenlenebilir"> Düzenle'den ekleyebilirsiniz.</template>
    </p>
  </section>
</template>

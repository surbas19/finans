<script setup lang="ts">
import KartEtiketi from '@/components/aile/KartEtiketi.vue'
import type { TaksitKalemi } from '@/api/aile'
import { useAileStore } from '@/stores/aile'
import { tl } from '@/utils/bicim'
import { kartRengiCss } from '@/utils/kartRengi'

/**
 * Taksit takibinde tek satır: açıklama, kart, n/N, aya düşen; altında bu aydan sonra kalan. Son taksit ve tahmini
 * (ekstre yüklenmedi, önceki ekstreden ilerletildi) rozetle gösterilir.
 */
defineProps<{ kalem: TaksitKalemi }>()
const aile = useAileStore()
</script>

<template>
  <li
    class="flex items-center justify-between gap-3 border-l-4 py-2 pl-3"
    :style="{ borderLeftColor: kartRengiCss(aile.kart(kalem.kart_id) ?? { id: kalem.kart_id }) }"
    data-test="taksit-kalemi"
  >
    <span class="min-w-0 flex-1">
      <span class="block truncate font-semibold">{{ kalem.aciklama }}</span>
      <span class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs text-surface-500">
        <KartEtiketi :kart-id="kalem.kart_id" :ad="kalem.kart_ad" />
        <span>·</span>
        <span class="tabular-nums" data-test="taksit-no"
          >{{ kalem.taksit_no ?? '?' }}/{{ kalem.taksit_sayisi }}</span
        >
        <span
          v-if="kalem.son"
          class="rounded-full bg-green-100 px-1.5 font-semibold text-green-700"
          data-test="son-taksit"
          >son taksit</span
        >
        <span
          v-if="kalem.tahmini"
          class="rounded-full bg-amber-100 px-1.5 font-semibold text-amber-700"
          title="Bu ayın ekstresi yüklenmedi; önceki ekstreden tahmin edildi"
          data-test="tahmini"
          >tahmini</span
        >
      </span>
    </span>
    <span class="shrink-0 text-right">
      <span class="block font-semibold tabular-nums">{{ tl(kalem.aya_dusen) }}</span>
      <span
        v-if="kalem.kalan_tutar !== null && kalem.kalan_adet"
        class="block text-xs text-surface-500 tabular-nums"
        >kalan {{ kalem.kalan_adet }} · {{ kalem.kalan_tahmini ? '~' : ''
        }}{{ tl(kalem.kalan_tutar) }}</span
      >
    </span>
  </li>
</template>

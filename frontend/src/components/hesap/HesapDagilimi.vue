<script setup lang="ts">
import { computed } from 'vue'
import type { Pozisyon } from '@/api/finans'
import { tl } from '@/utils/bicim'
import { grupDagilimi, pay, payMetni } from '@/utils/varlikGorunumu'

/**
 * Varlık dağılımı: solda halka (ortada hesap değeri), sağda Hisse / Altın / Döviz / Nakit / Diğer; renk, tutar,
 * yüzde. Yalnız toplama dahil satırlar sayılır (hesap değeriyle aynı kural).
 */
const props = defineProps<{ pozisyonlar: Pozisyon[]; hesapDegeri: number }>()

const gruplar = computed(() => grupDagilimi(props.pozisyonlar))
const toplam = computed(() => gruplar.value.reduce((t, g) => t + g.deger, 0))

/** Halka dilimleri: çevre 100 birim (r = 15.9155), aralarında ince boşluk */
const dilimler = computed(() => {
  let baslangic = 0
  return gruplar.value.map((g) => {
    const uzunluk = toplam.value > 0 ? (g.deger / toplam.value) * 100 : 0
    const d = {
      ...g,
      dasharray: `${Math.max(0, uzunluk - (gruplar.value.length > 1 ? 0.6 : 0))} ${100 - uzunluk + (gruplar.value.length > 1 ? 0.6 : 0)}`,
      offset: 25 - baslangic,
    }
    baslangic += uzunluk
    return d
  })
})
</script>

<template>
  <section class="kart p-4" data-test="hesap-dagilimi">
    <h2 class="mb-3 text-base font-extrabold tracking-tight text-surface-900">Varlık Dağılımı</h2>
    <p v-if="!gruplar.length" class="text-sm text-surface-500">
      Dağılım için değeri olan varlık yok.
    </p>
    <div v-else class="flex items-center gap-4">
      <div class="relative aspect-square w-[40%] max-w-40 min-w-32 shrink-0">
        <svg
          viewBox="0 0 42 42"
          class="h-full w-full -rotate-0"
          role="img"
          aria-label="Varlık dağılımı"
        >
          <circle
            cx="21"
            cy="21"
            r="15.9155"
            fill="none"
            stroke="var(--p-surface-100)"
            stroke-width="5"
          />
          <circle
            v-for="d in dilimler"
            :key="d.grup"
            cx="21"
            cy="21"
            r="15.9155"
            fill="none"
            :stroke="`var(${d.renk})`"
            stroke-width="5"
            :stroke-dasharray="d.dasharray"
            :stroke-dashoffset="d.offset"
          />
        </svg>
        <div class="absolute inset-0 flex flex-col items-center justify-center text-center">
          <span class="px-1 text-xs leading-tight font-extrabold text-surface-900 tabular-nums">{{
            tl(hesapDegeri)
          }}</span>
          <span class="text-xs text-surface-600">Toplam</span>
        </div>
      </div>
      <ul class="flex min-w-0 flex-1 flex-col gap-2.5 text-sm">
        <li
          v-for="g in gruplar"
          :key="g.grup"
          class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-2"
          data-test="dagilim-satiri"
        >
          <span class="h-3 w-3 rounded-full" :style="{ background: `var(${g.renk})` }" />
          <span class="min-w-0">
            <span class="block truncate text-surface-800">{{ g.etiket }}</span>
            <span class="block text-xs font-semibold text-surface-900 tabular-nums">{{
              tl(g.deger)
            }}</span>
          </span>
          <span class="text-surface-600 tabular-nums">{{ payMetni(pay(g.deger, toplam)) }}</span>
        </li>
      </ul>
    </div>
  </section>
</template>

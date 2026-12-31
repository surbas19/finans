<script setup lang="ts">
import { computed } from 'vue'
import type { OGunBugun } from '@/api/finans'
import { fiyat, isaretliTl, tl, yuzde } from '@/utils/bicim'
import { farkOzeti } from '@/utils/oGunBugun'

/**
 * "O gün → bugün" kutuları ve fark şeridi (tasarruf özeti; işlem özeti `DegerYolu` kullanır). Farkın okunuşu `farkOzeti`.
 */
const props = defineProps<{
  karsilastirma: OGunBugun
  satis?: boolean
  /** "50 lot", "2 gram" */
  miktarMetni: string
  /** O günün birim fiyatı; yoksa `oGunAlt` ya da "fiyat bilinmiyor" */
  oGunFiyat: number | null
  oGunAlt?: string
}>()

const ozet = computed(() => farkOzeti(props.karsilastirma, props.satis))
const TON_SINIFI = {
  iyi: 'bg-emerald-50 text-emerald-700',
  kotu: 'bg-red-50 text-red-700',
  notr: 'bg-surface-100 text-surface-600',
} as const

function carpim(birimFiyat: number | null, yedek = 'fiyat bilinmiyor'): string {
  return birimFiyat === null ? yedek : `${props.miktarMetni} × ${fiyat(birimFiyat)}`
}
</script>

<template>
  <section class="kart flex flex-col gap-3 p-3.5">
    <div class="grid grid-cols-[minmax(0,1fr)_1.5rem_minmax(0,1fr)] items-center gap-1.5">
      <div class="rounded-2xl bg-surface-100 p-3" data-test="ozet-o-gun">
        <p class="text-xs text-surface-500">{{ satis ? 'O gün (satış)' : 'O gün (alış)' }}</p>
        <p class="text-lg font-extrabold text-surface-900 tabular-nums">
          {{ tl(karsilastirma.o_gun) }}
        </p>
        <p class="truncate text-xs text-surface-500 tabular-nums">
          {{ carpim(oGunFiyat, oGunAlt) }}
        </p>
      </div>
      <i class="pi pi-arrow-right text-center text-surface-400" aria-hidden="true" />
      <div class="rounded-2xl bg-surface-100 p-3" data-test="ozet-bugun">
        <p class="text-xs text-surface-500">{{ satis ? 'Bugün olsaydı' : 'Bugün' }}</p>
        <p class="text-lg font-extrabold text-surface-900 tabular-nums">
          {{ tl(karsilastirma.bugun) }}
        </p>
        <p class="truncate text-xs text-surface-500 tabular-nums">
          {{ carpim(karsilastirma.guncel_fiyat) }}
        </p>
      </div>
    </div>
    <div
      class="flex items-center gap-2.5 rounded-2xl px-3.5 py-3"
      :class="TON_SINIFI[ozet.ton]"
      :data-ton="ozet.ton"
      data-test="ozet-fark"
    >
      <i
        v-if="ozet.ton !== 'notr'"
        :class="(karsilastirma.fark ?? 0) > 0 ? 'pi pi-arrow-up' : 'pi pi-arrow-down'"
        aria-hidden="true"
      />
      <p class="min-w-0 flex-1 text-sm">{{ ozet.metin }}</p>
      <p v-if="ozet.fark !== null" class="text-right tabular-nums">
        <span class="block text-lg leading-tight font-extrabold">{{ isaretliTl(ozet.fark) }}</span>
        <span v-if="ozet.yuzde !== null" class="text-xs font-semibold">{{
          yuzde(ozet.yuzde)
        }}</span>
      </p>
    </div>
  </section>
</template>

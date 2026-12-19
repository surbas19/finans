<script setup lang="ts">
import { computed } from 'vue'
import type { OGunBugun } from '@/api/finans'
import { fiyat, isaretliTl, tl, yuzde } from '@/utils/bicim'

/**
 * "O gün → bugün" kutuları ve fark şeridi (işlem özeti ve tasarruf özeti ortak; hesap sunucuda).
 * Alışta fark = bugün − o gün: kâr yeşil, zarar kırmızı. Satışta şeritte satışın etkisi (o gün − bugün): fiyat sonra
 * düştüyse artı yeşil, yükseldiyse eksi kırmızı ("satmasaydınız").
 */
const props = defineProps<{
  karsilastirma: OGunBugun
  satis?: boolean
  /** "50 pay", "2 gram" */
  miktarMetni: string
  /** O günün birim fiyatı; yoksa `oGunAlt` ya da "fiyat bilinmiyor" */
  oGunFiyat: number | null
  oGunAlt?: string
}>()

const ton = computed<'iyi' | 'kotu' | 'notr'>(() => {
  const f = props.karsilastirma.fark
  if (f === null || Math.abs(f) < 0.05) return 'notr'
  const yukseldi = f > 0

  return props.satis ? (yukseldi ? 'kotu' : 'iyi') : yukseldi ? 'iyi' : 'kotu'
})
const TON_SINIFI = {
  iyi: 'bg-emerald-50 text-emerald-700',
  kotu: 'bg-red-50 text-red-700',
  notr: 'bg-surface-100 text-surface-600',
} as const

const farkMetni = computed(() => {
  const k = props.karsilastirma
  if (k.fark === null) {
    return k.o_gun === null
      ? 'Alış fiyatı bilinmiyor; fark hesaplanamaz.'
      : 'Güncel fiyat yok; fark hesaplanamaz.'
  }
  if (ton.value === 'notr') return 'Fiyat aynı; fark yok.'
  if (props.satis) {
    return ton.value === 'kotu'
      ? 'Satıştan sonra fiyat yükseldi; satmasaydınız bu kadar fazla olurdu'
      : 'Satıştan sonra fiyat düştü; satış bu kadar avantajlı oldu'
  }

  return ton.value === 'iyi' ? 'Bugünkü fiyatla kâr' : 'Bugünkü fiyatla zarar'
})

const yon = computed(() => (props.satis ? -1 : 1))
const gosterilenFark = computed(() => (props.karsilastirma.fark ?? 0) * yon.value)
const gosterilenYuzde = computed(() =>
  props.karsilastirma.fark_yuzde === null ? null : props.karsilastirma.fark_yuzde * yon.value,
)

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
      :class="TON_SINIFI[ton]"
      :data-ton="ton"
      data-test="ozet-fark"
    >
      <i
        v-if="ton !== 'notr'"
        :class="(karsilastirma.fark ?? 0) > 0 ? 'pi pi-arrow-up' : 'pi pi-arrow-down'"
        aria-hidden="true"
      />
      <p class="min-w-0 flex-1 text-sm">{{ farkMetni }}</p>
      <p v-if="karsilastirma.fark !== null && ton !== 'notr'" class="text-right tabular-nums">
        <span class="block text-lg leading-tight font-extrabold">{{
          isaretliTl(gosterilenFark)
        }}</span>
        <span v-if="gosterilenYuzde !== null" class="text-xs font-semibold">{{
          yuzde(gosterilenYuzde)
        }}</span>
      </p>
    </div>
  </section>
</template>

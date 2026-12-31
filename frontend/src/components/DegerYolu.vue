<script setup lang="ts">
import { computed } from 'vue'
import type { OGunBugun } from '@/api/finans'
import { fiyat, isaretliTl, tl, yuzde } from '@/utils/bicim'
import { farkOzeti } from '@/utils/oGunBugun'

/**
 * "Değer yolu" (kullanıcı seçimi 2026-12-31): o günün tutarını bugünküne bağlayan çizgi ve altında fark. Çizgi yalnız iki
 * noktayı bağlar (aradaki fiyat hareketi değildir); yönü değerin yönü, rengi farkın iyi / kötü oluşudur. Tutarlardan biri
 * bilinmiyorsa çizgi yoktur.
 */
const props = defineProps<{ karsilastirma: OGunBugun; satis?: boolean }>()

const ozet = computed(() => farkOzeti(props.karsilastirma, props.satis))
const cizgili = computed(
  () => props.karsilastirma.o_gun !== null && props.karsilastirma.bugun !== null,
)
/** Değer yükseldi / düştü / aynı: çizginin uçları ve yazıların yeri */
const yon = computed(() => {
  const f = props.karsilastirma.fark ?? 0

  return Math.abs(f) < 0.05 ? 0 : f > 0 ? 1 : -1
})
const yol = computed(() => {
  const a = 74 + 30 * yon.value
  const b = 74 - 30 * yon.value

  return `M0 ${a}C120 ${a} 210 ${b} 330 ${b}`
})
const YAZI = { iyi: 'text-emerald-700', kotu: 'text-red-700', notr: 'text-surface-600' } as const
</script>

<template>
  <div class="flex flex-col gap-3">
    <div
      class="relative overflow-hidden rounded-2xl border border-surface-200 bg-surface-50 tabular-nums"
      :class="cizgili ? 'h-37' : 'flex items-end justify-between gap-3 p-4'"
    >
      <svg
        v-if="cizgili"
        viewBox="0 0 330 148"
        preserveAspectRatio="none"
        class="deger-yolu-cizgi absolute inset-0 h-full w-full"
        :class="YAZI[ozet.ton]"
        aria-hidden="true"
        data-test="deger-yolu"
        :data-yon="yon"
      >
        <path :d="`${yol}V148H0Z`" fill="currentColor" opacity="0.13" />
        <path
          :d="yol"
          fill="none"
          stroke="currentColor"
          stroke-width="3"
          vector-effect="non-scaling-stroke"
        />
      </svg>
      <div
        class="text-xs text-surface-600"
        :class="
          cizgili ? ['absolute left-3.5', yon < 0 ? 'top-18.5' : yon > 0 ? 'top-8' : 'top-5'] : ''
        "
        data-test="ozet-o-gun"
      >
        {{ satis ? 'O gün (satış)' : 'O gün (alış)' }}
        <b class="block text-lg leading-snug font-extrabold text-surface-900">{{
          tl(karsilastirma.o_gun)
        }}</b>
      </div>
      <div
        class="text-right text-xs text-surface-600"
        :class="
          cizgili
            ? [
                'deger-yolu-bugun absolute right-3.5',
                yon < 0 ? 'top-5.5' : yon > 0 ? 'top-19' : 'top-21',
              ]
            : ''
        "
        data-test="ozet-bugun"
      >
        {{ satis ? 'Bugün olsaydı' : 'Bugün'
        }}<template v-if="karsilastirma.guncel_fiyat !== null">
          · {{ fiyat(karsilastirma.guncel_fiyat) }}</template
        >
        <b class="block text-lg leading-snug font-extrabold text-surface-900">{{
          tl(karsilastirma.bugun)
        }}</b>
      </div>
    </div>
    <div
      class="flex flex-wrap items-center justify-between gap-x-3"
      :class="YAZI[ozet.ton]"
      :data-ton="ozet.ton"
      data-test="ozet-fark"
    >
      <p class="min-w-0 flex-[1_1_9rem] text-sm font-semibold">{{ ozet.metin }}</p>
      <p v-if="ozet.fark !== null" class="ml-auto text-right tabular-nums">
        <span
          class="block text-2xl leading-tight font-extrabold tracking-tight whitespace-nowrap"
          >{{ isaretliTl(ozet.fark) }}</span
        >
        <span v-if="ozet.yuzde !== null" class="text-sm font-bold">{{ yuzde(ozet.yuzde) }}</span>
      </p>
    </div>
  </div>
</template>

<style scoped>
/* Pencere kayarken çizgi soldan sağa çizilir, sonra bugünün değeri belirir (hareketi azaltta anlık: hareket.css) */
@keyframes deger-yolu-ciz {
  from {
    clip-path: inset(0 100% 0 0);
  }
  to {
    clip-path: inset(0);
  }
}
@keyframes deger-yolu-bugun {
  from {
    opacity: 0;
    transform: translateX(-10px);
  }
}
.deger-yolu-cizgi {
  animation: deger-yolu-ciz 340ms var(--egri-standart) 200ms backwards;
}
.deger-yolu-bugun {
  animation: deger-yolu-bugun 180ms var(--egri-cikis) 380ms backwards;
}
</style>

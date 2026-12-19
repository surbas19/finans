<script setup lang="ts">
import { computed, ref } from 'vue'
import Chart from 'primevue/chart'
import Select from 'primevue/select'
import Skeleton from 'primevue/skeleton'
import type { PerformansNoktasi } from '@/api/finans'
import { temaSurumu } from '@/composables/useTema'
import { tarih, tl } from '@/utils/bicim'
import { donemGetirisi, sonGunler } from '@/utils/varlikGorunumu'

/**
 * Performans: başlıkta dönem seçici, çizgi grafik (hesap değeri), altında 1A / 3A / 1Y / Tümü ve her dönemin getirisi
 * (dönem K/Z / dönem başı değer). Tek seri ("Tümü") gelir, dönemler istemcide kesilir.
 */
const props = defineProps<{ seri: PerformansNoktasi[] | null }>()

const DONEMLER = [
  { deger: '1A', etiket: '1A', uzun: '1 Ay', gun: 31 },
  { deger: '3A', etiket: '3A', uzun: '3 Ay', gun: 92 },
  { deger: '1Y', etiket: '1Y', uzun: '1 Yıl', gun: 366 },
  { deger: 'T', etiket: 'Tümü', uzun: 'Tümü', gun: null },
] as const
type Donem = (typeof DONEMLER)[number]['deger']
const donem = ref<Donem>('3A')

const kesitler = computed(() =>
  DONEMLER.map((d) => {
    const noktalar = props.seri ? sonGunler(props.seri, d.gun) : []
    return { ...d, noktalar, getiri: donemGetirisi(noktalar) }
  }),
)
const secili = computed(() => kesitler.value.find((k) => k.deger === donem.value)!)

function css(degisken: string, yedek: string): string {
  void temaSurumu.value
  return getComputedStyle(document.documentElement).getPropertyValue(degisken).trim() || yedek
}

const data = computed(() => {
  const n = secili.value.noktalar
  const ana = css('--p-emerald-400', '#34d399')
  return {
    labels: n.map((x) => tarih(x.tarih)),
    datasets: [
      {
        data: n.map((x) => x.deger),
        borderColor: ana,
        borderWidth: 2,
        tension: 0.3,
        pointRadius: 0,
        pointHoverRadius: 3,
        fill: true,
        backgroundColor: (ctx: {
          chart: { ctx: CanvasRenderingContext2D; chartArea?: { top: number; bottom: number } }
        }) => {
          const alan = ctx.chart.chartArea
          if (!alan) return `${ana}33`
          const g = ctx.chart.ctx.createLinearGradient(0, alan.top, 0, alan.bottom)
          g.addColorStop(0, `${ana}59`)
          g.addColorStop(1, `${ana}00`)
          return g
        },
      },
    ],
  }
})

const options = computed(() => ({
  maintainAspectRatio: false,
  animation: window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ? false : undefined,
  interaction: { intersect: false, mode: 'index' as const },
  plugins: {
    legend: { display: false },
    tooltip: { callbacks: { label: (c: { parsed: { y: number } }) => tl(c.parsed.y) } },
  },
  scales: { x: { display: false }, y: { display: false } },
}))

function yuzdeMetni(d: number | null): string {
  if (d === null) return '—'
  const m = Math.abs(d).toLocaleString('tr-TR', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })
  return `${d > 0.005 ? '+' : d < -0.005 ? '-' : ''}%${m}`
}
</script>

<template>
  <section class="kart flex flex-col p-4" data-test="hesap-performansi">
    <header class="mb-2 flex items-center justify-between gap-2">
      <h2 class="text-base font-extrabold tracking-tight text-surface-900">Performans</h2>
      <Select
        v-model="donem"
        :options="[...DONEMLER]"
        option-label="uzun"
        option-value="deger"
        size="small"
        class="!rounded-full !border-0 !bg-surface-100"
        aria-label="Dönem"
      />
    </header>
    <Skeleton v-if="!seri" height="8rem" border-radius="1rem" />
    <p v-else-if="secili.noktalar.length < 2" class="py-8 text-center text-sm text-surface-500">
      Bu dönem için yeterli veri yok.
    </p>
    <div v-else class="h-32">
      <Chart type="line" :data="data" :options="options" class="h-full" />
    </div>
    <div
      class="mt-3 grid grid-cols-4 gap-1 rounded-2xl bg-surface-50 p-1"
      role="tablist"
      aria-label="Performans dönemi"
    >
      <button
        v-for="k in kesitler"
        :key="k.deger"
        type="button"
        role="tab"
        class="flex flex-col items-center rounded-xl px-1 py-1.5 transition-colors"
        :class="k.deger === donem ? 'secili-donem text-white' : 'hover:bg-surface-100'"
        :aria-selected="k.deger === donem"
        :data-test="`donem-${k.deger}`"
        @click="donem = k.deger"
      >
        <span class="text-sm font-bold" :class="k.deger === donem ? '' : 'text-surface-900'">{{
          k.etiket
        }}</span>
        <span
          class="text-sm font-bold tabular-nums"
          :class="
            k.deger === donem
              ? ''
              : (k.getiri ?? 0) < -0.005
                ? 'text-red-600'
                : (k.getiri ?? 0) > 0.005
                  ? 'text-emerald-600'
                  : 'text-surface-500'
          "
          >{{ yuzdeMetni(k.getiri) }}</span
        >
      </button>
    </div>
  </section>
</template>

<style scoped>
.secili-donem {
  background: color-mix(in srgb, var(--p-teal-600) 75%, black);
}
</style>

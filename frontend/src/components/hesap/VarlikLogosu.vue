<script setup lang="ts">
import { computed } from 'vue'
import type { Varlik } from '@/api/finans'

/**
 * Varlığın yuvarlak görseli. Hisse: `assets/logolar/{KOD}.svg|png` (uygulamayla gelir, dış istek yok; şirketlerin sitelerindeki simgeler); logosu
 * olmayan hissede nötr baş harf dairesi. Altın türleri (külçe, sikke, bilezik), gümüş, döviz, nakit, fon, kripto ve
 * BES için çizilmiş simgeler. Renkler tema değişkenlerinden.
 */
const props = withDefaults(defineProps<{ varlik: Pick<Varlik, 'tur' | 'kod'>; boyut?: number }>(), {
  boyut: 44,
})

const LOGOLAR = import.meta.glob<string>('@/assets/logolar/*.{svg,png,webp}', {
  eager: true,
  // Gömülmez, ayrı dosyadır: çok logo var, yalnız ekrandakiler indirilir
  query: '?url&no-inline',
  import: 'default',
})
const logoAdresi = new Map<string, string>(
  Object.entries(LOGOLAR).map(([yol, adres]) => [
    yol
      .split('/')
      .pop()!
      .replace(/\.[a-z]+$/, '')
      .toUpperCase(),
    adres,
  ]),
)

const SIKKELER = new Set(['CEYREK', 'YARIM', 'TAM', 'CUMHURIYET', 'ATA'])
const DOVIZ_ISARETI: Record<string, string> = {
  USD: '$',
  EUR: '€',
  GBP: '£',
  CHF: '₣',
  JPY: '¥',
  RUB: '₽',
}

type Cesit = 'logo' | 'kulce' | 'sikke' | 'bilezik' | 'gumus' | 'doviz' | 'harf' | 'simge'

const cesit = computed<Cesit>(() => {
  const { tur, kod } = props.varlik
  if (logoAdresi.has(kod.toUpperCase())) return 'logo'
  if (tur === 'altin') {
    if (kod === 'GUMUS') return 'gumus'
    if (kod === 'AYAR22') return 'bilezik'
    if (SIKKELER.has(kod)) return 'sikke'
    return 'kulce'
  }
  if (tur === 'doviz') return 'doviz'
  if (tur === 'hisse') return 'harf'
  return 'simge'
})

const SIMGE: Record<string, { ikon: string; renk: string }> = {
  nakit: { ikon: 'pi pi-wallet', renk: '--p-violet-500' },
  fon: { ikon: 'pi pi-briefcase', renk: '--p-indigo-500' },
  kripto: { ikon: 'pi pi-bitcoin', renk: '--p-orange-500' },
  bes: { ikon: 'pi pi-shield', renk: '--p-rose-500' },
}
const simge = computed(
  () => SIMGE[props.varlik.tur] ?? { ikon: 'pi pi-circle', renk: '--p-surface-400' },
)
const kutu = computed(() => ({ width: `${props.boyut}px`, height: `${props.boyut}px` }))
</script>

<template>
  <span
    class="relative inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full"
    :style="kutu"
    :data-cesit="cesit"
    data-test="varlik-logosu"
    aria-hidden="true"
  >
    <!-- Şirket logosu: beyaz daire içinde, oranı korunur -->
    <span
      v-if="cesit === 'logo'"
      class="flex h-full w-full items-center justify-center rounded-full p-1 ring-1 ring-surface-200"
      style="background: white"
    >
      <img
        :src="logoAdresi.get(varlik.kod.toUpperCase())"
        alt=""
        class="h-full w-full object-contain"
        loading="lazy"
      />
    </span>

    <!-- Külçe altın -->
    <svg v-else-if="cesit === 'kulce'" viewBox="0 0 48 48" class="h-full w-full">
      <path d="M8 33 L14 21 H34 L40 33 Z" fill="var(--p-amber-500)" />
      <path d="M14 21 H34 L31 15 H17 Z" fill="var(--p-amber-300)" />
      <path d="M8 33 H40 L37 37 H11 Z" fill="var(--p-amber-600)" />
      <path d="M18 17 H28" stroke="var(--p-yellow-100)" stroke-width="1.6" stroke-linecap="round" />
      <path
        d="M16 25 L19 25"
        stroke="var(--p-yellow-100)"
        stroke-width="1.6"
        stroke-linecap="round"
      />
    </svg>

    <!-- Sikke (çeyrek, yarım, tam, Cumhuriyet, Ata) -->
    <svg v-else-if="cesit === 'sikke'" viewBox="0 0 48 48" class="h-full w-full">
      <circle cx="24" cy="24" r="20" fill="var(--p-amber-500)" />
      <circle cx="24" cy="24" r="16" fill="var(--p-amber-400)" />
      <circle
        cx="24"
        cy="24"
        r="12"
        fill="none"
        stroke="var(--p-amber-600)"
        stroke-width="1.4"
        stroke-dasharray="2 2"
      />
      <path
        d="M19 20 a6 6 0 1 0 10 0"
        fill="none"
        stroke="var(--p-amber-600)"
        stroke-width="1.8"
        stroke-linecap="round"
      />
    </svg>

    <!-- Bilezik -->
    <svg v-else-if="cesit === 'bilezik'" viewBox="0 0 48 48" class="h-full w-full">
      <ellipse
        cx="24"
        cy="26"
        rx="18"
        ry="10"
        fill="none"
        stroke="var(--p-amber-600)"
        stroke-width="6"
      />
      <ellipse
        cx="24"
        cy="24"
        rx="18"
        ry="10"
        fill="none"
        stroke="var(--p-amber-400)"
        stroke-width="5"
      />
      <path
        d="M10 21 Q24 12 38 21"
        fill="none"
        stroke="var(--p-yellow-100)"
        stroke-width="1.4"
        stroke-linecap="round"
      />
    </svg>

    <!-- Gümüş külçe -->
    <svg v-else-if="cesit === 'gumus'" viewBox="0 0 48 48" class="h-full w-full">
      <path d="M8 33 L14 21 H34 L40 33 Z" fill="var(--p-slate-400)" />
      <path d="M14 21 H34 L31 15 H17 Z" fill="var(--p-slate-300)" />
      <path d="M8 33 H40 L37 37 H11 Z" fill="var(--p-slate-500)" />
      <path d="M18 17 H28" stroke="var(--p-slate-100)" stroke-width="1.6" stroke-linecap="round" />
    </svg>

    <!-- Döviz: yeşil daire içinde para işareti -->
    <span
      v-else-if="cesit === 'doviz'"
      class="flex h-full w-full items-center justify-center rounded-full bg-emerald-600 font-bold text-white"
      :style="{ fontSize: `${boyut * 0.55}px` }"
      >{{ DOVIZ_ISARETI[varlik.kod] ?? varlik.kod.slice(0, 1) }}</span
    >

    <!-- Logosu olmayan hisse: nötr baş harfler -->
    <span
      v-else-if="cesit === 'harf'"
      class="flex h-full w-full items-center justify-center rounded-full bg-surface-100 font-bold text-surface-600 ring-1 ring-surface-200"
      :style="{ fontSize: `${boyut * 0.3}px` }"
      >{{ varlik.kod.slice(0, 2) }}</span
    >

    <span
      v-else
      class="flex h-full w-full items-center justify-center rounded-full text-white"
      :style="{ background: `var(${simge.renk})`, fontSize: `${boyut * 0.42}px` }"
    >
      <i :class="simge.ikon" :style="{ fontSize: 'inherit' }" />
    </span>
  </span>
</template>

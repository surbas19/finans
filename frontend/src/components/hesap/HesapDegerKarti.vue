<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import type { HesapOzeti, PerformansNoktasi } from '@/api/finans'
import { isaretliTl, tl } from '@/utils/bicim'
import { donemGetirisi, sonGunler } from '@/utils/varlikGorunumu'

/**
 * Hesap değeri kartı (koyu petrol yeşili): değer, göz düğmesiyle gizle / göster (localStorage), günlük değişim hapı,
 * "Son 7 Gün" getirisi ve sağda son 31 günün eğrisi. Zemin `color-mix` ile iki temada da koyudur.
 */
const props = defineProps<{ hesap: HesapOzeti; seri: PerformansNoktasi[] | null }>()

const GIZLI_ANAHTARI = 'finans-hesap-gizli'
const gizli = ref(localStorage.getItem(GIZLI_ANAHTARI) === '1')
watch(gizli, (v) => localStorage.setItem(GIZLI_ANAHTARI, v ? '1' : '0'))

const gizle = (metin: string) => (gizli.value ? '••••••' : metin)

const yediGun = computed(() => (props.seri ? donemGetirisi(sonGunler(props.seri, 7)) : null))
const gunlukYuzde = computed(() => props.hesap.gunluk_yuzde ?? null)
const dusus = computed(() => props.hesap.gunluk_degisim < -0.005)

/** Son 31 günün değer eğrisi: 200 × 80 kutuda çizgi ve altında degrade alan */
const egri = computed(() => {
  const noktalar = props.seri ? sonGunler(props.seri, 31) : []
  if (noktalar.length < 2) return null
  const degerler = noktalar.map((n) => n.deger)
  const enAz = Math.min(...degerler)
  const enCok = Math.max(...degerler)
  const aralik = enCok - enAz || 1
  const xy = degerler.map((d, i) => [
    (i / (degerler.length - 1)) * 200,
    72 - ((d - enAz) / aralik) * 56,
  ])
  const cizgi = xy.map(([x, y], i) => `${i ? 'L' : 'M'}${x!.toFixed(1)} ${y!.toFixed(1)}`).join(' ')

  return { cizgi, alan: `${cizgi} L200 80 L0 80 Z` }
})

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
  <section
    class="hesap-deger-karti relative overflow-hidden rounded-3xl"
    data-test="hesap-deger-karti"
  >
    <svg
      v-if="egri"
      class="pointer-events-none absolute right-0 bottom-0 h-[72%] w-[62%]"
      viewBox="0 0 200 80"
      preserveAspectRatio="none"
      aria-hidden="true"
    >
      <defs>
        <linearGradient id="hesapEgriAlan" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stop-color="var(--p-emerald-400)" stop-opacity="0.45" />
          <stop offset="100%" stop-color="var(--p-emerald-400)" stop-opacity="0" />
        </linearGradient>
      </defs>
      <path :d="egri.alan" fill="url(#hesapEgriAlan)" />
      <path
        :d="egri.cizgi"
        fill="none"
        stroke="var(--p-emerald-400)"
        stroke-width="2"
        vector-effect="non-scaling-stroke"
      />
    </svg>

    <div class="relative flex items-start justify-between gap-2 px-4 pt-3.5 pb-4">
      <div class="min-w-0">
        <p class="flex items-center gap-1.5 text-sm font-medium text-white/85">
          Hesap Değeri
          <button
            type="button"
            class="flex h-6 w-6 items-center justify-center rounded-full text-white/85 hover:bg-white/10"
            :aria-label="gizli ? 'Tutarları göster' : 'Tutarları gizle'"
            :aria-pressed="gizli"
            data-test="deger-gizle"
            @click="gizli = !gizli"
          >
            <i :class="gizli ? 'pi pi-eye-slash' : 'pi pi-eye'" />
          </button>
        </p>
        <p
          class="text-[1.75rem] leading-tight font-extrabold tracking-tight text-white tabular-nums min-[400px]:text-[1.95rem]"
          data-test="hesap-degeri"
        >
          {{ gizle(tl(hesap.deger)) }}
        </p>
        <p
          class="mt-1.5 inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-bold tabular-nums"
          :class="dusus ? 'bg-red-50 text-red-600' : 'bg-emerald-50 text-emerald-700'"
          data-test="gunluk-hap"
        >
          <i :class="dusus ? 'pi pi-caret-down' : 'pi pi-caret-up'" class="text-xs" />
          {{ gizle(isaretliTl(hesap.gunluk_degisim)) }}
          <span v-if="gunlukYuzde !== null">({{ yuzdeMetni(gunlukYuzde) }})</span>
        </p>
      </div>
      <div
        class="shrink-0 rounded-xl border border-white/25 bg-white/5 px-2.5 py-1 text-center"
        data-test="yedi-gun"
      >
        <p class="text-xs text-white/80">Son 7 Gün</p>
        <p
          class="text-base font-extrabold tabular-nums"
          :class="(yediGun ?? 0) < -0.005 ? 'kart-kirmizi' : 'kart-yesil'"
        >
          {{ yuzdeMetni(yediGun) }}
        </p>
      </div>
    </div>
  </section>
</template>

<style scoped>
/* Koyu petrol yeşili: ana rengin orta basamağı siyahla karıştırılır (koyu temada da koyu kalır) */
.hesap-deger-karti {
  background:
    radial-gradient(
      120% 140% at 100% 100%,
      color-mix(in srgb, var(--p-teal-500) 45%, transparent),
      transparent 60%
    ),
    linear-gradient(
      135deg,
      color-mix(in srgb, var(--p-teal-600) 62%, black) 0%,
      color-mix(in srgb, var(--p-teal-600) 78%, black) 100%
    );
  box-shadow: 0 18px 36px -20px color-mix(in srgb, var(--p-teal-600) 70%, black);
}
.kart-yesil {
  color: color-mix(in srgb, var(--p-emerald-500) 55%, white);
}
.kart-kirmizi {
  color: color-mix(in srgb, var(--p-red-500) 45%, white);
}
</style>

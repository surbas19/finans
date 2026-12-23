<script setup lang="ts">
import { computed, ref } from 'vue'
import AkiskanTutar from '@/components/AkiskanTutar.vue'
import type { AylikOzet, ParaOlayi } from '@/api/aile'
import {
  butceDilimleri,
  GUN_YARICAPI,
  gunAcisi,
  gunIsaretleri,
  KUTU,
  nokta,
  yay,
  yuzdeIyelik,
  type DilimAdi,
  type GunIsareti,
  type OlayTonu,
} from '@/utils/aySaati'
import { bugun, tl } from '@/utils/bicim'
import { donemEtiketi, gunSayisi as ayinGunSayisi } from '@/utils/donem'
import { gunAy } from '@/utils/fatura'

/**
 * Ay saati (ana sayfa, kullanıcı seçimi 2026-12-23 "1"): dış çember ayın günleri (geçen günler yeşil, bugün büyük nokta
 * ve ibre), olayı olan günlerde işaret (yuvarlak çıkacak, köşeli girecek, ✓ bitti, kırmızı gecikti); iç halka gelirin
 * gider / tasarruf / kalan dilimleri, ortada seçili dilim. İşarete dokununca o gün seçilir (`gun`), alttaki üç düğme
 * ortadaki dilimi değiştirir.
 */
const props = defineProps<{ ozet: AylikOzet; olaylar: ParaOlayi[] }>()
/** Seçili gün "YYYY-AA-GG" */
const gun = defineModel<string | null>('gun', { default: null })

const gunSayisi = computed(() => ayinGunSayisi(props.ozet.donem))

const dilim = ref<DilimAdi>('kalan')
const dilimler = computed(() =>
  butceDilimleri({
    gelir: props.ozet.gelir.toplam,
    gider: props.ozet.gider.toplam,
    tasarruf: props.ozet.tasarruf.toplam,
    kalan: props.ozet.kalan,
  }),
)
const secili = computed(() => dilimler.value.find((d) => d.id === dilim.value)!)
/** Dilim renkleri: Tailwind basamakları (koyu temada kendiliğinden döner) */
const DILIM: Record<DilimAdi, { cizgi: string; nokta: string }> = {
  gider: { cizgi: 'stroke-emerald-700', nokta: 'bg-emerald-700' },
  tasarruf: { cizgi: 'stroke-amber-500', nokta: 'bg-amber-500' },
  kalan: { cizgi: 'stroke-emerald-300', nokta: 'bg-emerald-300' },
}
const ortaNot = computed(() => {
  const d = secili.value
  if (d.pay === null) return 'gelir girilmedi'
  if (d.id === 'kalan' && d.tutar < 0) return 'gelir yetmedi'

  return `gelirin ${yuzdeIyelik(d.pay)}`
})

/** Bugünün bu aydaki günü: 0 = ay gelmedi, gün sayısı + 1 = ay bitti */
const bugunGunu = computed(() => {
  const b = bugun()
  const ay = b.slice(0, 7)

  return ay === props.ozet.donem
    ? Number(b.slice(8, 10))
    : ay > props.ozet.donem
      ? gunSayisi.value + 1
      : 0
})
const buAyMi = computed(() => bugunGunu.value > 0 && bugunGunu.value <= gunSayisi.value)
const gunNoktalari = computed(() =>
  Array.from({ length: gunSayisi.value }, (_, i) => ({
    gun: i + 1,
    ...nokta(gunAcisi(i + 1, gunSayisi.value), GUN_YARICAPI),
    gecti: i + 1 < bugunGunu.value,
    bugun: i + 1 === bugunGunu.value,
  })),
)
const gecenYay = computed(() =>
  buAyMi.value ? yay(-Math.PI / 2, gunAcisi(bugunGunu.value, gunSayisi.value), GUN_YARICAPI) : null,
)
/** Bugünü içeriden gösteren küçük ibre */
const ibre = computed(() => {
  if (!buAyMi.value) return null
  const a = gunAcisi(bugunGunu.value, gunSayisi.value)
  const uc = nokta(a, 134)
  const sol = nokta(a - 0.05, 124)
  const sag = nokta(a + 0.05, 124)

  return `M${uc.x} ${uc.y}L${sol.x} ${sol.y}L${sag.x} ${sag.y}Z`
})

const isaretler = computed(() => gunIsaretleri(props.olaylar, gunSayisi.value))
const TON: Record<OlayTonu, { bos: string; dolu: string }> = {
  gecikti: { bos: 'border-red-700 text-red-700', dolu: 'border-red-700 bg-red-700' },
  cikar: { bos: 'border-orange-800 text-orange-800', dolu: 'border-orange-800 bg-orange-800' },
  girer: { bos: 'border-emerald-700 text-emerald-700', dolu: 'border-emerald-700 bg-emerald-700' },
  tamam: { bos: 'border-surface-400 text-surface-600', dolu: 'border-surface-600 bg-surface-600' },
}
const TON_ADI: Record<OlayTonu, string> = {
  gecikti: 'gecikti',
  cikar: 'para çıkacak',
  girer: 'para girecek',
  tamam: 'tamamlandı',
}
const isaretEtiketi = (i: GunIsareti): string =>
  `${gunAy(i.tarih)}, ${i.adet > 1 ? `${i.adet} kayıt` : '1 kayıt'}, ${TON_ADI[i.ton]}`
</script>

<template>
  <section
    class="flex flex-col"
    :aria-label="`${donemEtiketi(ozet.donem)} ay saati`"
    data-test="ay-sonucu"
  >
    <div class="relative mx-auto -mt-3 aspect-square w-full max-w-[22.5rem]">
      <svg
        :key="ozet.donem"
        :viewBox="`0 0 ${KUTU} ${KUTU}`"
        class="absolute inset-0 size-full"
        aria-hidden="true"
      >
        <circle
          :cx="KUTU / 2"
          :cy="KUTU / 2"
          :r="GUN_YARICAPI"
          fill="none"
          stroke-width="4"
          :class="bugunGunu > gunSayisi ? 'stroke-emerald-200' : 'stroke-surface-200'"
        />
        <path
          v-if="gecenYay"
          :d="gecenYay"
          fill="none"
          stroke-width="4"
          stroke-linecap="round"
          class="stroke-emerald-200"
          data-test="gecen-gunler"
        />
        <circle
          v-for="g in gunNoktalari"
          :key="g.gun"
          :cx="g.x"
          :cy="g.y"
          :r="g.bugun ? 7 : 2.5"
          :class="g.bugun ? 'fill-emerald-800' : g.gecti ? 'fill-emerald-500' : 'fill-surface-400'"
        />
        <path v-if="ibre" :d="ibre" class="fill-emerald-800" data-test="bugun-ibresi" />
        <circle
          v-if="!dilimler.some((d) => d.yol)"
          :cx="KUTU / 2"
          :cy="KUTU / 2"
          r="104"
          fill="none"
          stroke-width="24"
          class="stroke-surface-200"
        />
        <template v-for="d in dilimler" :key="d.id">
          <path
            v-if="d.yol"
            :d="d.yol"
            fill="none"
            pathLength="1"
            :stroke-width="d.id === dilim ? 32 : 24"
            class="ay-saati-dilim cursor-pointer"
            :class="DILIM[d.id].cizgi"
            :data-test="`dilim-${d.id}`"
            @click="dilim = d.id"
          />
        </template>
      </svg>

      <div
        class="pointer-events-none absolute inset-0 m-auto flex h-1/3 w-[46%] flex-col justify-center text-center"
        aria-live="polite"
      >
        <span class="text-sm text-surface-600">{{ secili.ad }}</span>
        <AkiskanTutar
          :metin="tl(secili.tutar)"
          class="font-extrabold"
          :class="secili.tutar < 0 ? 'text-red-700' : 'text-surface-900'"
          data-test="orta-tutar"
        />
        <span class="text-sm text-surface-600" data-test="orta-not">{{ ortaNot }}</span>
      </div>

      <button
        v-for="i in isaretler"
        :key="i.gun"
        type="button"
        class="group absolute grid -translate-x-1/2 -translate-y-1/2 place-items-center rounded-full focus-visible:outline-none"
        :class="[i.genis ? 'size-11' : 'size-8', i.tarih === gun ? 'z-10' : '']"
        :style="{ left: `${i.sol}%`, top: `${i.ust}%` }"
        :aria-label="isaretEtiketi(i)"
        :aria-pressed="i.tarih === gun"
        data-test="gun-isareti"
        :data-ton="i.ton"
        @click="gun = i.tarih"
      >
        <span
          class="relative grid place-items-center border-2 text-xs font-extrabold tabular-nums transition-[width,height] duration-200 group-focus-visible:outline-2 group-focus-visible:outline-offset-2 group-focus-visible:outline-primary-500 motion-reduce:transition-none"
          :class="[
            i.yuvarlak ? 'rounded-full' : 'rounded-[0.6rem]',
            i.tarih === gun
              ? ['size-9 text-surface-0', TON[i.ton].dolu]
              : ['size-7 bg-surface-0', TON[i.ton].bos],
          ]"
        >
          <i v-if="i.bitti" class="pi pi-check text-xs" aria-hidden="true" />
          <template v-else>{{ i.gun }}</template>
          <span
            v-if="i.adet > 1"
            class="absolute -top-2.5 -right-2.5 grid size-[1.125rem] place-items-center rounded-full bg-surface-900 text-xs text-surface-0"
            aria-hidden="true"
            data-test="gun-adedi"
            >{{ i.adet }}</span
          >
        </span>
      </button>
    </div>

    <RouterLink
      :to="{ name: 'aile-gelir-gider', query: { panel: 'gelir' } }"
      class="mx-auto -mt-2 mb-1.5 inline-flex min-h-8 items-center gap-1.5 rounded-full px-3 text-sm text-surface-600 hover:bg-surface-100"
    >
      Ayın geliri
      <b class="font-bold text-surface-900 tabular-nums" data-test="ozet-gelir">{{
        tl(ozet.gelir.toplam)
      }}</b>
      <i class="pi pi-chevron-right text-xs text-surface-400" aria-hidden="true" />
    </RouterLink>

    <div class="grid grid-cols-3 gap-2" role="group" aria-label="Halkada göster">
      <button
        v-for="d in dilimler"
        :key="d.id"
        type="button"
        class="flex min-h-14 min-w-0 flex-col justify-center gap-0.5 rounded-2xl border-2 bg-surface-0 px-2.5 py-2 text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500"
        :class="d.id === dilim ? 'border-emerald-800' : 'border-surface-0 hover:border-surface-200'"
        :aria-pressed="d.id === dilim"
        :data-test="`dugme-${d.id}`"
        @click="dilim = d.id"
      >
        <span class="flex items-center gap-1.5 text-xs text-surface-600">
          <span class="size-2.5 shrink-0 rounded-full" :class="DILIM[d.id].nokta" />{{ d.ad }}
        </span>
        <AkiskanTutar
          :metin="tl(d.tutar)"
          boyut="kutu"
          class="font-bold"
          :class="d.tutar < 0 ? 'text-red-700' : 'text-surface-900'"
          :data-test="`ozet-${d.id}`"
        />
      </button>
    </div>
  </section>
</template>

<style scoped>
.ay-saati-dilim {
  stroke-dasharray: 1;
  transition: stroke-width 0.25s var(--egri-cikis);
  animation: ay-saati-ciz 0.9s var(--egri-cikis) backwards;
}
@keyframes ay-saati-ciz {
  from {
    stroke-dashoffset: 1;
  }
}
@media (prefers-reduced-motion: reduce) {
  .ay-saati-dilim {
    animation: none;
    transition: none;
  }
}
</style>

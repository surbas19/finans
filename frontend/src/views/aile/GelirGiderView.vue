<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import KaydirmaliPaneller from '@/components/KaydirmaliPaneller.vue'
import AySecici from '@/components/aile/AySecici.vue'
import GelirlerView from '@/views/aile/GelirlerView.vue'
import GiderlerView from '@/views/aile/GiderlerView.vue'
import { buAy } from '@/utils/donem'

/**
 * Gelir / Gider tek sekmede: üstte ortak ay çarkı (AySecici), altında yana kaydırmalı iki panel. Ekranda
 * "Gelir" / "Gider" yazısı yok; panelin sağ kenarında ince dikey çizgi (gelir yeşil, gider kırmızı) hangisinde
 * olunduğunu gösterir. Telefonda tek panel ekranı kaplar, sağa-sola kaydırınca diğeri açılır; geniş ekranda ikisi yan yana. `?panel=gider` ile Gider açık başlar (eski adresler buraya yönlenir).
 */
const PANELLER = [
  { anahtar: 'gelir', etiket: 'Gelir', renk: 'emerald' },
  { anahtar: 'gider', etiket: 'Gider', renk: 'red' },
] as const

const route = useRoute()
const router = useRouter()
const donem = ref(buAy())
const sira = ref(route.query.panel === 'gider' ? 1 : 0)

/** Seçili panel adrese yazılır (yenilemede ve geri dönüşte aynı panel açılır) */
watch(sira, (i) => {
  const panel = PANELLER[i]?.anahtar
  if (panel && route.query.panel !== panel)
    void router.replace({ query: { ...route.query, panel } })
})

/** Eski bağlantı / tarayıcı geçmişi panel sorgusunu değiştirirse görünür paneli de eşitle. */
watch(
  () => route.query.panel,
  (panel) => {
    const hedef = panel === 'gider' ? 1 : 0
    if (sira.value !== hedef) sira.value = hedef
  },
)

function sekmeTusla(event: KeyboardEvent, secili: number): void {
  let hedef: number | null = null
  if (event.key === 'ArrowRight' || event.key === 'ArrowDown') hedef = (secili + 1) % PANELLER.length
  if (event.key === 'ArrowLeft' || event.key === 'ArrowUp')
    hedef = (secili - 1 + PANELLER.length) % PANELLER.length
  if (event.key === 'Home') hedef = 0
  if (event.key === 'End') hedef = PANELLER.length - 1
  if (hedef === null) return

  event.preventDefault()
  sira.value = hedef
  const anahtar = PANELLER[hedef]?.anahtar
  if (anahtar) document.getElementById(`gelir-gider-sec-${anahtar}`)?.focus()
}
</script>

<template>
  <div class="flex flex-col gap-3">
    <!-- Ay çarkı: iki panelin üstünde ortak -->
    <AySecici v-model="donem" :ileri-sinir="null" class="ay-carki-yapiskan" />

    <!-- Kaydırma korunur; görünür seçici telefonda iki panelin varlığını ve seçili bölümü anlatır. -->
    <div
      class="grid grid-cols-2 gap-1 rounded-2xl bg-surface-100 p-1 md:hidden"
      role="tablist"
      aria-label="Gelir ve gider"
      data-test="gelir-gider-secici"
    >
      <button
        v-for="(panel, i) in PANELLER"
        :key="panel.anahtar"
        type="button"
        role="tab"
        class="flex min-h-11 items-center justify-center gap-2 rounded-xl px-3 text-sm font-bold transition-colors"
        :id="`gelir-gider-sec-${panel.anahtar}`"
        :class="[
          sira === i
            ? panel.anahtar === 'gelir'
              ? 'bg-surface-0 text-emerald-700 shadow-sm'
              : 'bg-surface-0 text-red-700 shadow-sm'
            : 'text-surface-500',
        ]"
        :aria-selected="sira === i"
        :aria-controls="`panel-icerik-${panel.anahtar}`"
        :tabindex="sira === i ? 0 : -1"
        :data-test="`gelir-gider-sec-${panel.anahtar}`"
        @click="sira = i"
        @keydown="sekmeTusla($event, i)"
      >
        <i :class="panel.anahtar === 'gelir' ? 'pi pi-arrow-down-left' : 'pi pi-arrow-up-right'" aria-hidden="true" />
        {{ panel.etiket }}
      </button>
    </div>

    <KaydirmaliPaneller
      v-model:sira="sira"
      :ogeler="[...PANELLER]"
      :sutun="2"
      tam-genislik
      :noktalar="false"
      :anahtar="(p) => p.anahtar"
      :etiket="(p) => p.etiket"
    >
      <template #panel="{ oge: p }">
        <section
          class="relative flex flex-col gap-3 px-4 sm:px-0"
          :data-test="`panel-icerik-${p.anahtar}`"
          :id="`panel-icerik-${p.anahtar}`"
          role="tabpanel"
          :aria-labelledby="`gelir-gider-sec-${p.anahtar}`"
          :aria-label="p.etiket"
        >
          <!-- Ekranın sağ kenarında ince dikey çizgi: gelir yeşil, gider kırmızı (yazı yok) -->
          <div
            class="pointer-events-none absolute inset-y-0 right-0 w-[3px] rounded-full"
            :style="{ background: `var(--p-${p.renk}-500)` }"
            :data-test="`panel-cizgi-${p.anahtar}`"
            aria-hidden="true"
          />
          <GelirlerView v-if="p.anahtar === 'gelir'" :donem="donem" />
          <GiderlerView v-else :donem="donem" />
        </section>
      </template>
    </KaydirmaliPaneller>
  </div>
</template>

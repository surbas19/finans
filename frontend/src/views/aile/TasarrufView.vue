<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import Accordion from 'primevue/accordion'
import AccordionContent from 'primevue/accordioncontent'
import AccordionHeader from 'primevue/accordionheader'
import AccordionPanel from 'primevue/accordionpanel'
import Button from 'primevue/button'
import Skeleton from 'primevue/skeleton'
import TasarrufFormu from '@/components/aile/TasarrufFormu.vue'
import TasarrufKalemi from '@/components/aile/TasarrufKalemi.vue'
import TasarrufOzetiDialog from '@/components/aile/TasarrufOzetiDialog.vue'
import { aileApi, type Tasarruf, type TasarrufOzeti } from '@/api/aile'
import { useSonIstek } from '@/composables/useSonIstek'
import { useTasarrufEylemleri } from '@/composables/useTasarrufEylemleri'
import { tl } from '@/utils/bicim'
import { buAy, yakinAydanSirala } from '@/utils/donem'

/**
 * Bütçe → Tasarruf (kullanıcı seçimi 2026-12-20 "Grafik + liste"): üstte yıllık tasarruf oranı halkası, toplamlar ve
 * 12 aylık tasarruf sütunları; altında en yakın aydan başlayan, kapalı ay akordiyonları (oran hapı, tutar; içinde ayın
 * gelir / gider / kalanı, kalemleri ve toplamı). Başkasına verilen gün alımları da ay kalemlerindedir ("Verildi"; hiçbir hesapta yoktur).
 */
const yil = ref(new Date().getFullYear())
const veri = ref<TasarrufOzeti | null>(null)
const yuklemeHatasi = ref(false)
const formAcik = ref(false)
const sonIstek = useSonIstek()

async function yukle(): Promise<void> {
  try {
    const v = await sonIstek(() => aileApi.tasarrufOzeti(yil.value))
    if (v !== undefined) veri.value = v
    yuklemeHatasi.value = false
  } catch {
    yuklemeHatasi.value = true
  }
}
onMounted(yukle)
watch(yil, () => {
  veri.value = null
  acik.value = []
  void yukle()
})

const eylem = useTasarrufEylemleri(() => yukle())
/** Tasarruf kalemine dokununca özet kartı; ✎ Düzenle düzeltme penceresini açar */
const ozetAcik = ref(false)
const ozetKalem = ref<Tasarruf | null>(null)
function tasarrufOzetiAc(k: Tasarruf): void {
  ozetKalem.value = k
  ozetAcik.value = true
}
const duzeltmeAcik = ref(false)
const duzeltilen = ref<Tasarruf | null>(null)
function tasarrufDuzenle(k: Tasarruf): void {
  duzeltilen.value = k
  duzeltmeAcik.value = true
}

/** Aylar bugüne en yakından başlar (bu ay, sonra geçmiş aylar yeniden eskiye); akordiyonların hepsi kapalı başlar */
const aylar = computed(() => yakinAydanSirala(veri.value?.aylar ?? []))
/** Açık ay akordiyonları (dönemler); sütuna dokununca o ay eklenir */
const acik = ref<string[]>([])

const simdi = buAy()
/** Sütun grafiği: ocaktan aralığa; yükseklik ayın tasarrufu / yılın en yüksek ayı (eksi 0); bu ay vurgulu */
const sutunlar = computed(() => {
  const a = [...(veri.value?.aylar ?? [])].sort((x, y) => x.donem.localeCompare(y.donem))
  const enCok = Math.max(0, ...a.map((x) => x.tasarruf))

  return a.map((x) => ({
    donem: x.donem,
    etiket: x.etiket,
    harf: x.etiket.charAt(0),
    tutar: x.tasarruf,
    yuzde: enCok > 0 ? (Math.max(0, x.tasarruf) / enCok) * 100 : 0,
    buAy: x.donem === simdi,
  }))
})
/** Halka: yıllık tasarruf oranı (0–100'e sıkıştırılır) */
const halka = computed(() => {
  const o = Math.max(0, Math.min(100, veri.value?.toplam.tasarruf_orani ?? 0))
  const cevre = 2 * Math.PI * 34

  return `${(cevre * o) / 100} ${cevre}`
})
async function ayiAc(donem: string): Promise<void> {
  if (!acik.value.includes(donem)) acik.value = [...acik.value, donem]
  await nextTick()
  const az = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
  document
    .querySelector(`[data-donem="${donem}"]`)
    ?.scrollIntoView?.({ block: 'nearest', behavior: az ? 'auto' : 'smooth' })
}

const oranMetni = (o: number | null): string =>
  o === null ? '—' : `%${o.toLocaleString('tr-TR', { maximumFractionDigits: 1 })}`
</script>

<template>
  <div class="flex flex-col gap-4" data-test="tasarruf-sayfasi">
    <div class="flex items-center justify-between gap-2">
      <div
        class="inline-flex items-center gap-1 rounded-full bg-surface-0 p-1 ring-1 ring-surface-200"
        data-test="yil-secici"
      >
        <Button
          icon="pi pi-chevron-left"
          text
          rounded
          size="small"
          severity="secondary"
          aria-label="Önceki yıl"
          @click="yil--"
        />
        <span class="min-w-[4rem] text-center text-sm font-semibold" data-test="yil">{{
          yil
        }}</span>
        <Button
          icon="pi pi-chevron-right"
          text
          rounded
          size="small"
          severity="secondary"
          aria-label="Sonraki yıl"
          @click="yil++"
        />
      </div>
      <Button
        label="Tasarruf yap"
        icon="pi pi-wallet"
        size="small"
        data-test="tasarruf-yap"
        @click="formAcik = true"
      />
    </div>

    <div
      v-if="yuklemeHatasi"
      class="kart flex flex-col items-start gap-3 p-4 text-sm text-surface-700"
      role="alert"
      aria-live="polite"
      data-test="tasarruf-yukleme-hatasi"
    >
      <p>Tasarruf özeti yüklenemedi. Bağlantınızı kontrol edip yeniden deneyin.</p>
      <Button
        label="Tekrar dene"
        icon="pi pi-refresh"
        severity="secondary"
        outlined
        @click="yukle"
      />
    </div>
    <Skeleton v-else-if="!veri" height="10rem" border-radius="1.5rem" />
    <template v-else>
      <!-- Yıl özeti: tasarruf oranı halkası, toplamlar ve 12 aylık tasarruf sütunları (sütuna dokununca o ay açılır) -->
      <section class="koyu-kart flex flex-col gap-4 p-4 sm:p-5" data-test="yil-ozeti">
        <div class="flex items-center gap-4">
          <svg
            viewBox="0 0 84 84"
            class="size-21 shrink-0"
            role="img"
            :aria-label="`${veri.yil} tasarruf oranı ${oranMetni(veri.toplam.tasarruf_orani)}`"
          >
            <circle
              cx="42"
              cy="42"
              r="34"
              fill="none"
              stroke="currentColor"
              stroke-width="10"
              class="text-white/15"
            />
            <circle
              v-if="(veri.toplam.tasarruf_orani ?? 0) > 0"
              cx="42"
              cy="42"
              r="34"
              fill="none"
              stroke="currentColor"
              stroke-width="10"
              stroke-linecap="round"
              class="koyu-mavi"
              :stroke-dasharray="halka"
              transform="rotate(-90 42 42)"
            />
            <text
              x="42"
              y="47"
              text-anchor="middle"
              fill="currentColor"
              class="text-white"
              font-size="15"
              font-weight="800"
              data-test="yil-tasarruf-orani"
            >
              {{ oranMetni(veri.toplam.tasarruf_orani) }}
            </text>
          </svg>
          <div class="min-w-0">
            <h2 class="text-sm font-medium text-white/85">{{ veri.yil }} tasarrufu</h2>
            <p class="koyu-mavi text-2xl font-extrabold tabular-nums" data-test="yil-tasarruf">
              {{ tl(veri.toplam.tasarruf) }}
            </p>
            <p class="text-xs text-white/80 tabular-nums">
              Gelir
              <span class="koyu-yesil font-semibold" data-test="yil-gelir">{{
                tl(veri.toplam.gelir)
              }}</span>
              · Gider <span class="koyu-kirmizi font-semibold">{{ tl(veri.toplam.gider) }}</span> ·
              Kalan
              {{ tl(veri.toplam.kalan) }}
            </p>
          </div>
        </div>
        <div class="flex h-24 items-end gap-1.5" data-test="aylik-sutunlar">
          <button
            v-for="s in sutunlar"
            :key="s.donem"
            type="button"
            class="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1 rounded-md focus-visible:outline-2 focus-visible:outline-white"
            :aria-label="`${s.etiket}: ${tl(s.tutar)}`"
            data-test="ay-sutunu"
            @click="ayiAc(s.donem)"
          >
            <span
              class="w-full rounded-t-md rounded-b-sm"
              :class="s.buAy ? 'koyu-mavi bg-current' : 'bg-white/35'"
              :style="{ height: `max(${s.yuzde * 0.72}%, 3px)` }"
            />
            <span class="text-xs text-white/80">{{ s.harf }}</span>
          </button>
        </div>
      </section>

      <!-- Dönem dönem tasarruf kalemleri -->
      <section class="kart p-2" data-test="donem-akordiyonu">
        <Accordion
          :key="veri.yil"
          v-model:value="acik"
          multiple
          class="[&_.p-accordioncontent-wrapper]:min-w-0 [&_.p-accordioncontent-wrapper]:overflow-hidden"
        >
          <AccordionPanel v-for="a in aylar" :key="a.donem" :value="a.donem" :data-donem="a.donem">
            <AccordionHeader data-test="donem-baslik">
              <span class="flex w-full items-center gap-2 pr-2">
                <span class="flex-1 text-left">{{ a.etiket }}</span>
                <span
                  class="rounded-full bg-sky-100 px-2 py-0.5 text-xs font-bold text-sky-700 tabular-nums"
                  data-test="ay-orani"
                  >{{ oranMetni(a.tasarruf_orani) }}</span
                >
                <span class="min-w-20 text-right text-sm font-semibold tabular-nums">{{
                  tl(a.tasarruf)
                }}</span>
              </span>
            </AccordionHeader>
            <AccordionContent>
              <p class="pb-1 text-xs text-surface-500 tabular-nums" data-test="oran-metni">
                Gelir {{ tl(a.gelir) }} · Gider {{ tl(a.gider) }} ({{ oranMetni(a.gider_orani) }}) ·
                Kalan {{ tl(a.kalan) }} ({{ oranMetni(a.kalan_orani) }})
              </p>
              <p v-if="!a.kalemler.length" class="py-1 text-sm text-surface-500">
                Bu ay tasarruf yok.
              </p>
              <div v-else class="divide-y divide-surface-100">
                <TasarrufKalemi
                  v-for="k in a.kalemler"
                  :key="k.id"
                  :kalem="k"
                  @sil="eylem.sil"
                  @dahil="eylem.dahil"
                  @ac="tasarrufOzetiAc"
                />
                <p class="flex justify-between pt-2 text-sm font-semibold">
                  <span>{{ a.etiket }} toplamı</span>
                  <span class="tabular-nums" data-test="ay-toplami">{{ tl(a.tasarruf) }}</span>
                </p>
              </div>
            </AccordionContent>
          </AccordionPanel>
        </Accordion>
      </section>
    </template>

    <TasarrufFormu v-model:visible="formAcik" @kaydedildi="yukle" />
    <TasarrufOzetiDialog
      v-model:visible="ozetAcik"
      :tasarruf="ozetKalem"
      @duzenle="tasarrufDuzenle"
    />
    <TasarrufFormu
      v-model:visible="duzeltmeAcik"
      :tasarruf="duzeltilen"
      @kaydedildi="yukle"
      @sil="eylem.sil"
    />
  </div>
</template>

<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import Accordion from 'primevue/accordion'
import AccordionContent from 'primevue/accordioncontent'
import AccordionHeader from 'primevue/accordionheader'
import AccordionPanel from 'primevue/accordionpanel'
import Button from 'primevue/button'
import Skeleton from 'primevue/skeleton'
import AkiskanTutar from '@/components/AkiskanTutar.vue'
import TasarrufFormu from '@/components/aile/TasarrufFormu.vue'
import TasarrufKalemi from '@/components/aile/TasarrufKalemi.vue'
import TasarrufOzetiDialog from '@/components/aile/TasarrufOzetiDialog.vue'
import { aileApi, type Tasarruf, type TasarrufAyi, type TasarrufOzeti } from '@/api/aile'
import { useSonIstek } from '@/composables/useSonIstek'
import { useTasarrufEylemleri } from '@/composables/useTasarrufEylemleri'
import { tl } from '@/utils/bicim'
import { buAy, yakinAydanSirala } from '@/utils/donem'
import { degerGorunumu } from '@/utils/tasarrufDegeri'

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
  acik.value = null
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
/** Açık ay (tek; bir akordiyonda aynı anda yalnız bir panel açık); sütuna dokununca o ay açılır, öbürü kapanır */
const acik = ref<string | null>(null)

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
/** Bugünkü değerin rengi, oku ve fark metni (ay başlığı, ay toplamı; kalemsiz ay gri) */
const gorunum = (a: TasarrufAyi) => degerGorunumu(a.deger)
const yilDegeri = computed(() => degerGorunumu(veri.value?.toplam.deger))

async function ayiAc(donem: string): Promise<void> {
  acik.value = donem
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
          <div class="min-w-0 flex-1">
            <h2 class="text-sm font-medium text-white/85">{{ veri.yil }} tasarrufu</h2>
            <AkiskanTutar
              :metin="tl(veri.toplam.tasarruf)"
              class="koyu-mavi font-extrabold"
              data-test="yil-tasarruf"
            />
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
        <!-- Bugünkü değer (seçenek C): ayrılan (fiyatı bilinen) ve bugünkü değeri -->
        <div v-if="veri.toplam.deger" class="grid grid-cols-2 gap-2" data-test="yil-degeri">
          <div class="koyu-kutu flex min-w-0 flex-col gap-0.5 px-3 py-2.5">
            <span class="text-xs text-white/80">Ayrılan (bilinen)</span>
            <AkiskanTutar
              :metin="tl(veri.toplam.deger.ayrilan)"
              boyut="kutu"
              class="font-extrabold"
            />
          </div>
          <div
            class="koyu-kutu flex min-w-0 flex-col gap-0.5 px-3 py-2.5"
            :aria-label="`Bugünkü değeri ${tl(veri.toplam.deger.bugun)}, ${yilDegeri.etiket}`"
          >
            <span class="text-xs text-white/80">Bugünkü değeri</span>
            <AkiskanTutar
              :metin="tl(veri.toplam.deger.bugun)"
              :ek-uzunluk="2"
              boyut="kutu"
              class="font-extrabold"
              :class="yilDegeri.koyuRenk"
              data-test="yil-bugun"
              ><i :class="yilDegeri.ikon" class="mr-1 text-xs" aria-hidden="true" />{{
                tl(veri.toplam.deger.bugun)
              }}</AkiskanTutar
            >
            <span class="text-xs font-semibold tabular-nums" :class="yilDegeri.koyuRenk">{{
              yilDegeri.fark
            }}</span>
          </div>
          <p
            v-if="veri.toplam.deger.eksik > 0"
            class="col-span-2 text-xs text-white/80"
            data-test="yil-eksik"
          >
            {{ veri.toplam.deger.eksik }} kalemin güncel fiyatı bilinmiyor; bugünkü değere
            katılmadı.
          </p>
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
          class="[&_.p-accordioncontent-wrapper]:min-w-0 [&_.p-accordioncontent-wrapper]:overflow-hidden"
        >
          <AccordionPanel v-for="a in aylar" :key="a.donem" :value="a.donem" :data-donem="a.donem">
            <AccordionHeader data-test="donem-baslik">
              <span class="flex w-full min-w-0 items-center gap-2.5 pr-2">
                <span
                  class="grid size-9 shrink-0 place-items-center rounded-full"
                  :class="[gorunum(a).zemin, gorunum(a).renk]"
                  aria-hidden="true"
                  data-test="ay-durum"
                  ><i :class="gorunum(a).ikon" class="text-sm font-bold"
                /></span>
                <span class="flex min-w-0 flex-1 flex-col text-left">
                  <span class="flex flex-wrap items-baseline gap-x-1.5">
                    <span>{{ a.etiket }}</span>
                    <span
                      class="text-xs font-bold text-sky-700 tabular-nums"
                      data-test="ay-orani"
                      >{{ oranMetni(a.tasarruf_orani) }}</span
                    >
                  </span>
                  <span class="text-xs font-normal text-surface-500 tabular-nums"
                    >ayrılan {{ tl(a.tasarruf) }}</span
                  >
                </span>
                <span
                  class="flex flex-col items-end whitespace-nowrap tabular-nums"
                  :class="gorunum(a).renk"
                  :aria-label="`Bugünkü değeri ${tl(a.deger?.bugun ?? a.tasarruf)}, ${gorunum(a).etiket}`"
                >
                  <span class="text-base font-extrabold" data-test="ay-bugun">{{
                    tl(a.deger?.bugun ?? a.tasarruf)
                  }}</span>
                  <span v-if="gorunum(a).fark" class="text-xs font-semibold" data-test="ay-fark">{{
                    gorunum(a).fark
                  }}</span>
                </span>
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
                <div class="flex items-start justify-between gap-2 pt-2 text-sm">
                  <span class="font-semibold">{{ a.etiket }} toplamı</span>
                  <span class="flex flex-col items-end whitespace-nowrap tabular-nums">
                    <span class="font-extrabold" :class="gorunum(a).renk">{{
                      tl(a.deger?.bugun ?? a.tasarruf)
                    }}</span>
                    <span class="text-xs text-surface-500" data-test="ay-toplami"
                      >ayrılan {{ tl(a.tasarruf) }}</span
                    >
                    <span
                      v-if="gorunum(a).fark"
                      class="text-xs font-semibold"
                      :class="gorunum(a).renk"
                      >{{ gorunum(a).fark }}</span
                    >
                  </span>
                </div>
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

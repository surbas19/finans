<script setup lang="ts">
import AkiskanTutar from '@/components/AkiskanTutar.vue'
import AyrintiBasligi from '@/components/aile/AyrintiBasligi.vue'
import KartEtiketi from '@/components/aile/KartEtiketi.vue'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Accordion from 'primevue/accordion'
import AccordionContent from 'primevue/accordioncontent'
import AccordionHeader from 'primevue/accordionheader'
import AccordionPanel from 'primevue/accordionpanel'
import Button from 'primevue/button'
import Skeleton from 'primevue/skeleton'
import AySecici from '@/components/aile/AySecici.vue'
import KisiEtiketi from '@/components/KisiEtiketi.vue'
import UygulamaPenceresi from '@/components/UygulamaPenceresi.vue'
import EvNakdiKarti from '@/components/aile/EvNakdiKarti.vue'
import GelirFormu from '@/components/aile/GelirFormu.vue'
import GiderFormu from '@/components/aile/GiderFormu.vue'
import ParaTakvimiBolumu from '@/components/aile/ParaTakvimi.vue'
import TasarrufFormu from '@/components/aile/TasarrufFormu.vue'
import TasarrufKalemi from '@/components/aile/TasarrufKalemi.vue'
import TasarrufOzetiDialog from '@/components/aile/TasarrufOzetiDialog.vue'
import { useTasarrufEylemleri } from '@/composables/useTasarrufEylemleri'
import TasarrufGunuFormu from '@/components/aile/TasarrufGunuFormu.vue'
import VeriGrafigi from '@/components/VeriGrafigi.vue'
import {
  aileApi,
  type AyGunu,
  type AylikOzet,
  type BeklenenGelir,
  type BeklenenGider,
  type DuzenliGiderGirdisi,
  type GelirGirdisi,
  type GelirKaynagi,
  type GiderKaynagi,
  type ParaTakvimi,
  type Tasarruf,
  type TasarrufGunu,
} from '@/api/aile'
import { finansApi } from '@/api/finans'
import { useSonIstek } from '@/composables/useSonIstek'
import { useAuthStore } from '@/stores/auth'
import { useAileStore } from '@/stores/aile'
import { bugun, tarih, tl } from '@/utils/bicim'
import { evdekiEtiketi } from '@/utils/gunVerme'
import { buAy, gecerliDonem } from '@/utils/donem'
import { toplamTl } from '@/utils/fatura'
import { kartRengiCss } from '@/utils/kartRengi'

/**
 * Ana sayfa, "Bu ayın özeti" (kullanıcı seçimi 2026-12-23 "Ay saati", docs/planlar/ay-saati.md): üstte Ay saati, seçili
 * günün işi ve önümüzdeki 10 gün (`ParaTakvimi`); yanında birikim ve en çok harcama. Ayın bütün ayrıntısı altta tek
 * akordiyonda (hepsi kapalı başlar, aynı anda biri açık; içi boş olan görünmez): giderler, gelirler, tasarruf ve altın
 * günleri, ev nakdi, taksitler, faturalar, hesaplama kuralları.
 */
const aile = useAileStore()
const auth = useAuthStore()
const router = useRouter()
const route = useRoute()
const sonIstek = useSonIstek()
/** `?ay=`: menü takviminden gelinen ay */
const adrestekiAy = (): string | null => {
  const ay = String(route.query.ay ?? '')

  return gecerliDonem(ay) ? ay : null
}
const donem = ref(adrestekiAy() ?? buAy())
watch(
  () => route.query.ay,
  () => (donem.value = adrestekiAy() ?? donem.value),
)
const ozet = ref<AylikOzet | null>(null)
/** Günü belli para olayları; yüklenemezse null (sayfa yine açılır, bölümde "Tekrar dene") */
const takvim = ref<ParaTakvimi | null>(null)
/** Ay değişirken eski ay soluk durur, sayfa zıplamaz */
const yukleniyor = ref(false)
const yuklemeHatasi = ref(false)
const kaynaklar = ref<GelirKaynagi[]>([])
const gelirFormuAcik = ref(false)
const varsayilan = ref<Partial<GelirGirdisi> | undefined>()
const giderKaynaklari = ref<GiderKaynagi[]>([])
const giderFormuAcik = ref(false)
const giderVarsayilan = ref<Partial<DuzenliGiderGirdisi> | undefined>()
const tasarrufAcik = ref(false)
/** Altın / döviz günü: yeni gün / düzenleme formu ve "bu ayın alımı" için seçili gün */
const gunFormuAcik = ref(false)
const duzenlenenGun = ref<TasarrufGunu | null>(null)
const gunAlimiAcik = ref(false)
const alimGunu = ref<AyGunu | null>(null)
/** Form "evdeki altından" seçili açılsın */
const alimEvden = ref(false)

function gunEkle(): void {
  duzenlenenGun.value = null
  gunFormuAcik.value = true
}
function gunDuzenle(g: TasarrufGunu): void {
  duzenlenenGun.value = g
  gunFormuAcik.value = true
}
function gunAlimiYap(g: AyGunu, evden = false): void {
  alimGunu.value = g
  alimEvden.value = evden
  gunAlimiAcik.value = true
}
function tasarrufAc(): void {
  alimGunu.value = null
  tasarrufAcik.value = true
}

async function yukle(): Promise<void> {
  try {
    const veri = await sonIstek(() =>
      Promise.all([
        aileApi.ozet(donem.value),
        aileApi.kaynaklar(),
        aileApi.giderKaynaklari(),
        aileApi.paraTakvimi(donem.value).catch(() => null),
      ]),
    )
    if (veri === undefined) return
    ozet.value = veri[0]
    kaynaklar.value = veri[1]
    giderKaynaklari.value = veri[2]
    takvim.value = veri[3]
    yuklemeHatasi.value = false
  } catch {
    yuklemeHatasi.value = true
  }
  yukleniyor.value = false
}

/** Açılışta önbellekli hane verisi; "Tekrar dene" zorla yeniler */
async function yenidenYukle(zorla = false): Promise<void> {
  yuklemeHatasi.value = false
  try {
    await aile.yukle(zorla)
    await yukle()
  } catch {
    yuklemeHatasi.value = true
  }
}

/** Portföyün genel toplamı ("Birikimim"); yüklenemezse kutu görünmez */
const birikim = ref<number | null>(null)
async function birikimYukle(): Promise<void> {
  try {
    birikim.value = (await finansApi.ozet(null)).toplam.deger
  } catch {
    birikim.value = null
  }
}

onMounted(() => {
  void yenidenYukle()
  void birikimYukle()
})
watch(donem, () => {
  yukleniyor.value = true
  void yukle()
})

const uyarilarAcik = ref(false)

/** Takvimde yeri olmayan uyarılar: son ödeme günü bilinmeyen faturalar ve zekât (günü belli olanlar Ay saatinde) */
const gunsuzFaturalar = computed(
  () => ozet.value?.uyarilar.bekleyen_faturalar.filter((f) => f.son_odeme_tarihi === null) ?? [],
)
const zekatUyarilari = computed(() => (auth.yonetici ? (ozet.value?.uyarilar.zekat ?? []) : []))

/** En çok harcanan kategori ("Ekstredeki diğer" kategori değildir) */
const enCok = computed(() => {
  const k = ozet.value?.gider.kategoriler.filter((x) => !x.diger && x.toplam > 0) ?? []

  return k.length ? k.reduce((a, b) => (b.toplam > a.toplam ? b : a)) : null
})

/* ---------- Ayrıntı akordiyonu ---------- */
const evBakiye = ref<number | null>(null)
/** Geliri ya da beklenen geliri olan kişiler (boş kutu çizilmez) */
const gelirKisileri = computed(
  () => ozet.value?.gelir.kisiler.filter((k) => k.toplam > 0 || k.beklenen_sayisi > 0) ?? [],
)
const gelirVar = computed(
  () => gelirKisileri.value.length > 0 || !!ozet.value?.gelir.beklenenler.length,
)
const giderVar = computed(
  () =>
    !!ozet.value &&
    (ozet.value.gider.kategoriler.length > 0 || ozet.value.gider.beklenenler.length > 0),
)
const beklenenNotu = (n: number): string | null => (n ? `${n} beklenen` : null)

const grafik = computed(() => {
  const k = ozet.value?.gider.kategoriler.filter((x) => x.toplam > 0) ?? []

  return {
    etiketler: k.map((x) => x.ad),
    seriler: [
      {
        ad: 'Gider',
        veri: k.map((x) => x.toplam),
        renk: k.map((x) => `--p-${x.renk ?? 'slate'}-500`),
      },
    ],
  }
})

function alindi(b: BeklenenGelir): void {
  varsayilan.value = {
    uye_id: b.kaynak.uye_id,
    gelir_kaynagi_id: b.kaynak.id,
    gelir_turu_id: b.kaynak.gelir_turu_id,
    duzen: b.kaynak.duzen,
    tutar: b.kaynak.beklenen_tutar,
    para_birimi: b.kaynak.para_birimi,
    donem: b.donem,
    ...(b.tarih && b.tarih <= bugun() ? { tarih: b.tarih } : {}),
  }
  gelirFormuAcik.value = true
}

/** Beklenen düzenli gider ödendi: kaynağın tutarıyla, o dönem için gider formu açılır */
function odendi(b: BeklenenGider): void {
  giderVarsayilan.value = {
    gider_kaynagi_id: b.kaynak.id,
    kategori_id: b.kaynak.kategori_id,
    aciklama: b.kaynak.ad,
    tutar: b.kaynak.beklenen_tutar,
    donem: b.donem,
    ...(b.tarih && b.tarih <= bugun() ? { tarih: b.tarih } : {}),
  }
  giderFormuAcik.value = true
}

const tasarrufEylem = useTasarrufEylemleri(() => yukle())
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
</script>

<template>
  <div class="flex flex-col gap-4">
    <AySecici v-model="donem" :ileri-sinir="null" class="ay-carki-yapiskan" />
    <div
      v-if="yuklemeHatasi"
      class="kart flex flex-col items-start gap-3 p-4 text-sm text-surface-700"
      role="alert"
      aria-live="polite"
      data-test="butce-ozeti-yukleme-hatasi"
    >
      <p>Hane özeti yüklenemedi. Bağlantınızı kontrol edip yeniden deneyin.</p>
      <Button
        label="Tekrar dene"
        icon="pi pi-refresh"
        severity="secondary"
        outlined
        @click="yenidenYukle(true)"
      />
    </div>
    <div v-else-if="!ozet" class="flex flex-col items-center gap-4" aria-hidden="true">
      <Skeleton shape="circle" size="17rem" class="my-8" />
      <Skeleton height="3.5rem" border-radius="1rem" />
      <Skeleton height="6rem" border-radius="1.25rem" />
    </div>
    <div
      v-else
      class="flex flex-col gap-5 transition-opacity duration-200"
      :class="{ 'pointer-events-none opacity-50': yukleniyor }"
      :aria-busy="yukleniyor"
    >
      <ParaTakvimiBolumu
        :ozet="ozet"
        :takvim="takvim"
        @degisti="yukle"
        @alindi="alindi"
        @odendi="odendi"
        @alim="gunAlimiYap($event)"
      >
        <!-- Takvimde yeri olmayan uyarılar; dokununca liste -->
        <button
          v-if="gunsuzFaturalar.length || zekatUyarilari.length"
          type="button"
          class="kart flex min-h-12 items-center gap-2 px-3 py-2 text-left"
          aria-haspopup="dialog"
          data-test="uyari-ozeti"
          @click="uyarilarAcik = true"
        >
          <span class="flex min-w-0 flex-1 flex-wrap gap-1.5">
            <span
              v-if="gunsuzFaturalar.length"
              class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-900 ring-1 ring-amber-200"
              >{{ gunsuzFaturalar.length }} faturanın son ödeme günü yok</span
            >
            <span
              v-if="zekatUyarilari.length"
              class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-900 ring-1 ring-emerald-200"
              >Zekât hatırlatması</span
            >
          </span>
          <i class="pi pi-chevron-right text-xs text-surface-400" aria-hidden="true" />
        </button>

        <div
          v-if="birikim || enCok"
          class="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2"
        >
          <RouterLink
            v-if="birikim"
            :to="{ name: 'ozet' }"
            class="kart min-w-0 px-3.5 py-3 transition-colors hover:bg-surface-50"
            data-test="birikim-kutusu"
          >
            <span class="block text-sm text-surface-600">Birikimim</span>
            <AkiskanTutar :metin="tl(birikim)" boyut="kutu" class="font-bold text-surface-900" />
          </RouterLink>
          <RouterLink
            v-if="enCok"
            :to="{
              name: 'aile-islemler',
              query: { ay: ozet.donem, kategori_id: enCok.kategori_id ?? 'yok' },
            }"
            class="kart min-w-0 px-3.5 py-3 transition-colors hover:bg-surface-50"
            data-test="en-cok-kutusu"
          >
            <span class="block truncate text-sm text-surface-600">En çok: {{ enCok.ad }}</span>
            <AkiskanTutar
              :metin="tl(enCok.toplam)"
              boyut="kutu"
              class="font-bold text-surface-900"
            />
          </RouterLink>
        </div>
      </ParaTakvimiBolumu>

      <Accordion
        class="kart px-3 py-1 sm:px-4 [&_.p-accordioncontent-content]:!px-1 [&_.p-accordioncontent-wrapper]:min-w-0 [&_.p-accordioncontent-wrapper]:overflow-hidden [&_.p-accordionpanel:last-child]:!border-b-0"
        data-test="ayrintilar"
      >
        <AccordionPanel v-if="giderVar" value="gider" class="border-surface-100">
          <AccordionHeader class="!px-1 !py-3 sm:!px-2" data-test="ayrinti-gider">
            <AyrintiBasligi
              ikon="pi pi-chart-pie"
              renk="emerald"
              baslik="Giderler"
              :not="beklenenNotu(ozet.gider.beklenenler.length)"
              :deger="tl(ozet.gider.toplam)"
            />
          </AccordionHeader>
          <AccordionContent>
            <p v-if="!ozet.gider.kategoriler.length" class="py-3 text-sm text-surface-500">
              Bu ay gider yok.
            </p>
            <div v-else class="grid grid-cols-1 items-center gap-4 sm:grid-cols-2">
              <VeriGrafigi
                tur="doughnut"
                :etiketler="grafik.etiketler"
                :seriler="grafik.seriler"
                aciklama="Kategorilere göre gider"
                yukseklik="13rem"
                :gosterge="false"
                :deger-bicimi="tl"
              />
              <ul class="flex flex-col gap-1.5 text-sm">
                <li v-for="k in ozet.gider.kategoriler" :key="k.ad">
                  <button
                    type="button"
                    class="flex w-full items-center justify-between gap-2 text-left"
                    :disabled="k.diger"
                    @click="
                      router.push({
                        name: 'aile-islemler',
                        query: { ay: donem, kategori_id: k.kategori_id ?? 'yok' },
                      })
                    "
                  >
                    <span class="flex items-center gap-2 text-surface-700">
                      <span
                        class="h-2.5 w-2.5 rounded-full"
                        :style="{ background: `var(--p-${k.renk ?? 'slate'}-500)` }"
                      />
                      {{ k.ad }}
                    </span>
                    <span
                      class="font-semibold tabular-nums"
                      :class="k.toplam < 0 ? 'text-emerald-700' : ''"
                      >{{ tl(k.toplam) }}</span
                    >
                  </button>
                </li>
              </ul>
            </div>
            <ul
              v-if="
                ozet.gider.haric.length ||
                ozet.gider.kartsiz_faturalar > 0 ||
                ozet.gider.duzenli.toplam > 0
              "
              class="mt-3 flex flex-col gap-1 rounded-2xl bg-surface-50 p-3 text-xs text-surface-600"
            >
              <li v-if="ozet.gider.duzenli.toplam > 0">
                Düzenli ödemeler ve tek seferlik giderler
                {{ tl(ozet.gider.duzenli.toplam) }} giderde (Giderler).
              </li>
              <li v-if="ozet.gider.kartsiz_faturalar > 0">
                Kartsız ödenen faturalar {{ tl(ozet.gider.kartsiz_faturalar) }} giderde (Faturalar).
              </li>
              <li v-for="h in ozet.gider.haric" :key="h.tur">
                {{ h.etiket }} {{ tl(h.toplam) }}: ekstre borcunun içinde, ayrıca eklenmedi.
              </li>
            </ul>
            <RouterLink
              :to="{ name: 'aile-islemler', query: { ay: ozet.donem } }"
              class="mt-2 inline-flex min-h-10 items-center text-sm font-semibold text-primary-700 hover:underline"
              >Kart işlemleri</RouterLink
            >
            <section
              v-if="ozet.gider.beklenenler.length"
              class="mt-3 border-t border-surface-100 pt-3"
            >
              <h3 class="bolum-etiketi">Beklenen giderler</h3>
              <p class="mb-1 text-xs text-surface-500">Ödenene kadar gider toplamına katılmaz.</p>
              <ul class="divide-y divide-surface-100">
                <li
                  v-for="b in ozet.gider.beklenenler"
                  :key="b.kaynak.id"
                  class="flex items-center gap-3 py-2.5"
                >
                  <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-semibold">{{ b.kaynak.ad }}</span>
                    <span v-if="b.tarih" class="block text-xs text-surface-500">{{
                      tarih(b.tarih)
                    }}</span>
                  </span>
                  <span class="text-sm text-surface-500 tabular-nums">{{
                    tl(b.kaynak.beklenen_tutar)
                  }}</span>
                  <Button label="Ödendi" size="small" outlined @click="odendi(b)" />
                </li>
              </ul>
              <RouterLink
                :to="{ name: 'aile-gelir-gider', query: { panel: 'gider' } }"
                class="mt-2 inline-flex min-h-10 items-center text-sm font-semibold text-primary-700 hover:underline"
                >Düzenli ödemeler</RouterLink
              >
            </section>
          </AccordionContent>
        </AccordionPanel>
        <AccordionPanel v-if="gelirVar" value="gelir" class="border-surface-100">
          <AccordionHeader class="!px-1 !py-3 sm:!px-2" data-test="ayrinti-gelir">
            <AyrintiBasligi
              ikon="pi pi-arrow-down-left"
              renk="sky"
              baslik="Gelirler"
              :not="beklenenNotu(ozet.gelir.beklenenler.length)"
              :deger="tl(ozet.gelir.toplam)"
            />
          </AccordionHeader>
          <AccordionContent>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <div v-for="k in gelirKisileri" :key="k.uye.id" class="rounded-2xl bg-surface-50 p-4">
                <div class="flex items-baseline justify-between gap-2">
                  <h3 class="font-bold text-surface-900">{{ k.uye.ad }}</h3>
                  <span class="font-semibold tabular-nums">{{ tl(k.toplam) }}</span>
                </div>
                <p class="mt-1 text-xs text-surface-500">
                  Maaş ve düzenli {{ tl(k.duzenli) }} · ek / düzensiz
                  {{ tl(k.duzensiz + k.tek_seferlik) }}
                </p>
                <ul v-if="k.turler.length" class="mt-2 flex flex-col gap-1 text-sm">
                  <li
                    v-for="t in k.turler"
                    :key="t.gelir_turu_id"
                    class="flex justify-between gap-2"
                  >
                    <span class="text-surface-600">{{ t.etiket }}</span>
                    <span class="tabular-nums">{{ tl(t.toplam) }}</span>
                  </li>
                </ul>
                <p v-if="k.beklenen_sayisi" class="mt-2 text-xs text-amber-700">
                  {{ k.beklenen_sayisi }} beklenen gelir (alınmadı)
                </p>
              </div>
            </div>
            <section
              v-if="ozet.gelir.beklenenler.length"
              class="mt-3 border-t border-surface-100 pt-3"
            >
              <h3 class="bolum-etiketi">Beklenen gelirler</h3>
              <p class="mb-1 text-xs text-surface-500">Alınana kadar gelir toplamına katılmaz.</p>
              <ul class="divide-y divide-surface-100">
                <li
                  v-for="b in ozet.gelir.beklenenler"
                  :key="b.kaynak.id"
                  class="flex items-center gap-3 py-2.5"
                >
                  <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-semibold">{{ b.kaynak.ad }}</span>
                    <span class="block text-xs text-surface-500"
                      ><KisiEtiketi :kisi="aile.uye(b.kaynak.uye_id)" /><template v-if="b.tarih">
                        · {{ tarih(b.tarih) }}</template
                      ></span
                    >
                  </span>
                  <span class="text-sm text-surface-500 tabular-nums">{{
                    tl(b.kaynak.beklenen_tutar)
                  }}</span>
                  <Button label="Alındı" size="small" outlined @click="alindi(b)" />
                </li>
              </ul>
            </section>
          </AccordionContent>
        </AccordionPanel>
        <AccordionPanel value="tasarruf" class="border-surface-100" data-test="tasarruf-bolumu">
          <AccordionHeader class="!px-1 !py-3 sm:!px-2" data-test="ayrinti-tasarruf">
            <AyrintiBasligi
              ikon="pi pi-wallet"
              renk="amber"
              baslik="Tasarruf"
              :not="ozet.gunler.length ? `${ozet.gunler.length} altın / döviz günü` : null"
              :deger="tl(ozet.tasarruf.toplam)"
            />
          </AccordionHeader>
          <AccordionContent>
            <p v-if="!ozet.tasarruf.kalemler.length" class="py-1 text-sm text-surface-500">
              Bu ay tasarruf yok. Altın, döviz, hisse ya da fon alarak bir portföy hesabına
              ayırabilirsiniz.
            </p>
            <div v-else class="divide-y divide-surface-100">
              <TasarrufKalemi
                v-for="t in ozet.tasarruf.kalemler"
                :key="t.id"
                :kalem="t"
                @sil="tasarrufEylem.sil"
                @dahil="tasarrufEylem.dahil"
                @ac="tasarrufOzetiAc"
              />
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
              <Button
                label="Tasarruf yap"
                icon="pi pi-wallet"
                size="small"
                data-test="tasarruf-yap"
                @click="tasarrufAc"
              />
              <RouterLink
                :to="{ name: 'aile-tasarruf' }"
                class="text-sm font-semibold text-primary-700 hover:underline"
                data-test="tum-donemler"
                >Tüm dönemler</RouterLink
              >
            </div>
            <section class="mt-4 border-t border-surface-100 pt-3" data-test="gunler-bolumu">
              <div class="flex items-center justify-between gap-2">
                <h3 class="bolum-etiketi">Altın / döviz günleri</h3>
                <Button
                  label="Gün ekle"
                  icon="pi pi-plus"
                  size="small"
                  severity="secondary"
                  outlined
                  data-test="gun-ekle"
                  @click="gunEkle"
                />
              </div>
              <p v-if="!ozet.gunler.length" class="mt-1 text-sm text-surface-500">
                Her ay aynı miktarda altın ya da döviz aldığınız bir gün varsa ekleyin; günü gelince
                ay saatinde görünür.
              </p>
              <ul v-if="ozet.gunler.length" class="divide-y divide-surface-100">
                <li
                  v-for="g in ozet.gunler"
                  :key="g.gun.id"
                  class="flex flex-wrap items-center gap-3 py-2.5"
                  data-test="gun-satiri"
                >
                  <button
                    type="button"
                    class="min-w-0 flex-[1_1_11rem] text-left"
                    @click="gunDuzenle(g.gun)"
                  >
                    <span class="block truncate text-sm font-semibold">{{ g.gun.ad }}</span>
                    <span class="block text-xs text-surface-500">
                      {{ g.gun.miktar }} {{ g.gun.varlik_birim ?? '' }} {{ g.gun.varlik_ad }} · her
                      ayın {{ g.gun.ay_gunu }}'i · {{ g.gun.hesap_ad }}
                    </span>
                  </button>
                  <span
                    v-if="g.durum === 'sira_bizde'"
                    class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700"
                    data-test="gun-sira-bizde"
                    >Sıra bizde</span
                  >
                  <span
                    v-else-if="g.durum === 'yapildi'"
                    class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700"
                    data-test="gun-yapildi"
                    >{{ g.elden ? 'Evdekinden verildi' : 'Alım yapıldı' }}</span
                  >
                  <span v-else class="flex flex-wrap items-center gap-2">
                    <Button
                      :label="evdekiEtiketi(g.gun.varlik_tur)"
                      size="small"
                      severity="secondary"
                      outlined
                      data-test="gun-evden-ver"
                      @click="gunAlimiYap(g, true)"
                    />
                    <Button
                      :label="g.vadesi_geldi ? 'Bu ayın alımını yap' : 'Alımı şimdi yap'"
                      icon="pi pi-check"
                      size="small"
                      :severity="g.vadesi_geldi ? 'primary' : 'secondary'"
                      :outlined="!g.vadesi_geldi"
                      data-test="gun-alimi-yap"
                      @click="gunAlimiYap(g)"
                    />
                  </span>
                </li>
              </ul>
            </section>
          </AccordionContent>
        </AccordionPanel>
        <AccordionPanel value="ev" class="border-surface-100">
          <AccordionHeader class="!px-1 !py-3 sm:!px-2" data-test="ayrinti-ev">
            <AyrintiBasligi
              ikon="pi pi-home"
              renk="orange"
              baslik="Ev nakdi"
              :deger="evBakiye === null ? null : tl(evBakiye)"
            />
          </AccordionHeader>
          <AccordionContent>
            <EvNakdiKarti gomulu @bakiye="evBakiye = $event" />
          </AccordionContent>
        </AccordionPanel>
        <AccordionPanel
          v-if="ozet.gider.taksitler.length"
          value="taksitler"
          class="border-surface-100"
        >
          <AccordionHeader class="!px-1 !py-3 sm:!px-2" data-test="ayrinti-taksitler">
            <AyrintiBasligi
              ikon="pi pi-credit-card"
              renk="indigo"
              baslik="Taksitler"
              :not="`${ozet.gider.taksitler.length} taksit bu ay`"
              :deger="tl(toplamTl(ozet.gider.taksitler.map((t) => t.aya_dusen)))"
            />
          </AccordionHeader>
          <AccordionContent>
            <ul class="divide-y divide-surface-100 text-sm">
              <li
                v-for="t in ozet.gider.taksitler"
                :key="t.islem_id"
                class="flex items-center justify-between gap-3 border-l-4 py-2 pl-3"
                :style="{ borderLeftColor: kartRengiCss(aile.kart(t.kart_id)) }"
                data-test="taksit-satiri"
              >
                <span class="min-w-0">
                  <span class="block truncate font-semibold">{{ t.aciklama }}</span>
                  <span class="block text-xs text-surface-500">
                    <KartEtiketi :kart-id="t.kart_id" /> · {{ t.taksit_no }}/{{ t.taksit_sayisi }} ·
                    toplam borç {{ tl(t.toplam_borc) }}{{ t.toplam_tahmini ? ' (yaklaşık)' : '' }}
                  </span>
                </span>
                <span class="text-right">
                  <span class="block font-semibold tabular-nums">{{ tl(t.aya_dusen) }}</span>
                  <span class="block text-xs text-surface-500">bu aya düşen</span>
                </span>
              </li>
            </ul>
            <RouterLink
              :to="{ name: 'aile-taksitler' }"
              class="mt-2 inline-flex min-h-10 items-center text-sm font-semibold text-primary-700 hover:underline"
              data-test="taksit-takibi-baglantisi"
              >Taksit takibi</RouterLink
            >
          </AccordionContent>
        </AccordionPanel>
        <AccordionPanel
          v-if="ozet.gider.sonraki_taksitler.length"
          value="sonraki"
          class="border-surface-100"
        >
          <AccordionHeader class="!px-1 !py-3 sm:!px-2" data-test="ayrinti-sonraki">
            <AyrintiBasligi
              ikon="pi pi-calendar-plus"
              renk="violet"
              baslik="Sonraki taksitler"
              not="kalan borç"
              :deger="tl(toplamTl(ozet.gider.sonraki_taksitler.map((k) => k.toplam)))"
            />
          </AccordionHeader>
          <AccordionContent>
            <p class="mb-2 text-xs text-surface-500">
              Bu aydaki taksitli harcamaların sonraki her ay ödenecek taksitleri.
            </p>
            <ul class="mb-4 flex flex-col gap-2 text-sm" data-test="sonraki-taksit-aylari">
              <li
                v-for="a in ozet.gider.sonraki_taksit_aylari"
                :key="a.donem"
                class="rounded-2xl bg-surface-50 px-3 py-2"
                data-test="sonraki-taksit-ayi"
              >
                <div class="flex items-center justify-between gap-3">
                  <span class="font-semibold">{{ a.etiket }}</span>
                  <span class="font-semibold tabular-nums">{{ tl(a.toplam) }}</span>
                </div>
                <ul class="mt-1 text-xs text-surface-500">
                  <li
                    v-for="c in a.kartlar"
                    :key="c.kart_id"
                    class="flex items-center justify-between gap-3 py-0.5"
                  >
                    <KartEtiketi :kart-id="c.kart_id" />
                    <span class="tabular-nums">{{ tl(c.tutar) }}</span>
                  </li>
                </ul>
              </li>
            </ul>
            <p class="mb-2 text-xs text-surface-500">Kart başına kalan taksitlerin toplamı.</p>
            <ul class="flex flex-col gap-3 text-sm">
              <li
                v-for="k in ozet.gider.sonraki_taksitler"
                :key="k.kart_id"
                class="border-l-4 pl-3"
                :style="{ borderLeftColor: kartRengiCss(aile.kart(k.kart_id)) }"
                data-test="sonraki-taksit-karti"
              >
                <div class="flex items-center justify-between gap-3">
                  <span class="font-semibold"><KartEtiketi :kart-id="k.kart_id" /></span>
                  <span class="font-semibold tabular-nums"
                    >{{ tl(k.toplam) }}{{ k.tahmini ? ' (yaklaşık)' : '' }}</span
                  >
                </div>
                <ul class="mt-1 divide-y divide-surface-100 text-xs text-surface-500">
                  <li
                    v-for="m in k.kalemler"
                    :key="m.islem_id"
                    class="flex justify-between gap-3 py-1"
                  >
                    <span class="min-w-0 flex-1">
                      <span class="block break-words">{{ m.aciklama }}</span>
                      <span class="block">{{ m.kalan_adet }} taksit × {{ tl(m.aya_dusen) }}</span>
                    </span>
                    <span class="self-start tabular-nums">{{ tl(m.kalan_toplam) }}</span>
                  </li>
                </ul>
              </li>
            </ul>
          </AccordionContent>
        </AccordionPanel>
        <AccordionPanel
          v-if="ozet.faturalar.turler.length || ozet.faturalar.donemi_bilinmeyen"
          value="faturalar"
          class="border-surface-100"
        >
          <AccordionHeader class="!px-1 !py-3 sm:!px-2" data-test="ayrinti-faturalar">
            <AyrintiBasligi
              ikon="pi pi-bolt"
              renk="cyan"
              baslik="Faturalar"
              not="hizmet ayı"
              :deger="tl(ozet.faturalar.toplam)"
            />
          </AccordionHeader>
          <AccordionContent>
            <p class="mb-2 text-xs text-surface-500">
              Bu ayın hizmeti için faturalar; ödendikleri ayın gideri olarak zaten sayıldı, burada
              ayrıca toplanmaz.
            </p>
            <p v-if="!ozet.faturalar.turler.length" class="text-sm text-surface-500">
              Bu hizmet ayına fatura yok.
            </p>
            <ul v-else class="flex flex-col gap-1.5 text-sm">
              <li
                v-for="t in ozet.faturalar.turler"
                :key="t.fatura_turu_id"
                class="flex justify-between gap-2"
              >
                <span class="flex items-center gap-2"
                  ><i :class="t.ikon ?? 'pi pi-file'" class="text-surface-400" /> {{ t.ad }}</span
                >
                <span class="font-semibold tabular-nums">{{ tl(t.toplam) }}</span>
              </li>
              <li
                class="flex justify-between gap-2 border-t border-surface-100 pt-1.5 font-semibold"
              >
                <span>Toplam</span><span class="tabular-nums">{{ tl(ozet.faturalar.toplam) }}</span>
              </li>
              <li v-if="ozet.faturalar.bekleyen > 0" class="text-xs text-amber-700">
                Ödenmemiş: {{ tl(ozet.faturalar.bekleyen) }}
              </li>
            </ul>
            <p v-if="ozet.faturalar.donemi_bilinmeyen" class="mt-2 text-xs text-surface-500">
              {{ ozet.faturalar.donemi_bilinmeyen }} faturanın hizmet ayı bilinmiyor (hiçbir aya
              yazılmadı).
            </p>
            <RouterLink
              :to="{ name: 'aile-faturalar' }"
              class="mt-2 inline-flex min-h-10 items-center text-sm font-semibold text-primary-700 hover:underline"
              >Faturalar</RouterLink
            >
          </AccordionContent>
        </AccordionPanel>
        <AccordionPanel value="hesap" class="border-surface-100">
          <AccordionHeader class="!px-1 !py-3 sm:!px-2" data-test="ayrinti-hesap">
            <AyrintiBasligi ikon="pi pi-info" renk="slate" baslik="Toplamlar nasıl hesaplanıyor?" />
          </AccordionHeader>
          <AccordionContent>
            <p class="mb-2 text-sm text-surface-600" data-test="ozet-fark">
              Kalan = gelir − gider − tasarruf; tasarruf öncesi fark {{ tl(ozet.fark) }}.
              <template v-if="auth.yonetici && ozet.zekat && ozet.zekat.adet > 0">
                Bu ay verilen zekât {{ tl(ozet.zekat.verilen) }} (bilgi; gider ve kalana dahil
                değil).
              </template>
            </p>
            <div class="text-sm text-surface-600">
              <ul class="list-disc space-y-1 pl-5">
                <li>
                  Gelir: bu aya ait (dönemi bu ay) alınmış gelirler. Beklenen ama alınmamış gelir
                  toplama katılmaz.
                </li>
                <li>
                  Gider: kart gideri, son ödemesi o ayda olan ekstrenin dönem borcunun tamamıdır
                  (devreden borç, taksit, faiz, ödeme ve bonus dahil; ayrılmaz). Kategori grafiği
                  ekstre satırlarından çıkar, borçla farkı "Ekstredeki diğer" olarak görünür.
                  Ekstresi henüz gelmemiş elle girilen kart harcamaları ay giderine eklenir.
                </li>
                <li>
                  Kartla ödenen fatura ekstre borcunun içindedir, ayrıca sayılmaz; kartsız ödenen
                  fatura ödendiği ayın gideridir.
                </li>
                <li>
                  Düzenli ödemeler (Giderler) ödendi diye girildiği ayın gideridir; kartla ödenenler
                  kart ekstresinden gelir, ayrıca girilmez.
                </li>
                <li>
                  Tasarruf gider değildir: seçilen portföy hesabına alış olarak yazılır, kalan
                  paradan düşülür (kalan = gelir − gider − tasarruf).
                </li>
                <li>
                  Faturalar bölümü hizmet ayına göredir ve bilgi içindir; gidere ikinci kez
                  eklenmez.
                </li>
              </ul>
            </div>
          </AccordionContent>
        </AccordionPanel>
      </Accordion>
    </div>

    <UygulamaPenceresi v-model:visible="uyarilarAcik" baslik="Uyarılar" :genislik="30">
      <div
        v-if="ozet"
        class="flex flex-col gap-2 pb-2"
        data-test="uyari-listesi"
        @click="uyarilarAcik = false"
      >
        <RouterLink
          v-for="f in gunsuzFaturalar"
          :key="`b${f.id}`"
          :to="{ name: 'aile-faturalar' }"
          class="flex items-center gap-2 rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-900"
        >
          <i class="pi pi-clock" />
          <span class="min-w-0 flex-1 truncate"
            >{{ f.saglayici_ad }} {{ f.hizmet_donemi_etiketi ?? '' }} ödenmedi</span
          >
          <span class="font-semibold whitespace-nowrap">{{ tl(f.tutar) }}</span>
        </RouterLink>
        <RouterLink
          v-for="z in zekatUyarilari"
          :key="`z${z.tur}${z.yil_id ?? ''}`"
          :to="{ name: 'yonetim', query: { sekme: 'zekat' } }"
          class="flex items-center gap-2 rounded-xl bg-emerald-50 px-3 py-2 text-sm text-emerald-900"
          data-test="zekat-uyari"
        >
          <i class="pi pi-heart" />
          <span class="min-w-0 flex-1">{{ z.mesaj }}</span>
          <span v-if="z.kalan" class="font-semibold whitespace-nowrap">{{ tl(z.kalan) }}</span>
        </RouterLink>
      </div>
    </UygulamaPenceresi>
    <GiderFormu
      v-model:visible="giderFormuAcik"
      :varsayilan="giderVarsayilan"
      :kaynaklar="giderKaynaklari"
      @kaydedildi="yukle"
    />
    <TasarrufFormu v-model:visible="tasarrufAcik" @kaydedildi="yukle" />
    <TasarrufOzetiDialog
      v-model:visible="ozetAcik"
      :tasarruf="ozetKalem"
      @duzenle="tasarrufDuzenle"
    />
    <TasarrufFormu
      v-model:visible="duzeltmeAcik"
      :tasarruf="duzeltilen"
      @kaydedildi="yukle"
      @sil="tasarrufEylem.sil"
    />
    <TasarrufFormu
      v-model:visible="gunAlimiAcik"
      :gun="alimGunu"
      :evden="alimEvden"
      @kaydedildi="yukle"
    />
    <TasarrufGunuFormu v-model:visible="gunFormuAcik" :gun="duzenlenenGun" @kaydedildi="yukle" />
    <GelirFormu
      v-model:visible="gelirFormuAcik"
      :varsayilan="varsayilan"
      :kaynaklar="kaynaklar"
      @kaydedildi="yukle"
    />
  </div>
</template>

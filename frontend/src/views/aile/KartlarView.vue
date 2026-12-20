<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Button from 'primevue/button'
import Skeleton from 'primevue/skeleton'
import { useConfirm } from 'primevue/useconfirm'
import { useToast } from 'primevue/usetoast'
import AkiskanTutar from '@/components/AkiskanTutar.vue'
import BosDurum from '@/components/BosDurum.vue'
import AySecici from '@/components/aile/AySecici.vue'
import KartGrafigi from '@/components/grafik/KartGrafigi.vue'
import KartEtiketi from '@/components/aile/KartEtiketi.vue'
import KartYukCubuklari, { type KartYuku } from '@/components/aile/KartYukCubuklari.vue'
import TaksitYukGrafigi from '@/components/aile/TaksitYukGrafigi.vue'
import ElleEkstreDialog from '@/components/aile/ElleEkstreDialog.vue'
import EkstreYukleDialog from '@/components/aile/EkstreYukleDialog.vue'
import KartFormu from '@/components/aile/KartFormu.vue'
import SonOdemeHatirlaticilari from '@/components/aile/SonOdemeHatirlaticilari.vue'
import { aileApi, type AylikOzet, type Ekstre } from '@/api/aile'
import { hataMesaji } from '@/api/http'
import { useSonIstek } from '@/composables/useSonIstek'
import { useAileStore } from '@/stores/aile'
import { tl, yuzde } from '@/utils/bicim'
import { donemEkle, donemEtiketi, gecerliDonem } from '@/utils/donem'

/**
 * Bütçe → Kartlar (seçenek 5 "Borç ve taksit yükü", kullanıcı seçimi 2026-12-20): ay çarkı (ekstre dönemi) → koyu
 * özet (dönem borcu, önceki döneme göre, bu ay taksit, kalan taksit borcu) → sekmeler Kartlar / Taksit yükü / Yıl
 * (`?sekme=`) → incelemeyi bekleyen ekstreler → son ödeme hatırlatıcıları → Ekstre ekle / Kart ekle.
 */
const aile = useAileStore()
const route = useRoute()
const router = useRouter()
const ekstreler = ref<Ekstre[] | null>(null)
const yuklemeHatasi = ref(false)
const kartFormuAcik = ref(false)
const yukleAcik = ref(false)
const elleAcik = ref(false)
const yukleTuru = ref<'kart' | 'yapistir'>('kart')
/** Kartın kendi düğmelerinden açılınca o kart önceden seçili gelir; alttaki genel düğmede null */
const islemKartId = ref<number | null>(null)

function yukleAc(tur: 'kart' | 'yapistir', kartId: number | null = null): void {
  yukleTuru.value = tur
  islemKartId.value = kartId
  yukleAcik.value = true
}

function elleAc(kartId: number | null = null): void {
  islemKartId.value = kartId
  elleAcik.value = true
}

async function yukle(): Promise<void> {
  yuklemeHatasi.value = false
  try {
    await aile.yukle()
    ekstreler.value = await aileApi.ekstreler()
  } catch {
    yuklemeHatasi.value = true
  }
}

async function yenidenYukle(): Promise<void> {
  yuklemeHatasi.value = false
  try {
    await aile.yukle(true)
    ekstreler.value = await aileApi.ekstreler()
  } catch {
    yuklemeHatasi.value = true
  }
}

onMounted(() => void yukle())

const bekleyenler = computed(() => (ekstreler.value ?? []).filter((e) => e.durum === 'taslak'))

const confirm = useConfirm()
const toast = useToast()
/** İnceleme bekleyen (taslak) ekstreyi siler; satırları ve PDF'i de gider */
function ekstreSil(e: Ekstre): void {
  confirm.require({
    header: 'Ekstreyi sil',
    message: `${e.donem_etiketi ?? 'Bu ekstre'} silinsin mi? Satırları ve PDF dosyası da silinir.`,
    acceptProps: { label: 'Sil', severity: 'danger' },
    rejectProps: { label: 'Vazgeç', severity: 'secondary', text: true },
    accept: async () => {
      try {
        await aileApi.ekstreSil(e.id)
        ekstreler.value = (ekstreler.value ?? []).filter((x) => x.id !== e.id)
        toast.add({ severity: 'success', summary: 'Ekstre silindi', life: 3000 })
      } catch (hata) {
        toast.add({
          severity: 'error',
          summary: 'Silinemedi',
          detail: hataMesaji(hata),
          life: 5000,
        })
      }
    },
  })
}

/** Hatırlatıcıda güncellenen ekstre (ödendi / toplamda) listede yerine konur */
function ekstreDegisti(yeni: Ekstre): void {
  ekstreler.value = (ekstreler.value ?? []).map((e) => (e.id === yeni.id ? { ...e, ...yeni } : e))
}

/** Seçilebilecek en yeni ekstre dönemi (onaylı ekstrelerin ayı: son ödeme ayı); seçici bundan ileri gitmez */
const enYeni = computed(() => {
  const donemler = (ekstreler.value ?? [])
    .filter((e) => e.durum === 'onaylandi' && gecerliDonem(e.donem))
    .map((e) => e.donem)
    .sort()

  return donemler[donemler.length - 1] ?? null
})
/** Kartlardaki ekstre dönemi: seçilmediyse en yeni ekstre dönemi */
const seciliDonem = ref<string | null>(null)
const aktifDonem = computed(() => seciliDonem.value ?? enYeni.value)
const donemModeli = computed({
  get: () => aktifDonem.value ?? '',
  set: (v: string) => {
    seciliDonem.value = v
  },
})

/** Bir dönemin onaylı ekstreleri, kart başına en yenisi */
function donemEkstreleri(donem: string | null): Map<number, Ekstre> {
  const harita = new Map<number, Ekstre>()
  if (!donem) return harita
  for (const e of ekstreler.value ?? []) {
    if (e.durum !== 'onaylandi' || e.donem !== donem) continue
    const onceki = harita.get(e.kart_id)
    if (!onceki || e.id > onceki.id) harita.set(e.kart_id, e)
  }

  return harita
}
const buDonem = computed(() => donemEkstreleri(aktifDonem.value))
const oncekiDonem = computed(() =>
  aktifDonem.value ? donemEkstreleri(donemEkle(aktifDonem.value, -1)) : new Map<number, Ekstre>(),
)
const borcToplami = (harita: Map<number, Ekstre>): number =>
  [...harita.values()].reduce((t, e) => t + (e.donem_borcu ?? 0), 0)
const donemBorcu = computed(() => borcToplami(buDonem.value))
/** Önceki döneme göre değişim (%); önceki dönemde ekstre yoksa null */
const degisim = computed(() => {
  const onceki = borcToplami(oncekiDonem.value)
  if (!oncekiDonem.value.size || onceki <= 0) return null

  return ((donemBorcu.value - onceki) / onceki) * 100
})

/** Taksit verisi: seçili dönemin Bütçe özeti (kart başına bu ay taksit, sonraki aylar, kalan) */
const sonIstek = useSonIstek()
const ozet = ref<AylikOzet | null>(null)
const ozetHatasi = ref(false)
async function ozetYukle(): Promise<void> {
  ozet.value = null
  ozetHatasi.value = false
  if (!aktifDonem.value) return
  try {
    const sonuc = await sonIstek(() => aileApi.ozet(aktifDonem.value!))
    if (sonuc !== undefined) ozet.value = sonuc
  } catch {
    ozetHatasi.value = true
  }
}
watch(aktifDonem, () => void ozetYukle(), { immediate: true })

/** Kart başına bu ay taksit (aya düşen) */
const kartTaksiti = computed(() => {
  const harita = new Map<number, number>()
  for (const t of ozet.value?.gider.taksitler ?? []) {
    harita.set(t.kart_id, (harita.get(t.kart_id) ?? 0) + t.aya_dusen)
  }

  return harita
})
const buAyTaksit = computed(() => [...kartTaksiti.value.values()].reduce((t, v) => t + v, 0))
const taksitPayi = computed(() =>
  donemBorcu.value > 0 && buAyTaksit.value <= donemBorcu.value
    ? Math.round((buAyTaksit.value / donemBorcu.value) * 100)
    : null,
)
const kalanTaksit = computed(() => {
  const kalanlar = ozet.value?.gider.sonraki_taksitler ?? []
  const aylar = (ozet.value?.gider.sonraki_taksit_aylari ?? []).filter((a) => a.toplam > 0)

  return {
    toplam: kalanlar.reduce((t, k) => t + k.toplam, 0),
    kalem: kalanlar.reduce((t, k) => t + k.kalem_sayisi, 0),
    tahmini: kalanlar.some((k) => k.tahmini),
    bitis: aylar[aylar.length - 1]?.etiket ?? null,
  }
})

/** Kartlar sekmesi: bu dönem ekstresi olan kartlar çubukta; olmayan aktif kartlar altta */
const yukler = computed<KartYuku[]>(() =>
  aile.siraliKartlar
    .filter((k) => buDonem.value.has(k.id))
    .map((k) => ({
      kart: k,
      ekstre: buDonem.value.get(k.id)!,
      taksit: kartTaksiti.value.get(k.id) ?? 0,
    })),
)
const ekstresizler = computed(() =>
  aile.siraliKartlar.filter((k) => k.aktif && !buDonem.value.has(k.id)),
)

type Sekme = 'kartlar' | 'taksit' | 'yil'
const SEKMELER: { deger: Sekme; etiket: string }[] = [
  { deger: 'kartlar', etiket: 'Kartlar' },
  { deger: 'taksit', etiket: 'Taksit yükü' },
  { deger: 'yil', etiket: 'Yıl' },
]
const sekme = computed<Sekme>(() => {
  const s = route.query.sekme

  return s === 'taksit' || s === 'yil' ? s : 'kartlar'
})
function sekmeSec(s: Sekme): void {
  void router.replace({ query: { ...route.query, sekme: s === 'kartlar' ? undefined : s } })
}
</script>

<template>
  <div class="flex flex-col gap-4">
    <!-- Ekstre dönemi çarkı: özet ve kartlar seçilen dönemin ekstrelerinden -->
    <div
      v-if="enYeni && aile.kartlar.length"
      class="ay-carki-yapiskan"
      data-test="kart-donem-secici"
    >
      <AySecici v-model="donemModeli" :ileri-sinir="enYeni">
        <template #ek>
          <button
            v-if="seciliDonem !== null && seciliDonem !== enYeni"
            type="button"
            class="ay-carki-ek"
            data-test="kart-donem-en-yeni"
            @click="seciliDonem = null"
          >
            En yeni
          </button>
        </template>
      </AySecici>
    </div>

    <div
      v-if="yuklemeHatasi"
      class="kart flex flex-col items-start gap-3 p-4 text-sm text-surface-700"
      role="alert"
      aria-live="polite"
      data-test="kartlar-yukleme-hatasi"
    >
      <p>Kartlar ve ekstreler yüklenemedi. Bağlantınızı kontrol edip yeniden deneyin.</p>
      <Button
        label="Tekrar dene"
        icon="pi pi-refresh"
        severity="secondary"
        outlined
        @click="yenidenYukle"
      />
    </div>
    <div v-else-if="ekstreler === null" class="flex flex-col gap-3">
      <Skeleton v-for="n in 3" :key="n" height="5rem" border-radius="1.5rem" />
    </div>
    <BosDurum
      v-else-if="!aile.kartlar.length"
      baslik="Henüz kart yok"
      aciklama="Bankanızı ve kredi kartınızı adıyla ekleyin (numara istenmez). Sonra ekstre PDF'ini yükleyin."
      ikon="pi pi-credit-card"
    >
      <Button label="Kart ekle" icon="pi pi-plus" @click="kartFormuAcik = true" />
    </BosDurum>
    <template v-else>
      <!-- Koyu özet: dönem borcu, önceki döneme göre, bu ay taksit, kalan taksit borcu -->
      <section class="koyu-kart p-4 sm:p-5" data-test="kart-yuk-ozeti">
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
          <p class="text-sm font-medium text-white/85">
            {{ aktifDonem ? donemEtiketi(aktifDonem).split(' ')[0] : 'Bu dönem' }} dönem borcu
          </p>
          <span
            v-if="degisim !== null"
            class="rounded-full bg-white/15 px-2.5 py-0.5 text-xs font-bold tabular-nums"
            :class="degisim > 0 ? 'koyu-kirmizi' : 'koyu-yesil'"
            data-test="donem-degisimi"
            >{{ donemEtiketi(donemEkle(aktifDonem!, -1)).split(' ')[0] }} ayına göre
            {{ yuzde(degisim) }}</span
          >
        </div>
        <AkiskanTutar :metin="tl(donemBorcu)" class="font-extrabold" data-test="donem-borcu" />
        <div class="mt-3 grid grid-cols-[repeat(auto-fit,minmax(8.5rem,1fr))] gap-2">
          <div class="koyu-kutu px-3 py-2.5">
            <p class="text-xs text-white/80">Bu ay taksit</p>
            <AkiskanTutar
              :metin="ozet ? tl(buAyTaksit) : '—'"
              boyut="kutu"
              class="font-bold"
              data-test="bu-ay-taksit"
            />
            <p v-if="ozet && taksitPayi !== null" class="koyu-mavi text-xs">
              borçta payı %{{ taksitPayi }}
            </p>
          </div>
          <div class="koyu-kutu px-3 py-2.5">
            <p class="text-xs text-white/80">Kalan taksit borcu</p>
            <AkiskanTutar
              :metin="ozet ? (kalanTaksit.tahmini ? '~' : '') + tl(kalanTaksit.toplam) : '—'"
              boyut="kutu"
              class="font-bold"
              data-test="kalan-taksit"
            />
            <p v-if="ozet && kalanTaksit.kalem" class="koyu-sari text-xs">
              {{ kalanTaksit.kalem }} kalem<template v-if="kalanTaksit.bitis">
                · son {{ kalanTaksit.bitis }}</template
              >
            </p>
          </div>
        </div>
      </section>

      <nav class="flex gap-2" aria-label="Kart görünümü" data-test="kart-sekmeleri">
        <button
          v-for="s in SEKMELER"
          :key="s.deger"
          type="button"
          class="hap-sekme flex-1 justify-center"
          :aria-pressed="sekme === s.deger"
          :data-test="`kart-sekme-${s.deger}`"
          @click="sekmeSec(s.deger)"
        >
          {{ s.etiket }}
        </button>
      </nav>

      <!-- Kartlar: kart başına borç çubuğu -->
      <section v-if="sekme === 'kartlar'" class="kart flex flex-col gap-3.5 p-4">
        <div class="flex items-baseline justify-between gap-2">
          <h2 class="bolum-etiketi">Kart başına yük</h2>
          <span class="inline-flex items-center gap-1.5 text-xs text-surface-500"
            ><span
              class="h-2 w-3.5 rounded-sm bg-[repeating-linear-gradient(45deg,var(--p-surface-600)_0_2px,transparent_2px_4px)]"
              aria-hidden="true"
            />taksit</span
          >
        </div>
        <KartYukCubuklari v-if="yukler.length" :satirlar="yukler" />
        <p v-else class="text-sm text-surface-500">Bu dönem onaylı ekstre yok.</p>
        <ul
          v-if="ekstresizler.length"
          class="flex flex-col border-t border-surface-200"
          data-test="ekstresiz-kartlar"
        >
          <li
            v-for="k in ekstresizler"
            :key="k.id"
            class="flex flex-wrap items-center gap-x-2 gap-y-1 border-b border-surface-100 py-2.5 last:border-b-0"
            data-test="kart-satiri"
          >
            <RouterLink
              :to="{ name: 'aile-kart', params: { id: k.id } }"
              class="flex min-w-[9rem] flex-1 flex-col"
            >
              <KartEtiketi :kart-id="k.id" class="text-sm font-semibold" />
              <span class="text-xs text-surface-500">{{
                ekstreler?.length ? 'Bu dönem ekstre yok' : 'Henüz ekstre yok'
              }}</span>
            </RouterLink>
            <Button
              label="Ekstre ekle"
              icon="pi pi-upload"
              size="small"
              severity="secondary"
              outlined
              :aria-label="`${k.ad}: ekstre ekle (PDF ya da JSON)`"
              data-test="kart-ekstre-yukle"
              @click="yukleAc('kart', k.id)"
            />
            <Button
              label="Elle gir"
              icon="pi pi-pencil"
              size="small"
              severity="secondary"
              text
              :aria-label="`${k.ad}: ekstreyi yalnızca tutarla gir`"
              data-test="kart-ekstre-elle"
              @click="elleAc(k.id)"
            />
          </li>
        </ul>
      </section>

      <!-- Taksit yükü: önümüzdeki 6 ay -->
      <section v-else-if="sekme === 'taksit'" class="kart flex flex-col gap-3 p-4">
        <div class="flex items-baseline justify-between gap-2">
          <h2 class="bolum-etiketi">Önümüzdeki 6 ay taksit</h2>
          <RouterLink
            :to="{ name: 'aile-taksitler' }"
            class="text-sm font-semibold text-primary-600"
            data-test="taksit-takibi-baglanti"
            >Taksit takibi ›</RouterLink
          >
        </div>
        <p v-if="ozetHatasi" class="text-sm text-surface-500">
          Taksitler yüklenemedi.
          <button type="button" class="font-semibold text-primary-600" @click="ozetYukle">
            Tekrar dene
          </button>
        </p>
        <Skeleton v-else-if="!ozet && aktifDonem" height="12rem" border-radius="1rem" />
        <p v-else-if="!ozet" class="text-sm text-surface-500">Onaylı ekstre yok.</p>
        <TaksitYukGrafigi
          v-else
          :aylar="ozet.gider.sonraki_taksit_aylari"
          :kalanlar="ozet.gider.sonraki_taksitler"
        />
      </section>

      <!-- Yıl: dönem sonu ödemeler -->
      <KartGrafigi v-else />

      <section v-if="bekleyenler.length" class="kart border-amber-200 bg-amber-50/60 p-4">
        <h2 class="bolum-etiketi mb-2 !text-amber-800">İncelemeyi bekleyen ekstreler</h2>
        <ul class="flex flex-col gap-2">
          <li
            v-for="e in bekleyenler"
            :key="e.id"
            class="flex items-center gap-1 rounded-2xl bg-surface-0 ring-1 ring-amber-200"
          >
            <RouterLink
              :to="{ name: 'aile-ekstre', params: { id: e.id } }"
              class="flex min-w-0 flex-1 items-center justify-between gap-3 p-3"
            >
              <span class="min-w-0">
                <span class="flex items-center gap-1 truncate font-semibold"
                  ><KartEtiketi :kart-id="e.kart_id" /> ·
                  {{ e.donem_etiketi ?? 'Dönem okunamadı' }}</span
                >
                <span class="block text-xs text-surface-500"
                  >{{ e.satir_sayisi }} satır · {{ e.dosya_adi }}</span
                >
              </span>
              <span class="text-sm font-semibold whitespace-nowrap text-primary-600"
                >İncele <i class="pi pi-arrow-right text-xs"
              /></span>
            </RouterLink>
            <Button
              icon="pi pi-trash"
              severity="danger"
              text
              rounded
              size="small"
              class="mr-1 shrink-0"
              aria-label="Ekstreyi sil"
              title="Ekstreyi sil"
              data-test="ekstre-sil"
              @click="ekstreSil(e)"
            />
          </li>
        </ul>
      </section>

      <!-- Son ödeme hatırlatıcıları: akordiyon (sıra, Borç öde, toplam) -->
      <SonOdemeHatirlaticilari :ekstreler="ekstreler ?? []" @degisti="ekstreDegisti" />
    </template>

    <div v-if="!yuklemeHatasi && ekstreler !== null" class="flex flex-wrap gap-2">
      <Button
        v-if="aile.kartlar.length"
        label="Ekstre ekle"
        icon="pi pi-upload"
        class="flex-1"
        data-test="ekstre-ekle"
        @click="yukleAc('kart')"
      />
      <Button
        label="Kart ekle"
        icon="pi pi-plus"
        severity="secondary"
        outlined
        class="flex-1"
        @click="kartFormuAcik = true"
      />
      <RouterLink
        :to="{ name: 'aile-ekstreler' }"
        class="inline-flex basis-full items-center justify-center gap-1.5 rounded-full px-3 py-2 text-sm font-semibold text-primary-600"
        data-test="ekstreler-baglanti"
        ><i class="pi pi-inbox text-xs" /> Bütün ekstreler</RouterLink
      >
    </div>

    <KartFormu v-model:visible="kartFormuAcik" @kaydedildi="yukle" />
    <EkstreYukleDialog
      v-model:visible="yukleAcik"
      :kart-id="islemKartId"
      :baslangic-turu="yukleTuru"
    />
    <ElleEkstreDialog v-model:visible="elleAcik" :kart-id="islemKartId" />
  </div>
</template>

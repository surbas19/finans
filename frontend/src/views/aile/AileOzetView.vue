<script setup lang="ts">
import AkiskanTutar from '@/components/AkiskanTutar.vue'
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
  type Tasarruf,
  type TasarrufGunu,
} from '@/api/aile'
import { useSonIstek } from '@/composables/useSonIstek'
import { useAuthStore } from '@/stores/auth'
import { useAileStore } from '@/stores/aile'
import { bugun, sayi, tarih, tl } from '@/utils/bicim'
import { buAy, donemEtiketi, gecerliDonem } from '@/utils/donem'
import { kartRengiCss } from '@/utils/kartRengi'

/**
 * Bütçe aylık özeti: kişi kişi ve hane geliri (beklenenler ayrı), kategorilere göre gider, fatura toplamları (hizmet
 * ayı), gelir − gider; uyarılar. Toplamların hangi kurala göre hesaplandığı sayfada açıklanır.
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

function gunEkle(): void {
  duzenlenenGun.value = null
  gunFormuAcik.value = true
}
function gunDuzenle(g: TasarrufGunu): void {
  duzenlenenGun.value = g
  gunFormuAcik.value = true
}
function gunAlimiYap(g: AyGunu): void {
  alimGunu.value = g
  gunAlimiAcik.value = true
}
function tasarrufAc(): void {
  alimGunu.value = null
  tasarrufAcik.value = true
}

async function yukle(): Promise<void> {
  try {
    const veri = await sonIstek(() =>
      Promise.all([aileApi.ozet(donem.value), aileApi.kaynaklar(), aileApi.giderKaynaklari()]),
    )
    if (veri === undefined) return
    ozet.value = veri[0]
    kaynaklar.value = veri[1]
    giderKaynaklari.value = veri[2]
    yuklemeHatasi.value = false
  } catch {
    yuklemeHatasi.value = true
  }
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

onMounted(() => void yenidenYukle())
watch(donem, () => {
  ozet.value = null
  void yukle()
})

const uyarilarAcik = ref(false)

const uyariVar = computed(
  () =>
    !!ozet.value &&
    (ozet.value.uyarilar.gecikmis_faturalar.length > 0 ||
      ozet.value.uyarilar.bekleyen_faturalar.length > 0 ||
      (auth.yonetici && (ozet.value.uyarilar.zekat?.length ?? 0) > 0)),
)

/**
 * Ayın sonucu çubuğu (yüzde): gider, tasarruf ve kalan gelirin parçası. Gider + tasarruf gelirden fazlaysa çubuk
 * onların toplamına göre çizilir (kalan dilimi yok, altında kırmızı uyarı).
 */
const sonuc = computed(() => {
  const o = ozet.value
  if (!o) return { toplam: 0, gider: 0, tasarruf: 0, kalan: 0, kalanOrani: null as number | null }
  const gider = Math.max(o.gider.toplam, 0)
  const tasarruf = Math.max(o.tasarruf.toplam, 0)
  const kalan = Math.max(o.kalan, 0)
  const toplam = Math.max(o.gelir.toplam, gider + tasarruf)
  const yuzde = (n: number): number => (toplam > 0 ? Math.round((n / toplam) * 1000) / 10 : 0)

  return {
    toplam,
    gider: yuzde(gider),
    tasarruf: yuzde(tasarruf),
    kalan: yuzde(kalan),
    kalanOrani:
      o.gelir.toplam > 0 && o.kalan >= 0 ? Math.round((o.kalan / o.gelir.toplam) * 100) : null,
  }
})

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

const gunMetni = (gun: number | null | undefined) =>
  gun === null || gun === undefined
    ? ''
    : gun < 0
      ? `${-gun} gün geçti`
      : gun === 0
        ? 'bugün'
        : `${gun} gün kaldı`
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
    <Skeleton v-else-if="!ozet" height="10rem" border-radius="1.5rem" />
    <template v-else>
      <!-- Uyarılar: tek satırda sayaçlar; dokununca liste -->
      <button
        v-if="uyariVar"
        type="button"
        class="kart flex items-center gap-2 px-3 py-2.5 text-left"
        aria-haspopup="dialog"
        data-test="uyari-ozeti"
        @click="uyarilarAcik = true"
      >
        <span class="flex min-w-0 flex-1 flex-wrap gap-1.5">
          <span
            v-if="ozet.uyarilar.gecikmis_faturalar.length"
            class="rounded-full bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-800 ring-1 ring-red-200"
            >{{ ozet.uyarilar.gecikmis_faturalar.length }} gecikmiş fatura</span
          >
          <span
            v-if="ozet.uyarilar.bekleyen_faturalar.length"
            class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-900 ring-1 ring-amber-200"
            >{{ ozet.uyarilar.bekleyen_faturalar.length }} ödenmemiş fatura</span
          >
          <span
            v-if="auth.yonetici && ozet.uyarilar.zekat?.length"
            class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-900 ring-1 ring-emerald-200"
            >Zekât hatırlatması</span
          >
        </span>
        <i class="pi pi-chevron-right text-xs text-surface-400" />
      </button>

      <!-- Ayın sonucu: kalan büyük; çubuk geliri gidere, tasarrufa ve kalana böler -->
      <section class="koyu-kart p-4 sm:p-5" data-test="ay-sonucu">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3">
          <p class="text-sm font-medium text-white/85">{{ donemEtiketi(donem) }} sonunda kalan</p>
          <p v-if="sonuc.kalanOrani !== null" class="text-xs text-white/75">
            gelirin %{{ sonuc.kalanOrani }}
          </p>
        </div>
        <AkiskanTutar
          :metin="tl(ozet.kalan)"
          class="font-extrabold"
          :class="{ 'koyu-kirmizi': ozet.kalan < 0 }"
          data-test="ozet-kalan"
        />
        <div
          v-if="sonuc.toplam > 0"
          class="mt-3 flex h-2.5 overflow-hidden rounded-full bg-white/15"
          role="img"
          :aria-label="`Gider %${sayi(sonuc.gider)}, tasarruf %${sayi(sonuc.tasarruf)}, kalan %${sayi(sonuc.kalan)}`"
          data-test="sonuc-cubugu"
        >
          <span class="bg-white/50" :style="{ width: `${sonuc.gider}%` }" />
          <span class="bg-sky-500" :style="{ width: `${sonuc.tasarruf}%` }" />
          <span class="bg-emerald-500" :style="{ width: `${sonuc.kalan}%` }" />
        </div>
        <p v-if="ozet.kalan < 0" class="koyu-kirmizi mt-1.5 text-xs font-semibold">
          Gider ve tasarruf gelirden {{ tl(-ozet.kalan) }} fazla.
        </p>
        <dl
          class="mt-3 grid grid-cols-[repeat(auto-fit,minmax(11.5rem,1fr))] gap-x-4 gap-y-1.5 text-sm"
        >
          <div class="flex items-center gap-2">
            <span class="size-2.5 shrink-0 rounded-sm bg-emerald-500/30 ring-1 ring-emerald-500" />
            <dt class="text-white/80">Gelir</dt>
            <dd class="ml-auto font-bold whitespace-nowrap tabular-nums" data-test="ozet-gelir">
              {{ tl(ozet.gelir.toplam) }}
            </dd>
          </div>
          <div class="flex items-center gap-2">
            <span class="size-2.5 shrink-0 rounded-sm bg-white/50" />
            <dt class="text-white/80">Gider</dt>
            <dd class="ml-auto font-bold whitespace-nowrap tabular-nums" data-test="ozet-gider">
              {{ tl(ozet.gider.toplam) }}
            </dd>
          </div>
          <div class="flex items-center gap-2">
            <span class="size-2.5 shrink-0 rounded-sm bg-sky-500" />
            <dt class="text-white/80">Tasarruf</dt>
            <dd class="ml-auto font-bold whitespace-nowrap tabular-nums" data-test="ozet-tasarruf">
              {{ tl(ozet.tasarruf.toplam) }}
            </dd>
          </div>
          <div class="flex items-center gap-2">
            <span class="size-2.5 shrink-0 rounded-sm bg-emerald-500" />
            <dt class="text-white/80">Kalan</dt>
            <dd class="ml-auto font-bold whitespace-nowrap tabular-nums">{{ tl(ozet.kalan) }}</dd>
          </div>
        </dl>
        <p class="mt-2 text-xs text-white/70" data-test="ozet-fark">
          Kalan = gelir − gider − tasarruf; tasarruf öncesi fark {{ tl(ozet.fark) }}.
        </p>
        <p
          v-if="auth.yonetici && ozet.zekat && ozet.zekat.adet > 0"
          class="koyu-yesil mt-1 text-xs"
          data-test="ozet-zekat"
        >
          Bu ay verilen zekât: {{ tl(ozet.zekat.verilen) }} (bilgi; gider ve kalana dahil değil).
        </p>
      </section>

      <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-2">
        <!-- Giderler -->
        <section class="kart p-4 sm:p-5 lg:col-span-2">
          <div class="mb-2 flex items-baseline justify-between">
            <h2 class="bolum-etiketi">Kategorilere göre gider</h2>
            <RouterLink
              :to="{ name: 'aile-islemler', query: { ay: donem } }"
              class="text-sm font-semibold text-primary-600"
              >İşlemler</RouterLink
            >
          </div>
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
              Düzenli ödemeler ve tek seferlik giderler {{ tl(ozet.gider.duzenli.toplam) }} giderde
              (Giderler).
            </li>
            <li v-if="ozet.gider.kartsiz_faturalar > 0">
              Kartsız ödenen faturalar {{ tl(ozet.gider.kartsiz_faturalar) }} giderde (Faturalar).
            </li>
            <li v-for="h in ozet.gider.haric" :key="h.tur">
              {{ h.etiket }} {{ tl(h.toplam) }}: ekstre borcunun içinde, ayrıca eklenmedi.
            </li>
          </ul>
        </section>

        <section v-if="ozet.gelir.beklenenler.length" class="kart p-4">
          <h2 class="bolum-etiketi mb-1">Beklenen gelirler</h2>
          <p class="mb-2 text-xs text-surface-500">
            Düzenli kaynaklardan; alınana kadar gelir toplamına katılmaz.
          </p>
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

        <section v-if="ozet.gider.beklenenler.length" class="kart p-4">
          <div class="mb-1 flex items-baseline justify-between">
            <h2 class="bolum-etiketi">Beklenen giderler</h2>
            <RouterLink
              :to="{ name: 'aile-gelir-gider', query: { panel: 'gider' } }"
              class="text-sm font-semibold text-primary-600"
              >Giderler</RouterLink
            >
          </div>
          <p class="mb-2 text-xs text-surface-500">
            Düzenli ödemelerden (eğitim, bakıcı…); ödenene kadar gider toplamına katılmaz.
          </p>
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
        </section>

        <!-- Tasarruf -->
        <section class="kart p-4 sm:p-5" data-test="tasarruf-bolumu">
          <div class="mb-2 flex items-center justify-between gap-2">
            <h2 class="bolum-etiketi">Tasarruf</h2>
            <Button
              label="Tasarruf yap"
              icon="pi pi-wallet"
              size="small"
              data-test="tasarruf-yap"
              @click="tasarrufAc"
            />
          </div>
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
          <RouterLink
            :to="{ name: 'aile-tasarruf' }"
            class="mt-2 inline-block text-sm font-semibold text-primary-600"
            data-test="tum-donemler"
            >Tüm dönemler</RouterLink
          >
        </section>

        <EvNakdiKarti />

        <!-- Altın / döviz günleri -->
        <section class="kart p-4 sm:p-5" data-test="gunler-bolumu">
          <div class="mb-2 flex items-center justify-between gap-2">
            <h2 class="bolum-etiketi">Altın / döviz günleri</h2>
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
          <p v-if="!ozet.gunler.length" class="py-1 text-sm text-surface-500">
            Bu ay için gün yok. Her ay belli miktarda altın ya da döviz aldığınız bir gün varsa
            ekleyin; ay gelince buradan alımı kaydedersiniz.
          </p>
          <ul v-else class="divide-y divide-surface-100">
            <li
              v-for="g in ozet.gunler"
              :key="g.gun.id"
              class="flex flex-wrap items-center gap-3 py-2.5"
              data-test="gun-satiri"
            >
              <button type="button" class="min-w-0 flex-1 text-left" @click="gunDuzenle(g.gun)">
                <span class="block truncate text-sm font-semibold">{{ g.gun.ad }}</span>
                <span class="block text-xs text-surface-500">
                  {{ g.gun.miktar }} {{ g.gun.varlik_birim ?? '' }} {{ g.gun.varlik_ad }} · her ayın
                  {{ g.gun.ay_gunu }}'i · {{ g.gun.hesap_ad }}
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
                >Alım yapıldı</span
              >
              <Button
                v-else
                :label="g.vadesi_geldi ? 'Bu ayın alımını yap' : 'Alımı şimdi yap'"
                icon="pi pi-check"
                size="small"
                :severity="g.vadesi_geldi ? 'primary' : 'secondary'"
                :outlined="!g.vadesi_geldi"
                data-test="gun-alimi-yap"
                @click="gunAlimiYap(g)"
              />
            </li>
          </ul>
        </section>

        <!-- Kişiler -->
        <section class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div v-for="k in ozet.gelir.kisiler" :key="k.uye.id" class="kart p-4">
            <div class="flex items-baseline justify-between gap-2">
              <h3 class="font-bold text-surface-900">{{ k.uye.ad }}</h3>
              <span class="font-semibold tabular-nums">{{ tl(k.toplam) }}</span>
            </div>
            <p class="mt-1 text-xs text-surface-500">
              Maaş ve düzenli {{ tl(k.duzenli) }} · ek / düzensiz
              {{ tl(k.duzensiz + k.tek_seferlik) }}
            </p>
            <ul v-if="k.turler.length" class="mt-2 flex flex-col gap-1 text-sm">
              <li v-for="t in k.turler" :key="t.gelir_turu_id" class="flex justify-between gap-2">
                <span class="text-surface-600">{{ t.etiket }}</span>
                <span class="tabular-nums">{{ tl(t.toplam) }}</span>
              </li>
            </ul>
            <p v-if="k.beklenen_sayisi" class="mt-2 text-xs text-amber-700">
              {{ k.beklenen_sayisi }} beklenen gelir (alınmadı)
            </p>
          </div>
        </section>

        <section
          v-if="ozet.gider.taksitler.length || ozet.gider.sonraki_taksitler.length"
          class="kart p-2 lg:col-span-2"
          data-test="taksit-akordiyon"
        >
          <Accordion
            value="taksitler"
            class="[&_.p-accordioncontent-wrapper]:min-w-0 [&_.p-accordioncontent-wrapper]:overflow-hidden"
          >
            <AccordionPanel v-if="ozet.gider.taksitler.length" value="taksitler">
              <AccordionHeader>Taksitler ({{ ozet.gider.taksitler.length }})</AccordionHeader>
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
                        <KartEtiketi :kart-id="t.kart_id" /> · {{ t.taksit_no }}/{{
                          t.taksit_sayisi
                        }}
                        · toplam borç {{ tl(t.toplam_borc)
                        }}{{ t.toplam_tahmini ? ' (yaklaşık)' : '' }}
                      </span>
                    </span>
                    <span class="text-right">
                      <span class="block font-semibold tabular-nums">{{ tl(t.aya_dusen) }}</span>
                      <span class="block text-xs text-surface-500">bu aya düşen</span>
                    </span>
                  </li>
                </ul>
              </AccordionContent>
            </AccordionPanel>

            <AccordionPanel v-if="ozet.gider.sonraki_taksitler.length" value="sonraki">
              <AccordionHeader data-test="sonraki-taksitler-baslik"
                >Sonraki taksitler</AccordionHeader
              >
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
                          <span class="block"
                            >{{ m.kalan_adet }} taksit × {{ tl(m.aya_dusen) }}</span
                          >
                        </span>
                        <span class="self-start tabular-nums">{{ tl(m.kalan_toplam) }}</span>
                      </li>
                    </ul>
                  </li>
                </ul>
              </AccordionContent>
            </AccordionPanel>
          </Accordion>
          <RouterLink
            :to="{ name: 'aile-taksitler' }"
            class="block px-3 py-2 text-right text-sm font-semibold text-primary-600"
            data-test="taksit-takibi-baglantisi"
            >Taksit takibi</RouterLink
          >
        </section>

        <!-- Faturalar (hizmet ayı) -->
        <section class="kart p-4">
          <div class="mb-1 flex items-baseline justify-between">
            <h2 class="bolum-etiketi">Faturalar (hizmet ayı)</h2>
            <RouterLink
              :to="{ name: 'aile-faturalar' }"
              class="text-sm font-semibold text-primary-600"
              >Faturalar</RouterLink
            >
          </div>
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
            <li class="flex justify-between gap-2 border-t border-surface-100 pt-1.5 font-semibold">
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
        </section>
      </div>
      <details class="kart p-4 text-sm text-surface-600">
        <summary class="cursor-pointer font-semibold text-surface-800">
          Toplamlar nasıl hesaplanıyor?
        </summary>
        <ul class="mt-2 list-disc space-y-1 pl-5">
          <li>
            Gelir: bu aya ait (dönemi bu ay) alınmış gelirler. Beklenen ama alınmamış gelir toplama
            katılmaz.
          </li>
          <li>
            Gider: kart gideri, son ödemesi o ayda olan ekstrenin dönem borcunun tamamıdır (devreden
            borç, taksit, faiz, ödeme ve bonus dahil; ayrılmaz). Kategori grafiği ekstre
            satırlarından çıkar, borçla farkı "Ekstredeki diğer" olarak görünür. Ekstresi henüz
            gelmemiş elle girilen kart harcamaları ay giderine eklenir.
          </li>
          <li>
            Kartla ödenen fatura ekstre borcunun içindedir, ayrıca sayılmaz; kartsız ödenen fatura
            ödendiği ayın gideridir.
          </li>
          <li>
            Düzenli ödemeler (Giderler) ödendi diye girildiği ayın gideridir; kartla ödenenler kart
            ekstresinden gelir, ayrıca girilmez.
          </li>
          <li>
            Tasarruf gider değildir: seçilen portföy hesabına alış olarak yazılır, kalan paradan
            düşülür (kalan = gelir − gider − tasarruf).
          </li>
          <li>
            Faturalar bölümü hizmet ayına göredir ve bilgi içindir; gidere ikinci kez eklenmez.
          </li>
        </ul>
      </details>
    </template>

    <UygulamaPenceresi v-model:visible="uyarilarAcik" baslik="Uyarılar" :genislik="30">
      <div
        v-if="ozet"
        class="flex flex-col gap-2 pb-2"
        data-test="uyari-listesi"
        @click="uyarilarAcik = false"
      >
        <RouterLink
          v-for="f in ozet.uyarilar.gecikmis_faturalar"
          :key="`g${f.id}`"
          :to="{ name: 'aile-faturalar' }"
          class="flex items-center gap-2 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-800"
        >
          <i class="pi pi-exclamation-circle" />
          <span class="min-w-0 flex-1 truncate"
            >{{ f.saglayici_ad }} {{ f.hizmet_donemi_etiketi ?? '' }} faturası gecikti</span
          >
          <span class="font-semibold whitespace-nowrap"
            >{{ tl(f.tutar) }} · {{ gunMetni(f.gun) }}</span
          >
        </RouterLink>
        <RouterLink
          v-for="f in ozet.uyarilar.bekleyen_faturalar"
          :key="`b${f.id}`"
          :to="{ name: 'aile-faturalar' }"
          class="flex items-center gap-2 rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-900"
        >
          <i class="pi pi-clock" />
          <span class="min-w-0 flex-1 truncate"
            >{{ f.saglayici_ad }} {{ f.hizmet_donemi_etiketi ?? '' }} ödenmedi</span
          >
          <span class="font-semibold whitespace-nowrap"
            >{{ tl(f.tutar)
            }}<template v-if="f.son_odeme_tarihi"> · {{ gunMetni(f.gun) }}</template></span
          >
        </RouterLink>
        <RouterLink
          v-for="z in auth.yonetici ? (ozet.uyarilar.zekat ?? []) : []"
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
    <TasarrufFormu v-model:visible="gunAlimiAcik" :gun="alimGunu" @kaydedildi="yukle" />
    <TasarrufGunuFormu v-model:visible="gunFormuAcik" :gun="duzenlenenGun" @kaydedildi="yukle" />
    <GelirFormu
      v-model:visible="gelirFormuAcik"
      :varsayilan="varsayilan"
      :kaynaklar="kaynaklar"
      @kaydedildi="yukle"
    />
  </div>
</template>

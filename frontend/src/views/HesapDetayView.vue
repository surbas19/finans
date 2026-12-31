<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Button from 'primevue/button'
import Menu from 'primevue/menu'
import Skeleton from 'primevue/skeleton'
import { useConfirm } from 'primevue/useconfirm'
import { useToast } from 'primevue/usetoast'
import BolumBasligi from '@/components/BolumBasligi.vue'
import BosDurum from '@/components/BosDurum.vue'
import DagilimKarti from '@/components/DagilimKarti.vue'
import HesapFormu from '@/components/HesapFormu.vue'
import IslemFormu from '@/components/IslemFormu.vue'
import IslemListesi from '@/components/IslemListesi.vue'
import PerformansGrafigi from '@/components/PerformansGrafigi.vue'
import TemettuKarti from '@/components/TemettuKarti.vue'
import VarlikAkordiyonu from '@/components/VarlikAkordiyonu.vue'
import PozisyonAktarDialog from '@/components/PozisyonAktarDialog.vue'
import TopluEkleDialog from '@/components/TopluEkleDialog.vue'
import EnDegerliVarliklar from '@/components/hesap/EnDegerliVarliklar.vue'
import HesapDagilimi from '@/components/hesap/HesapDagilimi.vue'
import HesapDegerKarti from '@/components/hesap/HesapDegerKarti.vue'
import HesapIstatistikleri from '@/components/hesap/HesapIstatistikleri.vue'
import HesapPerformansi from '@/components/hesap/HesapPerformansi.vue'
import HesapSeridi from '@/components/hesap/HesapSeridi.vue'
import { useYanaKaydirma } from '@/composables/useYanaKaydirma'
import { usePozisyonDahil } from '@/composables/usePozisyonDahil'
import { usePozisyonAktar } from '@/composables/usePozisyonAktar'
import {
  finansApi,
  HESAP_TURLERI,
  type DagilimDilimi,
  type HesapOzeti,
  type Islem,
  type IslemTuru,
  type PerformansNoktasi,
  type Pozisyon,
  type TemettuPlani,
  type VarlikTuru,
} from '@/api/finans'
import { hataMesaji } from '@/api/http'
import { useSayfaBasligi } from '@/composables/useSayfaBasligi'
import { useSonIstek } from '@/composables/useSonIstek'
import { useAuthStore } from '@/stores/auth'
import { hesapRengi } from '@/utils/halka'

/**
 * Hesap detayı: kendi üst başlığı (geri, hesap simgesi, ad, ⋮ menü), koyu hesap değeri kartı, hap sekmeler
 * (Özet · Varlıklar · Hareketler · Temettü · Analiz; adreste `?sekme=`). Özet: en değerli 6 varlık, varlık dağılımı,
 * performans, dört istatistik kartı. Veriler mevcut uçlardan; hesap yapılmaz.
 */
const props = defineProps<{ id: number }>()
const route = useRoute()
const router = useRouter()
const confirm = useConfirm()
const toast = useToast()
const auth = useAuthStore()

const hesap = ref<HesapOzeti | null>(null)
useSayfaBasligi(() => hesap.value?.ad)
const pozisyonlar = ref<Pozisyon[]>([])
const dagilim = ref<DagilimDilimi[]>([])
const islemler = ref<Islem[]>([])
const seri = ref<PerformansNoktasi[] | null>(null)
const genelToplam = ref<number | null>(null)
const temettuPlanlari = ref<TemettuPlani[]>([])
/** Hesaplar sayfasının sırası: şerit ve yana kaydırma bu sırayla gezer */
const hesaplar = ref<HesapOzeti[]>([])
/** İşlem eklenince / silinince performans grafiği yenilenir */
const yenile = ref(0)
const yuklemeHatasi = ref(false)
const hesapFormuAcik = ref(false)
const islemFormuAcik = ref(false)
const topluAcik = ref(false)
const duzenlenen = ref<Islem | null>(null)
const sonIstek = useSonIstek()
const seriIstegi = useSonIstek()

const SEKMELER = [
  { deger: 'ozet', etiket: 'Özet', ikon: 'pi pi-chart-bar' },
  { deger: 'varliklar', etiket: 'Varlıklar', ikon: 'pi pi-clone' },
  { deger: 'hareketler', etiket: 'Hareketler', ikon: 'pi pi-arrow-right-arrow-left' },
  { deger: 'temettu', etiket: 'Temettü', ikon: 'pi pi-database' },
  { deger: 'analiz', etiket: 'Analiz', ikon: 'pi pi-chart-line' },
] as const
type Sekme = (typeof SEKMELER)[number]['deger']
const sekme = computed<Sekme>(() => {
  const s = String(route.query.sekme ?? '')
  return (SEKMELER.find((x) => x.deger === s)?.deger ?? 'ozet') as Sekme
})
function sekmeSec(s: Sekme): void {
  void router.replace({ query: { ...route.query, sekme: s === 'ozet' ? undefined : s } })
}

/** Seçili sekme dar ekranda görünür alana kayar (yatay; sayfa dikey kaymaz) */
const sekmeSeridi = ref<HTMLElement | null>(null)
watch(
  sekme,
  async (s) => {
    await nextTick()
    sekmeSeridi.value
      ?.querySelector<HTMLElement>(`[data-test="sekme-${s}"]`)
      ?.scrollIntoView?.({ inline: 'center', block: 'nearest', behavior: 'smooth' })
  },
  { immediate: true },
)

async function yukle(): Promise<void> {
  yuklemeHatasi.value = false
  try {
    const veri = await sonIstek(() => finansApi.hesap(props.id))
    if (veri === undefined) return
    hesap.value = veri.hesap
    pozisyonlar.value = veri.pozisyonlar
    dagilim.value = veri.dagilim
    islemler.value = veri.islemler
  } catch {
    yuklemeHatasi.value = true
  }
}

/** Performans serisi (Tümü; dönemler ve son 7 gün istemcide kesilir) ve genel toplam (hesap payı için) */
async function seriYukle(): Promise<void> {
  try {
    const s = await seriIstegi(() => finansApi.performans('T', props.id))
    if (s !== undefined) seri.value = s
  } catch {
    seri.value = []
  }
}
async function ekYukle(): Promise<void> {
  // İki istek birbirini beklemez: hesap payı grafik serisini beklemeden görünür
  await Promise.all([
    seriYukle(),
    (async () => {
      try {
        genelToplam.value = (await finansApi.ozet(null)).toplam.deger
      } catch {
        genelToplam.value = null
      }
    })(),
  ])
}

async function temettuYukle(): Promise<void> {
  try {
    const t = await finansApi.temettuPlanlari()
    // Yatanlar aşağıdaki "Alınan temettüler" listesinde (işlemlerden)
    temettuPlanlari.value = t.bekleyenler.filter((p) => p.hesap_id === props.id)
  } catch {
    temettuPlanlari.value = []
  }
}

async function hesaplarYukle(): Promise<void> {
  try {
    hesaplar.value = (await finansApi.hesaplar()).hesaplar
  } catch {
    hesaplar.value = []
  }
}

onMounted(() => {
  void yukle()
  void ekYukle()
  void temettuYukle()
  void hesaplarYukle()
})

/**
 * Hesaplar arası geçiş ("Yönlü kayma", kullanıcı seçimi 2026-12-20): sayfa yeniden kurulmaz (rota `meta.kayitGecisi`),
 * şerit yerinde kalır. Yeni hesabın verisi gelene dek eski içerik soluk durur; gelince başlık, değer kartı ve içerik
 * kaydırılan yönden kayarak girer (`hesap-gecis-ileri` / `-geri`, hareket.css; hareketi azaltta anlık).
 */
const gecisNo = ref(0)
const gecisYonu = ref(0)
const geciliyor = ref(false)
const gecisSinifi = computed(() =>
  gecisYonu.value > 0 ? 'hesap-gecis-ileri' : gecisYonu.value < 0 ? 'hesap-gecis-geri' : '',
)
let gecisSayaci = 0
watch(
  () => props.id,
  async () => {
    const benim = ++gecisSayaci
    const yon = Number((window.history.state as { sayfaYonu?: unknown } | null)?.sayfaYonu) || 0
    geciliyor.value = true
    let seriHazir = false
    void seriYukle().then(() => (seriHazir = true))
    void temettuYukle()
    await yukle()
    if (benim !== gecisSayaci) return
    geciliyor.value = false
    // Yeni hesabın serisi henüz gelmediyse eski hesabın eğrisi gösterilmez
    if (!seriHazir) seri.value = null
    gecisYonu.value = yon
    gecisNo.value++
  },
)

/**
 * Hesaplar arası gezinme: aynı sayfa başka hesapla yeniden kurulur (RouterView anahtarı yola bağlı). `replace`: geri
 * tuşu hesaplar arasında dolaşmaz, geldiği yere döner. Açık sekme korunur; yön içeriği sağdan / soldan kaydırır.
 */
function hesaba(id: number, yon: number): void {
  void router.replace({
    name: 'hesap',
    params: { id },
    query: route.query.sekme ? { sekme: route.query.sekme } : {},
    state: { sayfaYonu: yon },
  })
}
function komsu(adim: number): void {
  const i = hesaplar.value.findIndex((h) => h.id === props.id)
  const hedef = i < 0 ? undefined : hesaplar.value[i + adim]
  if (hedef) hesaba(hedef.id, adim)
}
const kaydirma = useYanaKaydirma({ sola: () => komsu(1), saga: () => komsu(-1) })

function islemDegisti(): void {
  yenile.value++
  void yukle()
  void ekYukle()
}

/** Hesabın ayarı (ad, genel toplama dahil) değişince genel toplam ve üst şerit de tazelenir */
function hesapKaydedildi(): void {
  void yukle()
  void ekYukle()
  void hesaplarYukle()
}

const { aktarAcik, aktarPozisyon, aktarAc } = usePozisyonAktar()

/** Dahil / hariç değişince hesap toplamı ve performans grafiği de tazelenir */
const dahilDegistir = usePozisyonDahil(() => {
  yenile.value++
  void ekYukle()
  return yukle()
})

/** İşlem formunun ön değerleri: kısayola göre nakit ya da bireysel emeklilik seçili açılır */
const formVarsayilan = ref<{ hesap_id: number; varlik_tur?: VarlikTuru; tur?: IslemTuru }>({
  hesap_id: props.id,
})
const besHesabi = computed(() => hesap.value?.tur === 'bes')

function islemEkle(varlikTur?: VarlikTuru): void {
  let tur: IslemTuru | undefined
  if (varlikTur === 'bes') tur = 'deger'
  // Hesapta nakit yoksa ilk giriş "elde olan", varsa "yatırma"
  if (varlikTur === 'nakit') {
    tur = pozisyonlar.value.some((p) => p.varlik.tur === 'nakit') ? 'alis' : 'mevcut'
  }
  formVarsayilan.value = { hesap_id: props.id, varlik_tur: varlikTur, tur }
  duzenlenen.value = null
  islemFormuAcik.value = true
}

function islemDuzenle(i: Islem): void {
  duzenlenen.value = i
  islemFormuAcik.value = true
}

function hesabiSil(): void {
  confirm.require({
    header: 'Hesabı sil',
    message: `"${hesap.value?.ad}" ve içindeki ${islemler.value.length} işlem kalıcı olarak silinsin mi?`,
    acceptProps: { label: 'Sil', severity: 'danger' },
    rejectProps: { label: 'Vazgeç', severity: 'secondary', text: true },
    accept: async () => {
      try {
        await finansApi.hesapSil(props.id)
        toast.add({ severity: 'success', summary: 'Hesap silindi', life: 3000 })
        await router.replace({ name: 'hesaplar' })
      } catch (e) {
        toast.add({ severity: 'error', summary: 'Silinemedi', detail: hataMesaji(e), life: 5000 })
      }
    },
  })
}

/** ⋮ menüsü: hesabın bütün eylemleri (eski başlıktaki düğmeler) */
const menu = ref<InstanceType<typeof Menu> | null>(null)
const menuOgeleri = computed(() => [
  { label: 'Hesabı düzenle', icon: 'pi pi-pencil', command: () => (hesapFormuAcik.value = true) },
  ...(besHesabi.value
    ? [{ label: 'Tutarı güncelle', icon: 'pi pi-refresh', command: () => islemEkle('bes') }]
    : [
        { label: 'İşlem ekle', icon: 'pi pi-plus', command: () => islemEkle() },
        { label: 'Nakit', icon: 'pi pi-money-bill', command: () => islemEkle('nakit') },
        { label: 'Toplu ekle', icon: 'pi pi-file-import', command: () => (topluAcik.value = true) },
      ]),
  { separator: true },
  { label: 'Hesabı sil', icon: 'pi pi-trash', class: 'text-red-600', command: hesabiSil },
])

function geriGit(): void {
  // Uygulama içinden gelindiyse aynı yere; doğrudan açıldıysa Hesaplar'a
  if (window.history.state?.back) router.back()
  else void router.push({ name: 'hesaplar' })
}

const altBaslik = computed(() => {
  if (!hesap.value) return ''
  return [
    HESAP_TURLERI[hesap.value.tur].etiket,
    // Başkasının (hanedeki eşin) hesabıysa sahibinin adı da
    hesap.value.sahip_ad && hesap.value.sahip_id !== auth.kullanici?.id
      ? hesap.value.sahip_ad
      : null,
    hesap.value.toplama_dahil === false ? 'Hariç' : null,
  ]
    .filter(Boolean)
    .join(' • ')
})

/** Özet sekmesinin sonundaki kısa liste: en son 15 işlem (tamamı Hareketler'de) */
const SON_ISLEM_SAYISI = 15
const sonIslemler = computed(() =>
  [...islemler.value]
    .sort((a, b) => b.tarih.localeCompare(a.tarih) || b.id - a.id)
    .slice(0, SON_ISLEM_SAYISI),
)
const temettuIslemleri = computed(() => islemler.value.filter((i) => i.tur === 'temettu'))
const temettuSayfasi = () => router.push({ name: 'temettu' })
</script>

<template>
  <div class="hesap-detay flex flex-col gap-3">
    <template v-if="!yuklemeHatasi">
      <!-- Hesaplar arası şerit (birden çok hesap varsa) -->
      <HesapSeridi
        v-if="hesaplar.length > 1"
        class="pt-[env(safe-area-inset-top)]"
        :hesaplar="hesaplar"
        :secili-id="id"
        @sec="hesaba"
      />
      <!-- Hesap değişince şerit yerinde kalır; altındaki her şey kaydırılan yönden kayarak gelir (yeni veri gelince) -->
      <div
        :key="gecisNo"
        class="flex flex-col gap-3 transition-opacity"
        :class="[gecisSinifi, { 'opacity-60': geciliyor }]"
        :aria-busy="geciliyor || undefined"
        data-test="hesap-gecis"
      >
        <!-- Başlık ve değer kartı: parmakla sola kaydırınca sonraki, sağa kaydırınca önceki hesap -->
        <div class="flex touch-pan-y flex-col gap-3" data-test="hesap-kaydirma" v-bind="kaydirma">
          <!-- Üst başlık (telefonda genel üst çubuk bu sayfada gizli: meta.kendiBasligi) -->
          <header
            class="flex items-center gap-3"
            :class="{ 'pt-[env(safe-area-inset-top)]': hesaplar.length < 2 }"
            data-test="hesap-basligi"
          >
            <button
              type="button"
              class="-ml-1 flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-teal-700 hover:bg-surface-100"
              aria-label="Geri"
              data-test="hesap-geri"
              @click="geriGit"
            >
              <i class="pi pi-arrow-left text-xl" />
            </button>
            <span
              v-if="hesap"
              class="ikon-kutusu size-12 text-xl"
              :style="{ '--ikon-renk': `var(${hesapRengi(hesap)})` }"
            >
              <i :class="HESAP_TURLERI[hesap.tur].ikon" />
            </span>
            <Skeleton v-else width="3rem" height="3rem" border-radius="1rem" />
            <div class="min-w-0 flex-1">
              <Skeleton v-if="!hesap" width="10rem" height="1.5rem" />
              <template v-else>
                <h1
                  class="truncate text-xl leading-tight font-extrabold tracking-tight text-surface-900"
                >
                  {{ hesap.ad }}
                </h1>
                <button
                  type="button"
                  class="flex max-w-full items-center gap-1 text-left text-sm text-surface-600"
                  @click="hesapFormuAcik = true"
                >
                  <span class="truncate">{{ altBaslik }}</span>
                  <i class="pi pi-chevron-right text-xs" />
                </button>
              </template>
            </div>
            <Button
              icon="pi pi-ellipsis-v"
              text
              rounded
              severity="secondary"
              aria-label="Hesap seçenekleri"
              aria-haspopup="true"
              :disabled="!hesap"
              data-test="hesap-menu"
              @click="menu?.toggle($event)"
            />
            <Menu ref="menu" :model="menuOgeleri" popup class="motion-reduce:transition-none!" />
          </header>

          <HesapDegerKarti v-if="hesap" :hesap="hesap" :seri="seri" />
          <Skeleton v-else height="10rem" border-radius="1.5rem" />
        </div>

        <template v-if="!yuklemeHatasi">
          <!-- Hap sekmeler; dar ekranda yana kayar -->
          <nav
            class="-mx-4 flex gap-2.5 overflow-x-auto px-4 pb-1 [scrollbar-width:none]"
            ref="sekmeSeridi"
            aria-label="Hesap bölümleri"
            data-test="hesap-sekmeleri"
          >
            <button
              v-for="s in SEKMELER"
              :key="s.deger"
              type="button"
              class="hap-sekme"
              :aria-current="sekme === s.deger ? 'page' : undefined"
              :data-test="`sekme-${s.deger}`"
              @click="sekmeSec(s.deger)"
            >
              <i :class="s.ikon" class="text-base" />{{ s.etiket }}
            </button>
          </nav>

          <!-- Özet -->
          <template v-if="sekme === 'ozet' && hesap">
            <BosDurum
              v-if="pozisyonlar.length === 0"
              kucuk
              :baslik="besHesabi ? 'Henüz tutar girilmedi' : 'Bu hesapta varlık yok'"
              :aciklama="
                besHesabi
                  ? 'Toplam birikimi ve kâr yüzdesini girin.'
                  : 'Alış ya da elde olan varlığınızı girin.'
              "
              :ikon="besHesabi ? 'pi pi-shield' : 'pi pi-wallet'"
            >
              <Button
                v-if="besHesabi"
                label="Tutarı gir"
                icon="pi pi-plus"
                size="small"
                @click="islemEkle('bes')"
              />
              <Button
                v-else
                label="İşlem ekle"
                icon="pi pi-plus"
                size="small"
                @click="islemEkle()"
              />
            </BosDurum>
            <template v-else>
              <EnDegerliVarliklar
                :pozisyonlar="pozisyonlar"
                :hesap-degeri="hesap.deger"
                @tumu="sekmeSec('varliklar')"
              />
              <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                <HesapDagilimi :pozisyonlar="pozisyonlar" :hesap-degeri="hesap.deger" />
                <HesapPerformansi :seri="seri" />
              </div>
              <!-- Genel toplama dahil olmayan hesabın payı yoktur -->
              <HesapIstatistikleri
                :hesap="hesap"
                :genel-toplam="hesap.toplama_dahil === false ? null : genelToplam"
              />
            </template>
          </template>

          <!-- Varlıklar: tüm pozisyonlar (dahil / hariç, aktar) -->
          <section
            v-else-if="sekme === 'varliklar'"
            class="kart p-2 sm:p-4"
            data-test="sekme-icerik-varliklar"
          >
            <div v-if="hesap" class="flex flex-wrap justify-end gap-2 p-2">
              <Button
                v-if="besHesabi"
                label="Tutarı güncelle"
                icon="pi pi-refresh"
                size="small"
                @click="islemEkle('bes')"
              />
              <template v-else>
                <Button
                  label="Toplu ekle"
                  icon="pi pi-file-import"
                  size="small"
                  severity="secondary"
                  outlined
                  @click="topluAcik = true"
                />
                <Button
                  label="Nakit"
                  icon="pi pi-money-bill"
                  size="small"
                  severity="secondary"
                  outlined
                  @click="islemEkle('nakit')"
                />
                <Button label="İşlem ekle" icon="pi pi-plus" size="small" @click="islemEkle()" />
              </template>
            </div>
            <BosDurum
              v-if="hesap && pozisyonlar.length === 0"
              kucuk
              baslik="Bu hesapta varlık yok"
              aciklama="Alış ya da elde olan varlığınızı girin."
              ikon="pi pi-wallet"
            />
            <VarlikAkordiyonu
              v-else
              :pozisyonlar="pozisyonlar"
              degistirilebilir
              @dahil-degistir="dahilDegistir"
              @aktar="aktarAc"
            />
          </section>

          <!-- Hareketler: hesabın bütün işlemleri -->
          <section
            v-else-if="sekme === 'hareketler'"
            class="kart p-2 sm:p-4"
            data-test="sekme-icerik-hareketler"
          >
            <div v-if="hesap && !besHesabi" class="flex justify-end p-2">
              <Button label="İşlem ekle" icon="pi pi-plus" size="small" @click="islemEkle()" />
            </div>
            <p v-if="islemler.length === 0" class="py-6 text-center text-sm text-surface-500">
              Henüz işlem yok.
            </p>
            <IslemListesi
              v-else
              :islemler="islemler"
              aranabilir
              @duzenle="islemDuzenle"
              @silindi="islemDegisti"
            />
          </section>

          <!-- Temettü: bu hesabın planları ve alınan temettüler -->
          <div
            v-else-if="sekme === 'temettu'"
            class="flex flex-col gap-4"
            data-test="sekme-icerik-temettu"
          >
            <section class="kart p-4">
              <div class="mb-2 flex items-center justify-between gap-2">
                <h2 class="bolum-etiketi">Temettü planları</h2>
                <Button
                  label="Temettü planla"
                  icon="pi pi-plus"
                  size="small"
                  text
                  @click="temettuSayfasi"
                />
              </div>
              <p v-if="temettuPlanlari.length === 0" class="text-sm text-surface-500">
                Bu hesap için planlanmış temettü yok.
              </p>
              <div v-else class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <TemettuKarti
                  v-for="p in temettuPlanlari"
                  :key="p.id"
                  :plan="p"
                  @yatti="temettuSayfasi"
                  @duzenle="temettuSayfasi"
                  @sil="temettuSayfasi"
                />
              </div>
            </section>
            <section class="kart p-2 sm:p-4">
              <h2 class="bolum-etiketi p-2">Alınan temettüler</h2>
              <p
                v-if="temettuIslemleri.length === 0"
                class="py-4 text-center text-sm text-surface-500"
              >
                Henüz temettü kaydı yok.
              </p>
              <IslemListesi
                v-else
                :islemler="temettuIslemleri"
                @duzenle="islemDuzenle"
                @silindi="islemDegisti"
              />
            </section>
          </div>

          <!-- Analiz: ayrıntılı performans (K/Z) ve tür dağılımı -->
          <div
            v-else-if="sekme === 'analiz' && hesap"
            class="grid grid-cols-1 items-start gap-4 lg:grid-cols-5"
            data-test="sekme-icerik-analiz"
          >
            <section class="kart p-4 sm:p-5 lg:col-span-3">
              <h2 class="bolum-etiketi mb-2">Performans</h2>
              <PerformansGrafigi :hesap-id="id" :yenile="yenile" />
            </section>
            <DagilimKarti
              v-if="dagilim.length > 0"
              :dagilim="dagilim"
              :toplam-deger="hesap.deger"
              class="lg:col-span-2"
            />
          </div>

          <p v-if="hesap?.not" class="px-1 text-sm text-surface-500">{{ hesap.not }}</p>

          <!-- Özet'in en altı: hesabın son işlemleri -->
          <section
            v-if="sekme === 'ozet' && sonIslemler.length > 0"
            class="kart px-3 pt-4 pb-1 sm:px-5"
            data-test="hesap-son-islemler"
          >
            <BolumBasligi ikon="pi pi-history" baslik="Son işlemler">
              <Button
                v-if="islemler.length > sonIslemler.length"
                :label="`Tümü (${islemler.length})`"
                icon="pi pi-angle-right"
                icon-pos="right"
                size="small"
                text
                data-test="son-islemler-tumu"
                @click="sekmeSec('hareketler')"
              />
            </BolumBasligi>
            <IslemListesi
              class="mt-1"
              :islemler="sonIslemler"
              @duzenle="islemDuzenle"
              @silindi="islemDegisti"
            />
          </section>
        </template>
      </div>

      <HesapFormu v-model:visible="hesapFormuAcik" :hesap="hesap" @kaydedildi="hesapKaydedildi" />
      <IslemFormu
        v-model:visible="islemFormuAcik"
        :islem="duzenlenen"
        :varsayilan="formVarsayilan"
        @kaydedildi="islemDegisti"
      />
      <TopluEkleDialog v-model:visible="topluAcik" :hesap-id="id" @kaydedildi="islemDegisti" />
      <PozisyonAktarDialog
        v-model:visible="aktarAcik"
        :pozisyon="aktarPozisyon"
        @aktarildi="islemDegisti"
      />
    </template>
    <div
      v-else
      class="kart flex flex-col items-start gap-3 p-4 text-sm text-surface-700"
      role="alert"
      aria-live="polite"
      data-test="hesap-yukleme-hatasi"
    >
      <p>Hesap detayı yüklenemedi. Hesap olmayabilir veya bağlantı sorunu yaşanıyor.</p>
      <Button
        label="Tekrar dene"
        icon="pi pi-refresh"
        severity="secondary"
        outlined
        @click="yukle"
      />
    </div>
  </div>
</template>

<style scoped>
.hesap-detay :deep(nav[aria-label='Hesap bölümleri']::-webkit-scrollbar) {
  display: none;
}
</style>

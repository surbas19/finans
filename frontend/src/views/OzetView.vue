<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import Button from 'primevue/button'
import Skeleton from 'primevue/skeleton'
import BosDurum from '@/components/BosDurum.vue'
import IslemFormu from '@/components/IslemFormu.vue'
import PerformansGrafigi from '@/components/PerformansGrafigi.vue'
import PozisyonListesi from '@/components/PozisyonListesi.vue'
import VarlikAkordiyonu from '@/components/VarlikAkordiyonu.vue'
import TemettuSeridi from '@/components/TemettuSeridi.vue'
import UygulamaKurKarti from '@/components/UygulamaKurKarti.vue'
import PozisyonAktarDialog from '@/components/PozisyonAktarDialog.vue'
import EnDegerliVarliklar from '@/components/hesap/EnDegerliVarliklar.vue'
import HesapDagilimi from '@/components/hesap/HesapDagilimi.vue'
import HesapDegerKarti from '@/components/hesap/HesapDegerKarti.vue'
import HesapIstatistikleri from '@/components/hesap/HesapIstatistikleri.vue'
import HesapListesi from '@/components/hesap/HesapListesi.vue'
import HesapPerformansi from '@/components/hesap/HesapPerformansi.vue'
import { finansApi, type Ozet, type PerformansNoktasi } from '@/api/finans'
import { usePozisyonDahil } from '@/composables/usePozisyonDahil'
import { usePozisyonAktar } from '@/composables/usePozisyonAktar'
import { useSonIstek } from '@/composables/useSonIstek'
import { neZaman } from '@/utils/bicim'

/**
 * Portföy özeti (hesap detayı tasarım diliyle): koyu toplam varlık kartı (gizle, bugün, son 7 gün, eğri), dört istatistik
 * kartı, "Hesaplarım" (dokununca hesap detayı; hesaplar arası gezinme orada), en değerli 6 varlık, dağılım halkası ve
 * dönem getirisi, türe göre varlıklar, en altta değer / maliyet grafiği. Hep bütün hesaplar; veri tek özet isteği +
 * bütün hesapların değer serisinden.
 */
const ozet = ref<Ozet | null>(null)
const seri = ref<PerformansNoktasi[] | null>(null)
const islemAcik = ref(false)
/** İşlem kaydedilince performans grafiği yenilenir */
const yenile = ref(0)
const yuklemeHatasi = ref(false)
const sonIstek = useSonIstek()
const seriIstegi = useSonIstek()
const varliklarBolumu = ref<HTMLElement | null>(null)

async function yukle(): Promise<void> {
  try {
    const veri = await sonIstek(() => finansApi.ozet(null))
    if (veri !== undefined) ozet.value = veri
    yuklemeHatasi.value = false
  } catch {
    yuklemeHatasi.value = true
  }
}

async function seriYukle(): Promise<void> {
  try {
    const s = await seriIstegi(() => finansApi.performans('T', null))
    if (s !== undefined) seri.value = s
  } catch {
    seri.value = []
  }
}

onMounted(() => {
  void yukle()
  void seriYukle()
})

/** Tek hesapta satırlar hesaba bağlı gelir (dahil düğmesi çalışsın); birden çok hesapta varlıklar toplanmıştır */
const cokHesap = computed(() => (ozet.value?.hesaplar.length ?? 0) > 1)
const varliklar = computed(() =>
  ozet.value ? (cokHesap.value ? ozet.value.varliklar : ozet.value.pozisyonlar) : [],
)

/**
 * Birden çok hesapta toplu listede görünmeyen, genel toplama dahil olmayan satırlar (geri eklenebilsin). Hesabın tamamı
 * dahil değilse satırları burada sıralanmaz: hesap "Hesaplarım"da "Hariç" etiketiyle durur.
 */
const haricSatirlar = computed(() =>
  cokHesap.value
    ? (ozet.value?.pozisyonlar.filter((p) => !p.dahil && p.hesap_dahil !== false) ?? [])
    : [],
)
const dahilDegistir = usePozisyonDahil(() => yukle())
const { aktarAcik, aktarPozisyon, aktarAc } = usePozisyonAktar()
/** Toplanmış satır aktarılırken: varlığın durduğu hesaplar */
const aktarKaynaklari = computed(
  () => ozet.value?.pozisyonlar.filter((p) => p.varlik.id === aktarPozisyon.value?.varlik.id) ?? [],
)

function islemKaydedildi(): void {
  yenile.value++
  void yukle()
  void seriYukle()
}

const yenileniyor = ref(false)
async function elleYenile(): Promise<void> {
  yenileniyor.value = true
  yenile.value++
  try {
    await Promise.all([yukle(), seriYukle()])
  } finally {
    yenileniyor.value = false
  }
}

function varliklaraGit(): void {
  varliklarBolumu.value?.scrollIntoView?.({ behavior: 'smooth', block: 'start' })
}
</script>

<template>
  <div class="flex flex-col gap-3">
    <UygulamaKurKarti ipucu />

    <!-- Temettü şeridi: ödeme gününe 3 gün kala ya da günü geçip kaydedilmeyen planlı temettü -->
    <TemettuSeridi @degisti="yukle" />

    <div
      v-if="yuklemeHatasi"
      class="kart flex flex-col items-start gap-3 p-4 text-sm text-surface-700"
      role="alert"
      aria-live="polite"
      data-test="portfoy-yukleme-hatasi"
    >
      <p>Portföy özeti yüklenemedi. Bağlantınızı kontrol edip yeniden deneyin.</p>
      <Button
        label="Tekrar dene"
        icon="pi pi-refresh"
        severity="secondary"
        outlined
        :loading="yenileniyor"
        @click="elleYenile"
      />
    </div>
    <template v-else-if="!ozet">
      <Skeleton height="9rem" border-radius="1.5rem" />
      <div class="grid grid-cols-2 gap-2.5 md:grid-cols-4">
        <Skeleton v-for="n in 4" :key="n" height="5.5rem" border-radius="1.5rem" />
      </div>
      <Skeleton height="14rem" border-radius="1.5rem" />
    </template>

    <template v-else>
      <!-- Toplam varlık (koyu kart) -->
      <HesapDegerKarti
        :hesap="ozet.toplam"
        :seri="seri"
        baslik="Toplam Varlık"
        data-test="portfoy-ozeti"
      />

      <!-- Fiyat zamanı, yenile, işlem ekle; eksik maliyet / fiyat uyarıları -->
      <div class="flex items-center justify-between gap-2 px-1">
        <p class="flex min-w-0 items-center text-xs text-surface-500">
          <span class="truncate"
            >Fiyatlar {{ neZaman(ozet.son_guncelleme) }} · BIST ~15 dk gecikmeli</span
          >
          <!-- Ana ekrandan açılınca tarayıcının yenile düğmesi yok -->
          <Button
            icon="pi pi-refresh"
            text
            rounded
            size="small"
            severity="secondary"
            class="!h-10 !w-10 shrink-0 sm:!h-8 sm:!w-8"
            aria-label="Yenile"
            title="Yenile"
            :loading="yenileniyor"
            @click="elleYenile"
          />
        </p>
        <Button
          v-if="ozet.hesaplar.length > 0"
          label="İşlem ekle"
          icon="pi pi-plus"
          size="small"
          rounded
          class="shrink-0"
          @click="islemAcik = true"
        />
      </div>
      <p
        v-if="ozet.toplam.maliyeti_eksik"
        class="-mt-1 flex items-start gap-1.5 px-1 text-xs text-amber-800"
        data-test="maliyet-eksik"
      >
        <i class="pi pi-info-circle mt-0.5 text-xs" />
        Maliyeti bilinmeyen varlıklar var; kâr / zarar yalnız maliyeti bilinen kısım için.
      </p>
      <p
        v-if="ozet.toplam.fiyatsiz > 0"
        class="-mt-1 flex items-start gap-1.5 px-1 text-xs text-amber-800"
      >
        <i class="pi pi-exclamation-triangle mt-0.5 text-xs" />
        {{ ozet.toplam.fiyatsiz }} varlığın fiyatı yok; toplam değere katılmadı.
      </p>

      <BosDurum
        v-if="ozet.hesaplar.length === 0"
        baslik="Henüz hesap yok"
        aciklama="Önce bir hesap ekleyin, sonra alış ya da elde olan varlığınızı girin."
        ikon="pi pi-wallet"
      >
        <Button label="Hesap ekle" icon="pi pi-plus" @click="$router.push({ name: 'hesaplar' })" />
      </BosDurum>

      <template v-else>
        <HesapIstatistikleri :hesap="ozet.toplam" />

        <!-- Hesaplarım: dokununca hesap detayı -->
        <section class="kart overflow-hidden" data-test="hesaplarim">
          <header class="flex items-center gap-2 px-3 pt-3 pb-1 sm:px-4">
            <span class="ikon-kutusu size-8 rounded-xl text-sm"><i class="pi pi-wallet" /></span>
            <h2 class="min-w-0 flex-1 truncate text-base font-extrabold text-surface-900">
              Hesaplarım
              <span class="font-semibold text-surface-500">({{ ozet.hesaplar.length }})</span>
            </h2>
            <RouterLink
              :to="{ name: 'hesaplar' }"
              class="text-sm font-semibold text-primary-700 hover:underline"
              >Tümü ›</RouterLink
            >
          </header>
          <HesapListesi :hesaplar="ozet.hesaplar" :genel-toplam="ozet.toplam.deger" />
        </section>

        <template v-if="varliklar.length > 0">
          <EnDegerliVarliklar
            :pozisyonlar="varliklar"
            :hesap-degeri="ozet.toplam.deger"
            @tumu="varliklaraGit"
          />
          <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
            <HesapDagilimi :pozisyonlar="varliklar" :hesap-degeri="ozet.toplam.deger" />
            <HesapPerformansi :seri="seri" />
          </div>
        </template>

        <!-- Varlıklar: türe göre akordiyon -->
        <section
          ref="varliklarBolumu"
          class="kart scroll-mt-28 p-3 sm:p-5"
          data-test="ozet-varliklar"
        >
          <h2 class="bolum-etiketi mb-2 px-1">Varlıklarım</h2>
          <BosDurum
            v-if="varliklar.length === 0"
            kucuk
            baslik="Henüz varlık yok"
            aciklama="Alış ya da elde olan varlığınızı girin."
            ikon="pi pi-wallet"
          >
            <Button label="İşlem ekle" icon="pi pi-plus" size="small" @click="islemAcik = true" />
          </BosDurum>
          <VarlikAkordiyonu
            v-else
            :pozisyonlar="varliklar"
            :degistirilebilir="!cokHesap"
            :aktarilabilir="cokHesap"
            @dahil-degistir="dahilDegistir"
            @aktar="aktarAc"
          />
          <div v-if="haricSatirlar.length" class="mt-4" data-test="haric-bolumu">
            <h3 class="bolum-etiketi mb-1">Genel toplama dahil olmayanlar</h3>
            <PozisyonListesi
              :pozisyonlar="haricSatirlar"
              :hesap-adi="(p) => ozet?.hesaplar.find((h) => h.id === p.hesap_id)?.ad"
              degistirilebilir
              @dahil-degistir="dahilDegistir"
              @aktar="aktarAc"
            />
          </div>
        </section>

        <!-- Değer ve maliyet (K/Z) geçmişi -->
        <section class="kart p-4 sm:p-5">
          <h2 class="bolum-etiketi mb-2">Değer ve maliyet</h2>
          <PerformansGrafigi :hesap-id="null" :yenile="yenile" />
        </section>
      </template>
    </template>

    <IslemFormu v-model:visible="islemAcik" @kaydedildi="islemKaydedildi" />
    <PozisyonAktarDialog
      v-model:visible="aktarAcik"
      :pozisyon="aktarPozisyon"
      :kaynaklar="aktarKaynaklari"
      @aktarildi="yukle"
    />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Button from 'primevue/button'
import InputNumber from 'primevue/inputnumber'
import Skeleton from 'primevue/skeleton'
import { useToast } from 'primevue/usetoast'
import UygulamaPenceresi from '@/components/UygulamaPenceresi.vue'
import DegisimEtiketi from '@/components/DegisimEtiketi.vue'
import FiyatGrafigi from '@/components/FiyatGrafigi.vue'
import FormAlani from '@/components/FormAlani.vue'
import IslemFormu from '@/components/IslemFormu.vue'
import IslemListesi from '@/components/IslemListesi.vue'
import PozisyonListesi from '@/components/PozisyonListesi.vue'
import { usePozisyonDahil } from '@/composables/usePozisyonDahil'
import PozisyonAktarDialog from '@/components/PozisyonAktarDialog.vue'
import { usePozisyonAktar } from '@/composables/usePozisyonAktar'
import {
  finansApi,
  sabitFiyatli,
  VARLIK_TURLERI,
  type Islem,
  type Pozisyon,
  type Varlik,
} from '@/api/finans'
import { hataMesaji } from '@/api/http'
import { useFormGonder } from '@/composables/useFormGonder'
import { useSayfaBasligi } from '@/composables/useSayfaBasligi'
import { useSonIstek } from '@/composables/useSonIstek'
import { useAuthStore } from '@/stores/auth'
import { fiyat, miktar, tarihSaat, tl } from '@/utils/bicim'
import DegisimHapi from '@/components/hesap/DegisimHapi.vue'
import VarlikLogosu from '@/components/hesap/VarlikLogosu.vue'

const props = defineProps<{ id: number }>()
const auth = useAuthStore()
const toast = useToast()

type Ayrinti = Varlik & {
  onceki_kapanis: number | null
  tl_fiyat: number | null
  izleniyor: boolean
}
const varlik = ref<Ayrinti | null>(null)
useSayfaBasligi(() => varlik.value?.kod ?? varlik.value?.ad)
/** Nakit ve bireysel emeklilik: fiyatı, grafiği, izlemesi yok */
const sabit = computed(() => sabitFiyatli(varlik.value?.tur))
/** Günlük değişim yüzdesi (önceki kapanışa göre); bilinmiyorsa null */
const gunlukYuzde = computed(() => varlik.value?.fiyat?.degisim_yuzde ?? null)
const genelToplam = ref<Pozisyon | null>(null)
const tumPozisyonlar = ref<Pozisyon[]>([])
const tumIslemler = ref<Islem[]>([])
/** Hesaptaki varlıktan gelindiyse (`?hesap=`) yalnız o hesaptaki miktar, değer ve işlemler; çip kaldırılınca hepsi */
const route = useRoute()
const router = useRouter()
const hesapId = computed(() => Number(route.query.hesap) || null)
const pozisyonlar = computed(() =>
  hesapId.value
    ? tumPozisyonlar.value.filter((p) => p.hesap_id === hesapId.value)
    : tumPozisyonlar.value,
)
const islemler = computed(() =>
  hesapId.value ? tumIslemler.value.filter((i) => i.hesap_id === hesapId.value) : tumIslemler.value,
)
const toplam = computed(() => (hesapId.value ? (pozisyonlar.value[0] ?? null) : genelToplam.value))
const hesapAdi = computed(
  () => pozisyonlar.value[0]?.hesap_ad ?? islemler.value[0]?.hesap_ad ?? 'Seçili hesap',
)
const butunHesaplar = () => router.replace({ query: { ...route.query, hesap: undefined } })
const yuklemeHatasi = ref(false)
const islemFormuAcik = ref(false)
const duzenlenen = ref<Islem | null>(null)
const elleAcik = ref(false)
const elleFiyat = ref<number | null>(null)
const grafikAnahtari = ref(0)
const sonIstek = useSonIstek()
const elle = useFormGonder()

async function yukle(): Promise<void> {
  yuklemeHatasi.value = false
  try {
    const veri = await sonIstek(() =>
      Promise.all([finansApi.varlik(props.id), finansApi.islemler({ varlik_id: props.id })]),
    )
    if (veri === undefined) return
    varlik.value = veri[0].varlik
    genelToplam.value = veri[0].toplam
    tumPozisyonlar.value = veri[0].pozisyonlar
    tumIslemler.value = veri[1]
  } catch {
    yuklemeHatasi.value = true
  }
}

onMounted(yukle)

const dahilDegistir = usePozisyonDahil(() => yukle())
const { aktarAcik, aktarPozisyon, aktarAc } = usePozisyonAktar()

async function izlemeDegistir(): Promise<void> {
  if (!varlik.value) return
  try {
    if (varlik.value.izleniyor) await finansApi.izlemeCikar(props.id)
    else await finansApi.izlemeEkle(props.id)
    varlik.value.izleniyor = !varlik.value.izleniyor
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Yapılamadı', detail: hataMesaji(e), life: 4000 })
  }
}

function islemEkle(): void {
  duzenlenen.value = null
  islemFormuAcik.value = true
}

function islemDuzenle(i: Islem): void {
  duzenlenen.value = i
  islemFormuAcik.value = true
}

function elleAc(): void {
  elleFiyat.value = varlik.value?.fiyat?.fiyat ?? null
  elle.hatalar.value = {}
  elleAcik.value = true
}

async function elleKaydet(): Promise<void> {
  if (elleFiyat.value === null) return
  const sonuc = await elle.gonder(
    () => finansApi.elleFiyat(props.id, elleFiyat.value!),
    'Fiyat kaydedildi',
  )
  if (sonuc) {
    elleAcik.value = false
    grafikAnahtari.value++
    await yukle()
  }
}
</script>

<template>
  <div class="flex flex-col gap-4">
    <div
      v-if="yuklemeHatasi"
      class="kart flex flex-col items-start gap-3 p-4 text-sm text-surface-700"
      role="alert"
      aria-live="polite"
      data-test="varlik-yukleme-hatasi"
    >
      <p>Varlık bulunamadı veya yüklenemedi. Bağlantınızı kontrol edip yeniden deneyin.</p>
      <Button
        label="Tekrar dene"
        icon="pi pi-refresh"
        severity="secondary"
        outlined
        @click="yukle"
      />
    </div>
    <template v-else>
      <!-- Üst kart (koyu): logo, kod / ad, izle, fiyat, günlük değişim hapı, alış / satış, kaynak -->
      <section class="koyu-kart p-4 sm:p-6" data-test="varlik-karti">
        <div class="flex items-center gap-3">
          <span v-if="varlik" class="rounded-full p-0.5" style="background: white">
            <VarlikLogosu :varlik="varlik" :boyut="44" />
          </span>
          <Skeleton v-else shape="circle" size="3rem" />
          <div class="min-w-0 flex-1">
            <Skeleton v-if="!varlik" width="10rem" height="1.5rem" />
            <h1 v-else class="truncate text-xl leading-tight font-extrabold tracking-tight">
              {{ varlik.kod }}
            </h1>
            <p v-if="varlik" class="flex flex-wrap items-center gap-x-2 text-xs text-white/75">
              <span class="truncate"
                >{{ varlik.ad }} · {{ VARLIK_TURLERI[varlik.tur].etiket }} ·
                {{ varlik.birim }}</span
              >
              <span v-if="varlik.gecikmeli" class="koyu-kutu px-1.5 font-semibold"
                >~15 dk gecikmeli</span
              >
            </p>
          </div>
          <button
            v-if="varlik && !sabit"
            type="button"
            class="koyu-kutu flex shrink-0 items-center gap-1.5 px-2.5 py-1.5 text-xs font-semibold hover:bg-white/10"
            :aria-pressed="varlik.izleniyor"
            data-test="izle-dugmesi"
            @click="izlemeDegistir"
          >
            <i :class="varlik.izleniyor ? 'pi pi-eye-slash' : 'pi pi-eye'" />
            {{ varlik.izleniyor ? 'İzlemeden çıkar' : 'İzle' }}
          </button>
        </div>

        <p v-if="varlik && sabit" class="mt-3 text-sm text-white/80">
          {{
            varlik.tur === 'bes'
              ? 'Toplam tutarı ve kâr yüzdesini "Güncel tutar" ile girersiniz; her giriş öncekinin yerine geçer.'
              : 'Hesaptaki TL nakit: yatırma, çekme ya da elde olan tutar olarak girilir.'
          }}
        </p>
        <div v-else-if="varlik" class="mt-3 flex flex-wrap items-end justify-between gap-3">
          <div class="min-w-0">
            <p
              class="text-[1.75rem] leading-tight font-extrabold tracking-tight tabular-nums min-[400px]:text-[1.95rem]"
              data-test="varlik-fiyati"
            >
              {{
                varlik.fiyat
                  ? fiyat(varlik.fiyat.satis ?? varlik.fiyat.fiyat, varlik.para_birimi)
                  : 'Fiyat yok'
              }}
            </p>
            <p class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-white/75">
              <DegisimHapi
                v-if="gunlukYuzde !== null"
                :yuzde="gunlukYuzde"
                data-test="varlik-degisim"
              />
              <span v-if="varlik.fiyat?.alis && varlik.fiyat?.satis" class="tabular-nums">
                Alış {{ fiyat(varlik.fiyat.alis, varlik.para_birimi) }} · Satış
                {{ fiyat(varlik.fiyat.satis, varlik.para_birimi) }}
              </span>
              <span v-if="varlik.para_birimi !== 'TRY' && varlik.tl_fiyat" class="tabular-nums"
                >≈ {{ fiyat(varlik.tl_fiyat) }}</span
              >
            </p>
            <p class="mt-1 text-xs text-white/60">
              {{
                varlik.fiyat
                  ? `${tarihSaat(varlik.fiyat.zaman)} · ${varlik.fiyat.elle ? 'elle girildi' : varlik.kaynak}`
                  : 'Bu varlığın fiyatı henüz girilmedi.'
              }}
            </p>
          </div>
          <button
            v-if="auth.yonetici"
            type="button"
            class="koyu-kutu flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-semibold hover:bg-white/10"
            @click="elleAc"
          >
            <i class="pi pi-pencil" /> Elle fiyat
          </button>
        </div>
      </section>
      <section v-if="varlik && !sabit" class="kart p-4 sm:p-5">
        <FiyatGrafigi :key="grafikAnahtari" :varlik-id="id" :para-birimi="varlik.para_birimi" />
      </section>

      <section class="kart p-4 sm:p-5">
        <div class="mb-2 flex items-center justify-between gap-2">
          <button
            v-if="varlik && hesapId"
            type="button"
            class="inline-flex min-w-0 items-center gap-1.5 rounded-full bg-primary-50 px-3 py-1.5 text-sm font-semibold text-primary-700 ring-1 ring-primary-200"
            :aria-label="`Yalnız ${hesapAdi}; bütün hesapları göster`"
            data-test="varlik-hesap-cipi"
            @click="butunHesaplar"
          >
            <span class="truncate">{{ hesapAdi }}</span> <i class="pi pi-times text-xs" />
          </button>
          <h2 v-else class="bolum-etiketi">Bende</h2>
          <Button label="İşlem ekle" icon="pi pi-plus" size="small" @click="islemEkle" />
        </div>
        <p
          v-if="pozisyonlar.length === 0"
          class="py-4 text-center text-sm text-surface-500"
          data-test="varlik-yok"
        >
          {{
            hesapId ? 'Bu hesapta bu varlıktan kalmamış.' : 'Bu varlıktan hiçbir hesabınızda yok.'
          }}
        </p>
        <template v-else>
          <!-- Yalnız genel toplama dahil olmayan hesaptaysa genel toplam yoktur; hesap satırı yine görünür -->
          <div v-if="toplam" class="mb-2 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div v-if="!sabit" class="rounded-2xl bg-surface-50 p-3">
              <i class="pi pi-box text-lg text-teal-700" aria-hidden="true" />
              <p class="mt-1 text-xs text-surface-500">Miktar</p>
              <p class="font-extrabold text-surface-900 tabular-nums">
                {{ miktar(toplam.miktar) }} {{ toplam.varlik.birim }}
              </p>
            </div>
            <div class="rounded-2xl bg-surface-50 p-3">
              <i class="pi pi-wallet text-lg text-teal-700" aria-hidden="true" />
              <p class="mt-1 text-xs text-surface-500">Değer</p>
              <p class="font-extrabold text-surface-900 tabular-nums">{{ tl(toplam.deger) }}</p>
            </div>
            <div v-if="!sabit" class="rounded-2xl bg-surface-50 p-3">
              <i class="pi pi-clone text-lg text-teal-700" aria-hidden="true" />
              <p class="mt-1 text-xs text-surface-500">Ort. maliyet</p>
              <p class="font-extrabold text-surface-900 tabular-nums">
                {{ toplam.ortalama_maliyet !== null ? fiyat(toplam.ortalama_maliyet) : '—' }}
              </p>
            </div>
            <div v-if="toplam.varlik.tur === 'bes'" class="rounded-2xl bg-surface-50 p-3">
              <i class="pi pi-shield text-lg text-teal-700" aria-hidden="true" />
              <p class="mt-1 text-xs text-surface-500">Ödenen</p>
              <p class="font-extrabold text-surface-900 tabular-nums">{{ tl(toplam.maliyet) }}</p>
            </div>
            <div v-if="toplam.varlik.tur !== 'nakit'" class="rounded-2xl bg-surface-50 p-3">
              <i class="pi pi-chart-line text-lg text-emerald-600" aria-hidden="true" />
              <p class="mt-1 text-xs text-surface-500">Kâr / zarar</p>
              <DegisimEtiketi :tutar="toplam.kz" :yuzde="toplam.kz_yuzde" />
            </div>
          </div>
          <PozisyonListesi
            v-if="pozisyonlar.length > 1"
            :pozisyonlar="pozisyonlar"
            :hesap-adi="(p) => p.hesap_ad"
            degistirilebilir
            @dahil-degistir="dahilDegistir"
            @aktar="aktarAc"
          />
          <div
            v-else-if="pozisyonlar[0]"
            class="flex items-center justify-between gap-2 text-xs text-surface-500"
          >
            <span class="min-w-0 truncate">Hesap: {{ pozisyonlar[0].hesap_ad }}</span>
            <Button
              label="Başka hesaba aktar"
              icon="pi pi-arrow-right-arrow-left"
              size="small"
              text
              class="shrink-0"
              data-test="varlik-aktar"
              @click="aktarAc(pozisyonlar[0])"
            />
          </div>
        </template>
      </section>

      <section v-if="islemler.length > 0" class="kart p-4 sm:p-5">
        <h2 class="bolum-etiketi mb-1">İşlemlerim</h2>
        <IslemListesi
          :islemler="islemler"
          hesap-goster
          aranabilir
          @duzenle="islemDuzenle"
          @silindi="yukle"
        />
      </section>
    </template>

    <PozisyonAktarDialog v-model:visible="aktarAcik" :pozisyon="aktarPozisyon" @aktarildi="yukle" />
    <IslemFormu
      v-model:visible="islemFormuAcik"
      :islem="duzenlenen"
      :varsayilan="{ varlik_id: id, hesap_id: hesapId ?? undefined }"
      @kaydedildi="yukle"
    />

    <UygulamaPenceresi v-model:visible="elleAcik" baslik="Elle fiyat" :genislik="24">
      <form class="flex flex-col gap-4" @submit.prevent="elleKaydet">
        <p class="text-sm text-surface-500">
          Fonlar ya da kaynak bozulduğunda kullanılır. Otomatik kaynaklı varlıkta bir sonraki
          güncelleme bu fiyatın üzerine yazar.
        </p>
        <FormAlani
          :etiket="`Fiyat (${varlik?.para_birimi === 'USD' ? 'USD' : 'TL'})`"
          for="elle-fiyat"
          :hata="elle.hatalar.value.fiyat"
        >
          <InputNumber
            v-model="elleFiyat"
            input-id="elle-fiyat"
            locale="tr-TR"
            :max-fraction-digits="8"
            :min="0"
            inputmode="decimal"
            autofocus
          />
        </FormAlani>
        <div class="flex justify-end gap-2">
          <Button label="Vazgeç" severity="secondary" text @click="elleAcik = false" />
          <Button
            type="submit"
            label="Kaydet"
            icon="pi pi-check"
            :loading="elle.gonderiliyor.value"
            :disabled="!elleFiyat"
          />
        </div>
      </form>
    </UygulamaPenceresi>
  </div>
</template>

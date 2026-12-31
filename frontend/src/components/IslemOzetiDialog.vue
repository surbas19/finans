<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import Button from 'primevue/button'
import Skeleton from 'primevue/skeleton'
import {
  finansApi,
  kayitEtiketi,
  tasinabilir,
  type Islem,
  type IslemOzetiYaniti,
} from '@/api/finans'
import { hataMesaji } from '@/api/http'
import DegerYolu from '@/components/DegerYolu.vue'
import IslemNo from '@/components/IslemNo.vue'
import UygulamaPenceresi from '@/components/UygulamaPenceresi.vue'
import VarlikLogosu from '@/components/hesap/VarlikLogosu.vue'
import { useIslemSil } from '@/composables/useIslemSil'
import {
  birimAdi,
  fiyat,
  isaretliTl,
  miktar,
  neZaman,
  tarih,
  tarihSaat,
  tl,
  yuzde,
} from '@/utils/bicim'

/**
 * İşlem özeti, "Değer yolu" (kullanıcı seçimi 2026-12-31, plan docs/planlar/deger-yolu.md): işlem listesinde satıra
 * dokununca açılır. O günün tutarını bugünküne bağlayan çizgi ve fark (`DegerYolu`), satışta gerçekleşen K/Z, miktar
 * (mavi) ve birim fiyat (mor), komisyon, hesap, tarih, not, genel toplama dahil anahtarı. Düzenleme yalnız ✎ düğmesiyle
 * (eşleşik aktarım / temettü kaydında Sil, nakit harcamasından gelen satışta hiçbiri). Hesap sunucuda (`IslemOzeti`).
 * Açılış: pencere `kaynak`taki (satırın logosu) yerden daire hâlinde büyür; kapanış tersi: oraya küçülür. O öğe yoksa
 * olağan açılış / kapanış.
 */
const props = defineProps<{ islem: Islem | null; kaynak?: HTMLElement | null }>()
const emit = defineEmits<{
  duzenle: [islem: Islem]
  silindi: []
  tasi: [islem: Islem]
  dahil: [islem: Islem]
}>()
const gorunur = defineModel<boolean>('visible', { default: false })

const ozet = ref<IslemOzetiYaniti | null>(null)
const hata = ref<string | null>(null)
const { sil } = useIslemSil()

watch(
  [gorunur, () => props.islem?.id] as const,
  async ([acik, id]) => {
    if (!acik || !id) return
    ozet.value = null
    hata.value = null
    try {
      const yanit = await finansApi.islemOzeti(id)
      if (props.islem?.id === id) ozet.value = yanit
    } catch (e) {
      hata.value = hataMesaji(e)
    }
  },
  { immediate: true },
)

/** Açılırken ve kapanmadan hemen önce logonun yeri ölçülür; hareket.css bu değişkenlerle büyütür / küçültür */
watch(
  gorunur,
  (acik) => {
    if (!acik) logoyuOlc('hedef')
  },
  { flush: 'sync' },
)
function logoyuOlc(yon: 'giris' | 'hedef'): void {
  const pencere = document.querySelector<HTMLElement>('.islem-penceresi')
  const logo = pencere?.querySelector('[data-test="ozet-baslik"] [data-test="varlik-logosu"]')
  if (!pencere || !logo || !props.kaynak?.isConnected) return
  // Açılışta olağan giriş hareketi başlamıştır: ölçü yerine oturmuş pencereden alınır
  if (yon === 'giris') pencere.style.animation = 'none'
  const p = pencere.getBoundingClientRect()
  const l = logo.getBoundingClientRect()
  const h = props.kaynak.getBoundingClientRect()
  pencere.style.animation = ''
  if (h.width === 0 || h.bottom < 0 || h.top > window.innerHeight) return
  const x = l.left - p.left + l.width / 2
  const y = l.top - p.top + l.height / 2
  const yaz = (ad: string, deger: number) =>
    pencere.style.setProperty(ad, `${Math.round(deger * 10) / 10}px`)
  yaz('--cikis-x', x)
  yaz('--cikis-y', y)
  // Açılırken özet henüz yüklenmemiştir; içerik gelip pencere uzayınca da daire yetsin
  const boy = yon === 'giris' ? Math.max(p.height, window.innerHeight * 0.8) : p.height
  yaz('--cikis-r', Math.hypot(Math.max(x, p.width - x), Math.max(y, boy - y)))
  yaz('--cikis-dx', h.left + h.width / 2 - (p.left + x))
  yaz('--cikis-dy', h.top + h.height / 2 - (p.top + y))
  pencere.dataset[yon] = 'logo'
}

/** Başlıkta yükleme sırasında listedeki kayıt, gelince sunucunun güncel kaydı */
const islem = computed<Islem | null>(() => ozet.value?.islem ?? props.islem)
const satis = computed(() => islem.value?.tur === 'satis')

/** "75 lot" */
const miktarMetni = computed(() =>
  islem.value ? `${miktar(islem.value.miktar)} ${birimAdi(islem.value.varlik?.birim)}`.trim() : '',
)

/** Temettü: lot sayısı, lot başına, brüt, stopaj ve net (adet bilinmiyorsa lot satırları yok) */
const temettuSatirlari = computed<{ ad: string; deger: string }[]>(() => {
  const i = islem.value
  if (i?.tur !== 'temettu') return []

  return [
    ...(i.lot
      ? [
          { ad: 'Lot sayısı', deger: miktar(i.lot) },
          {
            ad: `Lot başına temettü${i.stopaj ? ' (brüt)' : ' (net)'}`,
            deger: fiyat(i.hisse_basi),
          },
        ]
      : []),
    ...(i.stopaj
      ? [
          { ad: 'Brüt', deger: tl(i.brut) },
          { ad: 'Stopaj', deger: `−${tl(i.stopaj)}` },
        ]
      : []),
  ]
})

/** Karşılaştırılmayan kayıtta (nakit, BES, bedelsiz, güne verilen) tek sonuç */
const sadeBilgi = computed<{ ad: string; deger: string }>(() => {
  const i = islem.value
  if (!i) return { ad: '', deger: '' }
  if (i.bag_turu === 'gun') {
    return i.tutar
      ? { ad: `${miktarMetni.value} güne verildi · o günkü değeri`, deger: tl(i.tutar) }
      : { ad: 'Güne verildi', deger: miktarMetni.value }
  }
  if (i.tur === 'bedelsiz') return { ad: 'Lot artışı, maliyet aynı', deger: yuzde(i.oran_yuzde) }

  return { ad: 'Tutar', deger: tl(i.tutar) }
})

/** Satışta komisyon gerçekleşen K/Z satırında, temettüde stopaj satırında yazar */
const bilgiler = computed<{ ad: string; deger: string }[]>(() => {
  const i = islem.value
  if (!i) return []

  return [
    ...(ozet.value?.karsilastirilir && i.tutar !== null
      ? [{ ad: 'Tutar', deger: tl(i.tutar) }]
      : []),
    ...(i.komisyon > 0 && i.tur !== 'temettu' && !(satis.value && ozet.value?.gerceklesen)
      ? [{ ad: 'Komisyon', deger: tl(i.komisyon) }]
      : []),
    ...(i.hesap_ad ? [{ ad: 'Hesap', deger: i.hesap_ad }] : []),
    { ad: 'Tarih', deger: tarih(i.tarih) },
  ]
})
/** Aktarım çifti ya da temettünün hesaba eklenen nakdi */
const bagRozeti = computed(() => {
  const i = islem.value
  if (!i?.aktarim_kodu || i.tur === 'temettu') return null

  return i.bag_turu === 'temettu' ? 'Temettü' : 'Aktarım'
})
const turRengi = computed(() => {
  const i = islem.value
  if (i?.bag_turu === 'gun' || i?.tur === 'temettu') return 'bg-amber-100 text-amber-800'
  if (i?.tur === 'satis') return 'bg-red-100 text-red-800'
  if (i?.tur === 'bedelsiz') return 'bg-indigo-100 text-indigo-800'
  if (i?.tur === 'deger') return 'bg-sky-100 text-sky-800'

  return i?.tur === 'mevcut' ? 'bg-surface-200 text-surface-700' : 'bg-emerald-100 text-emerald-800'
})

const duzenlenebilir = computed(
  () =>
    !!islem.value &&
    !islem.value.aktarim_kodu &&
    islem.value.bag_turu !== 'harcama' &&
    islem.value.bag_turu !== 'gun',
)

function duzenle(): void {
  if (!props.islem) return
  gorunur.value = false
  emit('duzenle', props.islem)
}

function tasi(): void {
  if (!props.islem) return
  gorunur.value = false
  emit('tasi', props.islem)
}

/** Genel toplama dahil / hariç: listedeki kayıt esas (değişince pencere açık kalır); hesabı toplam dışındaysa yoktur */
const isaretlenir = computed(() => !!props.islem && props.islem.hesap_dahil !== false)
const dahil = computed(() => props.islem?.dahil !== false)

function silmeyiSor(): void {
  if (!props.islem) return
  sil(props.islem, () => {
    gorunur.value = false
    emit('silindi')
  })
}
</script>

<template>
  <UygulamaPenceresi
    v-model:visible="gorunur"
    :genislik="26"
    ust
    class="islem-penceresi"
    @show="logoyuOlc('giris')"
  >
    <template #header>
      <div v-if="islem" class="flex min-w-0 flex-1 items-center gap-3" data-test="ozet-baslik">
        <VarlikLogosu v-if="islem.varlik" :varlik="islem.varlik" :boyut="44" />
        <div class="min-w-0 flex-1">
          <p class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <span class="text-lg leading-tight font-extrabold text-surface-900">{{
              islem.varlik?.kod
            }}</span>
            <span class="rounded-full px-2 py-0.5 text-xs font-bold" :class="turRengi">{{
              kayitEtiketi(islem)
            }}</span>
            <span
              v-if="bagRozeti"
              class="rounded-full bg-indigo-100 px-2 py-0.5 text-xs font-bold text-indigo-800"
              >{{ bagRozeti }}</span
            >
            <span
              v-if="isaretlenir && !dahil"
              class="rounded-full bg-surface-200 px-2 py-0.5 text-xs font-bold text-surface-700"
              >Hariç</span
            >
          </p>
          <p class="truncate text-xs text-surface-500">{{ islem.varlik?.ad }}</p>
        </div>
      </div>
    </template>

    <div class="flex flex-col gap-3.5" data-test="islem-ozeti">
      <p v-if="hata" class="text-sm text-red-600">{{ hata }}</p>
      <template v-else-if="!ozet">
        <Skeleton height="9.25rem" border-radius="1rem" />
        <Skeleton height="2.75rem" border-radius="1rem" />
        <Skeleton height="3.75rem" border-radius="1rem" />
      </template>

      <template v-else-if="ozet.karsilastirilir">
        <DegerYolu :karsilastirma="ozet" :satis="satis" />

        <!-- Satış: gerçekleşen K/Z -->
        <section
          v-if="satis && ozet.gerceklesen"
          class="flex items-center gap-3 border-t border-surface-200 pt-3"
          data-test="ozet-gerceklesen"
        >
          <div class="min-w-0 flex-1">
            <p class="text-sm font-semibold text-surface-700">
              {{ (ozet.gerceklesen.tutar ?? 0) < 0 ? 'Gerçekleşen zarar' : 'Gerçekleşen kâr' }}
            </p>
            <p class="text-xs text-surface-500">
              <template v-if="ozet.gerceklesen.ortalama_maliyet !== null"
                >ort. maliyet {{ fiyat(ozet.gerceklesen.ortalama_maliyet) }}</template
              >
              <template v-if="(islem?.komisyon ?? 0) > 0">
                · komisyon {{ tl(islem?.komisyon) }}</template
              >
              <template v-if="ozet.gerceklesen.eksik"> · maliyeti bilinmeyen kısım var</template>
            </p>
          </div>
          <p
            class="text-right tabular-nums"
            :class="
              ozet.gerceklesen.tutar === null
                ? 'text-surface-500'
                : ozet.gerceklesen.tutar < 0
                  ? 'text-red-700'
                  : 'text-emerald-700'
            "
          >
            <span class="block text-lg leading-tight font-extrabold">{{
              ozet.gerceklesen.tutar === null ? '—' : isaretliTl(ozet.gerceklesen.tutar)
            }}</span>
            <span v-if="ozet.gerceklesen.yuzde !== null" class="text-xs font-bold">{{
              yuzde(ozet.gerceklesen.yuzde)
            }}</span>
          </p>
        </section>

        <div class="grid grid-cols-[5fr_6fr] gap-2 tabular-nums">
          <p class="min-w-0 rounded-2xl bg-sky-50 px-3 py-2 text-xs font-semibold text-sky-800">
            Miktar
            <b
              class="block text-lg leading-snug font-extrabold break-words"
              data-test="ozet-miktar"
              >{{ miktarMetni }}</b
            >
          </p>
          <p
            class="min-w-0 rounded-2xl bg-violet-50 px-3 py-2 text-xs font-semibold text-violet-800"
          >
            Birim fiyat
            <b
              class="block text-lg leading-snug font-extrabold break-words"
              data-test="ozet-birim"
              >{{ islem?.birim_fiyat != null ? fiyat(islem.birim_fiyat) : 'bilinmiyor' }}</b
            >
          </p>
        </div>
      </template>

      <dl
        v-else-if="islem?.tur === 'temettu'"
        class="grid grid-cols-[1fr_auto] items-baseline gap-y-1.5 rounded-2xl border border-surface-200 bg-surface-50 p-4 text-sm"
        data-test="ozet-temettu"
      >
        <template v-for="s in temettuSatirlari" :key="s.ad">
          <dt class="text-surface-600">{{ s.ad }}</dt>
          <dd class="ps-3 text-right font-semibold text-surface-900 tabular-nums">{{ s.deger }}</dd>
        </template>
        <dt class="font-bold text-emerald-700">Yatan (net)</dt>
        <dd class="ps-3 text-right text-2xl font-extrabold text-emerald-700 tabular-nums">
          {{ tl(islem.tutar) }}
        </dd>
      </dl>

      <section
        v-else
        class="flex flex-wrap items-center justify-between gap-x-3 rounded-2xl border border-surface-200 bg-surface-50 p-4"
        data-test="ozet-sade"
      >
        <span class="text-sm font-semibold text-surface-600">{{ sadeBilgi.ad }}</span>
        <span class="ml-auto text-2xl font-extrabold text-surface-900 tabular-nums">{{
          sadeBilgi.deger
        }}</span>
      </section>

      <dl v-if="islem" class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm">
        <template v-for="b in bilgiler" :key="b.ad">
          <dt class="text-surface-500">{{ b.ad }}</dt>
          <dd class="text-right font-semibold text-surface-900 tabular-nums">{{ b.deger }}</dd>
        </template>
        <dt class="text-surface-500">İşlem no</dt>
        <dd class="text-right"><IslemNo :no="islem.no" /></dd>
      </dl>

      <p
        v-if="islem"
        class="flex items-start gap-2 text-sm"
        :class="islem.not ? 'text-surface-800' : 'text-surface-500'"
        data-test="ozet-not"
      >
        <i class="pi pi-file-edit mt-0.5 text-surface-500" aria-label="Not" />
        <span class="min-w-0 whitespace-pre-line">{{
          islem.not || `Not eklenmemiş.${duzenlenebilir ? ' Düzenle’den ekleyebilirsiniz.' : ''}`
        }}</span>
      </p>

      <p v-if="ozet" class="text-xs text-surface-500">
        <template v-if="ozet.fiyat_zamani">Fiyat {{ neZaman(ozet.fiyat_zamani) }}</template>
        <template v-if="ozet.fiyat_zamani && islem?.islem_zamani"> · </template>
        <template v-if="islem?.islem_zamani">kayıt {{ tarihSaat(islem.islem_zamani) }}</template>
        <template v-if="islem?.bag_turu === 'harcama'">
          · Bu satış bir nakit harcamasından geldi; Bütçe'den düzenlenir.</template
        >
        <template v-else-if="islem?.bag_turu === 'gun'">
          · Altın / döviz gününe verildi; Bütçe → Tasarruf'tan düzenlenir.</template
        >
      </p>

      <!-- Uzun içerikte de elin altında: pencerenin dibinde yapışkan -->
      <div v-if="islem" class="sticky bottom-0 flex flex-col gap-1.5 bg-surface-0 pt-1 pb-4">
        <button
          v-if="isaretlenir"
          type="button"
          role="switch"
          :aria-checked="dahil"
          class="flex min-h-11 w-full items-center justify-between gap-3 text-left text-sm font-semibold text-surface-700"
          data-test="ozet-dahil"
          @click="props.islem && emit('dahil', props.islem)"
        >
          Genel toplama dahil
          <span
            class="flex h-6 w-10.5 shrink-0 items-center rounded-full p-0.75 transition-colors"
            :class="dahil ? 'bg-emerald-600' : 'bg-surface-400'"
          >
            <span
              class="size-4.5 rounded-full transition-transform"
              :class="{ 'translate-x-4.5': dahil }"
              style="background: white"
            />
          </span>
        </button>
        <div class="flex gap-2">
          <Button
            v-if="duzenlenebilir"
            label="Düzenle"
            icon="pi pi-pencil"
            class="flex-1"
            data-test="ozet-duzenle"
            @click="duzenle"
          />
          <Button
            v-else-if="islem.aktarim_kodu"
            label="Sil"
            icon="pi pi-trash"
            severity="danger"
            outlined
            class="flex-1"
            data-test="ozet-sil"
            @click="silmeyiSor"
          />
          <Button
            v-if="tasinabilir(islem)"
            label="Hesaba taşı"
            icon="pi pi-arrow-right-arrow-left"
            severity="secondary"
            outlined
            class="flex-1"
            aria-label="Başka hesaba taşı"
            data-test="ozet-tasi"
            @click="tasi"
          />
        </div>
      </div>
    </div>
  </UygulamaPenceresi>
</template>

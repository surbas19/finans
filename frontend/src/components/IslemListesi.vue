<script setup lang="ts">
import { computed, ref } from 'vue'
import Button from 'primevue/button'
import IconField from 'primevue/iconfield'
import InputIcon from 'primevue/inputicon'
import InputText from 'primevue/inputtext'
import { finansApi, kayitEtiketi, tasinabilir, type Islem } from '@/api/finans'
import { hataMesaji } from '@/api/http'
import IslemNo from '@/components/IslemNo.vue'
import IslemOzetiDialog from '@/components/IslemOzetiDialog.vue'
import IslemTasiDialog from '@/components/IslemTasiDialog.vue'
import VarlikAdi from '@/components/VarlikAdi.vue'
import VarlikLogosu from '@/components/hesap/VarlikLogosu.vue'
import { useIslemSil } from '@/composables/useIslemSil'
import { islemAra } from '@/utils/arama'
import { birimAdi, fiyat, kisaTarih, miktar, tarih, tl, yuzde } from '@/utils/bicim'
import { useToast } from 'primevue/usetoast'

/**
 * İşlem geçmişi, "Denklem satırı" (kullanıcı seçimi 2026-12-31): üstte varlık ve tutar; ortada büyük "120 lot × ₺214,30"
 * (adet mavi, birim fiyat mor); altta tür, tarih, hesap, işlem no. Tür rengi logonun köşesindeki rozette de görünür.
 * Satıra dokununca işlem özeti açılır (`IslemOzetiDialog`: fark, not, komisyon, kayıt zamanı, dahil / hariç, düzenle).
 * Masaüstünde satır sonunda dahil / taşı / düzenle / sil düğmeleri de durur.
 */
const props = defineProps<{
  islemler: Islem[]
  /** Satırda hesap adı gösterilsin (tüm işlemler sayfası) */
  hesapGoster?: boolean
  /** Listenin üstünde arama kutusu (varlık, not, hesap, tür, tarih, tutar) */
  aranabilir?: boolean
}>()
const emit = defineEmits<{
  duzenle: [islem: Islem]
  silindi: []
}>()

/** İşlemler en yeni üstte (verilen zekât ödemeleri artık Yönetim → Zekât'ta) */
const aranan = ref('')
const bulunan = computed(() => islemAra(props.islemler, aranan.value))
const satirlar = computed(() =>
  bulunan.value
    .map((islem) => ({ islem, denklem: denklem(islem), gorunum: gorunum(islem) }))
    .sort((a, b) => b.islem.tarih.localeCompare(a.islem.tarih)),
)

const { sil } = useIslemSil()

/** Özet penceresi: dokunulan işlem */
const ozetIslem = ref<Islem | null>(null)
const ozetAcik = ref(false)
/** Özet kapanırken küçüleceği yer: dokunulan satırın logosu */
const ozetKaynagi = ref<HTMLElement | null>(null)
function ozetAc(i: Islem, e: Event): void {
  ozetKaynagi.value =
    (e.currentTarget as HTMLElement).querySelector<HTMLElement>('[data-test="varlik-logosu"]') ??
    null
  ozetIslem.value = i
  ozetAcik.value = true
}
/** Başka hesaba taşıma penceresi (özetten ya da satır sonundaki düğmeden) */
const tasiIslem = ref<Islem | null>(null)
const tasiAcik = ref(false)
function tasiAc(i: Islem): void {
  tasiIslem.value = i
  tasiAcik.value = true
}
const toast = useToast()

/** Hesabı genel toplam dışındaysa işlemdeki işaret geçersizdir: soluk gösterilmez, düğmesi yoktur */
const isaretlenir = (i: Islem): boolean => i.hesap_dahil !== false
const haric = (i: Islem): boolean => i.dahil === false && isaretlenir(i)

/** İşlemi genel toplama / zekâta dahil eder ya da çıkarır (aktarım çiftinde eşi de değişir); sonra liste yenilenir */
const dahilSuruyor = ref(false)
async function dahilDegistir(i: Islem): Promise<void> {
  if (dahilSuruyor.value) return
  dahilSuruyor.value = true
  try {
    const r = await finansApi.islemDahil(i.id, i.dahil === false)
    toast.add({ severity: 'success', summary: r.message, life: 3000 })
    // Açık özetin anahtarı da yeni duruma geçer
    if (ozetIslem.value?.id === i.id) ozetIslem.value = { ...i, dahil: i.dahil === false }
    emit('silindi')
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Yapılamadı', detail: hataMesaji(e), life: 6000 })
  } finally {
    dahilSuruyor.value = false
  }
}

/** Türün rozeti ve yazı rengi: yeşil giren, kırmızı çıkan */
const TUR_GORUNUMU: Record<Islem['tur'], { ikon: string; rozet: string; yazi: string }> = {
  alis: {
    ikon: 'pi pi-arrow-down-left',
    rozet: 'bg-emerald-100 text-emerald-800',
    yazi: 'text-emerald-800',
  },
  satis: { ikon: 'pi pi-arrow-up-right', rozet: 'bg-red-100 text-red-800', yazi: 'text-red-800' },
  mevcut: { ikon: 'pi pi-box', rozet: 'bg-surface-200 text-surface-700', yazi: 'text-surface-700' },
  deger: { ikon: 'pi pi-refresh', rozet: 'bg-sky-100 text-sky-800', yazi: 'text-sky-800' },
  temettu: {
    ikon: 'pi pi-percentage',
    rozet: 'bg-amber-100 text-amber-800',
    yazi: 'text-amber-800',
  },
  bedelsiz: { ikon: 'pi pi-plus', rozet: 'bg-indigo-100 text-indigo-800', yazi: 'text-indigo-800' },
}
/** Güne verilen altın satış değildir: kehribar */
const gorunum = (i: Islem) =>
  i.bag_turu === 'gun'
    ? { ...TUR_GORUNUMU.temettu, ikon: 'pi pi-arrow-up-right' }
    : TUR_GORUNUMU[i.tur]

/**
 * Eşleşik kaydın rozeti: aktarım çifti ya da temettünün hesaba eklenen nakdi. Hisse satırındaki temettü
 * zaten tür etiketiyle "Temettü" görünür, ikinci rozet yok.
 */
function bagRozeti(i: Islem): string | null {
  if (!i.aktarim_kodu || i.tur === 'temettu') return null

  return i.bag_turu === 'temettu' ? 'Temettü' : 'Aktarım'
}

/** Satırın denklemi: adet × birim fiyat ve yanındaki açıklama; nakitte yok (tutar yeterli) */
interface Denklem {
  adet?: string
  birim?: string
  fiyat?: string
  ek?: string
}
function denklem(i: Islem): Denklem | null {
  const tur = i.varlik?.tur
  if (i.tur === 'temettu') {
    const stopaj = i.stopaj ? `stopaj ${tl(i.stopaj)}` : ''
    // Lot bilinmiyorsa çarpım yazılmaz
    return i.lot && i.hisse_basi != null
      ? {
          adet: miktar(i.lot),
          birim: 'lot',
          fiyat: fiyat(i.hisse_basi),
          ek: stopaj ? `− ${stopaj}` : 'net',
        }
      : { ek: stopaj ? `brüt ${tl(i.brut)} − ${stopaj}` : 'net temettü' }
  }
  if (i.tur === 'bedelsiz')
    return { adet: yuzde(i.oran_yuzde), birim: 'lot artışı', ek: 'maliyet aynı' }
  if (tur === 'nakit') return null
  if (tur === 'bes')
    return { ek: i.kar_yuzde != null ? `${yuzde(i.kar_yuzde)} kâr` : 'kâr yüzdesi yok' }

  return {
    adet: miktar(i.miktar),
    birim: birimAdi(i.varlik?.birim),
    ...(i.birim_fiyat !== null ? { fiyat: fiyat(i.birim_fiyat) } : { ek: 'fiyat bilinmiyor' }),
  }
}

/** Ekran okuyucu: tarih, tür, varlık, denklem ve tutar */
function okunus(i: Islem, d: Denklem | null): string {
  return [
    tarih(i.tarih),
    kayitEtiketi(i),
    i.varlik ? `${i.varlik.kod} ${i.varlik.ad}` : null,
    d?.adet ? `${d.adet} ${d.birim}` : null,
    d?.fiyat ? `birim fiyat ${d.fiyat}` : null,
    d?.ek,
    i.tur === 'bedelsiz' ? null : `tutar ${tl(i.tutar)}`,
  ]
    .filter(Boolean)
    .join(', ')
}
</script>

<template>
  <div>
    <div v-if="aranabilir" class="py-3">
      <IconField>
        <InputIcon class="pi pi-search" />
        <InputText
          v-model="aranan"
          type="search"
          placeholder="Ara: varlık, not, hesap, tarih, tutar"
          aria-label="İşlem ara"
          class="w-full"
          data-test="portfoy-islem-ara"
        />
      </IconField>
      <p
        class="px-1 text-xs text-surface-500"
        :class="{ 'mt-2': aranan.trim() }"
        aria-live="polite"
        data-test="arama-sonucu"
      >
        <template v-if="aranan.trim()">{{
          bulunan.length ? `${bulunan.length} işlem bulundu` : 'Aramaya uyan işlem yok.'
        }}</template>
      </p>
    </div>
    <ul class="divide-y divide-surface-100">
      <li
        v-for="{ islem: i, denklem: d, gorunum: g } in satirlar"
        :key="i.id"
        class="flex items-center gap-2"
        :class="{ 'opacity-55': haric(i) }"
        :data-dahil="haric(i) ? 'hayir' : 'evet'"
      >
        <button
          type="button"
          class="flex min-h-14 min-w-0 flex-1 items-start gap-3 rounded-xl py-3 text-left transition-colors hover:bg-surface-50 active:bg-surface-50"
          :aria-label="`${okunus(i, d)}: özet`"
          data-test="islem-karti"
          @click="ozetAc(i, $event)"
        >
          <span v-if="i.varlik" class="relative mt-0.5 shrink-0">
            <VarlikLogosu :varlik="i.varlik" :boyut="40" />
            <span
              class="absolute -right-1 -bottom-1 flex size-5 items-center justify-center rounded-full border-2 border-surface-0"
              :class="g.rozet"
              data-test="tur-rozeti"
              aria-hidden="true"
            >
              <i :class="g.ikon" style="font-size: 0.5625rem" />
            </span>
          </span>
          <span class="min-w-0 flex-1">
            <span class="flex items-baseline gap-2">
              <VarlikAdi v-if="i.varlik" :kod="i.varlik.kod" :ad="i.varlik.ad" class="flex-1" />
              <!-- Bedelsizde para yok; oran denklemde -->
              <span
                v-if="i.tur !== 'bedelsiz'"
                class="ml-auto shrink-0 font-extrabold whitespace-nowrap text-surface-900 tabular-nums"
                data-test="islem-tutari"
                >{{ tl(i.tutar) }}</span
              >
            </span>
            <span
              v-if="d"
              class="mt-0.5 flex flex-wrap items-baseline gap-x-1.5 text-[1.0625rem] leading-normal font-extrabold tracking-tight tabular-nums"
              data-test="islem-denklemi"
            >
              <span v-if="d.adet" class="text-sky-700"
                >{{ d.adet }}
                <span class="text-[0.8125rem] font-semibold tracking-normal">{{
                  d.birim
                }}</span></span
              >
              <template v-if="d.fiyat">
                <span class="text-[0.9375rem] font-semibold text-surface-500">×</span>
                <span class="text-violet-700">{{ d.fiyat }}</span>
              </template>
              <span
                v-if="d.ek"
                class="text-[0.8125rem] font-semibold tracking-normal text-surface-500"
                >{{ d.ek }}</span
              >
            </span>
            <span
              class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-surface-500"
            >
              <span class="font-bold" :class="g.yazi">{{ kayitEtiketi(i) }}</span>
              <span data-test="islem-tarihi">{{ kisaTarih(i.tarih) }}</span>
              <span v-if="hesapGoster && i.hesap_ad">{{ i.hesap_ad }}</span>
              <IslemNo :no="i.no" />
              <span
                v-if="bagRozeti(i)"
                class="rounded-full bg-indigo-100 px-2 py-0.5 font-bold text-indigo-800"
                data-test="aktarim-rozeti"
                >{{ bagRozeti(i) }}</span
              >
              <span
                v-if="haric(i)"
                class="rounded-full bg-surface-200 px-2 py-0.5 font-bold text-surface-700"
                data-test="haric-etiketi"
                >Hariç</span
              >
            </span>
            <!-- Not özettedir; aramada neden bulunduğu görünsün diye burada da yazılır -->
            <span
              v-if="i.not && aranan.trim()"
              class="mt-0.5 block truncate text-xs text-surface-500"
              data-test="islem-notu"
              >{{ i.not }}</span
            >
          </span>
        </button>
        <div class="hidden shrink-0 sm:flex">
          <Button
            v-if="isaretlenir(i)"
            :icon="haric(i) ? 'pi pi-eye-slash' : 'pi pi-eye'"
            text
            rounded
            size="small"
            severity="secondary"
            :aria-label="haric(i) ? 'Genel toplama ekle' : 'Genel toplamdan çıkar'"
            data-test="islem-dahil"
            @click="dahilDegistir(i)"
          />
          <Button
            v-if="tasinabilir(i)"
            icon="pi pi-arrow-right-arrow-left"
            text
            rounded
            size="small"
            severity="secondary"
            aria-label="Başka hesaba taşı"
            title="Başka hesaba taşı"
            data-test="islem-tasi-dugmesi"
            @click="tasiAc(i)"
          />
          <Button
            v-if="!i.aktarim_kodu && i.bag_turu !== 'gun'"
            icon="pi pi-pencil"
            text
            rounded
            size="small"
            aria-label="Düzenle"
            @click="emit('duzenle', i)"
          />
          <Button
            v-if="i.bag_turu !== 'gun'"
            icon="pi pi-trash"
            text
            rounded
            size="small"
            severity="danger"
            aria-label="Sil"
            @click="sil(i, () => emit('silindi'))"
          />
        </div>
      </li>
    </ul>
    <IslemOzetiDialog
      v-model:visible="ozetAcik"
      :islem="ozetIslem"
      :kaynak="ozetKaynagi"
      @duzenle="emit('duzenle', $event)"
      @silindi="emit('silindi')"
      @tasi="tasiAc"
      @dahil="dahilDegistir"
    />
    <IslemTasiDialog v-model:visible="tasiAcik" :islem="tasiIslem" @tasindi="emit('silindi')" />
  </div>
</template>

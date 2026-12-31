<script setup lang="ts">
import { computed, ref } from 'vue'
import Button from 'primevue/button'
import IconField from 'primevue/iconfield'
import InputIcon from 'primevue/inputicon'
import InputText from 'primevue/inputtext'
import Tag from 'primevue/tag'
import { finansApi, kayitEtiketi, tasinabilir, type Islem } from '@/api/finans'
import { hataMesaji } from '@/api/http'
import IslemNo from '@/components/IslemNo.vue'
import IslemOzetiDialog from '@/components/IslemOzetiDialog.vue'
import IslemTasiDialog from '@/components/IslemTasiDialog.vue'
import VarlikAdi from '@/components/VarlikAdi.vue'
import VarlikLogosu from '@/components/hesap/VarlikLogosu.vue'
import { useIslemSil } from '@/composables/useIslemSil'
import { islemAra } from '@/utils/arama'
import { fiyat, miktar, tarih, tarihSaat, tl, yuzde } from '@/utils/bicim'
import { useToast } from 'primevue/usetoast'

/**
 * İşlem geçmişi: tarih, tür, varlık, miktar × fiyat, tutar.
 * Satıra dokununca işlem özeti açılır (`IslemOzetiDialog`: o gün → bugün farkı, not; düzenleme oradaki ✎ ile).
 * Masaüstünde tarih sütunu ve satır sonunda düzenle / sil düğmeleri de durur.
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
    .map((islem) => ({ tur: 'islem' as const, anahtar: `i${islem.id}`, tarih: islem.tarih, islem }))
    .sort((a, b) => b.tarih.localeCompare(a.tarih)),
)

const { sil } = useIslemSil()

/** Özet penceresi: dokunulan işlem */
const ozetIslem = ref<Islem | null>(null)
const ozetAcik = ref(false)
function ozetAc(i: Islem): void {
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

/** Alım-satım tarihinin etiketi (kaydın girildiği "İşlem" zamanından ayrı) */
const TARIH_ETIKETI = {
  alis: 'Alım',
  satis: 'Satım',
  mevcut: 'Elde olan',
  deger: 'Güncel tutar',
  temettu: 'Ödeme',
  bedelsiz: 'Bedelsiz',
} as const

/** Hesabı genel toplam dışındaysa işlemdeki işaret geçersizdir: soluk gösterilmez, düğmesi yoktur */
const isaretlenir = (i: Islem): boolean => i.hesap_dahil !== false
const haric = (i: Islem): boolean => i.dahil === false && isaretlenir(i)

/** İşlemi genel toplama / zekâta dahil eder ya da çıkarır (aktarım çiftinde eşi de değişir); sonra liste yenilenir */
async function dahilDegistir(i: Islem): Promise<void> {
  try {
    const r = await finansApi.islemDahil(i.id, i.dahil === false)
    toast.add({ severity: 'success', summary: r.message, life: 3000 })
    emit('silindi')
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Yapılamadı', detail: hataMesaji(e), life: 6000 })
  }
}

const TUR_RENGI = {
  alis: 'success',
  satis: 'danger',
  mevcut: 'secondary',
  deger: 'info',
  temettu: 'warn',
  bedelsiz: 'contrast',
} as const

/**
 * Eşleşik kaydın rozeti: aktarım çifti ya da temettünün hesaba eklenen nakdi. Hisse satırındaki temettü
 * zaten tür etiketiyle "Temettü" görünür, ikinci rozet yok.
 */
function bagRozeti(i: Islem): string | null {
  if (!i.aktarim_kodu || i.tur === 'temettu') return null

  return i.bag_turu === 'temettu' ? 'Temettü' : 'Aktarım'
}

/** Sağdaki tutar: bedelsizde oran, ötekilerde TL */
function tutarMetni(i: Islem): string {
  return i.tur === 'bedelsiz' ? yuzde(i.oran_yuzde) : tl(i.tutar)
}

/** Miktar × fiyat; nakitte yok (tutar yeterli), bireysel emeklilikte kâr yüzdesi, temettüde brüt / stopaj */
function ayrinti(i: Islem): string | null {
  const tur = i.varlik?.tur
  if (i.tur === 'temettu') {
    return i.stopaj ? `brüt ${tl(i.brut)} · stopaj ${tl(i.stopaj)}` : 'net temettü'
  }
  if (i.tur === 'bedelsiz') return 'bedelsiz sermaye artırımı · maliyet aynı'
  if (tur === 'nakit') return null
  if (tur === 'bes') return i.kar_yuzde != null ? `${yuzde(i.kar_yuzde)} kâr` : 'kâr yüzdesi yok'
  const birim = `${miktar(i.miktar)} ${i.varlik?.birim ?? ''}`.trim()

  return i.birim_fiyat !== null
    ? `${birim} × ${fiyat(i.birim_fiyat)}`
    : `${birim} · fiyat bilinmiyor`
}

/** Temettü: "500 pay · pay başına ₺9,44" (stopaj girilmediyse net); adet bilinmiyorsa yok */
function payMetni(i: Islem): string | null {
  if (i.tur !== 'temettu' || !i.lot) return null

  return `${miktar(i.lot)} pay · pay başına ${fiyat(i.hisse_basi)}${i.stopaj ? '' : ' net'}`
}

/** Satırın alt yazısı: (telefonda tarih) · ayrıntı · komisyon · hesap */
function ayrintiMetni(i: Islem, tarihli: boolean): string {
  return [
    tarihli ? tarih(i.tarih) : null,
    ayrinti(i),
    // Temettüde komisyon alanı stopajdır (ayrıntıda yazılı)
    i.komisyon > 0 && i.tur !== 'temettu' ? `komisyon ${tl(i.komisyon)}` : null,
    props.hesapGoster && i.hesap_ad ? i.hesap_ad : null,
  ]
    .filter(Boolean)
    .join(' · ')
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
        v-for="s in satirlar"
        :key="s.anahtar"
        :class="s.tur === 'islem' && haric(s.islem) ? 'opacity-55' : ''"
        :data-dahil="s.tur === 'islem' ? (haric(s.islem) ? 'hayir' : 'evet') : undefined"
      >
        <template v-if="s.tur === 'islem'">
          <!-- Telefon -->
          <div class="flex items-center sm:hidden">
            <button
              type="button"
              class="flex min-h-14 min-w-0 flex-1 items-center gap-3 py-3 text-left transition-colors active:bg-surface-50"
              :aria-label="`${tarih(s.islem.tarih)} ${kayitEtiketi(s.islem)} ${s.islem.varlik ? `${s.islem.varlik.kod} ${s.islem.varlik.ad}` : ''}: özet`"
              data-test="islem-karti"
              @click="ozetAc(s.islem)"
            >
              <VarlikLogosu v-if="s.islem.varlik" :varlik="s.islem.varlik" :boyut="36" />
              <span class="min-w-0 flex-1">
                <span class="flex items-center gap-2">
                  <Tag
                    :value="kayitEtiketi(s.islem)"
                    :severity="s.islem.bag_turu === 'gun' ? 'warn' : TUR_RENGI[s.islem.tur]"
                    class="shrink-0"
                  />
                  <Tag
                    v-if="haric(s.islem)"
                    value="Hariç"
                    severity="secondary"
                    class="shrink-0"
                    data-test="haric-etiketi"
                  />
                  <Tag
                    v-if="bagRozeti(s.islem)"
                    :value="bagRozeti(s.islem) ?? undefined"
                    severity="info"
                    class="shrink-0"
                    data-test="aktarim-rozeti"
                  />
                  <VarlikAdi
                    v-if="s.islem.varlik"
                    :kod="s.islem.varlik.kod"
                    :ad="s.islem.varlik.ad"
                  />
                </span>
                <span
                  v-if="payMetni(s.islem)"
                  class="mt-1 block text-xs font-medium text-surface-700 tabular-nums"
                  data-test="temettu-pay"
                  >{{ payMetni(s.islem) }}</span
                >
                <span class="mt-1 line-clamp-2 text-xs text-surface-500 tabular-nums">
                  {{ ayrintiMetni(s.islem, false) }}
                </span>
                <span v-if="s.islem.not" class="mt-0.5 block truncate text-xs text-surface-400">{{
                  s.islem.not
                }}</span>
                <span class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-surface-400">
                  <IslemNo :no="s.islem.no" />
                  <span
                    >{{ s.islem.bag_turu === 'gun' ? 'Verildi' : TARIH_ETIKETI[s.islem.tur] }}:
                    {{ tarih(s.islem.tarih) }}</span
                  >
                  <span v-if="s.islem.islem_zamani" data-test="islem-zamani"
                    >İşlem: {{ tarihSaat(s.islem.islem_zamani) }}</span
                  >
                </span>
              </span>
              <span class="flex shrink-0 items-center gap-1.5">
                <span class="font-semibold whitespace-nowrap text-surface-900 tabular-nums">
                  {{ tutarMetni(s.islem) }}
                </span>
                <i class="pi pi-angle-right text-sm text-surface-400" />
              </span>
            </button>
            <button
              v-if="isaretlenir(s.islem)"
              type="button"
              class="ml-1 flex w-9 shrink-0 flex-col items-center gap-0.5 rounded-xl py-1.5 text-surface-500 hover:bg-surface-100"
              :aria-label="haric(s.islem) ? 'Genel toplama ekle' : 'Genel toplamdan çıkar'"
              data-test="islem-dahil"
              @click="dahilDegistir(s.islem)"
            >
              <i :class="haric(s.islem) ? 'pi pi-eye-slash' : 'pi pi-eye text-primary-600'" />
            </button>
          </div>

          <!-- Masaüstü -->
          <div class="hidden items-center gap-3 py-3 sm:flex">
            <div class="w-20 shrink-0 text-xs text-surface-500 tabular-nums">
              {{ tarih(s.islem.tarih) }}
            </div>
            <VarlikLogosu v-if="s.islem.varlik" :varlik="s.islem.varlik" :boyut="36" />
            <button
              type="button"
              class="min-w-0 flex-1 rounded-xl text-left transition-colors hover:bg-surface-50"
              :aria-label="`${tarih(s.islem.tarih)} ${kayitEtiketi(s.islem)} ${s.islem.varlik?.kod ?? ''}: özet`"
              data-test="islem-satiri"
              @click="ozetAc(s.islem)"
            >
              <span class="flex items-center gap-2">
                <Tag
                  :value="kayitEtiketi(s.islem)"
                  :severity="s.islem.bag_turu === 'gun' ? 'warn' : TUR_RENGI[s.islem.tur]"
                  class="shrink-0"
                />
                <Tag
                  v-if="haric(s.islem)"
                  value="Hariç"
                  severity="secondary"
                  class="shrink-0"
                  data-test="haric-etiketi"
                />
                <Tag
                  v-if="bagRozeti(s.islem)"
                  :value="bagRozeti(s.islem) ?? undefined"
                  severity="info"
                  class="shrink-0"
                  data-test="aktarim-rozeti"
                />
                <VarlikAdi
                  v-if="s.islem.varlik"
                  :kod="s.islem.varlik.kod"
                  :ad="s.islem.varlik.ad"
                />
              </span>
              <span class="mt-0.5 block truncate text-xs text-surface-500">
                <span v-if="payMetni(s.islem)" class="font-medium text-surface-700"
                  >{{ payMetni(s.islem) }} ·
                </span>
                {{ ayrintiMetni(s.islem, false) }}
              </span>
              <span v-if="s.islem.not" class="mt-0.5 block truncate text-xs text-surface-400">
                {{ s.islem.not }}
              </span>
              <span class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-surface-400">
                <IslemNo :no="s.islem.no" />
                <span
                  >{{ s.islem.bag_turu === 'gun' ? 'Verildi' : TARIH_ETIKETI[s.islem.tur] }}:
                  {{ tarih(s.islem.tarih) }}</span
                >
                <span v-if="s.islem.islem_zamani" data-test="islem-zamani"
                  >İşlem: {{ tarihSaat(s.islem.islem_zamani) }}</span
                >
              </span>
            </button>
            <div class="shrink-0 text-right font-semibold text-surface-900 tabular-nums">
              {{ tutarMetni(s.islem) }}
            </div>
            <div class="flex shrink-0">
              <Button
                v-if="isaretlenir(s.islem)"
                :icon="haric(s.islem) ? 'pi pi-eye-slash' : 'pi pi-eye'"
                text
                rounded
                size="small"
                severity="secondary"
                :aria-label="haric(s.islem) ? 'Genel toplama ekle' : 'Genel toplamdan çıkar'"
                data-test="islem-dahil"
                @click="dahilDegistir(s.islem)"
              />
              <Button
                v-if="tasinabilir(s.islem)"
                icon="pi pi-arrow-right-arrow-left"
                text
                rounded
                size="small"
                severity="secondary"
                aria-label="Başka hesaba taşı"
                title="Başka hesaba taşı"
                data-test="islem-tasi-dugmesi"
                @click="tasiAc(s.islem)"
              />
              <Button
                v-if="!s.islem.aktarim_kodu && s.islem.bag_turu !== 'gun'"
                icon="pi pi-pencil"
                text
                rounded
                size="small"
                aria-label="Düzenle"
                @click="emit('duzenle', s.islem)"
              />
              <Button
                v-if="s.islem.bag_turu !== 'gun'"
                icon="pi pi-trash"
                text
                rounded
                size="small"
                severity="danger"
                aria-label="Sil"
                @click="sil(s.islem, () => emit('silindi'))"
              />
            </div>
          </div>
        </template>
      </li>
    </ul>
    <IslemOzetiDialog
      v-model:visible="ozetAcik"
      :islem="ozetIslem"
      @duzenle="emit('duzenle', $event)"
      @silindi="emit('silindi')"
      @tasi="tasiAc"
    />
    <IslemTasiDialog v-model:visible="tasiAcik" :islem="tasiIslem" @tasindi="emit('silindi')" />
  </div>
</template>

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
import IslemNo from '@/components/IslemNo.vue'
import OGunBugunKarti from '@/components/OGunBugunKarti.vue'
import OzetNotu from '@/components/OzetNotu.vue'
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
 * İşlem özeti kartı ("O gün → bugün", kullanıcı seçimi 2026-12-19, plan docs/planlar/islem-ozeti.md): işlem listesinde
 * satıra dokununca açılır. Alışta maliyet ile bugünkü değer, satışta eline geçen ile "bugün olsaydı" yan yana; fark yeşil
 * (kâr / iyi satış) ya da kırmızı (zarar / satıştan sonra yükseldi); satışta gerçekleşen K/Z; işlemin notu. Düzenleme
 * yalnız ✎ düğmesiyle (eşleşik aktarım / temettü kaydında Sil, nakit harcamasından gelen satışta hiçbiri).
 * Hesap sunucuda (`IslemOzeti`), burada yalnız gösterilir.
 */
const props = defineProps<{ islem: Islem | null }>()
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
  () => [gorunur.value, props.islem?.id] as const,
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

/** Karşılaştırılmayan kayıtta (nakit, BES, bedelsiz) tek satırlık bilgi */
const sadeBilgi = computed(() => {
  const i = islem.value
  if (!i) return ''
  if (i.bag_turu === 'gun')
    return `${miktarMetni.value} güne verildi${i.tutar ? ` · o günkü değeri ${tl(i.tutar)}` : ''}`
  if (i.tur === 'bedelsiz') return `Bedelsiz ${yuzde(i.oran_yuzde)} · maliyet aynı`

  return `Tutar ${tl(i.tutar)}`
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

/** Genel toplama dahil / hariç; hesabı toplam dışındaysa ayar hesaptadır, düğme yoktur */
const isaretlenir = computed(() => !!props.islem && props.islem.hesap_dahil !== false)
function dahilDegistir(): void {
  if (!props.islem) return
  gorunur.value = false
  emit('dahil', props.islem)
}

function silmeyiSor(): void {
  if (!props.islem) return
  sil(props.islem, () => {
    gorunur.value = false
    emit('silindi')
  })
}
</script>

<template>
  <UygulamaPenceresi v-model:visible="gorunur" :genislik="26">
    <template #header>
      <div v-if="islem" class="flex min-w-0 flex-1 items-center gap-3" data-test="ozet-baslik">
        <VarlikLogosu v-if="islem.varlik" :varlik="islem.varlik" :boyut="44" />
        <div class="min-w-0 flex-1">
          <p class="flex items-center gap-2 truncate text-lg font-extrabold text-surface-900">
            {{ islem.varlik?.kod }}
            <span
              class="rounded-full px-2 py-0.5 text-xs font-bold"
              :class="satis ? 'bg-amber-100 text-amber-800' : 'bg-teal-100 text-teal-800'"
              >{{ kayitEtiketi(islem) }}</span
            >
          </p>
          <p class="flex flex-wrap items-center gap-x-1.5 text-xs text-surface-500">
            <IslemNo :no="islem.no" />
            <span>· {{ tarih(islem.tarih) }}</span>
            <span v-if="islem.hesap_ad">· {{ islem.hesap_ad }}</span>
          </p>
        </div>
        <button
          v-if="duzenlenebilir"
          type="button"
          class="me-2 flex h-11 shrink-0 items-center gap-1.5 rounded-full border border-primary-200 bg-surface-0 px-3.5 text-sm font-bold text-primary-700 transition-colors hover:bg-primary-50"
          data-test="ozet-duzenle"
          @click="duzenle"
        >
          <i class="pi pi-pencil" aria-hidden="true" /> Düzenle
        </button>
        <button
          v-else-if="islem.aktarim_kodu"
          type="button"
          class="me-2 flex h-11 shrink-0 items-center gap-1.5 rounded-full border border-red-200 bg-surface-0 px-3.5 text-sm font-bold text-red-600 transition-colors hover:bg-red-50"
          data-test="ozet-sil"
          @click="silmeyiSor"
        >
          <i class="pi pi-trash" aria-hidden="true" /> Sil
        </button>
      </div>
    </template>

    <div class="flex flex-col gap-3" data-test="islem-ozeti">
      <p v-if="hata" class="text-sm text-red-600">{{ hata }}</p>
      <template v-else-if="!ozet">
        <Skeleton height="7rem" border-radius="1.25rem" />
        <Skeleton height="4rem" border-radius="1.25rem" />
      </template>

      <template v-else-if="ozet.karsilastirilir">
        <!-- O gün → bugün -->
        <OGunBugunKarti
          :karsilastirma="ozet"
          :satis="satis"
          :miktar-metni="miktarMetni"
          :o-gun-fiyat="islem?.birim_fiyat ?? null"
        />

        <!-- Satış: gerçekleşen K/Z -->
        <section
          v-if="satis && ozet.gerceklesen"
          class="kart flex items-center gap-3 p-4"
          data-test="ozet-gerceklesen"
        >
          <div class="min-w-0 flex-1">
            <p class="text-sm text-surface-500">
              {{ (ozet.gerceklesen.tutar ?? 0) < 0 ? 'Gerçekleşen zarar' : 'Gerçekleşen kâr' }}
            </p>
            <p
              class="text-2xl font-extrabold tabular-nums"
              :class="
                ozet.gerceklesen.tutar === null
                  ? 'text-surface-500'
                  : ozet.gerceklesen.tutar < 0
                    ? 'text-red-600'
                    : 'text-emerald-600'
              "
            >
              {{ ozet.gerceklesen.tutar === null ? '—' : isaretliTl(ozet.gerceklesen.tutar) }}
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
          <span
            v-if="ozet.gerceklesen.yuzde !== null"
            class="rounded-full px-3 py-1 text-sm font-extrabold tabular-nums"
            :class="
              ozet.gerceklesen.yuzde < 0
                ? 'bg-red-50 text-red-700'
                : 'bg-emerald-50 text-emerald-700'
            "
            >{{ yuzde(ozet.gerceklesen.yuzde) }}</span
          >
        </section>
      </template>

      <dl
        v-else-if="islem?.tur === 'temettu'"
        class="kart grid grid-cols-[1fr_auto] gap-y-1.5 p-4 text-sm"
        data-test="ozet-temettu"
      >
        <template v-for="s in temettuSatirlari" :key="s.ad">
          <dt class="text-surface-600">{{ s.ad }}</dt>
          <dd class="ps-3 text-right font-semibold text-surface-900 tabular-nums">{{ s.deger }}</dd>
        </template>
        <dt
          class="font-bold text-surface-900"
          :class="temettuSatirlari.length ? 'border-t border-surface-200 pt-2' : ''"
        >
          Yatan (net)
        </dt>
        <dd
          class="ps-3 text-right font-extrabold text-green-700 tabular-nums"
          :class="temettuSatirlari.length ? 'border-t border-surface-200 pt-2' : ''"
        >
          {{ tl(islem.tutar) }}
        </dd>
      </dl>

      <section v-else class="kart p-4 text-sm font-semibold text-surface-800" data-test="ozet-sade">
        {{ sadeBilgi }}
      </section>

      <!-- İşlem notu -->
      <OzetNotu v-if="islem" :not="islem.not" :duzenlenebilir="duzenlenebilir" />

      <Button
        v-if="islem && tasinabilir(islem)"
        label="Başka hesaba taşı"
        icon="pi pi-arrow-right-arrow-left"
        severity="secondary"
        outlined
        class="w-full"
        data-test="ozet-tasi"
        @click="tasi"
      />

      <Button
        v-if="isaretlenir"
        :label="islem?.dahil === false ? 'Genel toplama ekle' : 'Genel toplamdan çıkar'"
        :icon="islem?.dahil === false ? 'pi pi-eye' : 'pi pi-eye-slash'"
        severity="secondary"
        outlined
        class="w-full"
        data-test="ozet-dahil"
        @click="dahilDegistir"
      />

      <p v-if="ozet" class="text-xs text-surface-500">
        <!-- Satışta komisyon gerçekleşen K/Z kartında, temettüde stopaj satırında yazar -->
        <template v-if="(islem?.komisyon ?? 0) > 0 && !satis && islem?.tur !== 'temettu'"
          >Komisyon {{ tl(islem?.komisyon) }} ·
        </template>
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
    </div>
  </UygulamaPenceresi>
</template>

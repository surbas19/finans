<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import Skeleton from 'primevue/skeleton'
import { finansApi, islemEtiketi, type Islem, type IslemOzetiYaniti } from '@/api/finans'
import { hataMesaji } from '@/api/http'
import IslemNo from '@/components/IslemNo.vue'
import UygulamaPenceresi from '@/components/UygulamaPenceresi.vue'
import VarlikLogosu from '@/components/hesap/VarlikLogosu.vue'
import { useIslemSil } from '@/composables/useIslemSil'
import { fiyat, isaretliTl, miktar, neZaman, tarih, tarihSaat, tl, yuzde } from '@/utils/bicim'

/**
 * İşlem özeti kartı ("O gün → bugün", kullanıcı seçimi 2026-12-19, plan docs/planlar/islem-ozeti.md): işlem listesinde
 * satıra dokununca açılır. Alışta maliyet ile bugünkü değer, satışta eline geçen ile "bugün olsaydı" yan yana; fark yeşil
 * (kâr / iyi satış) ya da kırmızı (zarar / satıştan sonra yükseldi); satışta gerçekleşen K/Z; işlemin notu. Düzenleme
 * yalnız ✎ düğmesiyle (eşleşik aktarım / temettü kaydında Sil, nakit harcamasından gelen satışta hiçbiri).
 * Hesap sunucuda (`IslemOzeti`), burada yalnız gösterilir.
 */
const props = defineProps<{ islem: Islem | null }>()
const emit = defineEmits<{ duzenle: [islem: Islem]; silindi: [] }>()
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

/** Fark şeridinin tonu: alışta kâr yeşil / zarar kırmızı; satışta sonra yükseldiyse kırmızı, düştüyse yeşil */
const ton = computed<'iyi' | 'kotu' | 'notr'>(() => {
  const f = ozet.value?.fark
  if (f === null || f === undefined || Math.abs(f) < 0.05) return 'notr'
  const yukseldi = f > 0

  return satis.value ? (yukseldi ? 'kotu' : 'iyi') : yukseldi ? 'iyi' : 'kotu'
})
const TON_SINIFI = {
  iyi: 'bg-emerald-50 text-emerald-700',
  kotu: 'bg-red-50 text-red-700',
  notr: 'bg-surface-100 text-surface-600',
} as const

const farkMetni = computed(() => {
  const o = ozet.value
  if (!o || o.fark === null) {
    return o?.o_gun === null && o?.karsilastirilir
      ? 'Alış fiyatı bilinmiyor; fark hesaplanamaz.'
      : 'Güncel fiyat yok; fark hesaplanamaz.'
  }
  if (ton.value === 'notr') return 'Fiyat aynı; fark yok.'
  if (satis.value) {
    return ton.value === 'kotu'
      ? 'Satıştan sonra fiyat yükseldi; satmasaydınız bu kadar fazla olurdu'
      : 'Satıştan sonra fiyat düştü; satış bu kadar avantajlı oldu'
  }

  return ton.value === 'iyi' ? 'Bugünkü fiyatla kâr' : 'Bugünkü fiyatla zarar'
})

/**
 * Şeritte yazılan fark: alışta kâr / zarar (bugün − o gün); satışta satışın etkisi (o gün − bugün): fiyat sonra düştüyse
 * artı (iyi), yükseldiyse eksi (kaçan).
 */
const yon = computed(() => (satis.value ? -1 : 1))
const gosterilenFark = computed(() => (ozet.value?.fark ?? 0) * yon.value)
const gosterilenYuzde = computed(() =>
  ozet.value?.fark_yuzde == null ? null : ozet.value.fark_yuzde * yon.value,
)

/** "75 lot × ₺75,00" */
function carpim(birimFiyat: number | null): string {
  const i = islem.value
  if (!i || birimFiyat === null) return 'fiyat bilinmiyor'
  const birim = `${miktar(i.miktar)} ${i.varlik?.birim ?? ''}`.trim()

  return `${birim} × ${fiyat(birimFiyat)}`
}

/** Karşılaştırılmayan kayıtta (nakit, BES, temettü, bedelsiz) tek satırlık bilgi */
const sadeBilgi = computed(() => {
  const i = islem.value
  if (!i) return ''
  if (i.tur === 'bedelsiz') return `Bedelsiz ${yuzde(i.oran_yuzde)} · maliyet aynı`
  if (i.tur === 'temettu') {
    return i.stopaj
      ? `Net ${tl(i.tutar)} · brüt ${tl(i.brut)} · stopaj ${tl(i.stopaj)}`
      : `Net ${tl(i.tutar)}`
  }

  return `Tutar ${tl(i.tutar)}`
})

const duzenlenebilir = computed(
  () => !!islem.value && !islem.value.aktarim_kodu && islem.value.bag_turu !== 'harcama',
)

function duzenle(): void {
  if (!props.islem) return
  gorunur.value = false
  emit('duzenle', props.islem)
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
              >{{ islemEtiketi(islem.tur, islem.varlik?.tur) }}</span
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
        <section class="kart flex flex-col gap-3 p-3.5">
          <div class="grid grid-cols-[minmax(0,1fr)_1.5rem_minmax(0,1fr)] items-center gap-1.5">
            <div class="rounded-2xl bg-surface-100 p-3" data-test="ozet-o-gun">
              <p class="text-xs text-surface-500">{{ satis ? 'O gün (satış)' : 'O gün (alış)' }}</p>
              <p class="text-lg font-extrabold text-surface-900 tabular-nums">
                {{ tl(ozet.o_gun) }}
              </p>
              <p class="truncate text-xs text-surface-500 tabular-nums">
                {{ carpim(islem?.birim_fiyat ?? null) }}
              </p>
            </div>
            <i class="pi pi-arrow-right text-center text-surface-400" aria-hidden="true" />
            <div class="rounded-2xl bg-surface-100 p-3" data-test="ozet-bugun">
              <p class="text-xs text-surface-500">{{ satis ? 'Bugün olsaydı' : 'Bugün' }}</p>
              <p class="text-lg font-extrabold text-surface-900 tabular-nums">
                {{ tl(ozet.bugun) }}
              </p>
              <p class="truncate text-xs text-surface-500 tabular-nums">
                {{ carpim(ozet.guncel_fiyat) }}
              </p>
            </div>
          </div>
          <div
            class="flex items-center gap-2.5 rounded-2xl px-3.5 py-3"
            :class="TON_SINIFI[ton]"
            :data-ton="ton"
            data-test="ozet-fark"
          >
            <i
              v-if="ton !== 'notr'"
              :class="(ozet.fark ?? 0) > 0 ? 'pi pi-arrow-up' : 'pi pi-arrow-down'"
              aria-hidden="true"
            />
            <p class="min-w-0 flex-1 text-sm">{{ farkMetni }}</p>
            <p v-if="ozet.fark !== null && ton !== 'notr'" class="text-right tabular-nums">
              <span class="block text-lg leading-tight font-extrabold">{{
                isaretliTl(gosterilenFark)
              }}</span>
              <span v-if="gosterilenYuzde !== null" class="text-xs font-semibold">{{
                yuzde(gosterilenYuzde)
              }}</span>
            </p>
          </div>
        </section>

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

      <section v-else class="kart p-4 text-sm font-semibold text-surface-800" data-test="ozet-sade">
        {{ sadeBilgi }}
      </section>

      <!-- İşlem notu -->
      <section v-if="islem" class="rounded-2xl bg-surface-100 p-3.5" data-test="ozet-not">
        <p class="mb-0.5 flex items-center gap-1.5 text-xs font-semibold text-surface-500">
          <i class="pi pi-file-edit" aria-hidden="true" /> Not
        </p>
        <p v-if="islem.not" class="text-sm whitespace-pre-line text-surface-800">{{ islem.not }}</p>
        <p v-else class="text-sm text-surface-500">
          Not eklenmemiş.<template v-if="duzenlenebilir"> Düzenle'den ekleyebilirsiniz.</template>
        </p>
      </section>

      <p v-if="ozet" class="text-xs text-surface-500">
        <template v-if="ozet.fiyat_zamani">Fiyat {{ neZaman(ozet.fiyat_zamani) }}</template>
        <template v-if="ozet.fiyat_zamani && islem?.islem_zamani"> · </template>
        <template v-if="islem?.islem_zamani">kayıt {{ tarihSaat(islem.islem_zamani) }}</template>
        <template v-if="islem?.bag_turu === 'harcama'">
          · Bu satış bir nakit harcamasından geldi; Bütçe'den düzenlenir.</template
        >
      </p>
    </div>
  </UygulamaPenceresi>
</template>

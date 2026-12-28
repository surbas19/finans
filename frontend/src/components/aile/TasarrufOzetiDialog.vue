<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import Skeleton from 'primevue/skeleton'
import { aileApi, type Tasarruf, type TasarrufOzetiYaniti } from '@/api/aile'
import type { VarlikTuru } from '@/api/finans'
import { hataMesaji } from '@/api/http'
import IslemNo from '@/components/IslemNo.vue'
import OGunBugunKarti from '@/components/OGunBugunKarti.vue'
import OzetNotu from '@/components/OzetNotu.vue'
import UygulamaPenceresi from '@/components/UygulamaPenceresi.vue'
import VarlikLogosu from '@/components/hesap/VarlikLogosu.vue'
import { miktar, neZaman, tarih, tarihSaat, tl } from '@/utils/bicim'

/**
 * Tasarruf özeti kartı (işlem özetinin "O gün → bugün" dili; Bütçe Özet ve Tasarruf sekmesinde kaleme dokununca):
 * o gün ayrılan tutar ile bugünkü değeri, fark yeşil / kırmızı, gün adı ve not. Düzeltme yalnız ✎ Düzenle ile
 * (`TasarrufFormu`, içinde Sil). Hesap sunucuda (`TasarrufOzeti`).
 */
const props = defineProps<{ tasarruf: Tasarruf | null }>()
const emit = defineEmits<{ duzenle: [tasarruf: Tasarruf] }>()
const gorunur = defineModel<boolean>('visible', { default: false })

const ozet = ref<TasarrufOzetiYaniti | null>(null)
const hata = ref<string | null>(null)

watch(
  () => [gorunur.value, props.tasarruf?.id] as const,
  async ([acik, id]) => {
    if (!acik || !id) return
    ozet.value = null
    hata.value = null
    try {
      const yanit = await aileApi.tasarrufKalemOzeti(id)
      if (props.tasarruf?.id === id) ozet.value = yanit
    } catch (e) {
      hata.value = hataMesaji(e)
    }
  },
  { immediate: true },
)

/** Yüklenirken listedeki kayıt, gelince sunucunun güncel kaydı */
const kayit = computed<Tasarruf | null>(() => ozet.value?.tasarruf ?? props.tasarruf)

const miktarMetni = computed(() =>
  kayit.value?.miktar == null
    ? ''
    : `${miktar(kayit.value.miktar)} ${kayit.value.varlik_birim ?? ''}`.trim(),
)

function duzenle(): void {
  if (!props.tasarruf) return
  gorunur.value = false
  emit('duzenle', props.tasarruf)
}
</script>

<template>
  <UygulamaPenceresi v-model:visible="gorunur" :genislik="26">
    <template #header>
      <div v-if="kayit" class="flex min-w-0 flex-1 items-center gap-3" data-test="ozet-baslik">
        <VarlikLogosu
          v-if="kayit.varlik_kod && kayit.varlik_tur"
          :varlik="{ kod: kayit.varlik_kod, tur: kayit.varlik_tur as VarlikTuru }"
          :boyut="44"
        />
        <div class="min-w-0 flex-1">
          <p
            class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-lg font-extrabold text-surface-900"
          >
            <span class="max-w-full truncate">{{ kayit.varlik_ad ?? 'Tasarruf' }}</span>
            <span
              class="shrink-0 rounded-full bg-teal-100 px-2 py-0.5 text-xs font-bold text-teal-800"
              >{{ kayit.elden ? 'Güne verildi' : 'Tasarruf' }}</span
            >
          </p>
          <p class="flex flex-wrap items-center gap-x-1.5 text-xs text-surface-500">
            <IslemNo :no="kayit.no" />
            <IslemNo v-if="kayit.islem_no" :no="kayit.islem_no" />
            <span>· {{ tarih(kayit.tarih) }}</span>
            <span v-if="kayit.hesaba_eklendi">· {{ kayit.hesap_ad }}</span>
            <span v-else-if="kayit.elden" data-test="ozet-elden"
              >· {{ kayit.hesap_ad }} hesabından çıktı</span
            >
            <span v-else data-test="ozet-verildi">· verildi, hiçbir hesaba eklenmedi</span>
          </p>
        </div>
        <button
          type="button"
          class="me-2 flex h-11 shrink-0 items-center gap-1.5 rounded-full border border-primary-200 bg-surface-0 px-3.5 text-sm font-bold text-primary-700 transition-colors hover:bg-primary-50"
          data-test="ozet-duzenle"
          @click="duzenle"
        >
          <i class="pi pi-pencil" aria-hidden="true" /> Düzenle
        </button>
      </div>
    </template>

    <div class="flex flex-col gap-3" data-test="tasarruf-ozeti">
      <p v-if="hata" class="text-sm text-red-600">{{ hata }}</p>
      <template v-else-if="!ozet">
        <Skeleton height="7rem" border-radius="1.25rem" />
        <Skeleton height="4rem" border-radius="1.25rem" />
      </template>

      <OGunBugunKarti
        v-else-if="ozet.karsilastirilir"
        :karsilastirma="ozet"
        :miktar-metni="miktarMetni"
        :o-gun-fiyat="kayit?.birim_fiyat ?? null"
        o-gun-alt="ayrılan tutar"
      />

      <section v-else class="kart p-4 text-sm font-semibold text-surface-800" data-test="ozet-sade">
        <template v-if="kayit?.elden">
          {{ miktarMetni }} evdekinden verildi<template v-if="kayit.elden_deger !== null">
            · o günkü değeri {{ tl(kayit.elden_deger) }}</template
          >
          <span class="mt-1 block text-xs font-normal text-surface-500"
            >Bütçeden para çıkmadı; ayın tasarruf toplamına girmez.</span
          >
        </template>
        <template v-else>
          Tutar {{ tl(kayit?.tutar) }}
          <template v-if="miktarMetni && kayit?.varlik_tur !== 'nakit'">
            · {{ miktarMetni }}</template
          >
        </template>
      </section>

      <p
        v-if="kayit?.gun_ad"
        class="flex items-center gap-1.5 text-sm text-surface-700"
        data-test="ozet-gun"
      >
        <i class="pi pi-calendar text-surface-500" aria-hidden="true" /> {{ kayit.gun_ad }}
      </p>

      <OzetNotu v-if="kayit" :not="kayit.not" duzenlenebilir />

      <p v-if="ozet" class="text-xs text-surface-500">
        <template v-if="ozet.fiyat_zamani">Fiyat {{ neZaman(ozet.fiyat_zamani) }}</template>
        <template v-if="ozet.fiyat_zamani && kayit?.islem_zamani"> · </template>
        <template v-if="kayit?.islem_zamani">kayıt {{ tarihSaat(kayit.islem_zamani) }}</template>
      </p>
    </div>
  </UygulamaPenceresi>
</template>

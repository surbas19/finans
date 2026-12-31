<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import Button from 'primevue/button'
import Message from 'primevue/message'
import Select from 'primevue/select'
import FormAlani from '@/components/FormAlani.vue'
import IslemNo from '@/components/IslemNo.vue'
import UygulamaPenceresi from '@/components/UygulamaPenceresi.vue'
import VarlikLogosu from '@/components/hesap/VarlikLogosu.vue'
import { finansApi, kayitEtiketi, type HesapOzeti, type Islem } from '@/api/finans'
import { useFormGonder } from '@/composables/useFormGonder'
import { tarih, tl } from '@/utils/bicim'
import { hesapSecenekAdi } from '@/utils/hesapSecimi'

/**
 * Girilmiş işlemi olduğu gibi başka hesaba taşır (yanlış hesaba girilen kayıt). Bağlı kayıtlar birlikte gider; iki
 * hesapta da satış kuralı sunucuda denetlenir (`IslemTasima`). Varlığın kendisini taşımak için `PozisyonAktarDialog`.
 */
const props = defineProps<{ islem: Islem | null }>()
const gorunur = defineModel<boolean>('visible', { default: false })
const emit = defineEmits<{ tasindi: [] }>()

const { hatalar, gonderiliyor, gonder } = useFormGonder()
const hesaplar = ref<HesapOzeti[] | null>(null)
const hedefId = ref<number | null>(null)
const yuklemeHatasi = ref(false)

const hedefler = computed(() =>
  (hesaplar.value ?? [])
    .filter((h) => h.id !== props.islem?.hesap_id)
    .map((h) => ({ id: h.id, ad: hesapSecenekAdi(h) })),
)
const kaynakAdi = computed(
  () =>
    props.islem?.hesap_ad ?? hesaplar.value?.find((h) => h.id === props.islem?.hesap_id)?.ad ?? '',
)

/** Bu kayıt taşınınca başka ne değişir */
const aciklama = computed(() => {
  const i = props.islem
  if (!i) return ''
  if (i.bag_turu === 'temettu') return 'Temettü ile hesaba eklenen nakit birlikte taşınır.'
  if (i.aktarim_kodu) return 'Aktarımın gittiği hesap değişir; çıktığı hesap aynı kalır.'
  if (i.tur === 'deger') return 'Hesaptaki bütün bireysel emeklilik kayıtları birlikte taşınır.'
  if (i.bag_turu === 'harcama') return "Bütçe'deki harcamanın düşüldüğü hesap da değişir."
  if (i.bag_turu === 'gun') return "Bütçe → Tasarruf'taki kaydın hesabı da değişir."

  return 'Tarih, miktar, fiyat ve not aynen kalır; yalnız hesabı değişir.'
})

watch(gorunur, async (acik) => {
  if (!acik || !props.islem) return
  hatalar.value = {}
  hedefId.value = null
  yuklemeHatasi.value = false
  try {
    hesaplar.value = (await finansApi.hesaplar()).hesaplar
    if (hedefler.value.length === 1) hedefId.value = hedefler.value[0]!.id
  } catch {
    yuklemeHatasi.value = true
  }
})

async function tasi(): Promise<void> {
  const i = props.islem
  if (!i || hedefId.value === null) return
  const sonuc = await gonder(() => finansApi.islemTasi(i.id, hedefId.value!), 'İşlem taşındı')
  if (sonuc) {
    gorunur.value = false
    emit('tasindi')
  }
}
</script>

<template>
  <UygulamaPenceresi v-model:visible="gorunur" baslik="Başka hesaba taşı" :genislik="26">
    <form v-if="islem" class="flex flex-col gap-4" data-test="islem-tasi" @submit.prevent="tasi">
      <div class="flex items-center gap-3 rounded-2xl bg-surface-50 p-3 text-sm">
        <VarlikLogosu v-if="islem.varlik" :varlik="islem.varlik" :boyut="36" />
        <span class="min-w-0 flex-1">
          <span class="block truncate font-bold text-surface-900"
            >{{ islem.varlik?.kod }} · {{ kayitEtiketi(islem) }}</span
          >
          <span class="flex flex-wrap items-center gap-x-1.5 text-xs text-surface-500">
            <IslemNo :no="islem.no" />
            <span>· {{ tarih(islem.tarih) }}</span>
            <span v-if="kaynakAdi">· {{ kaynakAdi }}</span>
          </span>
        </span>
        <span
          v-if="islem.tutar !== null"
          class="shrink-0 font-semibold text-surface-900 tabular-nums"
          >{{ tl(islem.tutar) }}</span
        >
      </div>
      <Message v-if="yuklemeHatasi" severity="error">Hesaplar yüklenemedi.</Message>
      <Message v-else-if="hesaplar && hedefler.length === 0" severity="warn">
        Taşımak için başka bir hesap gerekir (Hesaplar → Hesap ekle).
      </Message>
      <FormAlani etiket="Hangi hesaba" for="tasi-hedef" :hata="hatalar.hedef_hesap_id" zorunlu>
        <Select
          id="tasi-hedef"
          v-model="hedefId"
          :options="hedefler"
          option-label="ad"
          option-value="id"
          placeholder="Seçin"
          data-test="tasi-hedef"
        />
      </FormAlani>
      <p class="text-xs text-surface-500" data-test="tasi-aciklama">{{ aciklama }}</p>
      <div class="flex justify-end gap-2">
        <Button label="Vazgeç" severity="secondary" text @click="gorunur = false" />
        <Button
          type="submit"
          label="Taşı"
          icon="pi pi-arrow-right-arrow-left"
          :loading="gonderiliyor"
          :disabled="hedefId === null"
          data-test="tasi-kaydet"
        />
      </div>
    </form>
  </UygulamaPenceresi>
</template>

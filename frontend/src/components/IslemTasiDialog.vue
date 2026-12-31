<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { AxiosError } from 'axios'
import Button from 'primevue/button'
import Message from 'primevue/message'
import Select from 'primevue/select'
import FormAlani from '@/components/FormAlani.vue'
import IslemNo from '@/components/IslemNo.vue'
import UygulamaPenceresi from '@/components/UygulamaPenceresi.vue'
import VarlikLogosu from '@/components/hesap/VarlikLogosu.vue'
import { finansApi, kayitEtiketi, type HesapOzeti, type Islem } from '@/api/finans'
import { useFormGonder } from '@/composables/useFormGonder'
import { miktar, tarih, tl } from '@/utils/bicim'
import { hesapSecenekAdi } from '@/utils/hesapSecimi'

/**
 * Girilmiş işlemi olduğu gibi başka hesaba taşır (yanlış hesaba girilen kayıt). Bağlı kayıtlar birlikte gider; iki
 * hesapta da satış kuralı sunucuda denetlenir (`IslemTasima`). Alışın bir kısmı sonradan çıktıysa (güne verme, satış…)
 * kayıt aynen taşınamaz; elde duran miktarı aktarma önerilir. Varlığın kendisini taşımak için `PozisyonAktarDialog`.
 */
const props = defineProps<{ islem: Islem | null }>()
const gorunur = defineModel<boolean>('visible', { default: false })
const emit = defineEmits<{ tasindi: [] }>()

const { hatalar, gonderiliyor, gonder } = useFormGonder()
const hesaplar = ref<HesapOzeti[] | null>(null)
const hedefId = ref<number | null>(null)
const yuklemeHatasi = ref(false)
/** Kayıt aynen taşınamıyor: elde duran, aktarılabilir miktar (0 = hiç kalmamış, null = böyle bir durum yok) */
const kalan = ref<number | null>(null)

const hedefler = computed(() =>
  (hesaplar.value ?? [])
    .filter((h) => h.id !== props.islem?.hesap_id)
    .map((h) => ({ id: h.id, ad: hesapSecenekAdi(h) })),
)
const kaynakAdi = computed(
  () =>
    props.islem?.hesap_ad ?? hesaplar.value?.find((h) => h.id === props.islem?.hesap_id)?.ad ?? '',
)

const hedefAdi = computed(() => hesaplar.value?.find((h) => h.id === hedefId.value)?.ad ?? '')
const kalanMetni = computed(() =>
  kalan.value ? `${miktar(kalan.value)} ${props.islem?.varlik?.birim ?? ''}`.trim() : '',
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
  kalan.value = null
  yuklemeHatasi.value = false
  try {
    hesaplar.value = (await finansApi.hesaplar()).hesaplar
    if (hedefler.value.length === 1) hedefId.value = hedefler.value[0]!.id
  } catch {
    yuklemeHatasi.value = true
  }
})

// Başka hesap seçilince önceki reddin mesajı ve önerisi kalkar
watch(hedefId, () => {
  hatalar.value = {}
  kalan.value = null
})

async function tasi(): Promise<void> {
  const i = props.islem
  if (!i || hedefId.value === null) return
  const kalani = !!kalan.value
  const sonuc = await gonder(
    () =>
      finansApi.islemTasi(i.id, hedefId.value!, kalani).catch((e: unknown) => {
        const veri = e instanceof AxiosError ? (e.response?.data as { kalan?: number | null }) : {}
        kalan.value = veri && 'kalan' in veri ? (veri.kalan ?? 0) : null
        throw e
      }),
    kalani ? `${kalanMetni.value} aktarıldı` : 'İşlem taşındı',
  )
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
      <FormAlani
        etiket="Hangi hesaba"
        for="tasi-hedef"
        :hata="hatalar.hedef_hesap_id ?? hatalar.miktar"
        zorunlu
      >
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
      <Message v-if="kalan" severity="info" data-test="tasi-kalan">
        Hesapta duran <b>{{ kalanMetni }}</b> bugünün tarihiyle “{{ hedefAdi }}” hesabına
        aktarılabilir; maliyeti birlikte gider, buradaki kayıtlar durur.
      </Message>
      <Message v-else-if="kalan === 0" severity="warn" data-test="tasi-kalan-yok">
        Bu varlıktan “{{ kaynakAdi }}” hesabında kalan yok; aktarılacak miktar bulunmuyor.
      </Message>
      <p v-else class="text-xs text-surface-500" data-test="tasi-aciklama">{{ aciklama }}</p>
      <div class="flex justify-end gap-2">
        <Button label="Vazgeç" severity="secondary" text @click="gorunur = false" />
        <Button
          type="submit"
          :label="kalan ? `${kalanMetni} aktar` : 'Taşı'"
          icon="pi pi-arrow-right-arrow-left"
          :loading="gonderiliyor"
          :disabled="hedefId === null || kalan === 0"
          data-test="tasi-kaydet"
        />
      </div>
    </form>
  </UygulamaPenceresi>
</template>

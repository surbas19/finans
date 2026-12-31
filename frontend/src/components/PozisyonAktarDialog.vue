<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import Button from 'primevue/button'
import DatePicker from 'primevue/datepicker'
import InputNumber from 'primevue/inputnumber'
import Message from 'primevue/message'
import Select from 'primevue/select'
import Textarea from 'primevue/textarea'
import FormAlani from '@/components/FormAlani.vue'
import UygulamaPenceresi from '@/components/UygulamaPenceresi.vue'
import VarlikAdi from '@/components/VarlikAdi.vue'
import { finansApi, type HesapOzeti, type Pozisyon } from '@/api/finans'
import { useFormGonder } from '@/composables/useFormGonder'
import { miktar as miktarMetni, tarihMetni } from '@/utils/bicim'
import { hesapSecenekAdi } from '@/utils/hesapSecimi'

/**
 * Yatırımı başka hesaba aktarır (kısmen ya da tamamen). Kaynakta satış, hedefte alış yazılır; maliyet taşınır,
 * toplam değer ile kâr / zarar değişmez. Bireysel emeklilik bölünmez: tamamı, kayıtlarıyla birlikte taşınır. Hesaplar arası
 * toplanmış satırda (`hesap_id` boş) kaynak hesap `kaynaklar`dan seçilir.
 */
const props = defineProps<{ pozisyon: Pozisyon | null; kaynaklar?: Pozisyon[] }>()
const gorunur = defineModel<boolean>('visible', { default: false })
const emit = defineEmits<{ aktarildi: [] }>()

const { hatalar, gonderiliyor, gonder } = useFormGonder()
const hesaplar = ref<HesapOzeti[]>([])
const hedefId = ref<number | null>(null)
const miktar = ref<number | null>(null)
const tarihSecimi = ref<Date>(new Date())
const not = ref<string | null>(null)

/** Aktarılan satır: hesaba bağlı satırın kendisi, toplanmış satırda seçilen kaynak hesaptaki */
const kaynakId = ref<number | null>(null)
const kaynak = computed<Pozisyon | null>(() =>
  props.pozisyon && props.pozisyon.hesap_id === null
    ? (props.kaynaklar?.find((k) => k.hesap_id === kaynakId.value) ?? null)
    : props.pozisyon,
)
const hesapAdi = (id: number | null) => hesaplar.value.find((h) => h.id === id)?.ad ?? ''
const kaynakSecenekleri = computed(() =>
  props.pozisyon?.hesap_id === null && (props.kaynaklar?.length ?? 0) > 1
    ? props.kaynaklar!.map((k) => ({
        id: k.hesap_id,
        ad: `${hesapAdi(k.hesap_id)} · ${miktarMetni(k.miktar)} ${k.varlik.birim}`,
      }))
    : [],
)
const hedefler = computed(() =>
  hesaplar.value
    .filter((h) => h.id !== kaynak.value?.hesap_id)
    .map((h) => ({ id: h.id, ad: hesapSecenekAdi(h) })),
)
const bes = computed(() => props.pozisyon?.varlik.tur === 'bes')
/** Bireysel emeklilikte miktar / tarih alanı yok: sunucunun o alanlara yazdığı hata burada görünür */
const hedefHatasi = computed(
  () =>
    hatalar.value.hedef_hesap_id ??
    (bes.value ? (hatalar.value.miktar ?? hatalar.value.tarih) : undefined),
)

/** Tek hedef varsa sorulmadan seçilir */
function tekHedefiSec(): void {
  if (hedefler.value.length === 1) hedefId.value = hedefler.value[0]!.id
}

/** Kaynak değişince miktar o hesaptakinin tamamı olur; hedef aynı hesapsa boşalır */
watch(kaynak, (k) => {
  if (!k) return
  miktar.value = k.miktar
  if (hedefId.value === k.hesap_id) hedefId.value = null
  tekHedefiSec()
})

watch(gorunur, async (acik) => {
  if (!acik || !props.pozisyon) return
  hatalar.value = {}
  hedefId.value = null
  kaynakId.value = props.kaynaklar?.[0]?.hesap_id ?? null
  miktar.value = kaynak.value?.miktar ?? null
  tarihSecimi.value = new Date()
  not.value = null
  hesaplar.value = (await finansApi.hesaplar()).hesaplar
  tekHedefiSec()
})

async function kaydet(): Promise<void> {
  const p = kaynak.value
  if (!p || p.hesap_id === null || hedefId.value === null || miktar.value === null) return
  const sonuc = await gonder(
    () =>
      finansApi.pozisyonAktar(p.hesap_id!, p.varlik.id, {
        hedef_hesap_id: hedefId.value!,
        miktar: bes.value ? p.miktar : miktar.value!,
        tarih: tarihMetni(tarihSecimi.value),
        not: not.value,
      }),
    'Aktarıldı',
  )
  if (sonuc) {
    gorunur.value = false
    emit('aktarildi')
  }
}
</script>

<template>
  <UygulamaPenceresi v-model:visible="gorunur" baslik="Başka hesaba aktar" :genislik="30">
    <form v-if="pozisyon" class="flex flex-col gap-4" @submit.prevent="kaydet">
      <p class="rounded-2xl bg-surface-50 p-3 text-sm">
        <VarlikAdi :kod="pozisyon.varlik.kod" :ad="pozisyon.varlik.ad" />
        <span class="block text-xs text-surface-500">
          <template v-if="kaynak"
            >{{ hesapAdi(kaynak.hesap_id) }} · {{ miktarMetni(kaynak.miktar) }}
            {{ pozisyon.varlik.birim }}</template
          >
        </span>
      </p>
      <FormAlani v-if="kaynakSecenekleri.length" etiket="Hangi hesaptan" for="akt-kaynak" zorunlu>
        <Select
          id="akt-kaynak"
          v-model="kaynakId"
          :options="kaynakSecenekleri"
          option-label="ad"
          option-value="id"
          data-test="aktar-kaynak"
        />
      </FormAlani>
      <Message v-if="hesaplar.length > 0 && hedefler.length === 0" severity="warn">
        Aktarmak için başka bir hesap gerekir (Hesaplar → Hesap ekle).
      </Message>
      <FormAlani etiket="Hangi hesaba" for="akt-hedef" :hata="hedefHatasi" zorunlu>
        <Select
          id="akt-hedef"
          v-model="hedefId"
          :options="hedefler"
          option-label="ad"
          option-value="id"
          placeholder="Seçin"
          data-test="aktar-hedef"
        />
      </FormAlani>
      <div v-if="!bes" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FormAlani
          :etiket="`Miktar (${pozisyon.varlik.birim})`"
          for="akt-miktar"
          :hata="hatalar.miktar"
          zorunlu
        >
          <InputNumber
            v-model="miktar"
            input-id="akt-miktar"
            locale="tr-TR"
            :min-fraction-digits="0"
            :max-fraction-digits="8"
            :min="0"
            :max="kaynak?.miktar"
            inputmode="decimal"
            fluid
          />
        </FormAlani>
        <FormAlani etiket="Tarih" for="akt-tarih" :hata="hatalar.tarih" zorunlu>
          <DatePicker
            v-model="tarihSecimi"
            input-id="akt-tarih"
            date-format="dd.mm.yy"
            :max-date="new Date()"
            show-icon
            icon-display="input"
          />
        </FormAlani>
      </div>
      <FormAlani v-if="!bes" etiket="Not" for="akt-not" :hata="hatalar.not">
        <Textarea id="akt-not" v-model="not" rows="2" maxlength="200" auto-resize />
      </FormAlani>
      <p v-if="bes" class="text-xs text-surface-500" data-test="aktar-bes">
        Bireysel emeklilik bölünmez: hesaptaki bütün tutar kayıtları birlikte taşınır, toplam değer
        ve kâr / zarar değişmez.
      </p>
      <p v-else class="text-xs text-surface-500">
        Kaynakta satış, hedefte alış yazılır; maliyet taşınır, toplam değer ve kâr / zarar değişmez.
      </p>
      <div class="flex justify-end gap-2">
        <Button label="Vazgeç" severity="secondary" text @click="gorunur = false" />
        <Button
          type="submit"
          label="Aktar"
          icon="pi pi-arrow-right-arrow-left"
          :loading="gonderiliyor"
          :disabled="hedefId === null || miktar === null"
          data-test="aktar-kaydet"
        />
      </div>
    </form>
  </UygulamaPenceresi>
</template>

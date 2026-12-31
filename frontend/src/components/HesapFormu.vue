<script setup lang="ts">
import { ref, watch } from 'vue'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import Select from 'primevue/select'
import Textarea from 'primevue/textarea'
import ToggleSwitch from 'primevue/toggleswitch'
import UygulamaPenceresi from '@/components/UygulamaPenceresi.vue'
import FormAlani from '@/components/FormAlani.vue'
import RenkSecici from '@/components/aile/RenkSecici.vue'
import {
  finansApi,
  HESAP_TURLERI,
  type HesapGirdisi,
  type HesapOzeti,
  type HesapTuru,
} from '@/api/finans'
import { useFormGonder } from '@/composables/useFormGonder'

/**
 * Hesap / konum ekleme ve düzenleme ("Yatırım hesabım", "Eşimin hesabı", "Banka kasası"…). Hesap numarası istenmez.
 */
const props = defineProps<{ hesap?: HesapOzeti | null }>()
const gorunur = defineModel<boolean>('visible', { default: false })
const emit = defineEmits<{ kaydedildi: [] }>()

const turler = (Object.keys(HESAP_TURLERI) as HesapTuru[]).map((t) => ({
  deger: t,
  etiket: HESAP_TURLERI[t].etiket,
}))
const form = ref<HesapGirdisi>({
  ad: '',
  tur: 'araci_kurum',
  renk: 'teal',
  not: null,
  toplama_dahil: true,
  zekata_dahil: true,
})
const { hatalar, gonderiliyor, gonder } = useFormGonder()

watch(gorunur, (acik) => {
  if (!acik) return
  hatalar.value = {}
  form.value = props.hesap
    ? {
        ad: props.hesap.ad,
        tur: props.hesap.tur,
        renk: props.hesap.renk,
        not: props.hesap.not,
        toplama_dahil: props.hesap.toplama_dahil ?? true,
        zekata_dahil: props.hesap.zekata_dahil ?? true,
        zekat_notu: props.hesap.zekat_notu ?? null,
      }
    : {
        ad: '',
        tur: 'araci_kurum',
        renk: 'teal',
        not: null,
        toplama_dahil: true,
        zekata_dahil: true,
      }
})

async function kaydet(): Promise<void> {
  const sonuc = await gonder(
    () =>
      props.hesap
        ? finansApi.hesapGuncelle(props.hesap.id, form.value)
        : finansApi.hesapEkle(form.value),
    props.hesap ? 'Hesap güncellendi' : 'Hesap eklendi',
  )
  if (sonuc) {
    gorunur.value = false
    emit('kaydedildi')
  }
}
</script>

<template>
  <UygulamaPenceresi
    v-model:visible="gorunur"
    :baslik="hesap ? 'Hesabı düzenle' : 'Hesap ekle'"
    :genislik="30"
  >
    <form class="flex flex-col gap-4" @submit.prevent="kaydet">
      <FormAlani
        etiket="Hesap adı"
        for="hesap-ad"
        :hata="hatalar.ad"
        ipucu="Ör. Yatırım hesabım, Eşimin hesabı, Banka kasası"
        zorunlu
      >
        <InputText id="hesap-ad" v-model="form.ad" maxlength="60" autofocus />
      </FormAlani>
      <FormAlani etiket="Türü" for="hesap-tur" :hata="hatalar.tur" zorunlu>
        <Select
          id="hesap-tur"
          v-model="form.tur"
          :options="turler"
          option-label="etiket"
          option-value="deger"
        />
      </FormAlani>
      <FormAlani etiket="Renk" :hata="hatalar.renk">
        <RenkSecici v-model="form.renk" />
      </FormAlani>
      <FormAlani
        etiket="Not"
        for="hesap-not"
        :hata="hatalar.not"
        ipucu="Hesap / kart numarası yazmayın."
      >
        <Textarea id="hesap-not" v-model="form.not" rows="2" maxlength="500" auto-resize />
      </FormAlani>
      <FormAlani
        etiket="Genel toplam"
        for="hesap-toplam"
        :hata="hatalar.toplama_dahil"
        ipucu="Size ait olmayan hesabı (ör. okul adına) kapatın: kendi sayfasında tam görünür, toplam varlığa, grafiklere ve zekâta girmez, Bütçe formlarında önerilmez."
      >
        <label class="flex items-center gap-3 text-sm">
          <ToggleSwitch
            v-model="form.toplama_dahil"
            input-id="hesap-toplam"
            data-test="hesap-toplama-dahil"
          />
          Genel toplama dahil et
        </label>
      </FormAlani>
      <FormAlani
        v-if="form.toplama_dahil"
        etiket="Zekât"
        for="hesap-zekat"
        :hata="hatalar.zekat_notu"
        ipucu="Zekâta tabi olmayan hesabı (ör. emanet) kapatın."
      >
        <label class="flex items-center gap-3 text-sm">
          <ToggleSwitch v-model="form.zekata_dahil" input-id="hesap-zekat" />
          Zekât hesabına dahil et
        </label>
      </FormAlani>
      <div class="flex justify-end gap-2">
        <Button label="Vazgeç" severity="secondary" text @click="gorunur = false" />
        <Button type="submit" label="Kaydet" icon="pi pi-check" :loading="gonderiliyor" />
      </div>
    </form>
  </UygulamaPenceresi>
</template>

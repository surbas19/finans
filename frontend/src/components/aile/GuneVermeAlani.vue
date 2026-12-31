<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import InputNumber from 'primevue/inputnumber'
import Message from 'primevue/message'
import Select from 'primevue/select'
import Skeleton from 'primevue/skeleton'
import FormAlani from '@/components/FormAlani.vue'
import VarlikAdi from '@/components/VarlikAdi.vue'
import type { Tasarruf, TasarrufGunu } from '@/api/aile'
import { finansApi, sabitFiyatli } from '@/api/finans'
import { miktar as miktarMetni, tl } from '@/utils/bicim'

/**
 * Altın / döviz gününe hesaptakinden (evdeki altından) verme alanları: hangi hesaptaki hangi varlık, ne kadar. Yalnız
 * günün türündeki varlıklar listelenir (gram günü çeyrekle de verilebilir). Miktar hesaptan çıkar, bütçeden para çıkmaz.
 */
const props = defineProps<{
  gun?: TasarrufGunu | null
  /** Düzeltilen kayıt: kendi çıkardığı miktar elde sayılır, kendi yazdığı alış sayılmaz */
  kayit?: Tasarruf | null
  hatalar: Record<string, string>
}>()
const hesapId = defineModel<number | null>('hesapId', { required: true })
const varlikId = defineModel<number | null>('varlikId', { required: true })
const miktar = defineModel<number | null>('miktar', { required: true })
/** Kaydedilebilir mi (kaynak seçili, miktar elde olanı aşmıyor) */
const uygun = defineModel<boolean>('uygun', { default: false })

interface Kaynak {
  anahtar: string
  hesap_id: number
  hesap_ad: string
  varlik_id: number
  kod: string
  ad: string
  birim: string
  eldeki: number
  fiyat: number | null
  etiket: string
}

const kaynaklar = ref<Kaynak[]>([])
const yukleniyor = ref(true)
const yuklemeHatasi = ref(false)
const gunVarligi = computed(() => props.gun?.varlik_id ?? props.kayit?.varlik_id ?? null)
const anahtar = (hesap: number | null, varlik: number | null): string => `${hesap}:${varlik}`

async function yukle(): Promise<void> {
  yukleniyor.value = true
  yuklemeHatasi.value = false
  try {
    const ozet = await finansApi.ozet(null)
    const adlar = new Map(ozet.hesaplar.map((h) => [h.id, h.ad]))
    const tur = props.gun?.varlik_tur ?? props.kayit?.varlik_tur
    const k = props.kayit
    const liste: Kaynak[] = ozet.pozisyonlar
      // Genel toplama dahil olmayan hesaptan (ör. okul adına) verilmez; kayıt zaten oradansa durur
      .filter((p) => p.hesap_dahil !== false || p.hesap_id === k?.hesap_id)
      .filter((p) => p.hesap_id !== null && p.varlik.tur === tur && !sabitFiyatli(p.varlik.tur))
      .map((p) => ({
        anahtar: anahtar(p.hesap_id, p.varlik.id),
        hesap_id: p.hesap_id!,
        hesap_ad: adlar.get(p.hesap_id!) ?? '',
        varlik_id: p.varlik.id,
        kod: p.varlik.kod,
        ad: p.varlik.ad,
        birim: p.varlik.birim,
        eldeki: p.miktar,
        fiyat: p.fiyat_tl,
        etiket: `${p.varlik.ad} · ${adlar.get(p.hesap_id!) ?? ''}`,
      }))
    if (k?.hesap_id && k.varlik_id && k.miktar) {
      const kendi = liste.find((x) => x.anahtar === anahtar(k.hesap_id, k.varlik_id))
      if (kendi) kendi.eldeki += k.elden ? k.miktar : k.hesaba_eklendi ? -k.miktar : 0
      else if (k.elden)
        // Hepsi verilmiş: hesapta satır kalmadı ama bu kayıt düzeltilirken miktar geri sayılır
        liste.push({
          anahtar: anahtar(k.hesap_id, k.varlik_id),
          hesap_id: k.hesap_id,
          hesap_ad: k.hesap_ad ?? '',
          varlik_id: k.varlik_id,
          kod: k.varlik_kod ?? '',
          ad: k.varlik_ad ?? '',
          birim: k.varlik_birim ?? '',
          eldeki: k.miktar,
          fiyat: null,
          etiket: `${k.varlik_ad} · ${k.hesap_ad ?? ''}`,
        })
    }
    kaynaklar.value = liste
      .filter((x) => x.eldeki > 0)
      .sort(
        (a, b) =>
          Number(b.varlik_id === gunVarligi.value) - Number(a.varlik_id === gunVarligi.value) ||
          Number(b.hesap_id === props.gun?.hesap_id) - Number(a.hesap_id === props.gun?.hesap_id) ||
          b.eldeki - a.eldeki,
      )
    ilkSecim()
  } catch {
    yuklemeHatasi.value = true
  } finally {
    yukleniyor.value = false
  }
}
onMounted(yukle)

/** Önce kaydın kendi yeri; yoksa günün varlığından yeteni olan hesap; başka tür varsa kullanıcı seçer */
function ilkSecim(): void {
  const k = props.kayit
  const ayni = kaynaklar.value.filter((x) => x.varlik_id === gunVarligi.value)
  const s =
    (k?.elden && ayni.find((x) => x.hesap_id === k.hesap_id)) ||
    ayni.find((x) => x.eldeki >= (miktar.value ?? 0)) ||
    ayni[0] ||
    (kaynaklar.value.length === 1 ? kaynaklar.value[0] : undefined)
  sec(s ?? null)
}

function sec(k: Kaynak | null): void {
  // Günün miktarı yalnız aynı varlık için geçerlidir (5 gram günü, çeyrekte 5 adet değildir)
  if (k && k.varlik_id !== varlikId.value)
    miktar.value = k.varlik_id === props.gun?.varlik_id ? Number(props.gun.miktar) : null
  hesapId.value = k?.hesap_id ?? null
  varlikId.value = k?.varlik_id ?? gunVarligi.value
}

const secili = computed<Kaynak | null>(
  () => kaynaklar.value.find((k) => k.anahtar === anahtar(hesapId.value, varlikId.value)) ?? null,
)
const secim = computed<string | null>({
  get: () => secili.value?.anahtar ?? null,
  set: (a) => sec(kaynaklar.value.find((k) => k.anahtar === a) ?? null),
})
const adet = (m: number, k: Kaynak): string => `${miktarMetni(m)} ${k.birim}`.trim()
const fazla = computed(
  () => !!secili.value && (miktar.value ?? 0) > secili.value.eldeki + 0.000000001,
)
watch(
  () => !!secili.value && !!miktar.value && miktar.value > 0 && !fazla.value,
  (v) => (uygun.value = v),
  { immediate: true },
)
</script>

<template>
  <Skeleton v-if="yukleniyor" height="7rem" border-radius="1.25rem" />
  <Message v-else-if="yuklemeHatasi" severity="error">
    Hesaplar yüklenemedi.
    <button type="button" class="font-semibold underline" @click="yukle">Tekrar dene</button>
  </Message>
  <Message v-else-if="!kaynaklar.length" severity="warn" data-test="evden-yok">
    Hesaplarınızda verilebilecek {{ (gun ?? kayit)?.varlik_tur === 'doviz' ? 'döviz' : 'altın' }}
    yok. Evdekini görmek için önce Portföy → Hesaplar'da "elde olan" olarak ekleyin.
  </Message>
  <div v-else class="flex flex-col gap-4">
    <FormAlani
      etiket="Hangisinden"
      for="evden-kaynak"
      :hata="hatalar.hesap_id ?? hatalar.varlik_id"
      zorunlu
    >
      <Select
        id="evden-kaynak"
        v-model="secim"
        :options="kaynaklar"
        option-label="etiket"
        option-value="anahtar"
        placeholder="Seçin"
        data-test="evden-kaynak"
      >
        <template #value="{ placeholder }">
          <span v-if="secili">{{ secili.hesap_ad }} · {{ secili.ad }}</span>
          <span v-else>{{ placeholder }}</span>
        </template>
        <template #option="{ option }">
          <span class="flex w-full items-center justify-between gap-3">
            <span class="min-w-0">
              <VarlikAdi :kod="option.kod" :ad="option.ad" />
              <span class="block text-xs text-surface-500">{{ option.hesap_ad }}</span>
            </span>
            <span class="shrink-0 text-sm font-semibold tabular-nums">{{
              adet(option.eldeki, option)
            }}</span>
          </span>
        </template>
      </Select>
    </FormAlani>
    <FormAlani
      :etiket="`Miktar${secili ? ` (${secili.birim})` : ''}`"
      for="evden-miktar"
      :hata="hatalar.miktar"
      zorunlu
    >
      <InputNumber
        v-model="miktar"
        input-id="evden-miktar"
        locale="tr-TR"
        :min-fraction-digits="0"
        :max-fraction-digits="8"
        :min="0"
        inputmode="decimal"
      />
    </FormAlani>
    <p
      v-if="secili && fazla"
      class="rounded-2xl bg-amber-50 p-3 text-sm text-amber-900"
      data-test="evden-yetmiyor"
    >
      {{ secili.hesap_ad }} hesabında {{ adet(secili.eldeki, secili) }} var; daha fazlası verilemez.
    </p>
    <p
      v-else-if="secili && miktar"
      class="rounded-2xl bg-emerald-50 p-3 text-sm text-emerald-900"
      data-test="evden-bilgi"
    >
      <strong>{{ secili.hesap_ad }}</strong> hesabından
      <strong>{{ adet(miktar, secili) }}</strong> çıkar,
      {{ adet(secili.eldeki - miktar, secili) }} kalır<template v-if="secili.fiyat">
        (bugünkü değeri {{ tl(miktar * secili.fiyat) }})</template
      >. Bütçeden para çıkmaz, bu ayın günü yapılmış sayılır.
    </p>
  </div>
</template>

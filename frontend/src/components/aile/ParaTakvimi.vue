<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue'
import { useToast } from 'primevue/usetoast'
import AySaati from '@/components/aile/AySaati.vue'
import BorcOdemeDialog from '@/components/aile/BorcOdemeDialog.vue'
import ParaOlayKarti from '@/components/aile/ParaOlayKarti.vue'
import ParaOlayListesi from '@/components/aile/ParaOlayListesi.vue'
import TemettuYattiDialog from '@/components/TemettuYattiDialog.vue'
import {
  aileApi,
  type AyGunu,
  type AylikOzet,
  type BeklenenGelir,
  type BeklenenGider,
  type Borc,
  type ParaOlayi,
  type ParaTakvimi,
} from '@/api/aile'
import type { TemettuPlani } from '@/api/finans'
import { hataMesaji } from '@/api/http'
import { useGeriAl } from '@/composables/useGeriAl'
import { bugun, tl } from '@/utils/bicim'
import { faturaGirdisi } from '@/utils/fatura'

/**
 * Ana sayfanın üst bölümü: Ay saati, seçili günün olay kartları ve "Önümüzdeki 10 gün" (başka ayda "Ayın günleri").
 * Kart borcu ve fatura tek dokunuşla ödendi olur (5 sn "Geri al"); tutarı onaylanan işler kendi formunda açılır:
 * gelir / gider / altın günü sayfanın formlarında, borç ve temettü burada. Değişiklikten sonra `degisti`.
 */
const props = defineProps<{
  ozet: AylikOzet
  /** Yüklenemediyse null: halka yine çizilir, günler yerine "Tekrar dene" */
  takvim: ParaTakvimi | null
}>()
const emit = defineEmits<{
  degisti: []
  alindi: [b: BeklenenGelir]
  odendi: [b: BeklenenGider]
  alim: [g: AyGunu]
}>()

const toast = useToast()
const { goster } = useGeriAl()

const buAyMi = computed(() => props.takvim?.donem === props.takvim?.bugun.slice(0, 7))
/** Bu ayda gecikenler + önümüzdeki 10 gün; başka ayda o ayın bütün olayları */
const liste = computed<ParaOlayi[]>(() => {
  const t = props.takvim
  if (!t) return []

  return buAyMi.value ? [...t.gecikenler, ...t.yaklasan.olaylar] : t.olaylar
})

const secili = ref<string | null>(null)
const gunOlaylari = computed<ParaOlayi[]>(() => {
  const t = props.takvim
  if (!t || !secili.value) return []
  const hepsi = [...t.olaylar, ...t.gecikenler, ...t.yaklasan.olaylar]

  return [...new Map(hepsi.map((o) => [o.anahtar, o])).values()].filter(
    (o) => o.tarih === secili.value,
  )
})
/** Seçili gün hâlâ doluysa korunur; değilse sıradaki açık iş (geciken önce) */
watch(
  () => props.takvim,
  () => {
    if (gunOlaylari.value.length) return
    const acik = liste.value.filter((o) => o.durum === 'gecikti' || o.durum === 'bekliyor')
    secili.value =
      (acik.find((o) => o.yon === 'cikar' && o.durum === 'gecikti') ?? acik[0])?.tarih ?? null
  },
  { immediate: true },
)

const kartlar = useTemplateRef<HTMLElement>('kartlar')
/** Listeden seçilince kart ekranın dışında kalmasın */
async function listedenSec(o: ParaOlayi): Promise<void> {
  secili.value = o.tarih
  await nextTick()
  kartlar.value?.scrollIntoView?.({ block: 'nearest' })
}

const bugunMetni = computed(() =>
  new Date(`${props.takvim?.bugun ?? bugun()}T00:00:00`).toLocaleDateString('tr-TR', {
    day: 'numeric',
    month: 'long',
  }),
)
const ozetMetni = computed(() => {
  const t = props.takvim
  if (!t) return ''
  const y = t.yaklasan
  const parcalar = [
    y.cikacak > 0 ? `${tl(y.cikacak)} çıkacak` : '',
    y.girecek > 0 ? `${tl(y.girecek)} girecek` : '',
  ].filter(Boolean)

  return `Bugün ${bugunMetni.value}. ${
    parcalar.length ? `${parcalar.join(', ')}.` : 'Günü belli ödeme ya da gelir yok.'
  }${y.tutarsiz ? ` ${y.tutarsiz} kaydın tutarı belli değil.` : ''}`
})

/* ---------- İşler ---------- */
const calisan = ref<string | null>(null)
const borcAcik = ref(false)
const borc = ref<Borc | null>(null)
const temettuAcik = ref(false)
const plan = ref<TemettuPlani | null>(null)

/** Ödendi işareti (kart borcu, fatura): iki yönde de aynı uç */
async function isaretle(o: ParaOlayi, odendi: boolean): Promise<void> {
  if (o.tur === 'ekstre') await aileApi.ekstreGuncelle(o.kayit.id, { odendi })
  else if (o.tur === 'fatura')
    await aileApi.faturaGuncelle(
      o.kayit.id,
      faturaGirdisi(o.kayit, {
        durum: odendi ? 'odendi' : 'bekliyor',
        odeme_tarihi: odendi ? bugun() : null,
      }),
    )
  emit('degisti')
}

async function calistir(o: ParaOlayi, is: () => Promise<void>): Promise<void> {
  calisan.value = o.anahtar
  try {
    await is()
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Kaydedilemedi', detail: hataMesaji(e), life: 5000 })
  } finally {
    calisan.value = null
  }
}

function yap(o: ParaOlayi): void {
  switch (o.tur) {
    case 'ekstre':
    case 'fatura':
      void calistir(o, async () => {
        await isaretle(o, true)
        goster(`${o.ad} ödendi`, () => isaretle(o, false))
      })
      break
    case 'gelir':
      if (o.kayit) emit('alindi', o.kayit)
      break
    case 'gider':
      if (o.kayit) emit('odendi', o.kayit)
      break
    case 'gun':
      emit('alim', o.kayit)
      break
    case 'temettu':
      plan.value = o.kayit
      temettuAcik.value = true
      break
    default:
      borc.value = o.kayit
      borcAcik.value = true
  }
}
</script>

<template>
  <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-2 lg:gap-8">
    <div class="flex min-w-0 flex-col gap-3">
      <AySaati v-model:gun="secili" :ozet="ozet" :olaylar="takvim?.olaylar ?? []" />
      <div
        v-if="gunOlaylari.length"
        ref="kartlar"
        class="flex scroll-mt-32 scroll-mb-28 flex-col gap-2"
        aria-live="polite"
        data-test="secili-gun"
      >
        <ParaOlayKarti
          v-for="o in gunOlaylari"
          :key="o.anahtar"
          :olay="o"
          :calisiyor="calisan === o.anahtar"
          @yap="yap"
          @geri-al="(x) => calistir(x, () => isaretle(x, false))"
        />
      </div>
    </div>

    <div class="flex min-w-0 flex-col gap-4">
      <section aria-labelledby="para-listesi" data-test="para-listesi">
        <h2 id="para-listesi" class="bolum-etiketi">
          {{ takvim && !buAyMi ? 'Ayın günleri' : 'Önümüzdeki 10 gün' }}
        </h2>
        <p v-if="!takvim" class="mt-1 text-sm text-surface-600" role="alert">
          Ödeme günleri yüklenemedi.
          <button
            type="button"
            class="min-h-10 font-semibold text-primary-700 hover:underline"
            data-test="takvim-tekrar"
            @click="emit('degisti')"
          >
            Tekrar dene
          </button>
        </p>
        <p v-else-if="buAyMi" class="mt-0.5 mb-1 text-sm text-surface-600" data-test="para-ozeti">
          {{ ozetMetni }}
          <b v-if="takvim.gecikenler.length" class="font-semibold text-red-700"
            >{{ takvim.gecikenler.length }} kayıt gecikti.</b
          >
        </p>
        <p v-else-if="!liste.length" class="mt-0.5 text-sm text-surface-600">
          Bu ay için günü belli ödeme ya da gelir yok.
        </p>
        <ParaOlayListesi v-if="liste.length" :olaylar="liste" :secili="secili" @sec="listedenSec" />
      </section>
      <slot />
    </div>

    <BorcOdemeDialog v-model:visible="borcAcik" :borc="borc" @degisti="emit('degisti')" />
    <TemettuYattiDialog v-model:visible="temettuAcik" :plan="plan" @kaydedildi="emit('degisti')" />
  </div>
</template>

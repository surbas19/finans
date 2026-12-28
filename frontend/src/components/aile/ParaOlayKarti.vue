<script setup lang="ts">
import { computed } from 'vue'
import type { RouteLocationRaw } from 'vue-router'
import Button from 'primevue/button'
import KartEtiketi from '@/components/aile/KartEtiketi.vue'
import type { ParaOlayi } from '@/api/aile'
import { olayTonu, zamanEtiketi, type OlayTonu } from '@/utils/aySaati'
import { isaretliTl, miktar, tl } from '@/utils/bicim'
import { gunAy } from '@/utils/fatura'

/**
 * Ay saatinde seçili günün bir olayı: ne zaman, ad (kendi sayfasına bağlantı), tutar ve tek dokunuşla işi. Zemin
 * rengi durumu söyler: gecikti kırmızı, çıkacak turuncu, girecek yeşil, bitti gri. Bitmiş kart borcu ve elle ödenen
 * faturada "Geri al".
 */
const props = defineProps<{ olay: ParaOlayi; calisiyor?: boolean }>()
const emit = defineEmits<{ yap: [o: ParaOlayi]; geriAl: [o: ParaOlayi] }>()

const ton = computed<OlayTonu>(() => olayTonu(props.olay))
const TON: Record<OlayTonu, { kutu: string; yazi: string }> = {
  gecikti: { kutu: 'bg-red-50 ring-red-200', yazi: 'text-red-800' },
  cikar: { kutu: 'bg-orange-50 ring-orange-200', yazi: 'text-orange-800' },
  girer: { kutu: 'bg-emerald-50 ring-emerald-200', yazi: 'text-emerald-800' },
  tamam: { kutu: 'bg-surface-100 ring-surface-200', yazi: 'text-surface-600' },
}

const tutar = computed(() => {
  const o = props.olay
  if (o.tur === 'gun' && o.kayit.elden) return 'Evdekinden verildi'
  if (o.tutar === null) return 'Tutarı belli değil'

  return `${o.tahmini ? '~' : ''}${isaretliTl(o.yon === 'cikar' ? -o.tutar : o.tutar)}`
})

/** Tutarın altındaki kısa bilgi (türe göre) */
const ayrinti = computed((): string | null => {
  const o = props.olay
  switch (o.tur) {
    case 'ekstre':
      return o.durum !== 'tamam' && o.kayit.asgari_odeme !== null
        ? `Asgari ${tl(o.kayit.asgari_odeme)}`
        : null
    case 'gun':
      return [miktar(Number(o.kayit.gun.miktar)), o.kayit.gun.varlik_birim, o.kayit.gun.varlik_ad]
        .filter(Boolean)
        .join(' ')
    case 'temettu':
      return o.kayit.lot !== null
        ? `${miktar(o.kayit.lot)} pay · ${o.kayit.hesap_ad}`
        : o.kayit.hesap_ad
    case 'borc':
    case 'alacak':
      return o.durum !== 'tamam' && o.kayit.odenen > 0
        ? `${tl(o.kayit.tutar)} tutarın kalanı`
        : null
    default:
      return null
  }
})

/** Kaydın kendi sayfası */
const yol = computed((): RouteLocationRaw => {
  const o = props.olay
  switch (o.tur) {
    case 'ekstre':
      return { name: 'aile-ekstre', params: { id: o.kayit.id } }
    case 'fatura':
      return { name: 'aile-faturalar' }
    case 'gelir':
    case 'gider':
      return { name: 'aile-gelir-gider', query: { panel: o.tur } }
    case 'gun':
      return { name: 'aile-tasarruf' }
    case 'temettu':
      return { name: 'temettu' }
    default:
      return { name: 'aile-borclar' }
  }
})

const EYLEM: Record<ParaOlayi['tur'], string> = {
  ekstre: 'Ödedim',
  fatura: 'Ödedim',
  gider: 'Ödedim',
  borc: 'Öde',
  gun: 'Alımı yap',
  gelir: 'Alındı',
  alacak: 'Tahsil et',
  temettu: 'Yattı',
}
/** Bitmişte yalnız tek işaretle yapılanlar geri alınır (karttan ödenen faturanın bağı Faturalar'da çözülür) */
const geriAlinir = computed(
  () =>
    props.olay.durum === 'tamam' &&
    (props.olay.tur === 'ekstre' ||
      (props.olay.tur === 'fatura' && props.olay.kayit.kart_islemi_id === null)),
)
</script>

<template>
  <article
    class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-[1.25rem] px-4 py-3 ring-1"
    :class="TON[ton].kutu"
    :data-ton="ton"
    data-test="olay-karti"
  >
    <div class="min-w-0 flex-[1_1_9rem]">
      <p class="text-sm font-semibold" :class="TON[ton].yazi" data-test="olay-zaman">
        <i v-if="olay.durum === 'tamam'" class="pi pi-check mr-0.5 text-xs" aria-hidden="true" />
        {{ zamanEtiketi(olay) }} · {{ gunAy(olay.tarih) }}
      </p>
      <RouterLink :to="yol" class="block font-bold text-surface-900 hover:underline">
        <KartEtiketi v-if="olay.tur === 'ekstre'" :kart-id="olay.kayit.kart_id" :ad="olay.ad" />
        <template v-else>{{ olay.ad }}</template>
      </RouterLink>
      <p
        class="text-xl font-extrabold tabular-nums"
        :class="olay.tutar === null ? 'text-base text-surface-600' : 'text-surface-900'"
        data-test="olay-tutar"
      >
        {{ tutar }}
      </p>
      <p v-if="ayrinti" class="text-xs text-surface-600" data-test="olay-ayrinti">{{ ayrinti }}</p>
    </div>
    <Button
      v-if="olay.durum !== 'tamam'"
      :label="EYLEM[olay.tur]"
      rounded
      class="min-h-11 px-5"
      :class="{ 'olay-eylemi': olay.durum !== 'gecti' }"
      :severity="olay.durum === 'gecti' ? 'secondary' : undefined"
      :loading="calisiyor"
      data-test="olay-yap"
      @click="emit('yap', olay)"
    />
    <Button
      v-else-if="geriAlinir"
      label="Geri al"
      rounded
      outlined
      severity="secondary"
      class="min-h-11 px-5"
      :loading="calisiyor"
      data-test="olay-geri-al"
      @click="emit('geriAl', olay)"
    />
  </article>
</template>

<style scoped>
/* Renkli zeminde beyaz yazı okunur kalsın: koyu yeşil (iki temada aynı; 600 tonu koyu temada dönmez) */
.olay-eylemi:not(:disabled) {
  color: white;
  border-color: transparent;
  background: color-mix(in srgb, var(--p-emerald-600) 72%, black);
}
.olay-eylemi:not(:disabled):hover {
  background: color-mix(in srgb, var(--p-emerald-600) 60%, black);
}
</style>

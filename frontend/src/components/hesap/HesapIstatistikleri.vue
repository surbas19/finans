<script setup lang="ts">
import { computed } from 'vue'
import type { Toplam } from '@/api/finans'
import { degisimRengi, isaretliTl, sayi, tl } from '@/utils/bicim'
import AkiskanTutar from '@/components/AkiskanTutar.vue'
import { pay, payMetni } from '@/utils/varlikGorunumu'

/**
 * Dört küçük kart: Maliyet, Gerçekleşen K/Z, Hesap payı (hesap değeri / bütün hesapların toplamı), Günlük değişim.
 * Değerler sunucunun hesap özetinden; genel toplam bilinmiyorsa pay "—". `genelToplam` hiç verilmezse (Portföy Özet:
 * bütün hesaplar) üçüncü kart hesap payı yerine toplam kâr / zarardır.
 */
const props = defineProps<{ hesap: Toplam; genelToplam?: number | null }>()
const toplamKipi = computed(() => props.genelToplam === undefined)

const hesapPayi = computed(() => pay(props.hesap.deger, props.genelToplam ?? null))

function yuzdeMetni(d: number | null | undefined): string {
  if (d === null || d === undefined) return ''
  const m = sayi(Math.abs(d))
  return `(%${d <= -0.05 ? '-' : ''}${m})`
}
</script>

<template>
  <section
    class="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2.5"
    data-test="hesap-istatistikleri"
  >
    <div class="kart p-3">
      <i class="pi pi-clone text-xl text-teal-700" aria-hidden="true" />
      <p class="mt-1.5 text-xs text-surface-600">Maliyet</p>
      <AkiskanTutar
        :metin="tl(hesap.maliyet)"
        boyut="kutu"
        class="font-extrabold text-surface-900"
        data-test="ist-maliyet"
      />
      <p v-if="hesap.maliyeti_eksik" class="text-xs text-surface-500">kısmi (bilinmeyen var)</p>
    </div>
    <div class="kart p-3">
      <i class="pi pi-chart-line text-xl text-emerald-600" aria-hidden="true" />
      <p class="mt-1.5 text-xs text-surface-600">Gerçekleşen</p>
      <AkiskanTutar
        :metin="isaretliTl(hesap.gerceklesen_kz)"
        boyut="kutu"
        class="font-extrabold"
        :class="degisimRengi(hesap.gerceklesen_kz)"
        data-test="ist-gerceklesen"
      />
    </div>
    <div v-if="toplamKipi" class="kart p-3">
      <i class="pi pi-wallet text-xl text-teal-700" aria-hidden="true" />
      <p class="mt-1.5 text-xs text-surface-600">Toplam K/Z</p>
      <div :class="degisimRengi(hesap.kz)" data-test="ist-kz">
        <AkiskanTutar :metin="isaretliTl(hesap.kz)" boyut="kutu" class="font-extrabold" />
        <p class="text-sm font-semibold tabular-nums">{{ yuzdeMetni(hesap.kz_yuzde) }}</p>
      </div>
    </div>
    <div v-else class="kart p-3">
      <i class="pi pi-percentage text-xl text-teal-700" aria-hidden="true" />
      <p class="mt-1.5 text-xs text-surface-600">Hesap Payı</p>
      <p class="text-base font-extrabold text-surface-900 tabular-nums" data-test="ist-pay">
        {{ payMetni(hesapPayi) }}
      </p>
    </div>
    <div class="kart p-3">
      <i class="pi pi-calendar text-xl text-teal-700" aria-hidden="true" />
      <p class="mt-1.5 text-xs text-surface-600">Günlük Değişim</p>
      <div :class="degisimRengi(hesap.gunluk_degisim)" data-test="ist-gunluk">
        <AkiskanTutar
          :metin="isaretliTl(hesap.gunluk_degisim)"
          boyut="kutu"
          class="font-extrabold"
        />
        <p class="text-sm font-semibold tabular-nums">{{ yuzdeMetni(hesap.gunluk_yuzde) }}</p>
      </div>
    </div>
  </section>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import Button from 'primevue/button'
import VarlikLogosu from '@/components/hesap/VarlikLogosu.vue'
import type { TemettuPlani } from '@/api/finans'
import { fiyat, miktar, sayi, tl } from '@/utils/bicim'

/**
 * Planlı temettü kartı: hisse, kalan gün rozeti, yatacak net para büyük; altında lot sayısı, lot başına brüt, oran ve stopaj.
 * Yatan temettü burada değil, işlem listesinde gösterilir.
 */
const props = defineProps<{ plan: TemettuPlani }>()
defineEmits<{ yatti: []; duzenle: []; sil: [] }>()

const gun = computed(() => {
  const g = props.plan.gun_kaldi
  const kisa = new Date(`${props.plan.tarih}T00:00:00`).toLocaleDateString('tr-TR', {
    day: 'numeric',
    month: 'short',
  })
  if (g === 0) return `Bugün · ${kisa}`
  if (g > 0) return `${g} gün · ${kisa}`

  return `${-g} gün geçti · ${kisa}`
})
/** Üç gün ve altı kaldı ya da günü geçti */
const yakin = computed(() => props.plan.gun_kaldi <= 3)
</script>

<template>
  <article class="kart flex flex-col gap-1.5 p-4" data-test="temettu-karti">
    <div class="flex items-center justify-between gap-2">
      <span class="flex items-center gap-2">
        <VarlikLogosu :varlik="{ tur: 'hisse', kod: plan.varlik.kod }" :boyut="32" />
        <span class="font-extrabold text-surface-900" data-test="temettu-kod">{{
          plan.varlik.kod
        }}</span>
      </span>
      <span
        class="rounded-full px-2.5 py-0.5 text-xs font-bold"
        :class="yakin ? 'bg-amber-100 text-amber-800' : 'bg-primary-50 text-primary-700'"
        data-test="temettu-gun"
        >{{ gun }}</span
      >
    </div>
    <p class="flex items-baseline gap-2">
      <span class="text-2xl font-extrabold text-green-700 tabular-nums" data-test="temettu-net">{{
        plan.net !== null ? tl(plan.net) : '—'
      }}</span>
      <span class="text-xs text-surface-500">yatacak (net)</span>
    </p>
    <p v-if="plan.lot !== null" class="text-xs text-surface-500" data-test="temettu-ayrinti">
      {{ miktar(plan.lot) }} lot · lot başına {{ fiyat(plan.hisse_basi)
      }}<template v-if="plan.oran_yuzde !== null">
        · temettü oranı %{{ sayi(plan.oran_yuzde) }}</template
      >
      · stopaj −{{ tl(plan.stopaj) }} (%{{ sayi(plan.stopaj_yuzde) }}) · {{ plan.hesap_ad }}
    </p>
    <p v-if="plan.not" class="text-xs text-surface-500">{{ plan.not }}</p>
    <div class="mt-1 flex items-center gap-2">
      <Button
        label="Yattı"
        icon="pi pi-check"
        size="small"
        data-test="temettu-yatti"
        @click="$emit('yatti')"
      />
      <Button
        icon="pi pi-pencil"
        text
        rounded
        size="small"
        severity="secondary"
        aria-label="Düzenle"
        @click="$emit('duzenle')"
      />
      <Button
        icon="pi pi-trash"
        text
        rounded
        size="small"
        severity="danger"
        aria-label="Planı sil"
        data-test="temettu-sil"
        @click="$emit('sil')"
      />
    </div>
  </article>
</template>

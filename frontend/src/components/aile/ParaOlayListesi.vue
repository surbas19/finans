<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import type { ParaOlayi } from '@/api/aile'
import { olayTonu, zamanEtiketi } from '@/utils/aySaati'
import { isaretliTl } from '@/utils/bicim'
import { gunAy } from '@/utils/fatura'

/**
 * Para olayları satır satır: gün, ad, işaretli tutar. Geciken satırda kaç gün geçtiği de yazar. Satıra dokununca o gün
 * Ay saatinde seçilir (`sec`). İlk `ILK` satır görünür, kalanı "Hepsini göster" ile açılır.
 */
const props = defineProps<{ olaylar: ParaOlayi[]; secili: string | null }>()
const emit = defineEmits<{ sec: [o: ParaOlayi] }>()

const ILK = 6
const hepsi = ref(false)
watch(
  () => props.olaylar,
  () => (hepsi.value = false),
)
const gorunen = computed(() =>
  // Tek satır için düğme koyulmaz
  hepsi.value || props.olaylar.length <= ILK + 1 ? props.olaylar : props.olaylar.slice(0, ILK),
)

const tutar = (o: ParaOlayi): string =>
  o.tutar === null
    ? o.tur === 'gun' && o.kayit.elden
      ? 'evdekinden'
      : '—'
    : `${o.tahmini ? '~' : ''}${isaretliTl(o.yon === 'cikar' ? -o.tutar : o.tutar)}`
const TON = {
  gecikti: 'text-red-700',
  cikar: 'text-surface-900',
  girer: 'text-emerald-700',
  tamam: 'text-surface-500',
} as const
</script>

<template>
  <div>
    <ul class="divide-y divide-surface-200">
      <li v-for="o in gorunen" :key="o.anahtar">
        <button
          type="button"
          class="-mx-2 grid min-h-12 w-[calc(100%+1rem)] grid-cols-[3.25rem_minmax(0,1fr)_auto] items-center gap-2 rounded-xl px-2 py-1.5 text-left transition-colors hover:bg-surface-100 focus-visible:outline-2 focus-visible:outline-primary-500"
          :class="{ 'bg-surface-100': o.tarih === secili }"
          :aria-pressed="o.tarih === secili"
          data-test="para-satiri"
          @click="emit('sec', o)"
        >
          <span class="text-sm text-surface-600 tabular-nums">{{ gunAy(o.tarih) }}</span>
          <span class="min-w-0">
            <span class="block truncate font-semibold text-surface-900">{{ o.ad }}</span>
            <span v-if="o.durum !== 'bekliyor'" class="block text-xs" :class="TON[olayTonu(o)]">{{
              zamanEtiketi(o)
            }}</span>
          </span>
          <b class="font-bold whitespace-nowrap tabular-nums" :class="TON[olayTonu(o)]">{{
            tutar(o)
          }}</b>
        </button>
      </li>
    </ul>
    <button
      v-if="gorunen.length < olaylar.length"
      type="button"
      class="mt-1 min-h-10 text-sm font-semibold text-primary-700 hover:underline"
      data-test="para-hepsi"
      @click="hepsi = true"
    >
      Hepsini göster ({{ olaylar.length }})
    </button>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import type { AylikOzet } from '@/api/aile'
import KartEtiketi from '@/components/aile/KartEtiketi.vue'
import { useAileStore } from '@/stores/aile'
import { tl } from '@/utils/bicim'
import { kartRengiCss } from '@/utils/kartRengi'

/**
 * Kartlar → "Taksit yükü" sekmesi (seçenek 5): önümüzdeki 6 ayın taksitleri yığılmış sütun (her parça bir kartın o ayda
 * ödenecek taksiti, kart renginde), altında kart başına kalan taksit borcu. Veri `GET aile/ozet?ay=`
 * (`gider.sonraki_taksit_aylari`, `gider.sonraki_taksitler`). Yalnız gösterim.
 */
const props = defineProps<{
  aylar: AylikOzet['gider']['sonraki_taksit_aylari']
  kalanlar: AylikOzet['gider']['sonraki_taksitler']
}>()
const aile = useAileStore()

/** Sütun üstü etiket: dar sütunda kısa yazım (31,2 B); tam tutar ekran okuyucu metninde */
const kompakt = new Intl.NumberFormat('tr-TR', { notation: 'compact', maximumFractionDigits: 1 })
const alti = computed(() => props.aylar.slice(0, 6))
const tepe = computed(() => Math.max(1, ...alti.value.map((a) => a.toplam)))
const sutunlar = computed(() =>
  alti.value.map((a) => ({
    ...a,
    kisaAy: a.etiket.slice(0, 3),
    yukseklik: `${Math.round((a.toplam / tepe.value) * 100)}%`,
    parcalar: a.kartlar
      .filter((k) => k.tutar > 0)
      .map((k) => ({
        kart_id: k.kart_id,
        yukseklik: `${((k.tutar / (a.toplam || 1)) * 100).toFixed(1)}%`,
        renk: kartRengiCss(aile.kart(k.kart_id) ?? { id: k.kart_id }),
      })),
  })),
)
const ozetMetni = computed(() => alti.value.map((a) => `${a.etiket}: ${tl(a.toplam)}`).join(', '))
const sirali = computed(() => [...props.kalanlar].sort((a, b) => b.toplam - a.toplam))
</script>

<template>
  <div class="flex flex-col gap-3" data-test="taksit-yuk-grafigi">
    <p v-if="!alti.length" class="py-2 text-sm text-surface-500">
      Önümüzdeki aylarda ödenecek taksit yok.
    </p>
    <template v-else>
      <div
        class="flex h-44 items-end gap-2 border-b border-surface-200 pt-2"
        role="img"
        :aria-label="`Önümüzdeki aylarda taksit: ${ozetMetni}`"
      >
        <div
          v-for="s in sutunlar"
          :key="s.donem"
          class="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1"
          data-test="taksit-sutunu"
        >
          <span
            class="w-full truncate text-center text-xs font-bold text-surface-700 tabular-nums"
            >{{ kompakt.format(s.toplam) }}</span
          >
          <span class="flex h-32 w-full flex-col justify-end">
            <span
              class="flex w-full flex-col-reverse overflow-hidden rounded-t-lg"
              :style="{ height: s.yukseklik }"
            >
              <span
                v-for="p in s.parcalar"
                :key="p.kart_id"
                class="w-full"
                :style="{ height: p.yukseklik, background: p.renk }"
              />
            </span>
          </span>
        </div>
      </div>
      <div class="flex gap-2" aria-hidden="true">
        <span
          v-for="s in sutunlar"
          :key="s.donem"
          class="min-w-0 flex-1 text-center text-xs text-surface-500"
          >{{ s.kisaAy }}</span
        >
      </div>
    </template>

    <ul v-if="sirali.length" class="flex flex-col" data-test="kalan-taksitler">
      <li
        v-for="k in sirali"
        :key="k.kart_id"
        class="flex items-center gap-2.5 border-t border-surface-200 py-2.5"
      >
        <span class="min-w-0 flex-1">
          <KartEtiketi :kart-id="k.kart_id" :ad="k.ad" class="text-sm font-bold" />
          <span class="block text-xs text-surface-500"
            >{{ k.kalem_sayisi }} taksitli alışveriş · kalan</span
          >
        </span>
        <span class="text-sm font-extrabold whitespace-nowrap tabular-nums"
          >{{ k.tahmini ? '~' : '' }}{{ tl(k.toplam) }}</span
        >
      </li>
    </ul>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import type { Ekstre, Kart } from '@/api/aile'
import KartEtiketi from '@/components/aile/KartEtiketi.vue'
import { bugun, tarih, tl } from '@/utils/bicim'
import { kartRengi } from '@/utils/kartRengi'

/**
 * Kartlar → "Kartlar" sekmesi (seçenek 5, borç ve taksit yükü): kart başına yatay çubuk. Uzunluk en büyük borca göre,
 * renk kartın rengi; çubuğun taksit kısmı taralı. Sağda borç ve toplam borçtaki payı, altta taksit ve son ödeme durumu.
 * Satıra dokununca kart sayfası.
 */
export interface KartYuku {
  kart: Kart
  ekstre: Ekstre
  /** Bu ayın ekstresindeki taksitlerin aya düşen toplamı */
  taksit: number
}

const props = defineProps<{ satirlar: KartYuku[] }>()

const borcu = (s: KartYuku): number => Math.max(s.ekstre.donem_borcu ?? 0, 0)
const toplam = computed(() => props.satirlar.reduce((t, s) => t + borcu(s), 0))
const enCok = computed(() => Math.max(1, ...props.satirlar.map(borcu)))

function gunu(e: Ekstre): number | null {
  if (!e.son_odeme_tarihi) return null

  return Math.round(
    (new Date(`${e.son_odeme_tarihi}T00:00:00`).getTime() -
      new Date(`${bugun()}T00:00:00`).getTime()) /
      86_400_000,
  )
}

function odemeMetni(e: Ekstre): string {
  if (e.odendi) return 'ödendi'
  const gun = gunu(e)
  if (gun === null) return 'son ödeme bilinmiyor'
  const kalan = gun < 0 ? `${-gun} gün geçti` : gun === 0 ? 'bugün' : `${gun} gün kaldı`

  return `son ödeme ${tarih(e.son_odeme_tarihi)} · ${kalan}`
}

const satirlar = computed(() =>
  [...props.satirlar]
    .sort((a, b) => borcu(b) - borcu(a))
    .map((s) => {
      const borc = borcu(s)
      const r = kartRengi(s.kart)
      const taksit = Math.min(Math.max(s.taksit, 0), borc)

      return {
        ...s,
        borc,
        pay: toplam.value > 0 ? Math.round((borc / toplam.value) * 100) : 0,
        genislik: `${((borc / enCok.value) * 100).toFixed(1)}%`,
        renk: `var(--p-${r}-500)`,
        taksitStili: {
          width: borc > 0 ? `${((taksit / borc) * 100).toFixed(1)}%` : '0%',
          background: `repeating-linear-gradient(45deg, var(--p-${r}-700) 0 3px, var(--p-${r}-500) 3px 6px)`,
        },
        alt: [taksit > 0 ? `taksit ${tl(taksit)}` : null, odemeMetni(s.ekstre)]
          .filter(Boolean)
          .join(' · '),
        gecikti: !s.ekstre.odendi && (gunu(s.ekstre) ?? 0) < 0,
      }
    }),
)
</script>

<template>
  <ul class="flex flex-col gap-3.5" data-test="kart-yuk-cubuklari">
    <li v-for="s in satirlar" :key="s.kart.id">
      <RouterLink
        :to="{ name: 'aile-kart', params: { id: s.kart.id } }"
        class="block rounded-xl"
        :class="{ 'opacity-60': !s.kart.aktif }"
        data-test="kart-satiri"
      >
        <span class="flex items-baseline justify-between gap-2">
          <KartEtiketi :kart-id="s.kart.id" class="text-sm font-bold text-surface-900" />
          <span class="shrink-0 text-sm font-extrabold whitespace-nowrap tabular-nums"
            >{{ tl(s.borc) }}
            <span class="text-xs font-semibold text-surface-500">%{{ s.pay }}</span></span
          >
        </span>
        <span
          class="mt-1.5 block h-3.5 overflow-hidden rounded-full bg-surface-100"
          role="img"
          :aria-label="`${s.kart.ad}: ${tl(s.borc)}, toplam borcun %${s.pay}'i${s.taksit > 0 ? `, taksit ${tl(s.taksit)}` : ''}`"
        >
          <span class="flex h-full overflow-hidden rounded-full" :style="{ width: s.genislik }">
            <span class="h-full flex-1" :style="{ background: s.renk }" />
            <span
              v-if="s.taksit > 0"
              class="h-full"
              :style="s.taksitStili"
              data-test="taksit-payi"
            />
          </span>
        </span>
        <span
          class="mt-1 block text-xs"
          :class="s.gecikti ? 'font-semibold text-red-700' : 'text-surface-500'"
          data-test="kart-yuk-alt"
          >{{ s.alt }}</span
        >
      </RouterLink>
    </li>
  </ul>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import type { Pozisyon } from '@/api/finans'
import VarlikLogosu from '@/components/hesap/VarlikLogosu.vue'
import { tl } from '@/utils/bicim'
import { altYazi, baslik, enDegerliler, miktarMetni, pay, payMetni } from '@/utils/varlikGorunumu'

/**
 * En değerli 6 varlık: tür ayırmadan (hisse, altın türleri, döviz, nakit…) güncel TL değerine göre ilk 6. Başlıkta
 * ilk 6'nın toplamı ve hesaba oranı; satırda sıra rozeti, logo, kod / ad, miktar + pay çubuğu, değer, pay hapı.
 */
const props = defineProps<{ pozisyonlar: Pozisyon[]; hesapDegeri: number }>()
const emit = defineEmits<{ tumu: [] }>()

const satirlar = computed(() =>
  enDegerliler(props.pozisyonlar).map((p) => ({ p, pay: pay(p.deger, props.hesapDegeri) })),
)
const toplam = computed(() => satirlar.value.reduce((t, s) => t + s.p.deger, 0))

/** 1 altın, 2 gümüş, 3 bronz, sonra gri */
/** Pay çubuğunun genişliği (%): çok küçük pay da görünsün */
const cubuk = (p: number | null) => Math.max(4, Math.min(100, p ?? 0))

const ROZET = ['sira-altin', 'sira-gumus', 'sira-bronz'] as const
</script>

<template>
  <section class="kart overflow-hidden" data-test="en-degerli">
    <header class="flex items-center gap-1.5 px-3 pt-3 pb-2.5">
      <svg viewBox="0 0 24 24" class="h-6 w-6 shrink-0" aria-hidden="true">
        <path
          d="M3 8 L7.5 12 L12 5 L16.5 12 L21 8 L19 18 H5 Z"
          fill="var(--p-amber-400)"
          stroke="var(--p-amber-500)"
          stroke-width="1"
          stroke-linejoin="round"
        />
        <rect x="5" y="19" width="14" height="2" rx="1" fill="var(--p-amber-500)" />
      </svg>
      <h2
        class="min-w-0 flex-1 truncate text-base font-extrabold tracking-tight text-surface-900 min-[400px]:text-lg"
      >
        En Değerli {{ satirlar.length || 6 }} Varlık
      </h2>
      <button
        v-if="satirlar.length"
        type="button"
        class="flex shrink-0 items-center gap-1 rounded-full py-1 pl-1.5 text-xs text-surface-600 hover:bg-surface-50 min-[400px]:text-sm"
        data-test="en-degerli-tumu"
        aria-label="Tüm varlıklar"
        @click="emit('tumu')"
      >
        <span class="hidden min-[440px]:inline">Toplam:</span>
        <span class="font-bold text-surface-900 tabular-nums">{{ tl(toplam) }}</span>
        <span class="hidden tabular-nums min-[400px]:inline"
          >({{ payMetni(pay(toplam, hesapDegeri)) }})</span
        >
        <i class="pi pi-chevron-right text-xs text-surface-500" />
      </button>
    </header>

    <p v-if="!satirlar.length" class="px-4 pb-5 text-sm text-surface-500">
      Bu hesapta değeri olan varlık yok.
    </p>
    <ol v-else class="border-t border-surface-100">
      <li
        v-for="(s, i) in satirlar"
        :key="s.p.varlik.id"
        class="border-b border-surface-100 last:border-b-0"
      >
        <RouterLink
          :to="{ name: 'varlik', params: { id: s.p.varlik.id } }"
          class="satir grid min-h-14 items-center gap-x-2 px-3 py-2 transition-colors hover:bg-surface-50"
          :class="s.p.dahil ? '' : 'opacity-60'"
          data-test="en-degerli-satir"
        >
          <span
            class="flex h-6 w-6 items-center justify-center rounded-full text-xs font-extrabold"
            :class="ROZET[i] ?? 'sira-gri'"
            >{{ i + 1 }}</span
          >
          <VarlikLogosu :varlik="s.p.varlik" :boyut="36" />
          <span class="min-w-0">
            <span
              class="block truncate text-sm leading-tight font-extrabold text-surface-900"
              data-test="en-degerli-baslik"
              >{{ baslik(s.p) }}</span
            >
            <span class="block truncate text-xs text-surface-500">{{ altYazi(s.p) }}</span>
            <!-- Dar ekranda miktar ve pay çubuğu adın altında -->
            <span class="mt-0.5 flex items-center gap-1.5 min-[400px]:hidden">
              <span
                v-if="miktarMetni(s.p)"
                class="shrink-0 text-xs text-surface-600 tabular-nums"
                >{{ miktarMetni(s.p) }}</span
              >
              <span class="block h-1.5 min-w-8 flex-1 overflow-hidden rounded-full bg-surface-200">
                <span
                  class="block h-full rounded-full bg-emerald-400"
                  :style="{ width: `${cubuk(s.pay)}%` }"
                />
              </span>
            </span>
          </span>
          <span class="hidden min-w-0 min-[400px]:block">
            <span class="block truncate text-xs text-surface-700 tabular-nums">{{
              miktarMetni(s.p) || '\u00a0'
            }}</span>
            <span class="mt-1 block h-1.5 overflow-hidden rounded-full bg-surface-200">
              <span
                class="block h-full rounded-full bg-emerald-400"
                :style="{ width: `${cubuk(s.pay)}%` }"
              />
            </span>
          </span>
          <span
            class="flex flex-col items-end gap-0.5 min-[480px]:flex-row min-[480px]:items-center min-[480px]:gap-1.5"
          >
            <span class="text-sm font-extrabold text-surface-900 tabular-nums">{{
              tl(s.p.deger)
            }}</span>
            <span
              class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-bold text-emerald-700 tabular-nums"
              data-test="en-degerli-pay"
              >{{ payMetni(s.pay) }}</span
            >
          </span>
          <i class="pi pi-chevron-right text-xs text-surface-500" />
        </RouterLink>
      </li>
    </ol>
  </section>
</template>

<style scoped>
.satir {
  grid-template-columns: 1.5rem 2.25rem minmax(0, 1fr) auto 0.75rem;
}
@media (min-width: 400px) {
  .satir {
    grid-template-columns: 1.5rem 2.25rem minmax(0, 1fr) 4.5rem auto 0.75rem;
  }
}
.sira-altin {
  background: radial-gradient(circle at 35% 30%, var(--p-yellow-200), var(--p-amber-400));
  color: var(--p-surface-900);
}
.sira-gumus {
  background: radial-gradient(circle at 35% 30%, var(--p-surface-50), var(--p-surface-300));
  color: var(--p-surface-900);
}
.sira-bronz {
  background: radial-gradient(circle at 35% 30%, var(--p-orange-200), var(--p-orange-400));
  color: var(--p-surface-900);
}
.sira-gri {
  background: radial-gradient(circle at 35% 30%, var(--p-surface-0), var(--p-surface-200));
  color: var(--p-surface-900);
}
</style>

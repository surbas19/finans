<script setup lang="ts">
import { nextTick, onMounted, ref, watch } from 'vue'
import type { HesapOzeti } from '@/api/finans'
import { hesapRengi } from '@/utils/halka'

/**
 * Hesap detayında hesaplar arası şerit: yana kayan hap çipler (hesabın renginde nokta + ad; seçili olan koyu dolu).
 * Seçili çip açılışta ortaya kaydırılır. Dokununca `sec` (yönüyle: sağdaki hesap +1). Kart detayındaki şeridin eşi.
 */
const props = defineProps<{ hesaplar: HesapOzeti[]; seciliId: number }>()
const emit = defineEmits<{ sec: [id: number, yon: number] }>()

const serit = ref<HTMLElement | null>(null)
function seciliyiOrtala(behavior: ScrollBehavior): void {
  serit.value
    ?.querySelector<HTMLElement>('[aria-current="page"]')
    ?.scrollIntoView?.({ inline: 'center', block: 'nearest', behavior })
}
onMounted(async () => {
  await nextTick()
  seciliyiOrtala('auto')
})
// Sayfa yeniden kurulmadan hesap değişince (kaydırma / çip) yeni seçili çip ortaya kayar; hareketi azaltta anlık
watch(
  () => props.seciliId,
  async () => {
    await nextTick()
    const az = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
    seciliyiOrtala(az ? 'auto' : 'smooth')
  },
)

function sec(id: number): void {
  if (id === props.seciliId) return
  const simdi = props.hesaplar.findIndex((h) => h.id === props.seciliId)
  const hedef = props.hesaplar.findIndex((h) => h.id === id)
  emit('sec', id, hedef > simdi ? 1 : -1)
}
</script>

<template>
  <nav
    ref="serit"
    class="-mx-4 flex gap-2 overflow-x-auto px-4 py-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
    aria-label="Hesaplar"
    data-test="hesap-seridi"
  >
    <button
      v-for="h in hesaplar"
      :key="h.id"
      type="button"
      class="hap-sekme !px-3 !py-1.5"
      :aria-current="h.id === seciliId ? 'page' : undefined"
      data-test="hesap-seridi-cipi"
      @click="sec(h.id)"
    >
      <span
        v-if="h.id !== seciliId"
        class="size-2.5 rounded-full"
        :style="{ background: `var(${hesapRengi(h)})` }"
        aria-hidden="true"
      />
      <span class="max-w-40 truncate">{{ h.ad }}</span>
    </button>
  </nav>
</template>

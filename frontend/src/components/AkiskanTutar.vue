<script setup lang="ts">
import { computed } from 'vue'

/**
 * Kutusuna göre küçülen tutar (özet kartları, seçenek A "akışkan yazı"): kök kapsayıcıdır (`tutar-alani`), yazı boyu
 * kutu genişliği ÷ (karakter sayısı × 0,6), alt / üst sınırla (`tutar-buyuk`: 1,25–2 rem, `tutar-kutu`: 0,8125–1 rem).
 * Tam tutar her zaman görünür, kısaltılmaz. `class`, `data-test` gibi öznitelikler içteki yazıya gider.
 */
defineOptions({ inheritAttrs: false })
const props = withDefaults(
  defineProps<{
    /** Gösterilen metin (biçim `utils/bicim.ts`'ten); yazı boyu bunun uzunluğundan */
    metin: string
    boyut?: 'buyuk' | 'kutu'
    /** Yuvaya ek içerik konursa onun da karakter sayısı (ör. yüzde) */
    ekUzunluk?: number
  }>(),
  { boyut: 'buyuk', ekUzunluk: 0 },
)
const n = computed(() => Math.max(props.metin.length + props.ekUzunluk, 6))
</script>

<template>
  <div class="tutar-alani">
    <p
      v-bind="$attrs"
      class="tabular-nums"
      :class="boyut === 'buyuk' ? 'tutar-buyuk' : 'tutar-kutu'"
      :style="{ '--n': n }"
    >
      <slot>{{ metin }}</slot>
    </p>
  </div>
</template>

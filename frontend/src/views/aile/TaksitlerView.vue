<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import Button from 'primevue/button'
import Skeleton from 'primevue/skeleton'
import AkiskanTutar from '@/components/AkiskanTutar.vue'
import BosDurum from '@/components/BosDurum.vue'
import AySecici from '@/components/aile/AySecici.vue'
import TaksitSatiri from '@/components/aile/TaksitSatiri.vue'
import { aileApi, type TaksitTakibi } from '@/api/aile'
import { useSonIstek } from '@/composables/useSonIstek'
import { useAileStore } from '@/stores/aile'
import { tl } from '@/utils/bicim'
import { buAy } from '@/utils/donem'

/**
 * Bütçe → Taksitler: seçilen ayın (ekstrenin ayı = son ödeme ayı) taksitleri; geçen aylardan kalanlar ve bu ay yeni
 * başlayanlar ayrı, altında gelecek ay ödenecekler. Ekstresi yüklenmemiş kartın taksitleri önceki ekstreden
 * tahmin edilir ("tahmini"). Yalnız gösterim; Bütçe toplamlarını değiştirmez.
 */
const aile = useAileStore()
const sonIstek = useSonIstek()
const donem = ref(buAy())
const veri = ref<TaksitTakibi | null>(null)
const hata = ref(false)

async function yukle(): Promise<void> {
  veri.value = null
  hata.value = false
  try {
    const sonuc = await sonIstek(() => aileApi.taksitler(donem.value))
    if (sonuc !== undefined) veri.value = sonuc
  } catch {
    hata.value = true
  }
}
watch(donem, yukle, { immediate: true })
onMounted(() => aile.yukle())

const bos = computed(
  () => veri.value !== null && !veri.value.bu_ay.adet && !veri.value.gelecek.adet,
)
/** Devreden / yeni oranı (üst kart çubuğu) */
const devredenPay = computed(() => {
  const v = veri.value
  if (!v || v.bu_ay.toplam <= 0) return 0

  return Math.round((v.devreden.toplam / v.bu_ay.toplam) * 100)
})
const fark = computed(() => (veri.value ? veri.value.gelecek.toplam - veri.value.bu_ay.toplam : 0))
</script>

<template>
  <div class="flex flex-col gap-4">
    <AySecici v-model="donem" :ileri-sinir="null" class="ay-carki-yapiskan" />

    <div
      v-if="hata"
      class="kart flex flex-col items-start gap-3 p-4 text-sm text-surface-700"
      role="alert"
      aria-live="polite"
      data-test="taksit-yukleme-hatasi"
    >
      <p>Taksitler yüklenemedi. Bağlantınızı kontrol edip yeniden deneyin.</p>
      <Button
        label="Tekrar dene"
        icon="pi pi-refresh"
        severity="secondary"
        outlined
        @click="yukle"
      />
    </div>
    <template v-else-if="!veri">
      <Skeleton height="9rem" border-radius="1rem" />
      <Skeleton height="12rem" border-radius="1rem" />
    </template>
    <BosDurum
      v-else-if="bos"
      baslik="Bu ay taksit yok"
      aciklama="Onaylı ekstrelerdeki taksitli harcamalar burada görünür."
      ikon="pi pi-calendar"
    />
    <template v-else>
      <section class="koyu-kart p-4" data-test="taksit-ozeti">
        <p class="text-sm font-medium text-white/85">{{ veri.etiket }} taksitleri</p>
        <AkiskanTutar
          :metin="tl(veri.bu_ay.toplam)"
          class="font-extrabold"
          data-test="bu-ay-toplam"
        />
        <div
          v-if="veri.bu_ay.toplam > 0"
          class="mt-3 flex h-2 overflow-hidden rounded-full bg-white/15"
          aria-hidden="true"
        >
          <span class="bg-emerald-400" :style="{ width: devredenPay + '%' }" />
          <span class="bg-amber-400" :style="{ width: 100 - devredenPay + '%' }" />
        </div>
        <div class="mt-2 grid grid-cols-2 gap-2 text-sm">
          <span class="flex items-center gap-1.5">
            <span class="h-2.5 w-2.5 rounded-full bg-emerald-400" />
            <span class="text-white/75">Geçen aydan kalan</span>
          </span>
          <span class="text-right font-semibold tabular-nums">{{ tl(veri.devreden.toplam) }}</span>
          <span class="flex items-center gap-1.5">
            <span class="h-2.5 w-2.5 rounded-full bg-amber-400" />
            <span class="text-white/75">Bu ay yeni</span>
          </span>
          <span class="text-right font-semibold tabular-nums">{{ tl(veri.yeni.toplam) }}</span>
        </div>
        <div class="mt-3 grid grid-cols-2 gap-2 border-t border-white/15 pt-3 text-sm">
          <span class="text-white/75">{{ veri.gelecek.etiket }}</span>
          <span class="text-right font-semibold tabular-nums" data-test="gelecek-toplam">
            {{ tl(veri.gelecek.toplam) }}
            <span
              v-if="fark !== 0"
              class="block text-xs font-normal"
              :class="fark < 0 ? 'koyu-yesil' : 'koyu-kirmizi'"
              >{{ fark < 0 ? '↓' : '↑' }} {{ tl(Math.abs(fark)) }}</span
            >
          </span>
          <span class="text-white/75">Bu aydan sonra kalan borç</span>
          <span class="text-right font-semibold tabular-nums"
            >{{ veri.bu_ay.kalan_tahmini ? '~' : '' }}{{ tl(veri.bu_ay.kalan_borc) }}</span
          >
        </div>
        <p v-if="veri.bu_ay.biten_adet" class="koyu-yesil mt-2 text-xs">
          Bu ay {{ veri.bu_ay.biten_adet }} taksit bitiyor.
        </p>
        <p
          v-if="veri.bu_ay.tahmini || veri.gelecek.tahmini"
          class="koyu-kutu koyu-sari mt-2 px-3 py-2 text-xs"
          data-test="tahmin-notu"
        >
          Ekstresi yüklenmemiş kartların taksitleri önceki ekstreden tahmin edildi ("tahmini").
        </p>
      </section>

      <section class="kart p-4" data-test="devreden">
        <div class="mb-1 flex items-baseline justify-between gap-2">
          <h2 class="bolum-etiketi">Geçen aydan kalan</h2>
          <span class="font-semibold tabular-nums">{{ tl(veri.devreden.toplam) }}</span>
        </div>
        <p class="mb-2 text-xs text-surface-500">
          Önceki aylarda başlayıp bu ay da ödenen taksitler ({{ veri.devreden.adet }}).
        </p>
        <ul v-if="veri.devreden.adet" class="divide-y divide-surface-100 text-sm">
          <TaksitSatiri v-for="k in veri.devreden.kalemler" :key="'d' + k.islem_id" :kalem="k" />
        </ul>
        <p v-else class="text-sm text-surface-500">Yok.</p>
      </section>

      <section class="kart p-4" data-test="yeni">
        <div class="mb-1 flex items-baseline justify-between gap-2">
          <h2 class="bolum-etiketi">Bu ay yeni başlayan</h2>
          <span class="font-semibold tabular-nums">{{ tl(veri.yeni.toplam) }}</span>
        </div>
        <p class="mb-2 text-xs text-surface-500">
          İlk taksiti bu ay ödenenler ({{ veri.yeni.adet }}).
        </p>
        <ul v-if="veri.yeni.adet" class="divide-y divide-surface-100 text-sm">
          <TaksitSatiri v-for="k in veri.yeni.kalemler" :key="'y' + k.islem_id" :kalem="k" />
        </ul>
        <p v-else class="text-sm text-surface-500">Yok.</p>
      </section>

      <section class="kart p-4" data-test="gelecek">
        <div class="mb-1 flex items-baseline justify-between gap-2">
          <h2 class="bolum-etiketi">Gelecek ay ödenecek · {{ veri.gelecek.etiket }}</h2>
          <span class="font-semibold tabular-nums">{{ tl(veri.gelecek.toplam) }}</span>
        </div>
        <p class="mb-2 text-xs text-surface-500">
          {{ veri.gelecek.etiket }} ekstresine düşecek taksitler ({{ veri.gelecek.adet }}).
        </p>
        <ul v-if="veri.gelecek.adet" class="divide-y divide-surface-100 text-sm">
          <TaksitSatiri v-for="k in veri.gelecek.kalemler" :key="'g' + k.islem_id" :kalem="k" />
        </ul>
        <p v-else class="text-sm text-surface-500">Gelecek ay taksit yok.</p>
      </section>
    </template>
  </div>
</template>

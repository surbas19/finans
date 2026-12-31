<script setup lang="ts">
import Button from 'primevue/button'
import Skeleton from 'primevue/skeleton'
import AkiskanTutar from '@/components/AkiskanTutar.vue'
import BosDurum from '@/components/BosDurum.vue'
import HesapListesi from '@/components/hesap/HesapListesi.vue'
import HesapFormu from '@/components/HesapFormu.vue'
import SayfaBasligi from '@/components/SayfaBasligi.vue'
import { computed, onMounted, ref } from 'vue'
import { finansApi, type HesapOzeti } from '@/api/finans'
import { useSonIstek } from '@/composables/useSonIstek'
import { isaretliTl, tl } from '@/utils/bicim'

const hesaplar = ref<HesapOzeti[] | null>(null)
const formAcik = ref(false)
const yuklemeHatasi = ref(false)
const sonIstek = useSonIstek()

async function yukle(): Promise<void> {
  yuklemeHatasi.value = false
  try {
    const veri = await sonIstek(() => finansApi.hesaplar())
    if (veri !== undefined) hesaplar.value = veri.hesaplar
  } catch {
    yuklemeHatasi.value = true
  }
}

onMounted(yukle)

/** Genel toplama dahil olmayan hesap (ör. okul adına) listede durur, toplanmaz */
const dahiller = computed(() => (hesaplar.value ?? []).filter((h) => h.toplama_dahil !== false))
const haricSayisi = computed(() => (hesaplar.value?.length ?? 0) - dahiller.value.length)
const toplam = computed(() => dahiller.value.reduce((t, h) => t + h.deger, 0))
const gunluk = computed(() => dahiller.value.reduce((t, h) => t + h.gunluk_degisim, 0))
</script>

<template>
  <div>
    <SayfaBasligi
      baslik="Hesaplar"
      aciklama="Varlıklarınızın durduğu yerler: yatırım hesapları, banka kasası, ev…"
    >
      <template #eylemler>
        <Button label="Hesap ekle" icon="pi pi-plus" @click="formAcik = true" />
      </template>
    </SayfaBasligi>

    <div
      v-if="yuklemeHatasi"
      class="kart flex flex-col items-start gap-3 p-4 text-sm text-surface-700"
      role="alert"
      aria-live="polite"
      data-test="hesap-yukleme-hatasi"
    >
      <p>Hesaplar yüklenemedi. Bağlantınızı kontrol edip yeniden deneyin.</p>
      <Button
        label="Tekrar dene"
        icon="pi pi-refresh"
        severity="secondary"
        outlined
        @click="yukle"
      />
    </div>
    <div v-else-if="hesaplar === null" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
      <Skeleton v-for="n in 4" :key="n" height="6rem" border-radius="1.5rem" />
    </div>
    <BosDurum
      v-else-if="hesaplar.length === 0"
      baslik="Henüz hesap yok"
      aciklama='Ör. "Yatırım hesabım", "Eşimin hesabı", "Banka kasası". Her hesabın varlıklarını ayrı ve toplu görürsünüz.'
      ikon="pi pi-wallet"
    >
      <Button label="Hesap ekle" icon="pi pi-plus" @click="formAcik = true" />
    </BosDurum>
    <template v-else>
      <!-- Toplam (koyu kart): bütün hesapların değeri ve bugünkü değişim -->
      <section
        class="koyu-kart mb-3 flex flex-wrap items-end justify-between gap-3 p-4"
        data-test="hesaplar-toplam"
      >
        <div class="min-w-0 flex-[1_1_10.5rem]">
          <p class="text-sm font-medium text-white/85" data-test="hesaplar-sayisi">
            Toplam · {{ dahiller.length }} hesap<template v-if="haricSayisi">
              ({{ haricSayisi }} hesap hariç)</template
            >
          </p>
          <AkiskanTutar :metin="tl(toplam)" class="font-extrabold" />
        </div>
        <div class="koyu-kutu shrink-0 px-2.5 py-1 text-center">
          <p class="text-xs text-white/80">Bugün</p>
          <p
            class="text-base font-extrabold tabular-nums"
            :class="gunluk < -0.005 ? 'koyu-kirmizi' : 'koyu-yesil'"
          >
            {{ isaretliTl(gunluk) }}
          </p>
        </div>
      </section>
      <section class="kart overflow-hidden">
        <HesapListesi :hesaplar="hesaplar" :genel-toplam="toplam" />
      </section>
    </template>

    <HesapFormu v-model:visible="formAcik" @kaydedildi="yukle" />
  </div>
</template>

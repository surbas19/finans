<script setup lang="ts">
import { onMounted, ref } from 'vue'
import Button from 'primevue/button'
import BolumBasligi from '@/components/BolumBasligi.vue'
import { useUygulamaKurulumu } from '@/composables/useUygulamaKurulumu'
import {
  bekleyenSurum,
  istemciSurumu,
  surumuDenetle,
  uygulamayiGuncelle,
} from '@/utils/surumDenetimi'

/**
 * Profil → "Uygulama": bu cihazdaki sürüm, yeni sürüm varsa haber, "Güncelle" (sayfayı sunucudan yeniden yükler)
 * ve ana ekran simgesinin telefonda kendiliğinden değişmediği durum için kısa yönerge.
 */
const istemci = istemciSurumu()
const { ios } = useUygulamaKurulumu()
const guncelleniyor = ref(false)

onMounted(() => {
  void surumuDenetle().catch(() => undefined)
})

async function guncelle(): Promise<void> {
  guncelleniyor.value = true
  await uygulamayiGuncelle()
}
</script>

<template>
  <section class="kart flex flex-col gap-3 p-5" data-test="surum-karti">
    <BolumBasligi ikon="pi pi-refresh" baslik="Uygulama" renk="var(--p-emerald-500)">
      <span
        v-if="bekleyenSurum"
        class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-800"
        data-test="yeni-surum"
        >Yeni sürüm hazır</span
      >
    </BolumBasligi>
    <p class="text-sm text-surface-600">
      Bu cihazdaki sürüm:
      <span class="font-mono font-semibold text-surface-900" data-test="istemci-surumu">{{
        istemci || 'geliştirme'
      }}</span>
      <template v-if="bekleyenSurum">
        · yeni: <span class="font-mono font-semibold text-surface-900">{{ bekleyenSurum }}</span>
      </template>
    </p>
    <div>
      <Button
        label="Güncelle"
        icon="pi pi-refresh"
        size="small"
        :loading="guncelleniyor"
        data-test="surum-guncelle"
        @click="guncelle"
      />
    </div>
    <p class="text-xs text-surface-500" data-test="simge-yonergesi">
      Ana ekrandaki simge eski kaldıysa telefon onu kendisi yenilemiyordur:
      <template v-if="ios">
        simgeyi ana ekrandan silin, Safari'de bu sayfayı açıp Paylaş → Ana Ekrana Ekle deyin.
      </template>
      <template v-else>
        simgeyi ana ekrandan kaldırın, Chrome'da bu sayfayı açıp menüden (⋮) Uygulamayı yükle / Ana
        ekrana ekle deyin.
      </template>
      Oturumunuz açık kalır.
    </p>
  </section>
</template>

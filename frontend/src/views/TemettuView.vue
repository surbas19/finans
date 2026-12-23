<script setup lang="ts">
import { onMounted, ref } from 'vue'
import Button from 'primevue/button'
import Skeleton from 'primevue/skeleton'
import { useConfirm } from 'primevue/useconfirm'
import { useToast } from 'primevue/usetoast'
import BosDurum from '@/components/BosDurum.vue'
import AkiskanTutar from '@/components/AkiskanTutar.vue'
import IslemListesi from '@/components/IslemListesi.vue'
import TemettuKarti from '@/components/TemettuKarti.vue'
import TemettuPlanFormu from '@/components/TemettuPlanFormu.vue'
import TemettuYattiDialog from '@/components/TemettuYattiDialog.vue'
import { finansApi, type TemettuListesi, type TemettuPlani } from '@/api/finans'
import { hataMesaji } from '@/api/http'
import { tl } from '@/utils/bicim'

/**
 * Portföy → Temettü: önceden planlanan temettüler (yaklaşan en üstte; ödeme gününe 3 gün kalan ve günü geçenler amber
 * rozetli). Her kartta hisse, pay sayısı, pay başına, temettü oranı ve yatacak net para; "Yattı" gerçek temettüye çevirir. Altta yatanlar:
 * bütün temettü işlemleri (plandan ya da hisse satırından doğrudan girilen), satıra dokununca işlem özeti.
 */
const confirm = useConfirm()
const toast = useToast()
const veri = ref<TemettuListesi | null>(null)
const yuklemeHatasi = ref(false)
const formAcik = ref(false)
const duzenlenen = ref<TemettuPlani | null>(null)
const yattiAcik = ref(false)
const yattiPlan = ref<TemettuPlani | null>(null)

async function yukle(): Promise<void> {
  yuklemeHatasi.value = false
  try {
    veri.value = await finansApi.temettuPlanlari()
  } catch {
    yuklemeHatasi.value = true
  }
}
onMounted(yukle)

function planla(): void {
  duzenlenen.value = null
  formAcik.value = true
}
function duzenle(p: TemettuPlani): void {
  duzenlenen.value = p
  formAcik.value = true
}
function yatti(p: TemettuPlani): void {
  yattiPlan.value = p
  yattiAcik.value = true
}
function sil(p: TemettuPlani): void {
  confirm.require({
    header: 'Planı sil',
    message: `${p.varlik.kod} temettü planı silinsin mi?`,
    acceptProps: { label: 'Sil', severity: 'danger' },
    rejectProps: { label: 'Vazgeç', severity: 'secondary', text: true },
    accept: async () => {
      try {
        await finansApi.temettuSil(p.id)
        toast.add({ severity: 'success', summary: 'Plan silindi', life: 3000 })
        await yukle()
      } catch (e) {
        toast.add({ severity: 'error', summary: 'Silinemedi', detail: hataMesaji(e), life: 5000 })
      }
    },
  })
}
</script>

<template>
  <div class="flex flex-col gap-4">
    <div
      v-if="yuklemeHatasi"
      class="kart flex flex-col items-start gap-3 p-4 text-sm text-surface-700"
      role="alert"
      aria-live="polite"
      data-test="temettu-yukleme-hatasi"
    >
      <p>Temettü planları yüklenemedi. Bağlantınızı kontrol edip yeniden deneyin.</p>
      <Button
        label="Tekrar dene"
        icon="pi pi-refresh"
        severity="secondary"
        outlined
        @click="yukle"
      />
    </div>
    <template v-else>
      <!-- Üst kart (koyu): bekleyen net temettü, plan sayıları, planla -->
      <section
        class="koyu-kart flex flex-wrap items-end justify-between gap-3 p-4"
        data-test="temettu-ozeti"
      >
        <div class="min-w-0 flex-[1_1_10.5rem]">
          <p class="text-sm font-medium text-white/85">Bekleyen temettü (net)</p>
          <AkiskanTutar
            :metin="veri ? tl(veri.toplam_net) : '—'"
            class="font-extrabold"
            data-test="temettu-toplam"
          />
          <p v-if="veri" class="mt-0.5 text-xs text-white/75">
            {{ veri.bekleyenler.length }} yaklaşan · {{ veri.yatanlar.length }} yatan
          </p>
        </div>
        <button
          type="button"
          class="koyu-kutu flex shrink-0 items-center gap-1.5 px-3 py-2 text-sm font-semibold hover:bg-white/10"
          data-test="temettu-planla"
          @click="planla"
        >
          <i class="pi pi-plus" /> Temettü planla
        </button>
      </section>

      <Skeleton v-if="!veri" height="9rem" border-radius="1.5rem" />
      <template v-else>
        <section class="flex flex-col gap-3" data-test="temettu-bekleyenler">
          <h2 class="bolum-etiketi">Yaklaşan</h2>
          <BosDurum
            v-if="!veri.bekleyenler.length"
            kucuk
            baslik="Planlı temettü yok"
            aciklama="Pay başına temettü tutarını ve ödeme tarihini girin; günü yaklaşınca Özet'te hatırlatılır."
            ikon="pi pi-calendar"
          />
          <TemettuKarti
            v-for="p in veri.bekleyenler"
            :key="p.id"
            :plan="p"
            @yatti="yatti(p)"
            @duzenle="duzenle(p)"
            @sil="sil(p)"
          />
        </section>
        <section class="flex flex-col gap-3" data-test="temettu-yatanlar">
          <div class="flex items-baseline justify-between gap-2">
            <h2 class="bolum-etiketi">Yatanlar</h2>
            <p
              v-if="veri.yatanlar.length"
              class="text-sm text-surface-600"
              data-test="temettu-bu-yil"
            >
              Bu yıl
              <span class="font-bold text-green-700 tabular-nums">{{ tl(veri.yatan_bu_yil) }}</span>
            </p>
          </div>
          <BosDurum
            v-if="!veri.yatanlar.length"
            kucuk
            baslik="Yatan temettü yok"
            aciklama="Planladığınız temettüye “Yattı” deyince ya da “İşlem ekle”de hisseyi seçip Temettü girince burada görünür."
            ikon="pi pi-wallet"
          />
          <div v-else class="kart px-3 py-1 sm:px-4">
            <IslemListesi :islemler="veri.yatanlar" hesap-goster @silindi="yukle" />
          </div>
        </section>
      </template>

      <TemettuPlanFormu v-model:visible="formAcik" :plan="duzenlenen" @kaydedildi="yukle" />
      <TemettuYattiDialog v-model:visible="yattiAcik" :plan="yattiPlan" @kaydedildi="yukle" />
    </template>
  </div>
</template>

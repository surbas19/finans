<script setup lang="ts">
import { ref } from 'vue'
import Button from 'primevue/button'
import Popover from 'primevue/popover'
import { useToast } from 'primevue/usetoast'
import BorcFormu from '@/components/aile/BorcFormu.vue'
import EkstreYukleDialog from '@/components/aile/EkstreYukleDialog.vue'
import GelirFormu from '@/components/aile/GelirFormu.vue'
import NakitHarcamaFormu from '@/components/aile/NakitHarcamaFormu.vue'
import IslemFormu from '@/components/IslemFormu.vue'
import PortfoyOzetiDialog from '@/components/PortfoyOzetiDialog.vue'
import TasarrufFormu from '@/components/aile/TasarrufFormu.vue'
import { aileApi, type GelirKaynagi } from '@/api/aile'
import { hataMesaji } from '@/api/http'
import { useAileStore } from '@/stores/aile'

/**
 * Hızlı işlemler: üst çubuktaki ⚡ düğmesi küçük bir pop-up menü açar; seçilen işlemin formu bulunulan sayfadan
 * bağımsız, hemen açılır. Menü bir listeden üretilir: yeni işlem eklemek için `HIZLI_ISLEMLER`'e bir satır ve
 * aşağıdaki şablona formu eklemek yeter. Kayıttan sonra `kaydedildi` olayı yayılır (açık sayfa yenilenir).
 */
export type HizliIslemAdi =
  | 'nakit-harcama'
  | 'gelir-ekle'
  | 'portfoy-islem'
  | 'ekstre-yukle'
  | 'tasarruf'
  | 'borc-alacak'
  | 'portfoy-ozeti'

export interface HizliIslem {
  ad: HizliIslemAdi
  etiket: string
  aciklama: string
  ikon: string
}

const HIZLI_ISLEMLER: HizliIslem[] = [
  {
    ad: 'nakit-harcama',
    etiket: 'Nakit harcama',
    aciklama: 'Kartsız gideri hemen yaz',
    ikon: 'pi pi-wallet',
  },
  {
    ad: 'gelir-ekle',
    etiket: 'Gelir ekle',
    aciklama: 'Maaş, ek ders ve diğerleri',
    ikon: 'pi pi-plus-circle',
  },
  {
    ad: 'portfoy-islem',
    etiket: 'Portföy işlemi',
    aciklama: 'Alış, satış ya da elde olan',
    ikon: 'pi pi-arrow-right-arrow-left',
  },
  {
    ad: 'ekstre-yukle',
    etiket: 'Ekstre yükle',
    aciklama: 'PDF ya da yapay zekâ JSON’u',
    ikon: 'pi pi-upload',
  },
  {
    ad: 'tasarruf',
    etiket: 'Tasarruf',
    aciklama: 'Altın, döviz, hisse alımı',
    ikon: 'pi pi-money-bill',
  },
  {
    ad: 'borc-alacak',
    etiket: 'Borç / alacak',
    aciklama: 'Kime verdiniz, kimden aldınız',
    ikon: 'pi pi-users',
  },
  {
    ad: 'portfoy-ozeti',
    etiket: 'Portföy özeti',
    aciklama: 'Hesaplar, adet ve değerler',
    ikon: 'pi pi-chart-pie',
  },
]

/** `dugmesiz`: kendi ⚡ düğmesi çizilmez; menüyü dışarıdaki düğme (alt çubuktaki + ) `ac` ile açar */
defineProps<{ dugmesiz?: boolean }>()
const emit = defineEmits<{ kaydedildi: [] }>()

const aile = useAileStore()
const toast = useToast()
const menu = ref<InstanceType<typeof Popover> | null>(null)

const giderAcik = ref(false)
const tasarrufAcik = ref(false)
const ekstreAcik = ref(false)
const gelirAcik = ref(false)
const borcAcik = ref(false)
const ozetAcik = ref(false)
const portfoyIslemAcik = ref(false)
const gelirKaynaklari = ref<GelirKaynagi[]>([])
const yukleniyor = ref<HizliIslemAdi | null>(null)

function ac(olay: Event): void {
  menu.value?.toggle(olay)
}
defineExpose({ ac })

/** Seçilen işlemin formu: gereken veri yüklenir (önbellekli), sonra pencere açılır */
async function sec(islem: HizliIslem): Promise<void> {
  menu.value?.hide()
  if (islem.ad === 'portfoy-ozeti') {
    ozetAcik.value = true

    return
  }
  if (islem.ad === 'portfoy-islem') {
    portfoyIslemAcik.value = true

    return
  }
  yukleniyor.value = islem.ad
  try {
    await aile.yukle()
    if (islem.ad === 'nakit-harcama') {
      giderAcik.value = true
    } else if (islem.ad === 'gelir-ekle') {
      gelirKaynaklari.value = await aileApi.kaynaklar()
      gelirAcik.value = true
    } else if (islem.ad === 'borc-alacak') {
      borcAcik.value = true
    } else if (islem.ad === 'tasarruf') {
      tasarrufAcik.value = true
    } else {
      ekstreAcik.value = true
    }
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Açılamadı', detail: hataMesaji(e), life: 5000 })
  } finally {
    yukleniyor.value = null
  }
}
</script>

<template>
  <Button
    v-if="!dugmesiz"
    icon="pi pi-bolt"
    text
    rounded
    aria-label="Hızlı işlemler"
    title="Hızlı işlemler"
    aria-haspopup="true"
    data-test="hizli-dugme"
    @click="ac"
  />
  <Popover ref="menu" class="hizli-menu" data-test="hizli-menu">
    <div class="flex max-h-[70dvh] w-60 flex-col gap-0.5 overflow-y-auto" role="menu" aria-label="Hızlı işlemler">
      <p class="px-2 pt-0.5 pb-1.5 text-sm font-bold text-surface-900">Hızlı işlemler</p>
      <button
        v-for="i in HIZLI_ISLEMLER"
        :key="i.ad"
        type="button"
        role="menuitem"
        class="flex min-h-12 items-center gap-3 rounded-xl px-2 py-1.5 text-left transition-colors hover:bg-primary-50 focus-visible:outline-2 focus-visible:outline-primary-500 active:scale-[0.98] disabled:opacity-60"
        :disabled="yukleniyor !== null"
        :data-test="`hizli-${i.ad}`"
        @click="sec(i)"
      >
        <span
          class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-700"
        >
          <i :class="[i.ikon, yukleniyor === i.ad ? 'pi pi-spin pi-spinner' : '']" />
        </span>
        <span class="min-w-0">
          <span class="block text-sm font-bold text-surface-900">{{ i.etiket }}</span>
          <span class="block text-xs leading-tight text-surface-500">{{ i.aciklama }}</span>
        </span>
      </button>
    </div>
  </Popover>

  <NakitHarcamaFormu v-model:visible="giderAcik" @kaydedildi="emit('kaydedildi')" />
  <BorcFormu v-model:visible="borcAcik" @kaydedildi="emit('kaydedildi')" />
  <TasarrufFormu v-model:visible="tasarrufAcik" @kaydedildi="emit('kaydedildi')" />
  <EkstreYukleDialog v-model:visible="ekstreAcik" />
  <PortfoyOzetiDialog v-model:visible="ozetAcik" />
  <GelirFormu
    v-model:visible="gelirAcik"
    :kaynaklar="gelirKaynaklari"
    @kaydedildi="emit('kaydedildi')"
  />
  <IslemFormu v-model:visible="portfoyIslemAcik" @kaydedildi="emit('kaydedildi')" />
</template>

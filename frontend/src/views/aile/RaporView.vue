<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import Button from 'primevue/button'
import Skeleton from 'primevue/skeleton'
import { useToast } from 'primevue/usetoast'
import AkiskanTutar from '@/components/AkiskanTutar.vue'
import BosDurum from '@/components/BosDurum.vue'
import AySecici from '@/components/aile/AySecici.vue'
import { aileApi, type RaporBicimi, type RaporOzeti } from '@/api/aile'
import { hataMesaji } from '@/api/http'
import { tl } from '@/utils/bicim'
import { buAy } from '@/utils/donem'
import { dosyaKaydet } from '@/utils/dosyaKaydet'

/**
 * Raporlar (kullanıcı seçimi 2026-12-28 "Bölüm bölüm"): seçilen ay, yıl ya da bütün kayıtların işlem işlem dökümü PDF ya
 * da MD dosyası olarak verilir. Sayfa dosyada ne olduğunu özetler; satırlar dosyadadır. Dönem işlem tarihine göredir
 * (Bütçe ekranı kartı ekstre ayına göre toplar).
 */
type Tur = 'ay' | 'yil' | 'tumu'
const TURLER: { tur: Tur; ad: string }[] = [
  { tur: 'ay', ad: 'Ay' },
  { tur: 'yil', ad: 'Yıl' },
  { tur: 'tumu', ad: 'Tümü' },
]
const IKONLAR: Record<string, string> = {
  gelirler: 'pi-arrow-down-left',
  kart: 'pi-credit-card',
  ekstreler: 'pi-file',
  faturalar: 'pi-file-check',
  duzenli: 'pi-sync',
  nakit: 'pi-money-bill',
  'ev-nakdi': 'pi-home',
  tasarruf: 'pi-wallet',
  portfoy: 'pi-chart-line',
  temettu: 'pi-sparkles',
  borclar: 'pi-users',
  zekat: 'pi-heart',
  silinenler: 'pi-history',
}

const toast = useToast()
const tur = ref<Tur>('ay')
const ay = ref(buAy())
const buYil = new Date().getFullYear()
const yil = ref(buYil)
const aralik = computed<[string, string] | []>(() => {
  if (tur.value === 'ay') return [ay.value, ay.value]
  if (tur.value === 'yil') return [`${yil.value}-01`, `${yil.value}-12`]

  return []
})

const veri = ref<RaporOzeti | null>(null)
const yukleniyor = ref(false)
const yuklemeHatasi = ref(false)

async function yukle(): Promise<void> {
  const istenen = aralik.value
  yukleniyor.value = true
  const v = await aileApi.rapor(...istenen).catch(() => null)
  if (istenen !== aralik.value) return // bu arada başka dönem seçildi
  if (v) veri.value = v
  yuklemeHatasi.value = !v
  yukleniyor.value = false
}

const hazirlanan = ref<RaporBicimi | null>(null)
/** iPhone'da dosya geç hazırlandıysa paylaş penceresi için ikinci dokunuş gerekir */
const bekleyenDosya = ref<File | null>(null)

watch(
  aralik,
  () => {
    bekleyenDosya.value = null
    void yukle()
  },
  { immediate: true },
)

async function indir(bicim: RaporBicimi): Promise<void> {
  if (!veri.value || hazirlanan.value) return
  hazirlanan.value = bicim
  bekleyenDosya.value = null
  const ad = `${veri.value.dosya}.${bicim}`
  try {
    const icerik = await aileApi.raporDosyasi(bicim, ...aralik.value)
    await kaydet(
      new File([icerik], ad, { type: bicim === 'pdf' ? 'application/pdf' : 'text/markdown' }),
    )
  } catch (e) {
    toast.add({
      severity: 'error',
      summary: 'Rapor hazırlanamadı',
      detail: hataMesaji(e),
      life: 5000,
    })
  } finally {
    hazirlanan.value = null
  }
}

async function kaydet(dosya: File): Promise<void> {
  const sonuc = await dosyaKaydet(dosya)
  bekleyenDosya.value = sonuc === 'dokunus' ? dosya : null
  if (sonuc === 'kaydedildi') {
    toast.add({ severity: 'success', summary: 'Rapor hazır', detail: dosya.name, life: 4000 })
  }
}
</script>

<template>
  <div class="flex flex-col gap-4" data-test="raporlar">
    <div class="flex flex-col gap-1">
      <div class="grid grid-cols-3 gap-1.5" role="group" aria-label="Rapor dönemi">
        <button
          v-for="t in TURLER"
          :key="t.tur"
          type="button"
          class="hap-sekme justify-center"
          :aria-pressed="tur === t.tur"
          :data-test="`rapor-tur-${t.tur}`"
          @click="tur = t.tur"
        >
          {{ t.ad }}
        </button>
      </div>
      <!-- Üç seçimde de aynı yükseklik: sayfa zıplamaz -->
      <AySecici v-if="tur === 'ay'" v-model="ay" />
      <div v-else class="flex h-[50px] items-center justify-center gap-2" data-test="rapor-yil">
        <template v-if="tur === 'yil'">
          <Button
            icon="pi pi-chevron-left"
            text
            rounded
            size="small"
            severity="secondary"
            aria-label="Önceki yıl"
            @click="yil--"
          />
          <span class="min-w-[4rem] text-center font-semibold text-surface-900">{{ yil }}</span>
          <Button
            icon="pi pi-chevron-right"
            text
            rounded
            size="small"
            severity="secondary"
            aria-label="Sonraki yıl"
            :disabled="yil >= buYil"
            @click="yil++"
          />
        </template>
        <span v-else class="text-sm text-surface-600">İlk kayıttan bugüne kadar</span>
      </div>
    </div>

    <div
      v-if="yuklemeHatasi"
      class="kart flex flex-col items-start gap-3 p-4 text-sm text-surface-700"
      role="alert"
      data-test="rapor-yukleme-hatasi"
    >
      <p>Rapor yüklenemedi. Bağlantınızı kontrol edip yeniden deneyin.</p>
      <Button
        label="Tekrar dene"
        icon="pi pi-refresh"
        severity="secondary"
        outlined
        :loading="yukleniyor"
        @click="yukle"
      />
    </div>
    <div v-else-if="!veri" class="flex flex-col gap-4">
      <Skeleton height="9rem" border-radius="1.5rem" />
      <Skeleton height="16rem" border-radius="1.5rem" />
    </div>
    <!-- Dönem değişirken eski özet soluk durur -->
    <div
      v-else
      class="flex flex-col gap-4 transition-opacity motion-reduce:transition-none"
      :class="{ 'opacity-50': yukleniyor }"
      :aria-busy="yukleniyor"
    >
      <section class="koyu-kart flex flex-col gap-3 p-4 sm:p-5" data-test="rapor-ozeti">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3">
          <h2 class="text-xl font-extrabold">{{ veri.donem }}</h2>
          <span class="text-sm text-white/85" data-test="rapor-kayit">{{ veri.kayit }} kayıt</span>
        </div>
        <dl class="grid gap-1.5 sm:grid-cols-3 sm:gap-2">
          <div
            v-for="k in [
              { ad: 'Gelir', tutar: veri.gelir },
              { ad: 'Gider', tutar: veri.gider },
              { ad: 'Tasarruf', tutar: veri.tasarruf },
            ]"
            :key="k.ad"
            class="koyu-kutu flex min-w-0 items-center gap-3 px-3 py-2 sm:block"
          >
            <dt class="text-sm text-white/85 sm:text-xs">{{ k.ad }}</dt>
            <dd class="min-w-0 flex-1 text-right sm:text-left">
              <AkiskanTutar :metin="tl(k.tutar)" boyut="kutu" class="font-bold" />
            </dd>
          </div>
        </dl>
        <p class="text-xs text-white/80">
          İşlem tarihine göredir. Bütçe kartları ekstre ayına göre topladığından oradaki gider
          farklı olabilir.
        </p>
      </section>

      <BosDurum
        v-if="!veri.kayit"
        class="kart"
        baslik="Bu dönemde kayıt yok"
        aciklama="Başka bir ay ya da yıl seçin."
        ikon="pi pi-file"
      />
      <template v-else>
        <div class="flex flex-col gap-2">
          <div class="grid grid-cols-2 gap-2">
            <Button
              label="PDF indir"
              icon="pi pi-file-pdf"
              :loading="hazirlanan === 'pdf'"
              :disabled="yukleniyor || hazirlanan !== null"
              data-test="rapor-pdf"
              @click="indir('pdf')"
            />
            <Button
              label="MD indir"
              icon="pi pi-align-left"
              severity="secondary"
              outlined
              :loading="hazirlanan === 'md'"
              :disabled="yukleniyor || hazirlanan !== null"
              data-test="rapor-md"
              @click="indir('md')"
            />
          </div>
          <div
            v-if="bekleyenDosya"
            class="kart flex items-center justify-between gap-3 p-3 text-sm"
            role="status"
            data-test="rapor-bekleyen"
          >
            <span class="min-w-0 break-words text-surface-700"
              >Dosya hazır: {{ bekleyenDosya.name }}</span
            >
            <Button
              label="Kaydet"
              icon="pi pi-share-alt"
              size="small"
              class="shrink-0"
              @click="kaydet(bekleyenDosya)"
            />
          </div>
          <p class="text-xs text-surface-500">
            PDF saklamak ve yazdırmak içindir; MD, başka uygulamaya yapıştırılabilen düz metindir.
          </p>
        </div>

        <section class="kart p-4 sm:p-5" data-test="rapor-bolumler">
          <h2 class="bolum-etiketi mb-1">Raporda olanlar</h2>
          <ul class="divide-y divide-surface-100">
            <li v-for="b in veri.bolumler" :key="b.id" class="flex items-center gap-3 py-3">
              <span class="ikon-kutusu size-9 shrink-0"
                ><i class="pi" :class="IKONLAR[b.id] ?? 'pi-list'" aria-hidden="true"
              /></span>
              <span class="min-w-0 flex-1">
                <span class="block font-semibold text-surface-900">{{ b.baslik }}</span>
                <span class="block text-xs text-surface-500"
                  >{{ b.kayit }} kayıt{{ b.aciklama ? ` · ${b.aciklama}` : '' }}</span
                >
              </span>
              <span
                v-if="b.toplam !== null"
                class="font-semibold whitespace-nowrap text-surface-900 tabular-nums"
                >{{ tl(b.toplam) }}</span
              >
            </li>
          </ul>
        </section>
      </template>
    </div>
  </div>
</template>

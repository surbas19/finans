<script setup lang="ts">
import BolumBasligi from '@/components/BolumBasligi.vue'
import KartEtiketi from '@/components/aile/KartEtiketi.vue'
import { computed, onMounted, ref } from 'vue'
import Button from 'primevue/button'
import Skeleton from 'primevue/skeleton'
import Tag from 'primevue/tag'
import { useConfirm } from 'primevue/useconfirm'
import { useToast } from 'primevue/usetoast'
import { hataMesaji } from '@/api/http'
import BosDurum from '@/components/BosDurum.vue'
import ElleEkstreDialog from '@/components/aile/ElleEkstreDialog.vue'
import EkstreYukleDialog from '@/components/aile/EkstreYukleDialog.vue'
import { aileApi, type AiCalisma, type Ekstre, type HesapEkstresi } from '@/api/aile'
import { useAileStore } from '@/stores/aile'
import { tarih } from '@/utils/bicim'

/**
 * Ekstre aktarım merkezi: kart ekstreleri (inceleme bekleyen / onaylı, yapay zekâ ile okunanlar) ve banka hesabı
 * ekstreleri (yalnızca önizleme), durumlarıyla; yükleme (tür seçimi, yapay zekâ onayı).
 */
const aile = useAileStore()
const confirm = useConfirm()
const toast = useToast()
const ekstreler = ref<Ekstre[] | null>(null)
const hesaplar = ref<(HesapEkstresi & { ai_calisma: AiCalisma | null })[]>([])
const yuklemeHatasi = ref(false)
const yukleAcik = ref(false)
const elleAcik = ref(false)
const yukleTuru = ref<'kart' | 'banka' | 'yapistir'>('kart')

async function yukle(): Promise<void> {
  yuklemeHatasi.value = false
  try {
    await aile.yukle()
    const [e, h] = await Promise.all([aileApi.ekstreler(), aileApi.hesapEkstreleri()])
    ekstreler.value = e
    hesaplar.value = h
  } catch {
    yuklemeHatasi.value = true
  }
}
onMounted(yukle)

/** İnceleme bekleyen (taslak) ekstreyi siler; satırları ve PDF'i de gider */
function ekstreSil(e: Ekstre): void {
  confirm.require({
    header: 'Ekstreyi sil',
    message: `${e.donem_etiketi ?? 'Bu ekstre'} silinsin mi? Satırları ve PDF dosyası da silinir.`,
    acceptProps: { label: 'Sil', severity: 'danger' },
    rejectProps: { label: 'Vazgeç', severity: 'secondary', text: true },
    accept: async () => {
      try {
        await aileApi.ekstreSil(e.id)
        ekstreler.value = (ekstreler.value ?? []).filter((x) => x.id !== e.id)
        toast.add({ severity: 'success', summary: 'Ekstre silindi', life: 3000 })
      } catch (hata) {
        toast.add({
          severity: 'error',
          summary: 'Silinemedi',
          detail: hataMesaji(hata),
          life: 5000,
        })
      }
    },
  })
}

const aiAcik = computed(() => aile.hane?.yetenekler?.ai_acik ?? false)

function ac(tur: 'kart' | 'banka' | 'yapistir'): void {
  yukleTuru.value = tur
  yukleAcik.value = true
}

function hesapDurumu(h: HesapEkstresi & { ai_calisma: AiCalisma | null }): {
  etiket: string
  renk: 'info' | 'success' | 'danger' | 'secondary'
} {
  if (h.ai_calisma?.etkin) return { etiket: 'Analiz ediliyor', renk: 'info' }
  if (h.durum === 'onizleme') return { etiket: 'Önizleme', renk: 'success' }
  if (h.ai_calisma?.durum === 'hata' || h.ai_calisma?.durum === 'iptal')
    return { etiket: 'Okunamadı', renk: 'danger' }

  return { etiket: 'Bekliyor', renk: 'secondary' }
}
</script>

<template>
  <div class="flex flex-col gap-4">
    <!-- Ekstre ekle: koyu kart (tasarım dili), üç yol -->
    <section class="koyu-kart flex flex-col gap-3 p-5" data-test="ekstre-ekle">
      <div>
        <h2 class="text-lg font-extrabold">Ekstre ekle</h2>
        <p class="text-sm text-white/75">
          PDF yükleyin, dış yapay zekâdan JSON yapıştırın ya da yalnız tutarı girin.
        </p>
      </div>
      <div class="grid gap-2 sm:grid-cols-2">
        <button
          type="button"
          class="koyu-kutu flex items-center gap-2 px-3 py-2.5 text-left text-sm font-semibold transition-colors hover:bg-white/10 disabled:opacity-50 !border-primary-400 !bg-primary-500 hover:!bg-primary-600"
          :disabled="!aile.kartlar.length"
          @click="ac('kart')"
        >
          <i class="pi pi-upload" aria-hidden="true" /> Kart ekstresi yükle
        </button>
        <!-- Dış yapay zekâ: sunucuda OpenAI anahtarı gerekmez -->
        <button
          type="button"
          class="koyu-kutu flex items-center gap-2 px-3 py-2.5 text-left text-sm font-semibold transition-colors hover:bg-white/10 disabled:opacity-50"
          :disabled="!aile.kartlar.length"
          data-test="dis-ai-ekstre"
          @click="ac('yapistir')"
        >
          <i class="pi pi-clipboard" aria-hidden="true" /> Dış yapay zekâ (JSON)
        </button>
        <button
          type="button"
          class="koyu-kutu flex items-center gap-2 px-3 py-2.5 text-left text-sm font-semibold transition-colors hover:bg-white/10 disabled:opacity-50"
          :disabled="!aile.kartlar.length"
          data-test="elle-ekstre"
          @click="elleAcik = true"
        >
          <i class="pi pi-pencil" aria-hidden="true" /> Tutarla ekstre gir
        </button>
        <button
          v-if="aiAcik"
          type="button"
          class="koyu-kutu flex items-center gap-2 px-3 py-2.5 text-left text-sm font-semibold transition-colors hover:bg-white/10 disabled:opacity-50"
          @click="ac('banka')"
        >
          <i class="pi pi-building-columns" aria-hidden="true" /> Banka hesabı ekstresi
        </button>
      </div>
    </section>

    <div
      v-if="yuklemeHatasi"
      class="kart flex flex-col items-start gap-3 p-4 text-sm text-surface-700"
      role="alert"
      aria-live="polite"
      data-test="ekstreler-yukleme-hatasi"
    >
      <p>Ekstreler yüklenemedi. Bağlantınızı kontrol edip yeniden deneyin.</p>
      <Button label="Tekrar dene" icon="pi pi-refresh" severity="secondary" outlined @click="yukle" />
    </div>
    <div v-else-if="ekstreler === null" class="flex flex-col gap-3">
      <Skeleton v-for="n in 3" :key="n" height="4.5rem" border-radius="1.5rem" />
    </div>
    <template v-else>
      <section class="kart p-4 sm:p-5" data-test="kart-ekstreleri">
        <BolumBasligi ikon="pi pi-credit-card" baslik="Kart ekstreleri" class="mb-2" />
        <BosDurum
          v-if="!ekstreler.length"
          kucuk
          baslik="Henüz ekstre yok"
          aciklama="Kredi kartı ekstresinin PDF'ini yükleyin; satırlar incelemenize açılır."
          ikon="pi pi-file-pdf"
        />
        <ul v-else class="divide-y divide-surface-100">
          <li v-for="e in ekstreler" :key="e.id" class="flex items-center gap-1">
            <RouterLink
              :to="{ name: 'aile-ekstre', params: { id: e.id } }"
              class="flex min-w-0 flex-1 items-center gap-3 py-3"
            >
              <span class="min-w-0 flex-1">
                <span class="block truncate font-semibold text-surface-900"
                  ><KartEtiketi :kart-id="e.kart_id" /> ·
                  {{ e.donem_etiketi ?? 'Dönem okunamadı' }}</span
                >
                <span class="block truncate text-xs text-surface-500"
                  >{{ e.satir_sayisi ?? 0 }} satır<template v-if="e.denetim?.ai?.harici">
                    · harici JSON ile okundu</template
                  ><template v-else-if="e.banka_profili === 'ai'"> · yapay zekâ okudu</template
                  ><template v-if="e.olusturuldu"> · {{ tarih(e.olusturuldu) }}</template></span
                >
              </span>
              <Tag
                :value="e.durum === 'taslak' ? 'İnceleme bekliyor' : 'Onaylandı'"
                :severity="e.durum === 'taslak' ? 'warn' : 'success'"
              />
            </RouterLink>
            <Button
              v-if="e.durum === 'taslak'"
              icon="pi pi-trash"
              severity="danger"
              text
              rounded
              size="small"
              aria-label="Ekstreyi sil"
              title="Ekstreyi sil"
              data-test="ekstre-sil"
              @click="ekstreSil(e)"
            />
          </li>
        </ul>
      </section>

      <section
        v-if="aiAcik || hesaplar.length"
        class="kart p-4 sm:p-5"
        data-test="hesap-ekstreleri"
      >
        <BolumBasligi
          ikon="pi pi-building-columns"
          baslik="Banka hesabı ekstreleri"
          renk="var(--p-sky-500)"
          class="mb-2"
        />
        <p class="mb-2 text-xs text-surface-500">
          Yalnızca önizleme: işlemler ve bakiye denetimi görünür, Bütçe'ye aktarılmaz.
        </p>
        <BosDurum
          v-if="!hesaplar.length"
          kucuk
          baslik="Önizleme yok"
          aciklama="Banka hesabı ekstresini yükleyin; yapay zekâ okur, bakiyeyi denetler."
          ikon="pi pi-building-columns"
        />
        <ul v-else class="divide-y divide-surface-100">
          <li v-for="h in hesaplar" :key="h.id">
            <RouterLink
              :to="{ name: 'aile-hesap-ekstresi', params: { id: h.id } }"
              class="flex items-center gap-3 py-3"
            >
              <span class="min-w-0 flex-1">
                <span class="block truncate font-semibold text-surface-900">{{
                  h.banka_adi ?? h.dosya_adi ?? 'Banka hesabı'
                }}</span>
                <span class="block truncate text-xs text-surface-500">
                  <template v-if="h.donem_baslangic || h.donem_bitis"
                    >{{ h.donem_baslangic ? tarih(h.donem_baslangic) : '?' }} –
                    {{ h.donem_bitis ? tarih(h.donem_bitis) : '?' }}</template
                  ><template v-else>{{ h.dosya_adi }}</template>
                </span>
              </span>
              <Tag :value="hesapDurumu(h).etiket" :severity="hesapDurumu(h).renk" />
            </RouterLink>
          </li>
        </ul>
      </section>
    </template>

    <EkstreYukleDialog v-model:visible="yukleAcik" :baslangic-turu="yukleTuru" />
    <ElleEkstreDialog v-model:visible="elleAcik" />
  </div>
</template>

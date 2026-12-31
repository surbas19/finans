<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import { useToast } from 'primevue/usetoast'
import BolumBasligi from '@/components/BolumBasligi.vue'
import { aileApi } from '@/api/aile'
import { hataMesaji } from '@/api/http'
import { useSiraTasima } from '@/composables/useSiraTasima'
import { useAileStore } from '@/stores/aile'

/**
 * Bütçe ayarları → Gelir türleri: ekle, sil, sırala. Sıra hanenindir ve bütün gelir formlarında geçerlidir (yeni gelirde
 * en üstteki tür seçili gelir). Tutamaktan sürüklenir (klavyede ↑ ↓) ya da ok düğmeleriyle taşınır; hemen kaydedilir.
 */
const aile = useAileStore()
const toast = useToast()
const yeni = ref('')

/** Art arda taşımalar sırayla gider: sunucuda son hâl kalsın */
let kuyruk: Promise<unknown> = Promise.resolve()
const { sira, suruklenen, ogeler, tutamakBas, tutamakKaydir, tutamakBirak, adim, klavye } =
  useSiraTasima(() => {
    const idler = [...sira.value]
    const harita = new Map(aile.gelirTurleri.map((t) => [t.id, t]))
    aile.gelirTurleri = idler.map((id) => harita.get(id)).filter((t) => t !== undefined)
    kuyruk = kuyruk.then(async () => {
      try {
        await aileApi.gelirTuruSirala(idler)
      } catch (e) {
        hata('Sıra kaydedilemedi', e)
        await aile.yukle(true).catch(() => {})
      }
    })
  })

watch(
  () => aile.gelirTurleri.map((t) => t.id),
  (idler) => {
    if (suruklenen.value === null) sira.value = idler
  },
  { immediate: true },
)
const turler = computed(() => {
  const harita = new Map(aile.gelirTurleri.map((t) => [t.id, t]))

  return sira.value.map((id) => harita.get(id)).filter((t) => t !== undefined)
})

function hata(baslik: string, e: unknown): void {
  toast.add({ severity: 'error', summary: baslik, detail: hataMesaji(e), life: 5000 })
}

async function ekle(): Promise<void> {
  try {
    aile.gelirTurleri.push(await aileApi.gelirTuruEkle(yeni.value.trim()))
    yeni.value = ''
    toast.add({ severity: 'success', summary: 'Gelir türü eklendi', life: 2500 })
  } catch (e) {
    hata('Yapılamadı', e)
  }
}

async function sil(id: number): Promise<void> {
  try {
    await aileApi.gelirTuruSil(id)
    aile.gelirTurleri = aile.gelirTurleri.filter((t) => t.id !== id)
    toast.add({ severity: 'success', summary: 'Gelir türü silindi', life: 2500 })
  } catch (e) {
    hata('Yapılamadı', e)
  }
}
</script>

<template>
  <section class="kart p-4 sm:p-5" data-test="gelir-turleri">
    <BolumBasligi
      ikon="pi pi-arrow-down-left"
      baslik="Gelir türleri"
      renk="var(--p-emerald-500)"
      class="mb-2"
    />
    <p class="mb-2 text-xs text-surface-500">
      Gelir girerken türler bu sırayla çıkar, en üstteki seçili gelir. Taşımak için tutamaktan
      sürükleyin ya da oklara basın. Gelirde kullanılan tür silinmez.
    </p>
    <ul class="divide-y divide-surface-100">
      <li
        v-for="(t, i) in turler"
        :key="t.id"
        ref="ogeler"
        class="flex items-center gap-1 bg-surface-0"
        :class="
          suruklenen === t.id ? 'relative z-10 rounded-xl shadow-lg ring-2 ring-primary-300' : ''
        "
        data-test="gelir-turu"
      >
        <button
          type="button"
          class="-ml-2 flex size-11 shrink-0 cursor-grab touch-none items-center justify-center rounded-lg text-surface-400 active:cursor-grabbing"
          :aria-label="`${t.ad} sırasını değiştir (yukarı / aşağı ok)`"
          data-test="gelir-turu-tutamak"
          @pointerdown="tutamakBas($event, t.id)"
          @pointermove="tutamakKaydir"
          @pointerup="tutamakBirak"
          @pointercancel="tutamakBirak"
          @keydown="klavye($event, t.id)"
        >
          <i class="pi pi-bars" aria-hidden="true" />
        </button>
        <span class="min-w-0 flex-1 truncate text-sm font-medium text-surface-900">{{ t.ad }}</span>
        <button
          type="button"
          class="flex size-11 shrink-0 items-center justify-center rounded-full text-surface-600 hover:bg-surface-100 disabled:opacity-30"
          :disabled="i === 0"
          :aria-label="`${t.ad} yukarı`"
          data-test="gelir-turu-yukari"
          @click="adim($event, t.id, -1)"
        >
          <i class="pi pi-arrow-up text-sm" aria-hidden="true" />
        </button>
        <button
          type="button"
          class="flex size-11 shrink-0 items-center justify-center rounded-full text-surface-600 hover:bg-surface-100 disabled:opacity-30"
          :disabled="i === turler.length - 1"
          :aria-label="`${t.ad} aşağı`"
          data-test="gelir-turu-asagi"
          @click="adim($event, t.id, 1)"
        >
          <i class="pi pi-arrow-down text-sm" aria-hidden="true" />
        </button>
        <button
          type="button"
          class="-mr-2 flex size-11 shrink-0 items-center justify-center rounded-full text-surface-500 hover:bg-red-50 hover:text-red-600"
          :aria-label="`${t.ad} türünü sil`"
          @click="sil(t.id)"
        >
          <i class="pi pi-times text-sm" aria-hidden="true" />
        </button>
      </li>
    </ul>
    <form class="mt-2 flex gap-2" @submit.prevent="ekle">
      <InputText
        v-model="yeni"
        placeholder="Yeni tür (ör. Ek ders, Burs)"
        maxlength="40"
        class="min-w-0 flex-1"
        aria-label="Yeni gelir türü"
      />
      <Button
        type="submit"
        icon="pi pi-plus"
        label="Ekle"
        severity="secondary"
        outlined
        :disabled="yeni.trim().length < 2"
      />
    </form>
  </section>
</template>

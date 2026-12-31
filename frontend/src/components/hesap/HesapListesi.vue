<script setup lang="ts">
import Tag from 'primevue/tag'
import { HESAP_TURLERI, type HesapOzeti } from '@/api/finans'
import KisiEtiketi from '@/components/KisiEtiketi.vue'
import { useAuthStore } from '@/stores/auth'
import { degisimRengi, sayi, tl } from '@/utils/bicim'
import { hesapRengi } from '@/utils/halka'
import { pay, payMetni } from '@/utils/varlikGorunumu'

/**
 * Hesap listesi (Portföy Özet "Hesaplarım" ve Hesaplar sayfası): her satır hesap detayına gider. Solda hesabın renginde
 * ikon kutusu, ad, tür · varlık sayısı (hanede başkasının hesabıysa sahibi), altında genel toplamdaki payı çubuk; sağda
 * değer, bugünkü değişim ve ›. Genel toplama dahil olmayan hesap "Hariç" etiketlidir, payı yazılmaz. Hesap detayı tasarımıyla aynı dil (En Değerli satırları).
 */
const props = defineProps<{ hesaplar: HesapOzeti[]; genelToplam: number }>()
const auth = useAuthStore()

const payi = (h: HesapOzeti) => pay(h.deger, props.genelToplam)
/** Pay çubuğunun genişliği (%): çok küçük pay da görünsün */
const cubuk = (p: number | null) => Math.max(4, Math.min(100, p ?? 0))

function gunlukMetni(h: HesapOzeti): string {
  const y = h.gunluk_yuzde
  if (y === null || y === undefined) return '—'
  const m = sayi(Math.abs(y))
  return `${y >= 0.05 ? '+' : y <= -0.05 ? '-' : ''}%${m}`
}
</script>

<template>
  <ul class="divide-y divide-surface-100" data-test="hesap-listesi">
    <li v-for="h in hesaplar" :key="h.id">
      <RouterLink
        :to="{ name: 'hesap', params: { id: h.id } }"
        class="flex items-center gap-3 px-3 py-3 transition-colors hover:bg-surface-50 sm:px-4"
        data-test="hesap-satiri"
      >
        <span
          class="ikon-kutusu size-11 text-lg"
          :style="{ '--ikon-renk': `var(${hesapRengi(h)})` }"
        >
          <i :class="HESAP_TURLERI[h.tur].ikon" />
        </span>
        <span class="min-w-0 flex-1">
          <span class="block truncate text-sm leading-tight font-extrabold text-surface-900">{{
            h.ad
          }}</span>
          <span class="block truncate text-xs text-surface-500">
            {{ HESAP_TURLERI[h.tur].etiket }} · {{ h.varlik_sayisi }} varlık
            <template v-if="h.sahip_ad && h.sahip_id !== auth.kullanici?.id">
              · <KisiEtiketi :kisi="{ ad: h.sahip_ad, resim: h.sahip_resim }" />
            </template>
          </span>
          <span
            v-if="h.toplama_dahil === false"
            class="mt-1 flex items-center gap-1.5 text-xs text-surface-500"
            data-test="hesap-haric"
          >
            <Tag value="Hariç" severity="secondary" class="shrink-0" />
            <span class="hidden min-w-0 truncate sm:inline">genel toplama dahil değil</span>
          </span>
          <span v-else class="mt-1 flex items-center gap-1.5">
            <span class="block h-1.5 min-w-8 flex-1 overflow-hidden rounded-full bg-surface-200">
              <span
                class="block h-full rounded-full"
                :style="{ width: `${cubuk(payi(h))}%`, background: `var(${hesapRengi(h)})` }"
              />
            </span>
            <span class="shrink-0 text-xs text-surface-600 tabular-nums" data-test="hesap-payi">{{
              payMetni(payi(h))
            }}</span>
          </span>
        </span>
        <span class="flex min-w-[6.5rem] shrink-0 flex-col items-end">
          <span class="text-sm font-extrabold text-surface-900 tabular-nums">{{
            tl(h.deger)
          }}</span>
          <span class="text-xs font-semibold tabular-nums" :class="degisimRengi(h.gunluk_degisim)"
            >bugün {{ gunlukMetni(h) }}</span
          >
        </span>
        <i class="pi pi-chevron-right text-xs text-surface-400" aria-hidden="true" />
      </RouterLink>
    </li>
  </ul>
</template>

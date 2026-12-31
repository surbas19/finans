<script setup lang="ts">
import { ref } from 'vue'
import type { MenuItem } from 'primevue/menuitem'
import Menu from 'primevue/menu'
import Tag from 'primevue/tag'
import type { Pozisyon } from '@/api/finans'
import { VARLIK_TURLERI } from '@/api/finans'
import DegisimHapi from '@/components/hesap/DegisimHapi.vue'
import VarlikLogosu from '@/components/hesap/VarlikLogosu.vue'
import VarlikAdi from '@/components/VarlikAdi.vue'
import { birimAdi, degisimRengi, fiyat, isaretliTl, miktar, tl } from '@/utils/bicim'
import { varlikYolu } from '@/utils/varlikGorunumu'

/**
 * Varlıklar (pozisyonlar), "Denklem satırı" (kullanıcı seçimi 2026-12-31, işlem listesiyle aynı dil): üstte logo, varlık
 * ve değer; ortada büyük "120 lot × ₺319,00" (adet mavi, güncel fiyat mor); altta K/Z, yüzde, ortalama maliyet, hesap.
 * Satıra dokununca varlık sayfası açılır.
 * Maliyeti bilinmeyen kısım ve fiyatı olmayan varlık açıkça yazılır (sıfır sayılmaz).
 */
const props = defineProps<{
  pozisyonlar: Pozisyon[]
  /** Satırda hesap adı (varlığın hangi hesapta olduğu) */
  hesapAdi?: (p: Pozisyon) => string | undefined
  /** Varlık kimliği → soldaki şeridin rengi (Özet'teki halka dilimiyle aynı; `--p-...` değişkeni) */
  renkler?: Map<number, string>
  /** Her satırın yanında "Genel toplama dahil" düğmesi (yalnız hesaba bağlı satırlarda) */
  degistirilebilir?: boolean
  /** Hesaplar arası toplanmış satırda da "Aktar" (kaynak hesap pencerede seçilir) */
  aktarilabilir?: boolean
}>()
const emit = defineEmits<{
  dahilDegistir: [p: Pozisyon, dahil: boolean]
  aktar: [p: Pozisyon]
}>()

/** Nakitte ve bireysel emeklilikte miktar tutarın kendisidir: denklem yazılmaz */
const denklemli = (p: Pozisyon): boolean => p.varlik.tur !== 'nakit' && p.varlik.tur !== 'bes'

/** Ortalama maliyet; bireysel emeklilikte ödenen toplam, nakitte ve maliyet hiç bilinmiyorsa yok */
function maliyetMetni(p: Pozisyon): string | null {
  if (p.varlik.tur === 'nakit') return null
  if (p.varlik.tur === 'bes') return p.maliyet !== null ? `ödenen ${tl(p.maliyet)}` : null

  // Bölümden çıkan fazla haneler satırı alta kırmasın (1 TL altı fiyat aynen kalır)
  const ort = p.ortalama_maliyet
  return ort !== null ? `ort. ${fiyat(ort >= 1 ? Math.round(ort * 100) / 100 : ort)}` : null
}

const hesapMetni = (p: Pozisyon): string | null =>
  props.hesapAdi?.(p) || ((p.hesap_sayisi ?? 0) > 1 ? `${p.hesap_sayisi} hesapta` : null)

const aktarilir = (p: Pozisyon): boolean =>
  (!!props.degistirilebilir && p.hesap_id !== null) || !!props.aktarilabilir
/** Hesabı genel toplama dahil değilse ayar hesaptadır; satırdaki düğme bir şey değiştirmezdi */
const dahilDegisir = (p: Pozisyon): boolean =>
  !!props.degistirilebilir && p.hesap_id !== null && p.hesap_dahil !== false

/** Telefondaki ⋯ menüsü: Aktar ve genel toplama dahil / hariç */
const eylemMenusu = ref<InstanceType<typeof Menu> | null>(null)
const eylemler = ref<MenuItem[]>([])
function eylemAc(olay: Event, p: Pozisyon): void {
  eylemler.value = [
    {
      label: 'Başka hesaba aktar',
      icon: 'pi pi-arrow-right-arrow-left',
      command: () => emit('aktar', p),
    },
    ...(dahilDegisir(p)
      ? [
          {
            label: p.dahil === false ? 'Genel toplama ekle' : 'Genel toplamdan çıkar',
            icon: p.dahil === false ? 'pi pi-eye' : 'pi pi-eye-slash',
            command: () => emit('dahilDegistir', p, p.dahil === false),
          },
        ]
      : []),
  ]
  eylemMenusu.value?.toggle(olay)
}
</script>

<template>
  <ul class="divide-y divide-surface-100">
    <li
      v-for="p in pozisyonlar"
      :key="`${p.hesap_id}-${p.varlik.id}`"
      class="flex items-center"
      :class="p.dahil === false ? 'opacity-55' : ''"
      :data-dahil="p.dahil === false ? 'hayir' : 'evet'"
    >
      <RouterLink
        :to="varlikYolu(p)"
        class="relative flex min-w-0 flex-1 items-start gap-3 px-1 py-3 transition-colors hover:bg-surface-50 sm:px-3"
        data-test="pozisyon-satiri"
      >
        <!-- Şerit kartın sol boşluğunda durur: telefonda varlık adına yer kalsın -->
        <span
          v-if="renkler"
          data-test="pozisyon-seridi"
          class="absolute inset-y-3 -left-2.5 w-1 rounded-full sm:-left-1"
          :style="{ background: `var(${renkler.get(p.varlik.id) ?? '--p-surface-200'})` }"
        />
        <VarlikLogosu
          :varlik="p.varlik"
          :boyut="40"
          class="mt-0.5"
          :title="VARLIK_TURLERI[p.varlik.tur].etiket"
        />
        <span class="min-w-0 flex-1">
          <span class="flex items-baseline gap-2">
            <VarlikAdi :kod="p.varlik.kod" :ad="p.varlik.ad" class="flex-1" />
            <span
              v-if="p.deger !== null"
              class="ml-auto shrink-0 font-extrabold whitespace-nowrap text-surface-900 tabular-nums"
              data-test="pozisyon-degeri"
              >{{ tl(p.deger) }}</span
            >
            <Tag v-else value="Fiyat yok" severity="warn" class="shrink-0" />
          </span>
          <span
            v-if="denklemli(p)"
            class="mt-0.5 flex flex-wrap items-baseline gap-x-1.5 text-[1.0625rem] leading-normal font-extrabold tracking-tight tabular-nums"
            data-test="pozisyon-denklemi"
          >
            <span class="text-sky-700"
              >{{ miktar(p.miktar) }}
              <span class="text-[0.8125rem] font-semibold tracking-normal">{{
                birimAdi(p.varlik.birim)
              }}</span></span
            >
            <template v-if="p.fiyat_tl !== null">
              <span class="text-[0.9375rem] font-semibold text-surface-500">×</span>
              <span class="text-violet-700">{{ fiyat(p.fiyat_tl) }}</span>
            </template>
          </span>
          <span
            class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-surface-500 tabular-nums"
          >
            <!-- Nakdin kârı / zararı olmaz -->
            <template v-if="p.varlik.tur !== 'nakit'">
              <template v-if="p.kz !== null">
                <span class="font-bold" :class="degisimRengi(p.kz)" data-test="pozisyon-kz">{{
                  isaretliTl(p.kz)
                }}</span>
                <DegisimHapi v-if="p.kz_yuzde !== null" :yuzde="p.kz_yuzde" />
              </template>
              <span v-else>K/Z —</span>
            </template>
            <span v-if="maliyetMetni(p)" data-test="pozisyon-maliyeti">{{ maliyetMetni(p) }}</span>
            <span v-if="p.maliyeti_bilinmeyen_miktar > 0" class="text-amber-700">
              <template v-if="p.varlik.tur === 'bes'">Kâr yüzdesi girilmedi</template>
              <template v-else>
                {{ miktar(p.maliyeti_bilinmeyen_miktar) }} {{ birimAdi(p.varlik.birim) }} maliyeti
                bilinmiyor
              </template>
            </span>
            <span v-if="p.temettu" class="text-emerald-700" data-test="pozisyon-temettu">
              Temettü {{ tl(p.temettu) }}
            </span>
            <span v-if="hesapMetni(p)" data-test="pozisyon-hesabi">{{ hesapMetni(p) }}</span>
            <Tag
              v-if="p.dahil === false"
              value="Hariç"
              severity="secondary"
              data-test="haric-etiketi"
            />
          </span>
        </span>
      </RouterLink>
      <!-- Telefonda satır eylemleri tek ⋯ düğmesinde (44 px dokunma alanı) -->
      <button
        v-if="aktarilir(p)"
        type="button"
        class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-surface-500 hover:bg-surface-100 sm:hidden"
        :aria-label="`${p.varlik.ad} eylemleri`"
        aria-haspopup="true"
        data-test="satir-eylemleri"
        @click="eylemAc($event, p)"
      >
        <i class="pi pi-ellipsis-v" />
      </button>
      <!-- Geniş ekranda satır eylemleri yan yana -->
      <div v-if="aktarilir(p)" class="hidden shrink-0 sm:flex">
        <!-- Başka hesaba aktar -->
        <button
          type="button"
          class="flex w-9 shrink-0 flex-col items-center gap-0.5 rounded-xl py-1.5 text-surface-500 transition-colors hover:bg-surface-100 sm:w-11"
          :aria-label="`${p.varlik.ad} başka hesaba aktarılsın`"
          data-test="aktar-dugmesi"
          @click="emit('aktar', p)"
        >
          <i class="pi pi-arrow-right-arrow-left text-base" />
          <span class="hidden text-xs leading-none font-semibold sm:block">Aktar</span>
        </button>
        <!-- Genel toplama dahil: kapalıysa satır toplamlara ve zekâta girmez -->
        <button
          v-if="dahilDegisir(p)"
          type="button"
          class="flex w-9 shrink-0 flex-col items-center gap-0.5 rounded-xl py-1.5 text-surface-500 transition-colors hover:bg-surface-100 sm:ml-1 sm:w-11"
          :aria-label="
            p.dahil === false
              ? `${p.varlik.ad} genel toplama eklensin`
              : `${p.varlik.ad} genel toplamdan çıkarılsın`
          "
          :aria-pressed="p.dahil !== false"
          data-test="dahil-dugmesi"
          @click="emit('dahilDegistir', p, p.dahil === false)"
        >
          <i
            :class="p.dahil === false ? 'pi pi-eye-slash' : 'pi pi-eye text-primary-600'"
            class="text-base"
          />
          <span class="hidden text-xs leading-none font-semibold sm:block">{{
            p.dahil === false ? 'Hariç' : 'Dahil'
          }}</span>
        </button>
      </div>
    </li>
  </ul>
  <!-- Hareketi azaltta yeri geçişle değil hemen atanır: yoksa PrimeVue odaklarken sayfa başa kayar -->
  <Menu
    ref="eylemMenusu"
    :model="eylemler"
    popup
    class="motion-reduce:transition-none!"
    data-test="satir-eylem-menusu"
  />
</template>

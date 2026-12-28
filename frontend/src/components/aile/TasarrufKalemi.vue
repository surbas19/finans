<script setup lang="ts">
import { computed } from 'vue'
import Button from 'primevue/button'
import Tag from 'primevue/tag'
import type { Tasarruf } from '@/api/aile'
import IslemNo from '@/components/IslemNo.vue'
import { miktar as miktarMetni, tarih, tarihSaat, tl } from '@/utils/bicim'
import { degerGorunumu } from '@/utils/tasarrufDegeri'

/**
 * Tasarruf kalemi (Özet ve Tasarruf sekmesi): ne alındı, adet, tutar, hesap ya da "Verildi" / "Evdekinden verildi"
 * (hesaptan çıktı, tutar yerine o günkü değeri soluk: bütçeden para çıkmadı), gün adı ve açıklama,
 * işlem numaraları (kırmızı, küçük), alım tarihi ve işlem (kayıt) zamanı. Kaleme dokununca özet kartı (`TasarrufOzetiDialog`) açılır.
 */
const props = defineProps<{ kalem: Tasarruf }>()
/** Tasarruf sekmesinde bugünkü değer (varsa): büyük sayı bugünkü değer, altında ayrılan ve fark */
const gorunum = computed(() => (props.kalem.deger ? degerGorunumu(props.kalem.deger) : null))
const emit = defineEmits<{
  sil: [k: Tasarruf]
  dahil: [k: Tasarruf, dahil: boolean]
  ac: [k: Tasarruf]
}>()
</script>

<template>
  <div
    class="flex items-start gap-3 py-2.5"
    :class="kalem.islem_dahil === false ? 'opacity-55' : ''"
    :data-test="kalem.hesaba_eklendi ? 'tasarruf-kalemi' : 'tasarruf-kalemi-verilen'"
  >
    <button
      type="button"
      class="-my-1 min-w-0 flex-1 rounded-xl py-1 text-left transition-colors hover:bg-surface-50"
      :aria-label="`${kalem.varlik_ad} tasarrufunun özeti`"
      data-test="tasarruf-ac"
      @click="emit('ac', kalem)"
    >
      <span class="flex flex-wrap items-center gap-1.5">
        <span class="truncate text-sm font-semibold">{{ kalem.varlik_ad }}</span>
        <Tag
          v-if="!kalem.hesaba_eklendi"
          :value="kalem.elden ? 'Evdekinden verildi' : 'Verildi'"
          severity="warn"
          data-test="verildi-etiketi"
        />
        <Tag v-if="kalem.islem_dahil === false" value="Hariç" severity="secondary" />
      </span>
      <span class="block text-xs text-surface-500">
        <template v-if="kalem.miktar !== null && kalem.varlik_tur !== 'nakit'"
          ><span data-test="tasarruf-adet"
            >{{ miktarMetni(kalem.miktar) }} {{ kalem.varlik_birim }}</span
          >
          ·
        </template>
        <template v-if="kalem.hesaba_eklendi">{{ kalem.hesap_ad }}</template>
        <template v-else-if="kalem.elden">{{ kalem.hesap_ad }} hesabından çıktı</template>
        <template v-else>hiçbir hesaba eklenmedi</template>
      </span>
      <span
        v-if="kalem.gun_ad || kalem.not"
        class="block text-xs text-surface-600"
        data-test="tasarruf-aciklama"
      >
        <template v-if="kalem.gun_ad">{{ kalem.gun_ad }}</template
        ><template v-if="kalem.gun_ad && kalem.not"> — </template
        ><template v-if="kalem.not">{{ kalem.not }}</template>
      </span>
      <span class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-surface-400">
        <IslemNo :no="kalem.no" />
        <IslemNo v-if="kalem.islem_no" :no="kalem.islem_no" />
        <span>{{ kalem.elden ? 'Verildi' : 'Alım' }}: {{ tarih(kalem.tarih) }}</span>
        <span v-if="kalem.islem_zamani" data-test="islem-zamani"
          >İşlem: {{ tarihSaat(kalem.islem_zamani) }}</span
        >
      </span>
    </button>
    <span
      v-if="kalem.elden"
      class="flex flex-col items-end whitespace-nowrap text-surface-500 tabular-nums"
      data-test="elden-deger"
    >
      <span class="font-semibold">{{
        kalem.elden_deger === null ? '—' : tl(kalem.elden_deger)
      }}</span>
      <span class="text-xs">bütçeden çıkmadı</span>
    </span>
    <span
      v-else-if="kalem.deger && gorunum"
      class="flex flex-col items-end whitespace-nowrap tabular-nums"
      :aria-label="`Bugünkü değeri ${tl(kalem.deger.bugun ?? kalem.tutar)}, ${gorunum.etiket}`"
      data-test="kalem-degeri"
    >
      <span class="font-extrabold" :class="gorunum.renk">{{
        tl(kalem.deger.bugun ?? kalem.tutar)
      }}</span>
      <span class="text-xs text-surface-500">ayrılan {{ tl(kalem.tutar) }}</span>
      <span v-if="gorunum.fark" class="text-xs font-semibold" :class="gorunum.renk">{{
        gorunum.fark
      }}</span>
    </span>
    <span v-else class="font-semibold text-sky-700 tabular-nums">{{ tl(kalem.tutar) }}</span>
    <span class="flex shrink-0 flex-col items-center">
      <Button
        v-if="kalem.islem_id !== null && !kalem.elden"
        :icon="kalem.islem_dahil === false ? 'pi pi-eye-slash' : 'pi pi-eye'"
        text
        rounded
        size="small"
        severity="secondary"
        :aria-label="kalem.islem_dahil === false ? 'Genel toplama ekle' : 'Genel toplamdan çıkar'"
        data-test="tasarruf-dahil"
        @click="emit('dahil', kalem, kalem.islem_dahil === false)"
      />
      <Button
        icon="pi pi-trash"
        severity="danger"
        text
        rounded
        size="small"
        :aria-label="`${kalem.varlik_ad} tasarrufunu sil`"
        @click="emit('sil', kalem)"
      />
    </span>
  </div>
</template>

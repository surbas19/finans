import type { DegerDurumu } from '@/api/aile'
import { isaretliTl, yuzde } from '@/utils/bicim'

/**
 * Tasarrufun bugünkü değerinin görünümü (Bütçe → Tasarruf, seçenek C): kâr yeşil ▲, zarar kırmızı ▼; fark yok, fiyatı
 * bilinmeyen ya da kısmi (bir kalemin fiyatı yok) gri. Renk tek başına anlam taşımaz: ok simgesi ve +/− işareti de var.
 */
export interface DegerGorunumu {
  /** Açık zeminde yazı rengi */
  renk: string
  /** Durum dairesinin zemini */
  zemin: string
  /** Koyu kart üstünde yazı rengi */
  koyuRenk: string
  ikon: string
  /** "+₺840 (%4,7)", "fark yok", "fiyat bilinmiyor"; kısmi ise sonunda "· kısmi" */
  fark: string
  /** Ekran okuyucu için durum */
  etiket: string
}

interface Deger {
  durum: DegerDurumu
  fark: number | null
  fark_yuzde: number | null
  eksik?: number
}

const GRI = { renk: 'text-surface-600', zemin: 'bg-surface-100', koyuRenk: 'text-white/85' }

export function degerGorunumu(d: Deger | null | undefined): DegerGorunumu {
  if (!d) return { ...GRI, ikon: 'pi pi-minus', fark: '', etiket: 'tasarruf yok' }
  if (d.durum === 'bilinmiyor')
    return { ...GRI, ikon: 'pi pi-question', fark: 'fiyat bilinmiyor', etiket: 'fiyat bilinmiyor' }
  if (d.durum === 'sabit')
    return { ...GRI, ikon: 'pi pi-minus', fark: 'fark yok', etiket: 'fark yok' }
  const yuzdeMetni = d.fark_yuzde === null ? '' : ` (${yuzde(d.fark_yuzde).replace(/^[+-]/, '')})`
  const kismi = (d.eksik ?? 0) > 0
  const fark = `${isaretliTl(d.fark)}${yuzdeMetni}${kismi ? ' · kısmi' : ''}`
  if (d.durum === 'notr') return { ...GRI, ikon: 'pi pi-minus', fark, etiket: 'değişmedi' }
  const kar = d.durum === 'kar'
  const ikon = kar ? 'pi pi-arrow-up' : 'pi pi-arrow-down'
  const etiket = `${kar ? 'kâr' : 'zarar'}${kismi ? ', kısmi' : ''}`
  if (kismi) return { ...GRI, ikon, fark, etiket }

  return kar
    ? {
        renk: 'text-emerald-700',
        zemin: 'bg-emerald-100',
        koyuRenk: 'koyu-yesil',
        ikon,
        fark,
        etiket,
      }
    : { renk: 'text-red-700', zemin: 'bg-red-100', koyuRenk: 'koyu-kirmizi', ikon, fark, etiket }
}

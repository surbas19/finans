import type { OGunBugun } from '@/api/finans'

export type FarkTonu = 'iyi' | 'kotu' | 'notr'

/**
 * "O gün → bugün" farkının okunuşu (işlem ve tasarruf özeti ortak; hesap sunucuda). Alışta fark = bugün − o gün: kâr
 * yeşil, zarar kırmızı. Satışta satışın etkisi (o gün − bugün): fiyat sonra düştüyse artı yeşil, yükseldiyse eksi kırmızı.
 */
export function farkOzeti(
  k: OGunBugun,
  satis = false,
): { ton: FarkTonu; metin: string; fark: number | null; yuzde: number | null } {
  if (k.fark === null) {
    return {
      ton: 'notr',
      metin:
        k.o_gun === null
          ? 'Alış fiyatı bilinmiyor; fark hesaplanamaz.'
          : 'Güncel fiyat yok; fark hesaplanamaz.',
      fark: null,
      yuzde: null,
    }
  }
  if (Math.abs(k.fark) < 0.05) {
    return { ton: 'notr', metin: 'Fiyat aynı; fark yok.', fark: null, yuzde: null }
  }
  const yukseldi = k.fark > 0
  const yon = satis ? -1 : 1
  let metin = yukseldi ? 'Bugünkü fiyatla kâr' : 'Bugünkü fiyatla zarar'
  if (satis) {
    metin = yukseldi
      ? 'Satıştan sonra fiyat yükseldi; satmasaydınız bu kadar fazla olurdu'
      : 'Satıştan sonra fiyat düştü; satış bu kadar avantajlı oldu'
  }

  return {
    ton: yukseldi !== satis ? 'iyi' : 'kotu',
    metin,
    fark: k.fark * yon,
    yuzde: k.fark_yuzde === null ? null : k.fark_yuzde * yon,
  }
}

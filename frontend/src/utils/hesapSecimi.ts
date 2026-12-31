/**
 * Bütçe formlarında (tasarruf, gün, Banka ödemesi, ev nakdi) seçilebilecek hesaplar: genel toplama dahil olmayan hesap
 * (ör. okul adına) hanenin parasına karışmasın diye önerilmez; kayıtta zaten seçiliyse listede kalır.
 */
export function butceHesaplari<T extends { id: number; toplama_dahil?: boolean }>(
  hesaplar: T[],
  kayittaki: number | null = null,
): T[] {
  return hesaplar.filter((h) => h.toplama_dahil !== false || h.id === kayittaki)
}

/** Aktarma / taşıma seçicisinde hesap adı: genel toplama dahil olmayan belli olsun */
export function hesapSecenekAdi(h: { ad: string; toplama_dahil?: boolean }): string {
  return h.toplama_dahil === false ? `${h.ad} (toplama dahil değil)` : h.ad
}

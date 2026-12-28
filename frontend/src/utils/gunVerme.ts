/** Altın / döviz gününe hesaptakinden verme seçeneğinin adı (günün varlık türüne göre) */
export function evdekiEtiketi(varlikTur: string | null | undefined): string {
  if (varlikTur === 'altin') return 'Evdeki altından'
  if (varlikTur === 'doviz') return 'Evdeki dövizden'

  return 'Elimdekinden'
}

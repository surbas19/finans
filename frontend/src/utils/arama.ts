import { kayitEtiketi, VARLIK_TURLERI, type Islem } from '@/api/finans'
import { miktar, tarih, tl } from '@/utils/bicim'

/** Arama için: küçük harf, Türkçe harfler işaretsiz (saglik → Sağlık) */
export function sade(m: string): string {
  return m
    .toLocaleLowerCase('tr-TR')
    .replace(
      /[çğıöşüâîû]/g,
      (h) => ({ ç: 'c', ğ: 'g', ı: 'i', ö: 'o', ş: 's', ü: 'u', â: 'a', î: 'i', û: 'u' })[h] ?? h,
    )
    .trim()
}

/** İşlemin aranan metinleri: varlık, not, hesap, işlem türü, numara, tarih, miktar ve tutar */
function islemMetni(i: Islem): string {
  return sade(
    [
      i.varlik?.kod,
      i.varlik?.ad,
      i.varlik ? VARLIK_TURLERI[i.varlik.tur].etiket : null,
      i.not,
      i.hesap_ad,
      kayitEtiketi(i),
      i.aktarim_kodu && i.bag_turu !== 'temettu' ? 'aktarım' : null,
      i.no,
      tarih(i.tarih),
      miktar(i.miktar),
      i.tutar !== null ? tl(i.tutar) : null,
    ]
      .filter(Boolean)
      .join(' · '),
  )
}

/** Yazılan her kelime işlemin bir yerinde geçmeli (sıra ve büyük / küçük harf önemsiz) */
export function islemAra(islemler: Islem[], aranan: string): Islem[] {
  const kelimeler = sade(aranan).split(/\s+/).filter(Boolean)
  if (kelimeler.length === 0) return islemler

  return islemler.filter((i) => {
    const metin = islemMetni(i)
    return kelimeler.every((k) => metin.includes(k))
  })
}

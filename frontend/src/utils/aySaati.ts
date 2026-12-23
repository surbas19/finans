import type { ParaOlayi } from '@/api/aile'
import { sayi } from '@/utils/bicim'

/**
 * "Ay saati" (ana sayfa): dış çember ayın günleri, iç halka bütçenin dilimleri. Burada yalnız yerleşim ve metin var;
 * tutarlar sunucudan gelir. Ölçüler `KUTU` × `KUTU` SVG birimindedir, işaretler yüzdeyle yerleşir (halka ekrana göre
 * küçülür).
 */
export const KUTU = 360
const MERKEZ = KUTU / 2
/** Günlerin çemberi ve bütçe halkası (yarıçap) */
export const GUN_YARICAPI = 146
export const HALKA_YARICAPI = 104

/** Günün açısı: saat 12'den başlar, saat yönünde; gün kendi diliminin ortasındadır */
export function gunAcisi(gun: number, gunSayisi: number): number {
  return ((gun - 0.5) / gunSayisi) * 2 * Math.PI - Math.PI / 2
}

export function nokta(aci: number, yaricap: number): { x: number; y: number } {
  const yuvarla = (n: number): number => Math.round(n * 100) / 100

  return {
    x: yuvarla(MERKEZ + yaricap * Math.cos(aci)),
    y: yuvarla(MERKEZ + yaricap * Math.sin(aci)),
  }
}

/** İki açı arasındaki yay (SVG yolu, saat yönünde) */
export function yay(bas: number, son: number, yaricap: number): string {
  const a = nokta(bas, yaricap)
  const b = nokta(son, yaricap)

  return `M${a.x} ${a.y}A${yaricap} ${yaricap} 0 ${son - bas > Math.PI ? 1 : 0} 1 ${b.x} ${b.y}`
}

export type DilimAdi = 'gider' | 'tasarruf' | 'kalan'

export interface ButceDilimi {
  id: DilimAdi
  ad: string
  tutar: number
  /** Gelirdeki payı (tam sayı yüzde); gelir yoksa null */
  pay: number | null
  /** Halkadaki yay; payı olmayan dilimde null */
  yol: string | null
}

/** Dilimler arasındaki boşluk (radyan) */
const BOSLUK = 0.03

/**
 * Bütçe halkası: gider + tasarruf + kalan = gelir. Gider ve tasarruf gelirden fazlaysa halka onların toplamına göre
 * çizilir (kalan dilimi yoktur).
 */
export function butceDilimleri(o: {
  gelir: number
  gider: number
  tasarruf: number
  kalan: number
}): ButceDilimi[] {
  const toplam = Math.max(o.gelir, Math.max(o.gider, 0) + Math.max(o.tasarruf, 0))
  let bas = -Math.PI / 2

  return (['gider', 'tasarruf', 'kalan'] as const).map((id) => {
    const tutar = o[id]
    const boy = toplam > 0 ? (Math.max(tutar, 0) / toplam) * 2 * Math.PI : 0
    const pay = o.gelir > 0 ? Math.round((tutar / o.gelir) * 100) : null
    const bosluk = Math.min(BOSLUK, boy / 4)
    const yol = boy > 0.005 ? yay(bas + bosluk, bas + boy - bosluk, HALKA_YARICAPI) : null
    bas += boy

    return { id, ad: { gider: 'Gider', tasarruf: 'Tasarruf', kalan: 'Kalan' }[id], tutar, pay, yol }
  })
}

const BIRLER = ['', 'i', 'si', 'ü', 'ü', 'i', 'sı', 'si', 'i', 'u']
const ONLAR = ['', 'u', 'si', 'u', 'ı', 'si', 'ı', 'i', 'i', 'ı']

/** 43 → "%43'ü" (okunuşuna göre iyelik eki: "gelirin %43'ü", "gelirin %20'si") */
export function yuzdeIyelik(n: number): string {
  const m = Math.abs(Math.round(n))
  const ek =
    m === 0
      ? 'ı'
      : m % 10 !== 0
        ? BIRLER[m % 10]
        : m % 100 !== 0
          ? ONLAR[(m % 100) / 10]
          : m % 1000 !== 0
            ? 'ü'
            : 'i'

  return `%${sayi(m)}'${ek}`
}

/** Olayın rengi: gecikmiş ödeme kırmızı, çıkacak turuncu, girecek yeşil, bitmiş gri */
export type OlayTonu = 'gecikti' | 'cikar' | 'girer' | 'tamam'

export function olayTonu(o: Pick<ParaOlayi, 'durum' | 'yon'>): OlayTonu {
  if (o.durum === 'tamam' || o.durum === 'gecti') return 'tamam'
  if (o.yon === 'girer') return 'girer'

  return o.durum === 'gecikti' ? 'gecikti' : 'cikar'
}

/** "3 gün gecikti" · "Bugün" · "Yarın" · "5 gün sonra" · "Tamamlandı" */
export function zamanEtiketi(o: Pick<ParaOlayi, 'durum' | 'yon' | 'gun_farki'>): string {
  if (o.durum === 'tamam') return 'Tamamlandı'
  if (o.durum === 'gecti') return 'Sonraki ekstreye geçti'
  if (o.gun_farki < 0) return `${-o.gun_farki} gün ${o.yon === 'girer' ? 'geçti' : 'gecikti'}`

  return o.gun_farki === 0 ? 'Bugün' : o.gun_farki === 1 ? 'Yarın' : `${o.gun_farki} gün sonra`
}

export interface GunIsareti {
  gun: number
  tarih: string
  ton: OlayTonu
  /** Para çıkacaksa yuvarlak, yalnız girecekse köşeli */
  yuvarlak: boolean
  /** O günün bütün olayları bitti (✓) */
  bitti: boolean
  adet: number
  /** Kutudaki yeri (yüzde) */
  sol: number
  ust: number
  /** Komşu günde işaret yoksa dokunma alanı geniş */
  genis: boolean
}

/** Çemberdeki işaretler: aynı günün olayları tek işarette toplanır */
export function gunIsaretleri(olaylar: ParaOlayi[], gunSayisi: number): GunIsareti[] {
  const gunler = new Map<number, ParaOlayi[]>()
  for (const o of olaylar) {
    const gun = Number(o.tarih.slice(8, 10))
    gunler.set(gun, [...(gunler.get(gun) ?? []), o])
  }

  return [...gunler.entries()]
    .sort(([a], [b]) => a - b)
    .map(([gun, liste]) => {
      const tonlar = liste.map(olayTonu)
      const acik = liste.filter((_, i) => tonlar[i] !== 'tamam')
      const ton =
        (['gecikti', 'cikar', 'girer'] as const).find((t) => tonlar.includes(t)) ?? 'tamam'
      const yer = nokta(gunAcisi(gun, gunSayisi), GUN_YARICAPI)

      return {
        gun,
        tarih: liste[0]!.tarih,
        ton,
        yuvarlak: (acik.length ? acik : liste).some((o) => o.yon === 'cikar'),
        bitti: liste.every((o) => o.durum === 'tamam'),
        adet: liste.length,
        sol: (yer.x / KUTU) * 100,
        ust: (yer.y / KUTU) * 100,
        genis: !gunler.has(gun - 1) && !gunler.has(gun + 1),
      }
    })
}

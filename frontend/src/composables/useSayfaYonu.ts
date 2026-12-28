import type { RouteLocationNormalizedLoaded, RouteRecordNameGeneric } from 'vue-router'

/**
 * Sayfa geçişinin yönü. Alt çubuktaki ve Bütçe sekmelerindeki sıra: sağdaki sayfaya geçerken yeni sayfa sağdan gelir (+1),
 * soldakine dönerken soldan (−1). Detaya inerken +1, listeye dönerken −1. Sırası bilinmeyen geçişte 0 (yalnız solma).
 */
export const SAYFA_SIRASI: Record<string, number> = {
  ozet: 10,
  hesaplar: 11,
  islemler: 12,
  temettu: 13,
  aile: 20,
  'aile-gelir-gider': 21,
  'aile-tasarruf': 22,
  'aile-borclar': 23,
  'aile-kartlar': 24,
  'aile-taksitler': 25,
  'aile-islemler': 26,
  'aile-faturalar': 27,
  'aile-ayarlar': 28,
  'aile-rapor': 29,
  'aile-defter': 30,
  izleme: 31,
  profil: 40,
  yonetim: 41,
}

/** Detay sayfaları: sırası yok, ama oradan listeye dönmek "geri"dir */
const DETAY_SAYFALARI = new Set([
  'hesap',
  'varlik',
  'aile-kart',
  'aile-ekstreler',
  'aile-ekstre',
  'aile-hesap-ekstresi',
])

function ad(r: RouteRecordNameGeneric): string {
  return typeof r === 'string' ? r : ''
}

/**
 * @param eski  Geçilen sayfanın adı
 * @param yeniGeri  Gidilen sayfanın `meta.geri` değeri (detay sayfasıysa dolu)
 * @param yeni  Gidilen sayfanın adı
 */
export function sayfaYonu(
  eski: RouteRecordNameGeneric | undefined,
  yeniGeri: unknown,
  yeni: RouteRecordNameGeneric | undefined,
): number {
  const a = ad(eski)
  const b = ad(yeni)
  if (!a || !b || a === b) return 0
  // Detaya inerken ileri; detaydan çıkarken (hedefin sırası var, kaynağın yok) geri
  if (yeniGeri) return 1
  const sa = SAYFA_SIRASI[a]
  const sb = SAYFA_SIRASI[b]
  if (sa === undefined && sb !== undefined) return DETAY_SAYFALARI.has(a) ? -1 : 0
  if (sa === undefined || sb === undefined) return 0

  return sb > sa ? 1 : -1
}

/**
 * Bir geçişin yönü: sayfa adı değiştiyse `sayfaYonu`; aynı sayfanın başka kaydına geçişte (ör. kart → kart) gezinenin
 * `history.state.sayfaYonu`'na yazdığı ±1 (yoksa 0: yalnız solma).
 */
export function gecisYonu(
  eski: RouteRecordNameGeneric | undefined,
  yeni: RouteRecordNameGeneric | undefined,
  yeniGeri: unknown,
  durum: unknown,
): number {
  if (eski !== undefined && eski === yeni) {
    const yon = Number((durum as { sayfaYonu?: unknown } | null)?.sayfaYonu)

    return yon > 0 ? 1 : yon < 0 ? -1 : 0
  }

  return sayfaYonu(eski, yeniGeri, yeni)
}

/**
 * RouterView anahtarı: yol değişince sayfa yeniden kurulur. `meta.kayitGecisi` olan sayfa (hesap detayı) kaydı değişince
 * yeniden kurulmaz (anahtar rota adı); geçişi kendisi canlandırır. `yenileme` hızlı işlemden sonra her sayfayı yeniden kurar.
 */
export function sayfaAnahtari(
  r: Pick<RouteLocationNormalizedLoaded, 'path' | 'name' | 'meta'>,
  yenileme: number,
): string {
  return r.meta.kayitGecisi ? `${String(r.name)}:${yenileme}` : `${r.path}:${yenileme}`
}

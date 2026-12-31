import type { PerformansNoktasi, Pozisyon, VarlikTuru } from '@/api/finans'

/**
 * Hesap detay ekranının görünüm yardımcıları. Hesap yapılmaz: sunucunun değerleri sıralanır, gruplanır ve
 * oranlanır (pay = satır değeri / hesap değeri; dönem getirisi = dönem K/Z / dönem başı değer).
 */

export type DagilimGrubu = 'hisse' | 'altin' | 'doviz' | 'nakit' | 'diger'

export const DAGILIM_GRUPLARI: Record<DagilimGrubu, { etiket: string; renk: string }> = {
  hisse: { etiket: 'Hisse', renk: '--p-teal-600' },
  altin: { etiket: 'Altın', renk: '--p-amber-400' },
  doviz: { etiket: 'Döviz', renk: '--p-sky-500' },
  nakit: { etiket: 'Nakit', renk: '--p-violet-500' },
  diger: { etiket: 'Diğer', renk: '--p-surface-400' },
}

export function dagilimGrubu(tur: VarlikTuru): DagilimGrubu {
  return tur === 'hisse' || tur === 'altin' || tur === 'doviz' || tur === 'nakit' ? tur : 'diger'
}

type DegerliPozisyon = Pozisyon & { deger: number }

/** Değeri olan pozisyonlar, tür ayırmadan güncel TL değerine göre büyükten küçüğe; ilk `adet` tanesi */
export function enDegerliler(pozisyonlar: Pozisyon[], adet = 6): DegerliPozisyon[] {
  return pozisyonlar
    .filter((p): p is DegerliPozisyon => p.deger !== null && p.deger > 0)
    .sort((a, b) => b.deger - a.deger)
    .slice(0, adet)
}

/** Hesabın türlere göre dağılımı (Hisse, Altın, Döviz, Nakit, Diğer); boş gruplar yok, büyükten küçüğe */
export function grupDagilimi(
  pozisyonlar: Pozisyon[],
): { grup: DagilimGrubu; etiket: string; renk: string; deger: number }[] {
  const toplam = new Map<DagilimGrubu, number>()
  for (const p of pozisyonlar) {
    if (!p.dahil || p.deger === null || p.deger <= 0) continue
    const g = dagilimGrubu(p.varlik.tur)
    toplam.set(g, (toplam.get(g) ?? 0) + p.deger)
  }

  return [...toplam.entries()]
    .map(([grup, deger]) => ({ grup, deger, ...DAGILIM_GRUPLARI[grup] }))
    .sort((a, b) => b.deger - a.deger)
}

/** Pay yüzdesi (0–100); payda 0 ise null */
export function pay(deger: number | null, toplam: number | null | undefined): number | null {
  if (deger === null || !toplam || toplam <= 0) return null

  return (deger / toplam) * 100
}

/** "%22,7", "%5" (en çok bir hane) */
export function payMetni(deger: number | null): string {
  if (deger === null) return '—'

  return `%${deger.toLocaleString('tr-TR', { maximumFractionDigits: 1 })}`
}

/** Altın türünün ayar / ağırlık bilgisi (katalog kodundan); bilinmiyorsa null */
const ALTIN_AYARI: Record<string, string> = {
  GRAM: '24 Ayar',
  HAS: '24 Ayar',
  CEYREK: '22 Ayar',
  YARIM: '22 Ayar',
  TAM: '22 Ayar',
  CUMHURIYET: '22 Ayar',
  ATA: '22 Ayar',
  AYAR22: '22 Ayar',
  AYAR18: '18 Ayar',
  AYAR14: '14 Ayar',
}

/** Altın türlerinin listedeki başlığı (katalog kodundan); yoksa varlığın adı */
const ALTIN_BASLIGI: Record<string, string> = {
  GRAM: 'Altın (Gr)',
  HAS: 'Has Altın',
  CEYREK: 'Çeyrek Altın',
  YARIM: 'Yarım Altın',
  TAM: 'Tam Altın',
  CUMHURIYET: 'Cumhuriyet Altını',
  ATA: 'Ata Altın',
  AYAR22: 'Altın Bilezik',
  AYAR18: '18 Ayar Altın',
  AYAR14: '14 Ayar Altın',
  GUMUS: 'Gümüş (Gr)',
  ONS: 'Ons Altın',
}

/** Satırın başlığı: hisse / döviz / kriptoda kod, altın türlerinde kısa ad, diğerlerinde varlığın adı */
export function baslik(p: Pozisyon): string {
  const v = p.varlik
  if (v.tur === 'hisse' || v.tur === 'doviz' || v.tur === 'kripto') return v.kod
  if (v.tur === 'altin') return ALTIN_BASLIGI[v.kod] ?? v.ad

  return v.ad
}

/** Satırın alt yazısı: altında ayar ("24 Ayar"), hisse / dövizde adı (şirket, para birimi), diğerlerinde türü */
export function altYazi(p: Pozisyon): string {
  const v = p.varlik
  if (v.tur === 'altin') return ALTIN_AYARI[v.kod] ?? (v.kod === 'GUMUS' ? 'Gümüş' : v.ad)
  if (v.tur === 'nakit') return 'Türk Lirası'
  if (v.tur === 'bes') return 'Bireysel emeklilik'

  return v.ad
}
function miktarKisa(m: number): string {
  return m.toLocaleString('tr-TR', { maximumFractionDigits: 2 })
}

/** Miktar + birim: hissede "1.250 adet", gramda "18,5 gr", dövizde "1.000,00"; nakit / BES'te boş (tutar zaten değer) */
export function miktarMetni(p: Pozisyon): string {
  const v = p.varlik
  if (v.tur === 'nakit' || v.tur === 'bes') return ''
  if (v.tur === 'doviz') {
    return p.miktar.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
  }
  if (v.birim === 'gram') return `${miktarKisa(p.miktar)} gr`
  if (v.tur === 'hisse' || v.birim === 'adet' || v.birim === 'lot') {
    return `${p.miktar.toLocaleString('tr-TR', { maximumFractionDigits: 4 })} adet`
  }

  return `${p.miktar.toLocaleString('tr-TR', { maximumFractionDigits: 8 })} ${v.birim}`
}

/**
 * Serinin son `gun` günü: dönem başı olarak sınırdaki (ya da ondan önceki son) nokta da alınır; böylece arada
 * nokta olmayan günler (tatil, eksik fiyat) getiriyi boşa düşürmez. `gun` null: bütün seri.
 */
export function sonGunler(seri: PerformansNoktasi[], gun: number | null): PerformansNoktasi[] {
  if (gun === null || seri.length === 0) return seri
  const son = new Date(`${seri[seri.length - 1]!.tarih.slice(0, 10)}T00:00:00Z`)
  son.setUTCDate(son.getUTCDate() - gun)
  const sinir = son.toISOString().slice(0, 10)
  let bas = 0
  seri.forEach((n, i) => {
    if (n.tarih.slice(0, 10) <= sinir) bas = i
  })

  return seri.slice(bas)
}

/**
 * Dönem getirisi (%): (gerçekleşmemiş + gerçekleşen K/Z) değişimi / dönem başı değer. Alış / satış para girişi
 * getiriyi bozmaz. İki noktadan az ya da dönem başı değer 0 ise null.
 */
export function donemGetirisi(seri: PerformansNoktasi[]): number | null {
  if (seri.length < 2) return null
  const ilk = seri[0]!
  const son = seri[seri.length - 1]!
  if (ilk.deger <= 0) return null

  return ((son.kz + son.gerceklesen - (ilk.kz + ilk.gerceklesen)) / ilk.deger) * 100
}

/** Varlık sayfası: hesaba bağlı satırdan gidilince yalnız o hesaptaki miktar ve işlemler (`?hesap=`) */
export function varlikYolu(p: Pozisyon) {
  return {
    name: 'varlik',
    params: { id: p.varlik.id },
    query: p.hesap_id !== null ? { hesap: String(p.hesap_id) } : {},
  }
}

import { describe, expect, it } from 'vitest'
import { degerGorunumu } from '@/utils/tasarrufDegeri'

describe('Tasarrufun bugünkü değer görünümü', () => {
  it('kâr yeşil yukarı ok, zarar kırmızı aşağı ok; fark işaretli ve yüzdeli', () => {
    const kar = degerGorunumu({ durum: 'kar', fark: 390, fark_yuzde: 7 })
    expect(kar.renk).toBe('text-emerald-700')
    expect(kar.ikon).toContain('pi-arrow-up')
    expect(kar.fark).toBe('+₺390 (%7)')
    const zarar = degerGorunumu({ durum: 'zarar', fark: -200, fark_yuzde: -3.8 })
    expect(zarar.renk).toBe('text-red-700')
    expect(zarar.ikon).toContain('pi-arrow-down')
    expect(zarar.fark).toBe('-₺200 (%3,8)')
  })

  it('nakit, fiyatı bilinmeyen, kısmi ve boş gri', () => {
    expect(degerGorunumu({ durum: 'sabit', fark: null, fark_yuzde: null }).fark).toBe('fark yok')
    const bilinmiyor = degerGorunumu({ durum: 'bilinmiyor', fark: null, fark_yuzde: null })
    expect(bilinmiyor.renk).toBe('text-surface-600')
    expect(bilinmiyor.fark).toBe('fiyat bilinmiyor')
    const kismi = degerGorunumu({ durum: 'kar', fark: 190, fark_yuzde: 1.2, eksik: 1 })
    expect(kismi.renk).toBe('text-surface-600')
    expect(kismi.fark).toContain('kısmi')
    expect(degerGorunumu(null).fark).toBe('')
  })
})

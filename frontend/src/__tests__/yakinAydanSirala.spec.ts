import { describe, expect, it } from 'vitest'
import { yakinAydanSirala } from '@/utils/donem'

describe('yakinAydanSirala', () => {
  const aylar = ['2026-01', '2026-02', '2026-11', '2026-12'].map((donem) => ({ donem }))

  it('bu ay önce, sonra geçmiş aylar yeniden eskiye, en sonda gelecek aylar yakından uzağa', () => {
    expect(yakinAydanSirala(aylar, '2026-02').map((a) => a.donem)).toEqual([
      '2026-02',
      '2026-01',
      '2026-11',
      '2026-12',
    ])
  })

  it('geçmiş yıl: aralıktan ocağa', () => {
    expect(yakinAydanSirala(aylar, '2027-03').map((a) => a.donem)).toEqual([
      '2026-12',
      '2026-11',
      '2026-02',
      '2026-01',
    ])
  })

  it('girdiyi değiştirmez', () => {
    const kopya = [...aylar]
    yakinAydanSirala(aylar, '2026-02')
    expect(aylar).toEqual(kopya)
  })
})

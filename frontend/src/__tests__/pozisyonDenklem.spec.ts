import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import type { Pozisyon } from '@/api/finans'
import PozisyonListesi from '@/components/PozisyonListesi.vue'

const poz = (ek: Partial<Pozisyon> = {}): Pozisyon => ({
  dahil: true,
  hesap_id: 1,
  varlik: { id: 1, tur: 'hisse', kod: 'THYAO', ad: 'Türk Hava Yolları', birim: 'lot' } as never,
  miktar: 120,
  maliyeti_bilinmeyen_miktar: 0,
  ortalama_maliyet: 286.9533,
  maliyet: 34434,
  fiyat_tl: 319,
  deger: 38280,
  kz: 3846,
  kz_yuzde: 11.17,
  gunluk_degisim: null,
  gerceklesen_kz: null,
  gerceklesen_kz_eksik: false,
  ...ek,
})
const satir = (p: Pozisyon) =>
  mount(PozisyonListesi, {
    props: { pozisyonlar: [p], hesapAdi: () => 'Yatırım' },
    global: { plugins: [PrimeVue], stubs: { RouterLink: { template: '<a><slot /></a>' } } },
  })
const metin = (w: ReturnType<typeof satir>, ad: string) =>
  w.get(`[data-test="${ad}"]`).text().replace(/\s+/g, ' ')

describe('varlık satırı: denklem', () => {
  it('logo, adet × güncel fiyat, değer, K/Z, ortalama maliyet, hesap', () => {
    const w = satir(poz())
    expect(w.get('[data-test="varlik-logosu"]').attributes('data-cesit')).toBe('logo')
    expect(metin(w, 'pozisyon-denklemi')).toBe('120 lot×₺319,00')
    expect(metin(w, 'pozisyon-degeri')).toBe('₺38.280')
    expect(metin(w, 'pozisyon-kz')).toBe('+₺3.846')
    expect(metin(w, 'degisim-hapi')).toBe('+%11,2')
    expect(metin(w, 'pozisyon-maliyeti')).toBe('ort. ₺286,95')
    expect(metin(w, 'pozisyon-hesabi')).toBe('Yatırım')
  })

  it('fiyat ve maliyet bilinmiyorsa uydurulmaz', () => {
    const w = satir(
      poz({
        fiyat_tl: null,
        deger: null,
        kz: null,
        kz_yuzde: null,
        ortalama_maliyet: null,
        maliyet: null,
        maliyeti_bilinmeyen_miktar: 120,
      }),
    )
    expect(metin(w, 'pozisyon-denklemi')).toBe('120 lot')
    expect(w.text()).toContain('Fiyat yok')
    expect(w.text()).toContain('K/Z —')
    expect(w.text().replace(/\s+/g, ' ')).toContain('120 lot maliyeti bilinmiyor')
    expect(w.find('[data-test="pozisyon-maliyeti"]').exists()).toBe(false)
  })
})

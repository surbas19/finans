import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import type { Tasarruf, TasarrufOzetiYaniti } from '@/api/aile'
import TasarrufOzetiDialog from '@/components/aile/TasarrufOzetiDialog.vue'

const kalemOzeti = vi.fn<(id: number) => Promise<TasarrufOzetiYaniti>>()
vi.mock('@/api/aile', async (asil) => ({
  ...(await asil<typeof import('@/api/aile')>()),
  aileApi: { tasarrufKalemOzeti: (id: number) => kalemOzeti(id) },
}))

const stubs = { UygulamaPenceresi: { template: '<div><slot name="header" /><slot /></div>' } }

const kalem = (alan: Partial<Tasarruf> = {}): Tasarruf => ({
  id: 7,
  no: 'T-7',
  uye_id: null,
  hesap_id: 2,
  hesap_ad: 'Kasa',
  islem_id: 31,
  islem_no: 'İ-31',
  islem_dahil: true,
  hesaba_eklendi: true,
  elden: false,
  elden_deger: null,
  gun_id: null,
  gun_ad: null,
  varlik_id: 5,
  varlik_ad: 'Gram altın',
  varlik_kod: 'GRAM',
  varlik_tur: 'altin',
  varlik_birim: 'gr',
  miktar: 2,
  birim_fiyat: 2800,
  komisyon: 10,
  islem_zamani: '2026-11-15T10:00:00+03:00',
  tarih: '2026-11-10',
  donem: '2026-11',
  tutar: 5610,
  not: null,
  ...alan,
})

const yanit = (t: Tasarruf, alan: Partial<TasarrufOzetiYaniti> = {}): TasarrufOzetiYaniti => ({
  tasarruf: t,
  karsilastirilir: true,
  guncel_fiyat: 3000,
  fiyat_zamani: null,
  o_gun: 5610,
  bugun: 6000,
  fark: 390,
  fark_yuzde: 6.95,
  ...alan,
})

async function kur(t: Tasarruf, y: TasarrufOzetiYaniti) {
  kalemOzeti.mockResolvedValue(y)
  const w = mount(TasarrufOzetiDialog, {
    props: { tasarruf: t, visible: true },
    global: { plugins: [PrimeVue], stubs },
  })
  await flushPromises()

  return w
}

beforeEach(() => kalemOzeti.mockReset())

describe('Tasarruf özeti (o gün → bugün)', () => {
  it('ayrılan tutar ile bugünkü değer; kâr yeşil; numaralar, not ve Düzenle', async () => {
    const t = kalem({ not: 'Kızıma', gun_ad: 'Altın günü' })
    const w = await kur(t, yanit(t))
    expect(kalemOzeti).toHaveBeenCalledWith(7)
    expect(w.get('[data-test="ozet-o-gun"]').text()).toContain('₺5.610')
    expect(w.get('[data-test="ozet-o-gun"]').text()).toContain('2 gr ×')
    expect(w.get('[data-test="ozet-bugun"]').text()).toContain('₺6.000')
    const fark = w.get('[data-test="ozet-fark"]')
    expect(fark.attributes('data-ton')).toBe('iyi')
    expect(fark.text()).toContain('+₺390')
    expect(w.get('[data-test="ozet-baslik"]').text()).toContain('T-7')
    expect(w.get('[data-test="ozet-baslik"]').text()).toContain('Kasa')
    expect(w.get('[data-test="ozet-gun"]').text()).toContain('Altın günü')
    expect(w.get('[data-test="ozet-not"]').text()).toContain('Kızıma')

    await w.get('[data-test="ozet-duzenle"]').trigger('click')
    expect(w.emitted('duzenle')?.[0]).toEqual([t])
    expect(w.emitted('update:visible')?.[0]).toEqual([false])
  })

  it('verilen alım: hesap yerine "verildi"; düşüş kırmızı', async () => {
    const t = kalem({
      hesap_id: null,
      hesap_ad: null,
      islem_id: null,
      islem_no: null,
      hesaba_eklendi: false,
      birim_fiyat: null,
      tutar: 5200,
    })
    const w = await kur(t, yanit(t, { o_gun: 5200, bugun: 5000, fark: -200, fark_yuzde: -3.85 }))
    expect(w.find('[data-test="ozet-verildi"]').exists()).toBe(true)
    expect(w.get('[data-test="ozet-o-gun"]').text()).toContain('ayrılan tutar')
    const fark = w.get('[data-test="ozet-fark"]')
    expect(fark.attributes('data-ton')).toBe('kotu')
    expect(fark.text()).toContain('-₺200')
  })

  it('nakit tasarrufta karşılaştırma yok, tutar ve "Not eklenmemiş"', async () => {
    const t = kalem({ varlik_kod: 'TL', varlik_tur: 'nakit', varlik_birim: 'TL', miktar: 1000 })
    const w = await kur(
      t,
      yanit(t, {
        karsilastirilir: false,
        guncel_fiyat: null,
        o_gun: null,
        bugun: null,
        fark: null,
        fark_yuzde: null,
      }),
    )
    expect(w.find('[data-test="ozet-fark"]').exists()).toBe(false)
    expect(w.get('[data-test="ozet-sade"]').text()).toContain('₺5.610')
    expect(w.get('[data-test="ozet-not"]').text()).toContain('Not eklenmemiş')
  })
})

import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import PrimeVue from 'primevue/config'
import ToastService from 'primevue/toastservice'
import type { AylikOzet, ParaOlayi, ParaTakvimi as Takvim } from '@/api/aile'
import { useGeriAl } from '@/composables/useGeriAl'
import {
  butceDilimleri,
  gunAcisi,
  gunIsaretleri,
  KUTU,
  nokta,
  yuzdeIyelik,
  zamanEtiketi,
} from '@/utils/aySaati'

const api = vi.hoisted(() => ({
  ekstreGuncelle: vi.fn<(id: number, v: unknown) => Promise<unknown>>(() => Promise.resolve({})),
  faturaGuncelle: vi.fn<(id: number, v: unknown) => Promise<unknown>>(() => Promise.resolve({})),
}))
vi.mock('@/api/aile', async (asil) => ({
  ...(await asil<typeof import('@/api/aile')>()),
  aileApi: api,
}))

function olay(o: Partial<ParaOlayi> & Pick<ParaOlayi, 'tur' | 'tarih'>): ParaOlayi {
  return {
    anahtar: `${o.tur}-${o.tarih}`,
    yon: 'cikar',
    gun_farki: Number(o.tarih.slice(8, 10)) - 23,
    durum: 'bekliyor',
    ad: 'Kayıt',
    tutar: 100,
    tahmini: false,
    kayit: null,
    ...o,
  } as ParaOlayi
}
const bonus = olay({
  tur: 'ekstre',
  tarih: '2026-12-20',
  ad: 'Bonus kart borcu',
  tutar: 18420,
  durum: 'gecikti',
  kayit: { id: 7, kart_id: 1, asgari_odeme: 3684 },
})
const fatura = olay({
  tur: 'fatura',
  tarih: '2026-12-24',
  ad: 'Enerjisa faturası',
  tutar: 910,
  kayit: {
    id: 9,
    saglayici_id: 3,
    hizmet_donemi: '2026-11',
    tutar: 910,
    son_odeme_tarihi: '2026-12-24',
    durum: 'bekliyor',
    odeme_tarihi: null,
    kart_islemi_id: null,
    not: null,
  } as never,
})
const kira = olay({
  tur: 'gelir',
  tarih: '2026-12-28',
  ad: 'Kira geliri',
  yon: 'girer',
  tutar: 25000,
  kayit: { kaynak: { id: 4 }, donem: '2026-12', tarih: '2026-12-28' } as never,
})
const gun = olay({
  tur: 'gun',
  tarih: '2026-12-28',
  ad: 'Mahalle günü',
  tutar: 6000,
  tahmini: true,
  kayit: { gun: { miktar: '2', varlik_birim: 'gr', varlik_ad: 'Gram altın' } } as never,
})

function takvim(ek: Partial<Takvim> = {}): Takvim {
  return {
    donem: '2026-12',
    bugun: '2026-12-23',
    olaylar: [bonus, fatura, gun, kira],
    gecikenler: [bonus],
    yaklasan: {
      gun: 10,
      olaylar: [fatura, gun, kira],
      cikacak: 6910,
      girecek: 25000,
      tutarsiz: 0,
    },
    ...ek,
  }
}
const ozet = {
  donem: '2026-12',
  gelir: { toplam: 157000 },
  gider: { toplam: 58400 },
  tasarruf: { toplam: 31500 },
  kalan: 67100,
} as AylikOzet

describe('Ay saati yerleşimi', () => {
  it('gün saat 12den başlar; dilimler gelire bölünür, ek okunuşa göre', () => {
    // 1. gün en üstte, ayın ortası en altta
    expect(nokta(gunAcisi(1, 31), 146).y).toBeLessThan(40)
    expect(nokta(gunAcisi(16, 31), 146).y).toBeGreaterThan(KUTU - 40)

    const d = butceDilimleri({ gelir: 157000, gider: 58400, tasarruf: 31500, kalan: 67100 })
    expect(d.map((x) => x.pay)).toEqual([37, 20, 43])
    expect(d.every((x) => x.yol)).toBe(true)
    expect([43, 20, 37, 100, 0, 6, 40].map(yuzdeIyelik)).toEqual([
      "%43'ü",
      "%20'si",
      "%37'si",
      "%100'ü",
      "%0'ı",
      "%6'sı",
      "%40'ı",
    ])
  })

  it('gelirden fazla harcanınca kalan dilimi yok; gelir yoksa pay yok', () => {
    const eksi = butceDilimleri({ gelir: 100, gider: 130, tasarruf: 20, kalan: -50 })
    expect(eksi.map((x) => x.yol !== null)).toEqual([true, true, false])
    const bos = butceDilimleri({ gelir: 0, gider: 0, tasarruf: 0, kalan: 0 })
    expect(bos.map((x) => [x.pay, x.yol])).toEqual([
      [null, null],
      [null, null],
      [null, null],
    ])
  })

  it('aynı günün olayları tek işarette; renk en acil olandan', () => {
    const i = gunIsaretleri([bonus, fatura, gun, kira], 31)
    expect(i.map((x) => [x.gun, x.adet, x.ton, x.yuvarlak])).toEqual([
      [20, 1, 'gecikti', true],
      [24, 1, 'cikar', true],
      [28, 2, 'cikar', true],
    ])
    const bitmis = gunIsaretleri([{ ...kira, durum: 'tamam' }], 31)[0]!
    expect([bitmis.ton, bitmis.bitti, bitmis.yuvarlak]).toEqual(['tamam', true, false])
    // Yeni ekstreye geçen borç gri ama ✓ değil
    const gecti = gunIsaretleri([{ ...bonus, durum: 'gecti' }], 31)[0]!
    expect([gecti.ton, gecti.bitti]).toEqual(['tamam', false])
  })

  it('zaman etiketi', () => {
    const e = (gun_farki: number, ek: Partial<ParaOlayi> = {}) =>
      zamanEtiketi({ ...bonus, durum: 'bekliyor', gun_farki, ...ek } as ParaOlayi)
    expect([e(0), e(1), e(5)]).toEqual(['Bugün', 'Yarın', '5 gün sonra'])
    expect(e(-3, { durum: 'gecikti' })).toBe('3 gün gecikti')
    expect(e(-3, { durum: 'gecikti', yon: 'girer' })).toBe('3 gün geçti')
    expect(e(-3, { durum: 'gecti' })).toBe('Sonraki ekstreye geçti')
  })
})

describe('Para takvimi bölümü', () => {
  // İlk derleme yavaş makinede test süresinden yemesin
  beforeAll(() => import('@/components/aile/ParaTakvimi.vue'), 60_000)
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'], now: new Date('2026-12-23T10:00:00') })
    vi.stubGlobal('matchMedia', () => ({
      matches: false,
      addEventListener: () => {},
      removeEventListener: () => {},
    }))
    setActivePinia(createPinia())
    api.ekstreGuncelle.mockClear()
    api.faturaGuncelle.mockClear()
  })
  afterEach(() => {
    useGeriAl().kapat()
    vi.useRealTimers()
  })

  async function kur(t: Takvim | null) {
    const { default: ParaTakvimi } = await import('@/components/aile/ParaTakvimi.vue')
    const w = mount(ParaTakvimi, {
      props: { ozet, takvim: t },
      global: {
        plugins: [PrimeVue, ToastService],
        stubs: { RouterLink: { template: '<a><slot /></a>' } },
      },
    })
    await flushPromises()
    const metin = (alan: string) =>
      w.findAll(`[data-test="${alan}"]`).map((e) => e.text().replace(/\s+/g, ' '))

    return { w, metin }
  }

  it('geciken ödeme seçili gelir; dilim ve gün dokununca değişir', async () => {
    const { w, metin } = await kur(takvim())
    expect(metin('orta-tutar')[0]).toContain('67.100')
    expect(metin('orta-not')[0]).toBe("gelirin %43'ü")
    expect(metin('ozet-gelir')[0]).toContain('157.000')
    expect(metin('olay-karti')).toHaveLength(1)
    expect(metin('olay-karti')[0]).toContain('3 gün gecikti · 20 Ara')
    expect(metin('olay-tutar')[0]).toBe('-₺18.420')
    expect(metin('para-ozeti')[0]).toBe(
      'Bugün 23 Aralık. ₺6.910 çıkacak, ₺25.000 girecek. 1 kayıt gecikti.',
    )
    expect(metin('para-satiri')).toHaveLength(4)

    await w.get('[data-test="dugme-gider"]').trigger('click')
    expect(metin('orta-not')[0]).toBe("gelirin %37'si")

    // 28'inde iki kayıt var: ikisi de görünür
    await w.findAll('[data-test="gun-isareti"]')[2]!.trigger('click')
    expect(metin('olay-tutar')).toEqual(['~-₺6.000', '+₺25.000'])
    expect(metin('olay-ayrinti')).toEqual(['2 gr Gram altın'])
    w.unmount()
  })

  it('kart borcu ve fatura tek dokunuşla ödenir, geri alınır', async () => {
    const { w } = await kur(takvim())
    await w.get('[data-test="olay-yap"]').trigger('click')
    await flushPromises()
    expect(api.ekstreGuncelle).toHaveBeenLastCalledWith(7, { odendi: true })
    expect(w.emitted('degisti')).toHaveLength(1)
    const { bildirim } = useGeriAl()
    expect(bildirim.value?.mesaj).toBe('Bonus kart borcu ödendi')
    await bildirim.value!.geriAl()
    expect(api.ekstreGuncelle).toHaveBeenLastCalledWith(7, { odendi: false })

    // Yenilenen veride bitti: kart yerinde kalır, "Geri al" çıkar
    const biten = { ...bonus, durum: 'tamam' } as ParaOlayi
    await w.setProps({ takvim: takvim({ olaylar: [biten, fatura], gecikenler: [] }) })
    expect(w.get('[data-test="olay-karti"]').text()).toContain('Tamamlandı')
    await w.get('[data-test="olay-geri-al"]').trigger('click')
    await flushPromises()
    expect(api.ekstreGuncelle).toHaveBeenLastCalledWith(7, { odendi: false })

    await w.get('[data-test="para-satiri"]').trigger('click')
    await w.get('[data-test="olay-yap"]').trigger('click')
    await flushPromises()
    // Yalnız durum ve ödeme günü değişir, öteki alanlar korunur
    expect(api.faturaGuncelle).toHaveBeenLastCalledWith(9, {
      saglayici_id: 3,
      hizmet_donemi: '2026-11',
      tutar: 910,
      son_odeme_tarihi: '2026-12-24',
      durum: 'odendi',
      odeme_tarihi: '2026-12-23',
      not: null,
    })
    w.unmount()
  })

  it('gelir ve altın günü sayfanın formunu açtırır', async () => {
    const { w } = await kur(takvim())
    await w.findAll('[data-test="gun-isareti"]')[2]!.trigger('click')
    const [alim, alindi] = w.findAll('[data-test="olay-yap"]')
    expect([alim!.text(), alindi!.text()]).toEqual(['Alımı yap', 'Alındı'])
    await alim!.trigger('click')
    await alindi!.trigger('click')
    expect(w.emitted('alim')).toEqual([[gun.kayit]])
    expect(w.emitted('alindi')).toEqual([[kira.kayit]])
    expect(api.ekstreGuncelle).not.toHaveBeenCalled()
    w.unmount()
  })

  it('başka ayda ayın günleri; takvim yüklenemezse halka durur, tekrar denenir', async () => {
    const biten = { ...kira, durum: 'tamam', kayit: null } as ParaOlayi
    const a = await kur(takvim({ donem: '2026-11', olaylar: [biten] }))
    expect(a.metin('para-listesi')[0]).toContain('Ayın günleri')
    expect(a.metin('para-satiri')).toHaveLength(1)
    // Bitmiş ayda sıradaki iş yoktur
    expect(a.metin('olay-karti')).toHaveLength(0)
    a.w.unmount()

    const b = await kur(null)
    expect(b.metin('orta-tutar')[0]).toContain('67.100')
    await b.w.get('[data-test="takvim-tekrar"]').trigger('click')
    expect(b.w.emitted('degisti')).toHaveLength(1)
    b.w.unmount()
  })
})

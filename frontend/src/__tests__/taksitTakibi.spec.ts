import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import PrimeVue from 'primevue/config'
import type { TaksitKalemi, TaksitTakibi } from '@/api/aile'

const taksitler = vi.fn<(ay: string) => Promise<TaksitTakibi>>()
vi.mock('@/api/aile', async (asil) => ({
  ...(await asil<typeof import('@/api/aile')>()),
  aileApi: {
    taksitler: (ay: string) => taksitler(ay),
    hane: () => Promise.resolve({ hane: { id: 1, ad: 'Aile' }, uyeler: [], ben_uye_id: 1 }),
    bankalar: () => Promise.resolve([]),
    kartlar: () => Promise.resolve([]),
    kategoriler: () => Promise.resolve([]),
    faturaTurleri: () => Promise.resolve([]),
    saglayicilar: () => Promise.resolve([]),
    gelirTurleri: () => Promise.resolve([]),
  },
}))

function kalem(ek: Partial<TaksitKalemi>): TaksitKalemi {
  return {
    islem_id: 1,
    kart_id: 7,
    kart_ad: 'Bonus',
    aciklama: 'TELEFON',
    taksit_no: 4,
    taksit_sayisi: 12,
    aya_dusen: 1250,
    kalan_adet: 8,
    kalan_tutar: 10000,
    kalan_tahmini: false,
    toplam_borc: 15000,
    toplam_tahmini: true,
    son: false,
    tahmini: false,
    ...ek,
  }
}

function ornek(): TaksitTakibi {
  const telefon = kalem({})
  const buzdolabi = kalem({
    islem_id: 2,
    aciklama: 'BUZDOLABI',
    taksit_no: 9,
    taksit_sayisi: 9,
    aya_dusen: 2100,
    kalan_adet: 0,
    kalan_tutar: 0,
    son: true,
  })
  const koltuk = kalem({
    islem_id: 3,
    aciklama: 'KOLTUK',
    taksit_no: 1,
    taksit_sayisi: 6,
    aya_dusen: 3250,
  })

  return {
    donem: '2026-12',
    etiket: 'Aralık 2026',
    bu_ay: {
      toplam: 6600,
      adet: 3,
      tahmini: false,
      kalemler: [koltuk, buzdolabi, telefon],
      biten_adet: 1,
      kalan_borc: 26250,
      kalan_tahmini: true,
    },
    devreden: { toplam: 3350, adet: 2, tahmini: false, kalemler: [buzdolabi, telefon] },
    yeni: { toplam: 3250, adet: 1, tahmini: false, kalemler: [koltuk] },
    gelecek: {
      donem: '2027-01',
      etiket: 'Ocak 2027',
      toplam: 4500,
      adet: 2,
      tahmini: true,
      kalemler: [
        { ...koltuk, taksit_no: 2, tahmini: true },
        { ...telefon, taksit_no: 5, tahmini: true },
      ],
    },
  }
}

describe('Taksit takibi', () => {
  beforeEach(() => {
    taksitler.mockReset()
    vi.stubGlobal('matchMedia', () => ({
      matches: false,
      addEventListener: () => {},
      removeEventListener: () => {},
    }))
  })

  it('geçen aydan kalan, bu ay yeni ve gelecek ay ayrı listelenir; son taksit ve tahmini işaretli', async () => {
    taksitler.mockResolvedValue(ornek())
    const { default: TaksitlerView } = await import('@/views/aile/TaksitlerView.vue')
    setActivePinia(createPinia())
    const sayfa = mount(TaksitlerView, { global: { plugins: [PrimeVue] } })
    await flushPromises()

    const metin = (alan: string) => sayfa.get(`[data-test="${alan}"]`).text().replace(/\s+/g, ' ')
    expect(metin('bu-ay-toplam')).toContain('6.600')
    expect(metin('taksit-ozeti')).toContain('Bu ay 1 taksit bitiyor')
    expect(metin('taksit-ozeti')).toContain('26.250')
    expect(metin('devreden')).toContain('BUZDOLABI')
    expect(metin('devreden')).toContain('TELEFON')
    expect(metin('devreden')).not.toContain('KOLTUK')
    expect(sayfa.get('[data-test="devreden"]').find('[data-test="son-taksit"]').exists()).toBe(true)
    expect(metin('yeni')).toContain('KOLTUK')
    expect(metin('yeni')).toContain('1/6')
    expect(metin('gelecek')).toContain('Ocak 2027')
    expect(metin('gelecek')).toContain('2/6')
    expect(metin('gelecek')).toContain('5/12')
    expect(sayfa.get('[data-test="gelecek"]').findAll('[data-test="tahmini"]')).toHaveLength(2)
    expect(sayfa.find('[data-test="tahmin-notu"]').exists()).toBe(true)
    expect(taksitler).toHaveBeenCalledTimes(1)
    sayfa.unmount()
  })

  it('taksit yoksa boş durum gösterir', async () => {
    const bos = ornek()
    bos.bu_ay = { ...bos.bu_ay, adet: 0, toplam: 0, kalemler: [] }
    bos.gelecek = { ...bos.gelecek, adet: 0, toplam: 0, kalemler: [] }
    taksitler.mockResolvedValue(bos)
    const { default: TaksitlerView } = await import('@/views/aile/TaksitlerView.vue')
    setActivePinia(createPinia())
    const sayfa = mount(TaksitlerView, { global: { plugins: [PrimeVue] } })
    await flushPromises()

    expect(sayfa.text()).toContain('Bu ay taksit yok')
    expect(sayfa.find('[data-test="devreden"]').exists()).toBe(false)
    sayfa.unmount()
  })
})

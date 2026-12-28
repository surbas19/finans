import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import PrimeVue from 'primevue/config'
import ConfirmationService from 'primevue/confirmationservice'
import ToastService from 'primevue/toastservice'
import type { AylikOzet } from '@/api/aile'

const ozet = vi.fn<(ay: string) => Promise<unknown>>()
const paraTakvimi = vi.fn<(ay: string) => Promise<unknown>>()
const rota = vi.hoisted(() => ({ query: {} as Record<string, string> }))
vi.mock('vue-router', async (asil) => ({
  ...(await asil<typeof import('vue-router')>()),
  useRoute: () => rota,
  useRouter: () => ({ push: vi.fn<() => void>() }),
}))
vi.mock('@/api/aile', async (asil) => ({
  ...(await asil<typeof import('@/api/aile')>()),
  aileApi: {
    ozet: (ay: string) => ozet(ay),
    paraTakvimi: (ay: string) => paraTakvimi(ay),
    evNakdi: () => Promise.reject(new Error('yok')),
    kaynaklar: () => Promise.resolve([]),
    giderKaynaklari: () => Promise.resolve([]),
    hane: () => Promise.resolve({ hane: { id: 1, ad: 'Aile' }, uyeler: [], ben_uye_id: 1 }),
    bankalar: () => Promise.resolve([]),
    kartlar: () => Promise.resolve([]),
    kategoriler: () => Promise.resolve([]),
    faturaTurleri: () => Promise.resolve([]),
    saglayicilar: () => Promise.resolve([]),
    gelirTurleri: () => Promise.resolve([]),
  },
}))

vi.mock('@/api/finans', async (asil) => ({
  ...(await asil<typeof import('@/api/finans')>()),
  finansApi: {
    ozet: () => Promise.resolve({ toplam: { deger: 1204596.6 } }),
    hesaplar: () => Promise.resolve({ hesaplar: [] }),
  },
}))

function ornek(): AylikOzet {
  return {
    donem: '2026-11',
    etiket: 'Kasım 2026',
    gelir: {
      donem: '2026-11',
      toplam: 50000,
      duzenli: 50000,
      duzensiz: 0,
      tek_seferlik: 0,
      kisiler: [],
      beklenenler: [],
    },
    gider: {
      toplam: 16000,
      kart_harcamasi: 1000,
      kartsiz_faturalar: 0,
      duzenli: { toplam: 15000, kalemler: [] },
      beklenenler: [
        {
          kaynak: {
            id: 4,
            uye_id: null,
            kategori_id: null,
            ad: 'Bakıcı',
            siklik: 'aylik',
            beklenen_tutar: 9000,
            gun: 5,
            baslangic: null,
            bitis: null,
            aktif: true,
            not: null,
          },
          donem: '2026-11',
          tarih: '2026-11-05',
        },
      ],
      kategoriler: [],
      kartlar: [],
      haric: [],
      taksitler: [],
      sonraki_taksitler: [],
      sonraki_taksit_aylari: [],
    },
    gunler: [],
    faturalar: {
      toplam: 0,
      odenen: 0,
      bekleyen: 0,
      kartla_odenen: 0,
      turler: [],
      donemi_bilinmeyen: 0,
    },
    tasarruf: {
      toplam: 7511,
      kalemler: [
        {
          id: 1,
          no: 'T-1',
          uye_id: null,
          hesap_id: 2,
          hesap_ad: 'Evde',
          islem_id: 3,
          islem_no: 'İ-3',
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
          miktar: 2.5,
          islem_zamani: '2026-11-10T09:30:00+03:00',
          tarih: '2026-11-10',
          donem: '2026-11',
          tutar: 7511,
          not: null,
        },
      ],
    },
    fark: 34000,
    kalan: 26489,
    uyarilar: { gecikmis_faturalar: [], bekleyen_faturalar: [], son_odemeler: [] },
  }
}

describe('Bütçe aylık özeti', () => {
  // İlk derleme yavaş makinede test süresinden yemesin
  beforeAll(() => import('@/views/aile/AileOzetView.vue'), 60_000)
  beforeEach(() => {
    ozet.mockReset()
    paraTakvimi.mockReset()
    paraTakvimi.mockImplementation((ay) =>
      Promise.resolve({
        donem: ay,
        bugun: '2026-11-13',
        olaylar: [],
        gecikenler: [],
        yaklasan: { gun: 10, olaylar: [], cikacak: 0, girecek: 0, tutarsiz: 0 },
      }),
    )
    vi.stubGlobal('matchMedia', () => ({
      matches: false,
      addEventListener: () => {},
      removeEventListener: () => {},
    }))
  })

  it('gelir, gider, tasarruf ve kalanı ayrı gösterir; beklenen gider ile tasarruf listelenir', async () => {
    ozet.mockResolvedValue(ornek())
    const { default: AileOzetView } = await import('@/views/aile/AileOzetView.vue')
    setActivePinia(createPinia())
    const sayfa = mount(AileOzetView, {
      global: {
        plugins: [PrimeVue, ConfirmationService, ToastService],
        stubs: {
          RouterLink: { template: '<a><slot /></a>' },
          VeriGrafigi: true,
          GelirFormu: true,
          GiderFormu: true,
          TasarrufFormu: true,
        },
      },
    })
    await flushPromises()

    const metin = (alan: string) => sayfa.get(`[data-test="${alan}"]`).text().replace(/\s+/g, ' ')
    expect(metin('ozet-gelir')).toContain('50.000')
    expect(metin('ozet-gider')).toContain('16.000')
    expect(metin('ozet-tasarruf')).toContain('7.511')
    expect(metin('ozet-kalan')).toContain('26.489')
    expect(sayfa.text()).toContain('Bakıcı')
    expect(sayfa.get('[data-test="tasarruf-bolumu"]').text()).toContain('Gram altın')
    expect(sayfa.get('[data-test="tasarruf-yap"]').text()).toContain('Tasarruf yap')
    expect(metin('birikim-kutusu')).toContain('1.204.596,6')
    // İçi boş bölüm başlığı çizilmez
    expect(sayfa.find('[data-test="ayrinti-gider"]').exists()).toBe(true)
    expect(sayfa.find('[data-test="ayrinti-gelir"]').exists()).toBe(false)
    expect(sayfa.find('[data-test="ayrinti-taksitler"]').exists()).toBe(false)
    expect(sayfa.find('[data-test="ayrinti-faturalar"]').exists()).toBe(false)
    sayfa.unmount()
  })

  it('adresteki ay açılır (menü takvimi); geçersizse içinde bulunulan ay', async () => {
    const { buAy } = await import('@/utils/donem')
    const { default: AileOzetView } = await import('@/views/aile/AileOzetView.vue')
    for (const [ay, beklenen] of [
      ['2026-10', '2026-10'],
      ['bozuk', buAy()],
    ] as const) {
      ozet.mockClear()
      ozet.mockResolvedValue(ornek())
      rota.query = { ay }
      setActivePinia(createPinia())
      const sayfa = mount(AileOzetView, {
        global: {
          plugins: [PrimeVue, ConfirmationService, ToastService],
          stubs: { RouterLink: { template: '<a><slot /></a>' }, VeriGrafigi: true },
        },
      })
      await flushPromises()
      expect(ozet).toHaveBeenCalledWith(beklenen)
      sayfa.unmount()
    }
    rota.query = {}
  })

  it('taksitler ve sonraki taksitler akordiyon; kart başına kalan taksit toplamı', async () => {
    const veri = ornek()
    veri.gider.taksitler = [
      {
        islem_id: 1,
        aciklama: 'TEKNOSA',
        kart_id: 7,
        taksit_no: 1,
        taksit_sayisi: 6,
        aya_dusen: 250.25,
        toplam_borc: 1501.5,
        toplam_tahmini: true,
      },
    ]
    veri.gider.sonraki_taksitler = [
      {
        kart_id: 7,
        ad: 'Bonus',
        toplam: 1251.25,
        tahmini: true,
        kalem_sayisi: 1,
        kalemler: [
          {
            islem_id: 1,
            aciklama: 'TEKNOSA',
            kalan_adet: 5,
            aya_dusen: 250.25,
            kalan_toplam: 1251.25,
            tahmini: true,
          },
        ],
      },
    ]
    veri.gider.sonraki_taksit_aylari = [
      {
        donem: '2026-12',
        etiket: 'Aralık 2026',
        toplam: 500.5,
        kartlar: [{ kart_id: 7, ad: 'Bonus', tutar: 500.5 }],
      },
      {
        donem: '2027-01',
        etiket: 'Ocak 2027',
        toplam: 250.25,
        kartlar: [{ kart_id: 7, ad: 'Bonus', tutar: 250.25 }],
      },
    ]
    ozet.mockResolvedValue(veri)
    const { default: AileOzetView } = await import('@/views/aile/AileOzetView.vue')
    setActivePinia(createPinia())
    const sayfa = mount(AileOzetView, {
      global: {
        plugins: [PrimeVue, ConfirmationService, ToastService],
        stubs: {
          RouterLink: { template: '<a><slot /></a>' },
          VeriGrafigi: true,
          GelirFormu: true,
          GiderFormu: true,
          TasarrufFormu: true,
        },
      },
    })
    await flushPromises()
    // Ayrıntı akordiyonu kapalı başlar; başlıkta ay toplamı yazar, açınca kart başına toplam görünür
    const taksitler = sayfa.get('[data-test="ayrinti-taksitler"]')
    expect(taksitler.attributes('aria-expanded')).toBe('false')
    expect(taksitler.text().replace(/\s+/g, ' ')).toContain('1 taksit bu ay')
    expect(taksitler.text()).toContain('250,3')
    const sonraki = sayfa.get('[data-test="ayrinti-sonraki"]')
    expect(sonraki.text()).toContain('1.251,3')
    await sonraki.trigger('click')
    await flushPromises()
    const kart = sayfa.get('[data-test="sonraki-taksit-karti"]').text().replace(/\s+/g, ' ')
    expect(kart).toContain('1.251,3')
    expect(kart).toContain('5 taksit')
    // Sonraki her ay ayrı satır: ay adı + o ayın taksit toplamı
    const aylar = sayfa
      .findAll('[data-test="sonraki-taksit-ayi"]')
      .map((e) => e.text().replace(/\s+/g, ' '))
    expect(aylar).toHaveLength(2)
    expect(aylar[0]).toContain('Aralık 2026')
    expect(aylar[0]).toContain('500,5')
    expect(aylar[1]).toContain('Ocak 2027')
    expect(aylar[1]).toContain('250,3')
    sayfa.unmount()
  })

  it('altın / döviz günleri: bekleyen günde alım düğmesi, yapılanda rozet', async () => {
    const veri = ornek()
    const gun = (id: number, ad: string) => ({
      id,
      ad,
      hesap_id: 1,
      hesap_ad: 'Evde',
      varlik_id: 9,
      varlik_ad: 'Gram altın',
      varlik_kod: 'GRAM',
      varlik_tur: 'altin',
      varlik_birim: 'gr',
      miktar: '5',
      ay_gunu: 10,
      baslangic: '2026-09-01',
      ay_sayisi: 6,
      bizde_ay: null,
      aktif: true,
    })
    veri.gunler = [
      {
        gun: gun(1, 'Mahalle günü'),
        donem: '2026-11',
        tarih: '2026-11-10',
        durum: 'bekliyor',
        vadesi_geldi: true,
        tasarruf_id: null,
        elden: false,
      },
      {
        gun: gun(2, 'Dolar günü'),
        donem: '2026-11',
        tarih: '2026-11-20',
        durum: 'yapildi',
        vadesi_geldi: false,
        tasarruf_id: 4,
        elden: true,
      },
      {
        gun: gun(3, 'Bizim ay'),
        donem: '2026-11',
        tarih: '2026-11-25',
        durum: 'sira_bizde',
        vadesi_geldi: false,
        tasarruf_id: null,
        elden: false,
      },
    ]
    ozet.mockResolvedValue(veri)
    const { default: AileOzetView } = await import('@/views/aile/AileOzetView.vue')
    setActivePinia(createPinia())
    const sayfa = mount(AileOzetView, {
      global: {
        plugins: [PrimeVue, ConfirmationService, ToastService],
        stubs: {
          RouterLink: { template: '<a><slot /></a>' },
          VeriGrafigi: true,
          GelirFormu: true,
          GiderFormu: true,
          TasarrufFormu: true,
          TasarrufGunuFormu: true,
        },
      },
    })
    await flushPromises()
    const satirlar = sayfa.findAll('[data-test="gun-satiri"]')
    expect(satirlar).toHaveLength(3)
    expect(satirlar[0]!.text()).toContain('Mahalle günü')
    expect(satirlar[0]!.text()).toContain('5 gr Gram altın')
    expect(satirlar[0]!.find('[data-test="gun-alimi-yap"]').text()).toContain('Bu ayın alımını yap')
    expect(satirlar[0]!.find('[data-test="gun-evden-ver"]').text()).toBe('Evdeki altından')
    expect(satirlar[1]!.find('[data-test="gun-yapildi"]').text()).toBe('Evdekinden verildi')
    expect(satirlar[1]!.find('[data-test="gun-evden-ver"]').exists()).toBe(false)
    expect(satirlar[1]!.find('[data-test="gun-alimi-yap"]').exists()).toBe(false)
    // Sıra bizde: rozet var, alım düğmesi yok
    expect(satirlar[2]!.find('[data-test="gun-sira-bizde"]').text()).toBe('Sıra bizde')
    expect(satirlar[2]!.find('[data-test="gun-alimi-yap"]').exists()).toBe(false)
    sayfa.unmount()
  })
})

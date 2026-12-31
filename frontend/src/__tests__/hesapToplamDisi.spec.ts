import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import PrimeVue from 'primevue/config'
import ToastService from 'primevue/toastservice'
import type { HesapGirdisi, HesapOzeti, Ozet, PerformansNoktasi, Pozisyon } from '@/api/finans'
import type { OdemeKaynaklari } from '@/api/aile'
import { butceHesaplari, hesapSecenekAdi } from '@/utils/hesapSecimi'

/**
 * Genel toplama dahil olmayan hesap (ör. okul adına): listede "Hariç" etiketiyle kendi değerini gösterir; toplamlara
 * girmez, Bütçe formlarında önerilmez.
 */
const ozet = vi.fn<(hesapId: number | null) => Promise<Ozet>>()
const hesaplar = vi.fn<() => Promise<{ hesaplar: HesapOzeti[] }>>()
const performans = vi.fn<() => Promise<PerformansNoktasi[]>>()
const hesapEkle = vi.fn<(veri: HesapGirdisi) => Promise<unknown>>()
const hesapGuncelle = vi.fn<(id: number, veri: HesapGirdisi) => Promise<unknown>>()
vi.mock('@/api/finans', async (asil) => ({
  ...(await asil<typeof import('@/api/finans')>()),
  finansApi: {
    ozet: (h: number | null) => ozet(h),
    hesaplar: () => hesaplar(),
    performans: () => performans(),
    hesapEkle: (v: HesapGirdisi) => hesapEkle(v),
    hesapGuncelle: (id: number, v: HesapGirdisi) => hesapGuncelle(id, v),
  },
}))
const odemeKaynaklari = vi.fn<() => Promise<OdemeKaynaklari>>()
vi.mock('@/api/aile', async (asil) => ({
  ...(await asil<typeof import('@/api/aile')>()),
  aileApi: { odemeKaynaklari: () => odemeKaynaklari() },
}))
// Simge adresi (/icon-192.png) testte dosya yolu olarak çözülemez
vi.mock('@/components/UygulamaKurKarti.vue', () => ({ default: { template: '<i />' } }))

const hesap = (id: number, ad: string, deger: number, ek: Partial<HesapOzeti> = {}): HesapOzeti =>
  ({
    id,
    ad,
    tur: 'banka',
    renk: 'teal',
    sira: id,
    not: null,
    deger,
    gunluk_degisim: deger / 100,
    gunluk_yuzde: 1,
    varlik_sayisi: 1,
    toplama_dahil: true,
    zekata_dahil: true,
    ...ek,
  }) as HesapOzeti
const okul = hesap(2, 'Okul', 6000, { toplama_dahil: false })

const poz = (hesapId: number, id: number, ek: Partial<Pozisyon> = {}): Pozisyon => ({
  hesap_id: hesapId,
  varlik: {
    id,
    tur: 'altin',
    kod: `GRAM${id}`,
    ad: `Gram altın ${id}`,
    birim: 'gr',
    para_birimi: 'TRY',
    kaynak: 'elle',
    gecikmeli: false,
    fiyat: null,
  },
  miktar: 2,
  maliyeti_bilinmeyen_miktar: 0,
  ortalama_maliyet: 2500,
  maliyet: 5000,
  fiyat_tl: 3000,
  deger: 6000,
  kz: 1000,
  kz_yuzde: 20,
  gunluk_degisim: null,
  gerceklesen_kz: null,
  gerceklesen_kz_eksik: false,
  dahil: true,
  hesap_dahil: true,
  ...ek,
})

const pencere = {
  UygulamaPenceresi: {
    props: ['visible'],
    template: '<div v-if="visible"><slot name="header" /><slot /></div>',
  },
}
const RouterLink = { template: '<a><slot /></a>' }

beforeEach(() => {
  setActivePinia(createPinia())
  localStorage.clear()
  vi.stubGlobal('matchMedia', () => ({
    matches: false,
    addEventListener: () => {},
    removeEventListener: () => {},
  }))
  vi.stubGlobal(
    'ResizeObserver',
    class {
      observe() {}
      unobserve() {}
      disconnect() {}
    },
  )
  for (const f of [hesapEkle, hesapGuncelle]) f.mockReset().mockResolvedValue({})
  hesaplar.mockReset().mockResolvedValue({ hesaplar: [hesap(1, 'Evde', 30000), okul] })
  performans.mockReset().mockResolvedValue([])
})

describe('Hesap formu: Genel toplama dahil et', () => {
  async function kur(duzenlenen: HesapOzeti | null) {
    const { default: HesapFormu } = await import('@/components/HesapFormu.vue')
    const w = mount(HesapFormu, {
      props: { visible: false, hesap: duzenlenen },
      global: { plugins: [PrimeVue, ToastService], stubs: { ...pencere, RenkSecici: true } },
    })
    await w.setProps({ visible: true })
    await flushPromises()

    return w
  }

  it('yeni hesap dahil başlar; kapatılınca zekât anahtarı gizlenir ve kapalı gönderilir', async () => {
    const w = await kur(null)
    const anahtar = w.get('input#hesap-toplam')
    expect((anahtar.element as HTMLInputElement).checked).toBe(true)
    expect(w.find('input#hesap-zekat').exists()).toBe(true)

    await w.get('input#hesap-ad').setValue('Okul')
    await anahtar.setValue(false)
    expect(w.find('input#hesap-zekat').exists()).toBe(false)
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(hesapEkle).toHaveBeenCalledWith(
      expect.objectContaining({ ad: 'Okul', toplama_dahil: false, zekata_dahil: true }),
    )
    w.unmount()
  })

  it('düzenlemede kayıttaki durumla açılır, geri açılabilir', async () => {
    const w = await kur(okul)
    const anahtar = w.get('input#hesap-toplam')
    expect((anahtar.element as HTMLInputElement).checked).toBe(false)
    await anahtar.setValue(true)
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(hesapGuncelle).toHaveBeenCalledWith(2, expect.objectContaining({ toplama_dahil: true }))
    w.unmount()
  })
})

describe('Hesap listesi ve toplamlar', () => {
  it('hariç hesap etiketli, payı yazılmaz; değeri görünür', async () => {
    const { default: HesapListesi } = await import('@/components/hesap/HesapListesi.vue')
    const w = mount(HesapListesi, {
      props: { hesaplar: [hesap(1, 'Evde', 30000), okul], genelToplam: 30000 },
      global: { plugins: [PrimeVue], stubs: { RouterLink } },
    })
    const [evde, haric] = w.findAll('[data-test="hesap-satiri"]')
    expect(evde!.find('[data-test="hesap-haric"]').exists()).toBe(false)
    expect(evde!.get('[data-test="hesap-payi"]').text()).toBe('%100')
    expect(haric!.get('[data-test="hesap-haric"]').text()).toContain('Hariç')
    expect(haric!.find('[data-test="hesap-payi"]').exists()).toBe(false)
    expect(haric!.text()).toContain('₺6.000')
  })

  it('Hesaplar sayfasının toplamı ve bugünü hariç hesabı saymaz, listede durur', async () => {
    const { default: HesaplarView } = await import('@/views/HesaplarView.vue')
    const kur = async () => {
      const w = mount(HesaplarView, {
        global: { plugins: [PrimeVue, ToastService], stubs: { RouterLink, HesapFormu: true } },
      })
      await flushPromises()

      return w
    }
    const w = await kur()
    const kart = w.get('[data-test="hesaplar-toplam"]')
    expect(kart.text()).toContain('₺30.000')
    expect(kart.text()).toContain('₺300')
    expect(w.get('[data-test="hesaplar-sayisi"]').text().replace(/\s+/g, ' ')).toBe(
      'Toplam · 1 hesap (1 hesap hariç)',
    )
    expect(w.findAll('[data-test="hesap-satiri"]')).toHaveLength(2)
    w.unmount()

    hesaplar.mockResolvedValue({ hesaplar: [hesap(1, 'Evde', 30000)] })
    const tek = await kur()
    expect(tek.get('[data-test="hesaplar-sayisi"]').text()).toBe('Toplam · 1 hesap')
    tek.unmount()
  })

  it('Portföy özeti penceresi: genel toplam ve kopyalanan metin', async () => {
    ozet.mockReset().mockResolvedValue({
      hesaplar: [hesap(1, 'Evde', 30000), okul],
      pozisyonlar: [poz(1, 7, { deger: 30000 }), poz(2, 8, { dahil: false, hesap_dahil: false })],
    } as unknown as Ozet)
    const yaz = vi.fn<(m: string) => Promise<void>>().mockResolvedValue()
    Object.defineProperty(navigator, 'clipboard', {
      value: { writeText: (m: string) => yaz(m) },
      configurable: true,
    })
    const { default: PortfoyOzetiDialog } = await import('@/components/PortfoyOzetiDialog.vue')
    const w = mount(PortfoyOzetiDialog, {
      props: { visible: false },
      global: { plugins: [PrimeVue, ToastService], stubs: pencere },
    })
    await w.setProps({ visible: true })
    await flushPromises()
    const [evde, haric] = w.findAll('[data-test="ozet-hesap"]')
    expect(evde!.find('[data-test="ozet-haric"]').exists()).toBe(false)
    expect(haric!.find('[data-test="ozet-haric"]').exists()).toBe(true)
    expect(haric!.get('[data-test="ozet-hesap-toplam"]').text()).toBe('₺6.000')
    expect(w.get('[data-test="ozet-genel"]').text()).toBe('₺30.000')

    await w.get('[data-test="ozet-kopyala"]').trigger('click')
    await flushPromises()
    const metin = yaz.mock.calls[0]![0]
    expect(metin).toContain('EVDE — ₺30.000\n')
    expect(metin).toContain('OKUL — ₺6.000 (genel toplama dahil değil)')
    expect(metin).toContain('GENEL TOPLAM — ₺30.000')
    w.unmount()
  })

  it('Portföy özetinde yalnız satır düzeyinde hariç olanlar "dahil olmayanlar"da sıralanır', async () => {
    const { default: OzetView } = await import('@/views/OzetView.vue')
    const veri = (pozisyonlar: Pozisyon[]) =>
      ({
        usd_kuru: null,
        toplam: hesap(0, '', 30000),
        hesaplar: [hesap(1, 'Evde', 30000), okul],
        dagilim: [],
        varliklar: [poz(1, 7, { hesap_id: null })],
        pozisyonlar,
        son_guncelleme: null,
      }) as unknown as Ozet
    const kur = async () => {
      const w = shallowMount(OzetView, {
        global: { plugins: [PrimeVue, ToastService], stubs: { RouterLink } },
      })
      await flushPromises()

      return w
    }
    const hesapHaric = poz(2, 8, { dahil: false, hesap_dahil: false })
    ozet.mockReset().mockResolvedValue(veri([poz(1, 7), poz(1, 9, { dahil: false }), hesapHaric]))
    const w = await kur()
    const bolum = w.get('[data-test="haric-bolumu"]')
    const { default: PozisyonListesi } = await import('@/components/PozisyonListesi.vue')
    const liste = bolum.getComponent(PozisyonListesi).props('pozisyonlar')
    expect(liste.map((p) => p.varlik.id)).toEqual([9])
    w.unmount()

    // Yalnız hesap düzeyinde hariç varsa bölüm hiç çizilmez
    ozet.mockResolvedValue(veri([poz(1, 7), hesapHaric]))
    const bos = await kur()
    expect(bos.find('[data-test="haric-bolumu"]').exists()).toBe(false)
    bos.unmount()
  })

  it('hesabı hariç satırda dahil düğmesi yoktur, "Hariç" etiketi ve aktarma durur', async () => {
    const { default: PozisyonListesi } = await import('@/components/PozisyonListesi.vue')
    const w = mount(PozisyonListesi, {
      props: {
        pozisyonlar: [poz(1, 7), poz(2, 8, { dahil: false, hesap_dahil: false })],
        degistirilebilir: true,
      },
      global: { plugins: [PrimeVue], stubs: { RouterLink } },
    })
    const [acik, haric] = w.findAll('li')
    expect(acik!.find('[data-test="dahil-dugmesi"]').exists()).toBe(true)
    expect(haric!.find('[data-test="dahil-dugmesi"]').exists()).toBe(false)
    expect(haric!.find('[data-test="haric-etiketi"]').exists()).toBe(true)
    expect(haric!.find('[data-test="aktar-dugmesi"]').exists()).toBe(true)
    w.unmount()
  })
})

describe('Bütçe formlarında hesap seçimi', () => {
  it('butceHesaplari hariç hesabı önermez; kayıtta zaten seçiliyse bırakır', () => {
    const liste = [{ id: 1 }, { id: 2, toplama_dahil: false }, { id: 3, toplama_dahil: true }]
    expect(butceHesaplari(liste).map((h) => h.id)).toEqual([1, 3])
    expect(butceHesaplari(liste, 2).map((h) => h.id)).toEqual([1, 2, 3])
    expect(butceHesaplari(liste, null).map((h) => h.id)).toEqual([1, 3])
    expect(hesapSecenekAdi({ ad: 'Okul', toplama_dahil: false })).toBe('Okul (toplama dahil değil)')
    expect(hesapSecenekAdi({ ad: 'Evde' })).toBe('Evde')
  })

  it('Nakit harcama: Banka listesinde hariç hesap yok, son kullanılan olsa da seçilmez', async () => {
    odemeKaynaklari.mockReset().mockResolvedValue({
      ev: { bakiye: 500 },
      hesaplar: [
        { id: 2, ad: 'Okul', nakit: 9000, toplama_dahil: false },
        { id: 3, ad: 'Maaş hesabı', nakit: 1000, toplama_dahil: true },
      ],
    })
    localStorage.setItem('finans-nakit-hesap', '2')
    const { default: NakitHarcamaFormu } = await import('@/components/aile/NakitHarcamaFormu.vue')
    const { default: Select } = await import('primevue/select')
    const w = mount(NakitHarcamaFormu, {
      props: { visible: false },
      global: {
        plugins: [PrimeVue, ToastService],
        stubs: { ...pencere, EvNakdiHareketFormu: true },
      },
    })
    await w.setProps({ visible: true })
    await flushPromises()
    await w
      .findAll('button')
      .find((b) => b.text().includes('Banka'))!
      .trigger('click')
    const secici = w
      .findAllComponents(Select)
      .find((s) => s.attributes('data-test') === 'nakit-hesap')!
    expect(secici.props('options')).toEqual([expect.objectContaining({ id: 3 })])
    expect(secici.props('modelValue')).toBe(3)
    w.unmount()
  })
})

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import PrimeVue from 'primevue/config'
import ConfirmationService from 'primevue/confirmationservice'
import Select from 'primevue/select'
import InputNumber from 'primevue/inputnumber'
import ToastService from 'primevue/toastservice'
import type { AyGunu, Tasarruf } from '@/api/aile'
import type { Islem } from '@/api/finans'
import IslemListesi from '@/components/IslemListesi.vue'
import TasarrufFormu from '@/components/aile/TasarrufFormu.vue'
import TasarrufKalemi from '@/components/aile/TasarrufKalemi.vue'

const ekle = vi.fn<(veri: Record<string, unknown>) => Promise<unknown>>()
const guncelle = vi.fn<(id: number, veri: Record<string, unknown>) => Promise<unknown>>()
const ozet = vi.fn<() => Promise<unknown>>()
vi.mock('@/api/aile', async (asil) => ({
  ...(await asil<typeof import('@/api/aile')>()),
  aileApi: {
    tasarrufEkle: (veri: Record<string, unknown>) => ekle(veri),
    tasarrufGuncelle: (id: number, veri: Record<string, unknown>) => guncelle(id, veri),
  },
}))
vi.mock('@/api/finans', async (asil) => ({
  ...(await asil<typeof import('@/api/finans')>()),
  finansApi: {
    ozet: () => ozet(),
    hesaplar: () =>
      Promise.resolve({
        hesaplar: [
          { id: 1, ad: 'Evde' },
          { id: 2, ad: 'Kasa' },
        ],
      }),
  },
}))
vi.mock('@/stores/katalog', () => ({
  useKatalogStore: () => ({
    varliklar: [
      {
        id: 9,
        kod: 'GRAM',
        ad: 'Gram altın',
        tur: 'altin',
        birim: 'gr',
        para_birimi: 'TRY',
        fiyat: { fiyat: 3000, satis: 3050 },
      },
    ],
    yukle: () => Promise.resolve(),
  }),
}))

const pozisyon = (hesap: number, varlik: [number, string, string, string], miktar: number) => ({
  hesap_id: hesap,
  varlik: { id: varlik[0], kod: varlik[1], ad: varlik[1], tur: varlik[2], birim: varlik[3] },
  miktar,
  fiyat_tl: 3000,
})
const GRAM: [number, string, string, string] = [9, 'GRAM', 'altin', 'gr']
const CEYREK: [number, string, string, string] = [10, 'CEYREK', 'altin', 'adet']

const gun: AyGunu = {
  gun: {
    id: 1,
    ad: 'Mahalle günü',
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
  },
  donem: '2026-11',
  tarih: '2026-11-10',
  durum: 'bekliyor',
  vadesi_geldi: true,
  tasarruf_id: null,
  elden: false,
}

const kayit: Tasarruf = {
  id: 4,
  no: 'T-4',
  uye_id: null,
  hesap_id: 2,
  hesap_ad: 'Kasa',
  islem_id: 34,
  islem_no: 'İ-34',
  islem_dahil: true,
  hesaba_eklendi: false,
  elden: true,
  elden_deger: 15000,
  gun_id: 1,
  gun_ad: 'Mahalle günü',
  varlik_id: 9,
  varlik_ad: 'Gram altın',
  varlik_kod: 'GRAM',
  varlik_tur: 'altin',
  varlik_birim: 'gr',
  miktar: 5,
  birim_fiyat: null,
  komisyon: null,
  islem_zamani: '2026-11-10T10:00:00+03:00',
  tarih: '2026-11-10',
  donem: '2026-11',
  tutar: 0,
  not: 'Ayşe teyze',
}

async function form(props: Record<string, unknown>) {
  const w = mount(TasarrufFormu, {
    props: { visible: true, ...props },
    global: {
      plugins: [PrimeVue, ConfirmationService, ToastService],
      stubs: { UygulamaPenceresi: { template: '<div><slot /></div>' } },
    },
  })
  await flushPromises()

  return w
}
const kaydetKapali = (w: Awaited<ReturnType<typeof form>>): boolean =>
  w.get('[data-test="tasarruf-kaydet"]').attributes('disabled') !== undefined

beforeEach(() => {
  setActivePinia(createPinia())
  vi.stubGlobal('matchMedia', () => ({
    matches: false,
    addEventListener: () => {},
    removeEventListener: () => {},
  }))
  vi.stubGlobal(
    'ResizeObserver',
    class {
      observe(): void {}
      unobserve(): void {}
      disconnect(): void {}
    },
  )
  ekle.mockReset().mockResolvedValue({ uyari: null })
  guncelle.mockReset().mockResolvedValue({ uyari: null })
  ozet.mockReset().mockResolvedValue({
    hesaplar: [
      { id: 1, ad: 'Evde' },
      { id: 2, ad: 'Kasa' },
    ],
    pozisyonlar: [
      pozisyon(2, GRAM, 40),
      pozisyon(1, GRAM, 8),
      pozisyon(1, CEYREK, 3),
      pozisyon(1, [11, 'USD', 'doviz', 'USD'], 500),
      pozisyon(1, [12, 'TL', 'nakit', 'TL'], 9000),
    ],
  })
})

describe('Güne evdeki altından verme', () => {
  it('seçilince günün hesabındaki aynı altın hazır gelir; fiyat istenmez, hesaptan çıkış gönderilir', async () => {
    const w = await form({ gun })
    expect(w.get('[data-test="yontem-yeni"]').attributes('aria-pressed')).toBe('true')
    expect(w.find('#tas-fiyat').exists()).toBe(true)

    await w.get('[data-test="yontem-evden"]').trigger('click')
    await flushPromises()
    expect(w.find('#tas-fiyat').exists()).toBe(false)
    expect(w.find('#tas-hesap').exists()).toBe(false)
    // Yalnız altınlar; önce günün altını ve hesabı
    const secenekler = w.getComponent(Select).props('options') as { etiket: string }[]
    expect(secenekler.map((s) => s.etiket)).toEqual(['GRAM · Evde', 'GRAM · Kasa', 'CEYREK · Evde'])
    expect(w.get('[data-test="evden-bilgi"]').text()).toContain('5 gr çıkar, 3 gr')
    expect(w.get('[data-test="evden-bilgi"]').text()).toContain('₺15.000')

    // Kime verildiği yazılınca hesap silinmez ("verilen alım" uyarısı yeni alıma özgüdür)
    await w.get('[data-test="tasarruf-not"]').setValue('Ayşe teyze')
    expect(w.find('[data-test="verilen-uyari"]').exists()).toBe(false)
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(ekle).toHaveBeenCalledWith(
      expect.objectContaining({
        elden: true,
        gun_id: 1,
        hesap_id: 1,
        varlik_id: 9,
        miktar: 5,
        birim_fiyat: null,
        komisyon: null,
        not: 'Ayşe teyze',
      }),
    )
  })

  it('elde olandan fazlası kaydedilmez; başka altın seçilince miktar yeniden sorulur; yeni alıma dönülür', async () => {
    const w = await form({ gun, evden: true })
    expect(kaydetKapali(w)).toBe(false)
    w.getComponent(InputNumber).vm.$emit('update:modelValue', 9)
    await flushPromises()
    expect(w.get('[data-test="evden-yetmiyor"]').text()).toContain('8 gr var')
    expect(kaydetKapali(w)).toBe(true)

    w.getComponent(Select).vm.$emit('update:modelValue', '1:10')
    await flushPromises()
    expect(w.getComponent(InputNumber).props('modelValue')).toBeNull()
    expect(kaydetKapali(w)).toBe(true)

    await w.get('[data-test="yontem-yeni"]').trigger('click')
    await flushPromises()
    await w.get('form').trigger('submit')
    await flushPromises()
    const veri = ekle.mock.calls[0]![0]
    expect(veri).toMatchObject({ hesap_id: 1, varlik_id: 9, miktar: 5, birim_fiyat: 3050 })
    expect(veri.elden).toBeUndefined()
  })

  it('hesapta hiç altın yoksa söylenir', async () => {
    ozet.mockResolvedValue({ hesaplar: [], pozisyonlar: [] })
    const w = await form({ gun, evden: true })
    expect(w.get('[data-test="evden-yok"]').text()).toContain('altın')
    expect(kaydetKapali(w)).toBe(true)
  })

  it('düzeltmede kendi verdiği miktar elde sayılır (hesapta hiç kalmamış olsa da)', async () => {
    ozet.mockResolvedValue({
      hesaplar: [{ id: 2, ad: 'Kasa' }],
      pozisyonlar: [pozisyon(1, CEYREK, 3)],
    })
    const w = await form({ tasarruf: kayit })
    expect(w.get('[data-test="yontem-evden"]').attributes('aria-pressed')).toBe('true')
    expect(w.get('[data-test="evden-bilgi"]').text()).toContain('Kasa hesabından 5 gr çıkar, 0 gr')
    w.getComponent(InputNumber).vm.$emit('update:modelValue', 4)
    await flushPromises()
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(guncelle).toHaveBeenCalledWith(
      4,
      expect.objectContaining({ elden: true, hesap_id: 2, varlik_id: 9, miktar: 4 }),
    )
  })

  it('kalemde ve işlem listesinde "verildi" görünür, satış ve harcama gibi değil', () => {
    const k = mount(TasarrufKalemi, { props: { kalem: kayit }, global: { plugins: [PrimeVue] } })
    expect(k.get('[data-test="verildi-etiketi"]').text()).toBe('Evdekinden verildi')
    expect(k.text()).toContain('Kasa hesabından çıktı')
    expect(k.get('[data-test="elden-deger"]').text()).toContain('bütçeden çıkmadı')
    expect(k.find('[data-test="tasarruf-dahil"]').exists()).toBe(false)

    const islem: Islem = {
      id: 34,
      hesap_id: 2,
      varlik_id: 9,
      tur: 'satis',
      miktar: 5,
      birim_fiyat: 3000,
      komisyon: 0,
      tutar: 15000,
      tarih: '2026-11-10',
      not: 'Mahalle günü · Ayşe teyze',
      bag_turu: 'gun',
      no: 'İ-34',
      dahil: true,
      islem_zamani: null,
    }
    const l = mount(IslemListesi, {
      props: { islemler: [islem] },
      global: {
        plugins: [PrimeVue, ConfirmationService, ToastService],
        stubs: { IslemOzetiDialog: true },
      },
    })
    expect(l.get('[data-test="islem-karti"]').text()).toContain('Güne verildi')
    expect(l.text()).not.toContain('Satış')
    expect(l.find('[aria-label="Düzenle"]').exists()).toBe(false)
    expect(l.find('[aria-label="Sil"]').exists()).toBe(false)
  })
})

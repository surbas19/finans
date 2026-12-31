import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { AxiosError, type AxiosResponse } from 'axios'
import PrimeVue from 'primevue/config'
import ConfirmationService from 'primevue/confirmationservice'
import DatePicker from 'primevue/datepicker'
import InputNumber from 'primevue/inputnumber'
import Select from 'primevue/select'
import ToastService from 'primevue/toastservice'
import {
  tasinabilir,
  type HesapOzeti,
  type Islem,
  type IslemOzetiYaniti,
  type Pozisyon,
  type Varlik,
  type VarlikTuru,
} from '@/api/finans'
import IslemListesi from '@/components/IslemListesi.vue'
import IslemOzetiDialog from '@/components/IslemOzetiDialog.vue'
import IslemTasiDialog from '@/components/IslemTasiDialog.vue'
import PozisyonAktarDialog from '@/components/PozisyonAktarDialog.vue'
import PozisyonListesi from '@/components/PozisyonListesi.vue'

interface AktarGovdesi {
  hedef_hesap_id: number
  miktar: number
  tarih: string
  not: string | null
}
const hesaplar = vi.fn<() => Promise<{ hesaplar: HesapOzeti[] }>>()
const islemTasi = vi.fn<(id: number, hedef: number, kalani?: boolean) => Promise<unknown>>()
const islemOzeti = vi.fn<(id: number) => Promise<IslemOzetiYaniti>>()
const pozisyonAktar = vi.fn<(h: number, v: number, veri: AktarGovdesi) => Promise<unknown>>()
vi.mock('@/api/finans', async (asil) => ({
  ...(await asil<typeof import('@/api/finans')>()),
  finansApi: {
    hesaplar: () => hesaplar(),
    islemTasi: (id: number, hedef: number, kalani?: boolean) => islemTasi(id, hedef, kalani),
    islemOzeti: (id: number) => islemOzeti(id),
    pozisyonAktar: (h: number, v: number, veri: AktarGovdesi) => pozisyonAktar(h, v, veri),
  },
}))

const genel = {
  plugins: [PrimeVue, ToastService, ConfirmationService],
  stubs: {
    UygulamaPenceresi: {
      props: ['visible'],
      template: '<div v-if="visible"><slot name="header" /><slot /></div>',
    },
    RouterLink: { template: '<a><slot /></a>' },
  },
}

const hesap = (id: number, ad: string, dahil = true) =>
  ({ id, ad, tur: 'banka', toplama_dahil: dahil }) as unknown as HesapOzeti
const UC_HESAP = [hesap(1, 'Yatırım'), hesap(2, 'Kasa'), hesap(3, 'Okul', false)]

const varlik = (tur: VarlikTuru = 'altin'): Varlik => ({
  id: 5,
  tur,
  kod: tur === 'bes' ? 'BES' : 'GRAM',
  ad: tur === 'bes' ? 'Bireysel emeklilik' : 'Gram altın',
  birim: tur === 'bes' ? 'TL' : 'gr',
  para_birimi: 'TRY',
  kaynak: 'elle',
  gecikmeli: false,
  fiyat: null,
})
const islem = (alan: Partial<Islem> = {}): Islem => ({
  id: 40,
  no: 'İ-40',
  dahil: true,
  islem_zamani: '2026-12-01T09:30:00+03:00',
  hesap_id: 1,
  varlik_id: 5,
  tur: 'alis',
  miktar: 10,
  birim_fiyat: 3000,
  komisyon: 0,
  tutar: 30000,
  tarih: '2026-12-01',
  not: null,
  varlik: varlik(),
  hesap_ad: 'Yatırım',
  ...alan,
})
const poz = (
  hesapId: number | null,
  miktar: number,
  tur: VarlikTuru = 'altin',
  alan: Partial<Pozisyon> = {},
): Pozisyon => ({
  dahil: true,
  hesap_id: hesapId,
  varlik: varlik(tur),
  miktar,
  maliyeti_bilinmeyen_miktar: 0,
  ortalama_maliyet: 2000,
  maliyet: miktar * 2000,
  fiyat_tl: 3000,
  deger: miktar * 3000,
  kz: miktar * 1000,
  kz_yuzde: 50,
  gunluk_degisim: null,
  gerceklesen_kz: null,
  gerceklesen_kz_eksik: false,
  ...alan,
})

const red = (alan: string, mesaj: string, ek: object = {}) =>
  new AxiosError('422', '422', undefined, undefined, {
    status: 422,
    data: { message: mesaj, errors: { [alan]: [mesaj] }, ...ek },
  } as AxiosResponse)

const secim = (w: VueWrapper, test: string) =>
  w.findAllComponents(Select).find((s) => s.attributes('data-test') === test)!
const adlar = (w: VueWrapper, test: string) =>
  (secim(w, test).props('options') as { ad: string }[]).map((o) => o.ad)
const sec = async (w: VueWrapper, test: string, id: number) => {
  secim(w, test).vm.$emit('update:modelValue', id)
  await flushPromises()
}

async function tasiAc(i: Islem) {
  const w = mount(IslemTasiDialog, { props: { islem: i, visible: false }, global: genel })
  await w.setProps({ visible: true })
  await flushPromises()

  return w
}

beforeEach(() => {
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
  hesaplar.mockReset().mockResolvedValue({ hesaplar: UC_HESAP })
  islemTasi.mockReset().mockResolvedValue({ message: 'Taşındı' })
  islemOzeti.mockReset()
  pozisyonAktar.mockReset().mockResolvedValue({ message: 'Aktarıldı' })
})

describe('İşlemi başka hesaba taşı', () => {
  it('işlemin hesabı listede yok, genel toplama dahil olmayan belli; seçilen hesaba taşır', async () => {
    const w = await tasiAc(islem())
    expect(adlar(w, 'tasi-hedef')).toEqual(['Kasa', 'Okul (toplama dahil değil)'])
    expect(w.get('[data-test="tasi-kaydet"]').attributes('disabled')).toBeDefined()

    await sec(w, 'tasi-hedef', 3)
    expect(w.get('[data-test="tasi-kaydet"]').attributes('disabled')).toBeUndefined()
    await w.get('form').trigger('submit')
    await flushPromises()

    expect(islemTasi).toHaveBeenCalledExactlyOnceWith(40, 3, false)
    expect(w.emitted('tasindi')).toHaveLength(1)
    expect(w.emitted('update:visible')).toEqual([[false]])
  })

  it('tek hedef varsa seçili gelir; başka hesap yoksa söylenir', async () => {
    hesaplar.mockResolvedValue({ hesaplar: UC_HESAP.slice(0, 2) })
    const w = await tasiAc(islem())
    expect(secim(w, 'tasi-hedef').props('modelValue')).toBe(2)

    hesaplar.mockResolvedValue({ hesaplar: UC_HESAP.slice(0, 1) })
    const tek = await tasiAc(islem())
    expect(tek.text()).toContain('başka bir hesap gerekir')
    expect(tek.get('[data-test="tasi-kaydet"]').attributes('disabled')).toBeDefined()
  })

  it('sunucu reddederse mesaj alanda kalır, pencere kapanmaz', async () => {
    const mesaj = 'Bu işlem taşınırsa "Yatırım" hesabındaki satış elde olandan fazla kalır.'
    islemTasi.mockRejectedValue(red('hedef_hesap_id', mesaj))
    const w = await tasiAc(islem())
    await sec(w, 'tasi-hedef', 2)
    await w.get('form').trigger('submit')
    await flushPromises()

    expect(w.text()).toContain(mesaj)
    expect(w.emitted('tasindi')).toBeUndefined()
    expect(w.emitted('update:visible')).toBeUndefined()
  })

  it('bir kısmı çıkmış alışta elde duran miktarı aktarmayı önerir; hesap değişince öneri kalkar', async () => {
    const mesaj = '"Yatırım" hesabındaki 10.12.2026 tarihli güne verme bu kayda dayanıyor.'
    islemTasi.mockRejectedValueOnce(red('hedef_hesap_id', mesaj, { kalan: 7.5 }))
    const w = await tasiAc(islem())
    await sec(w, 'tasi-hedef', 3)
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(w.text()).toContain(mesaj)
    expect(w.get('[data-test="tasi-kalan"]').text()).toMatch(/7,5 gr.*“Okul”/s)
    expect(w.get('[data-test="tasi-kaydet"]').text()).toBe('7,5 gr aktar')

    await sec(w, 'tasi-hedef', 2)
    expect(w.find('[data-test="tasi-kalan"]').exists()).toBe(false)
    expect(w.text()).not.toContain(mesaj)
    expect(w.get('[data-test="tasi-kaydet"]').text()).toBe('Taşı')

    islemTasi.mockRejectedValueOnce(red('hedef_hesap_id', mesaj, { kalan: 7.5 }))
    await w.get('form').trigger('submit')
    await flushPromises()
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(islemTasi).toHaveBeenLastCalledWith(40, 2, true)
    expect(w.emitted('tasindi')).toHaveLength(1)
  })

  it('elde hiç kalmadıysa söyler ve taşımayı kapatır', async () => {
    islemTasi.mockRejectedValue(red('hedef_hesap_id', 'Taşınamaz.', { kalan: null }))
    const w = await tasiAc(islem())
    await sec(w, 'tasi-hedef', 2)
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(w.get('[data-test="tasi-kalan-yok"]').text()).toContain('“Yatırım” hesabında kalan yok')
    expect(w.get('[data-test="tasi-kaydet"]').attributes('disabled')).toBeDefined()
  })

  it('hesaplar yüklenemezse yazar, taşıma kapalı', async () => {
    hesaplar.mockRejectedValue(new Error('ağ'))
    const w = await tasiAc(islem())
    expect(w.text()).toContain('Hesaplar yüklenemedi.')
    expect(w.get('[data-test="tasi-kaydet"]').attributes('disabled')).toBeDefined()
  })

  it.each<[string, Partial<Islem>, string]>([
    ['sıradan işlem', {}, 'yalnız hesabı değişir'],
    [
      'temettü',
      { tur: 'temettu', aktarim_kodu: 'k', bag_turu: 'temettu' },
      'nakit birlikte taşınır',
    ],
    ['aktarımın girişi', { aktarim_kodu: 'k', bag_turu: 'aktarim' }, 'çıktığı hesap aynı kalır'],
    ['bireysel emeklilik', { tur: 'deger' }, 'bütün bireysel emeklilik kayıtları'],
    ['banka harcaması', { tur: 'satis', bag_turu: 'harcama' }, 'harcamanın düşüldüğü hesap'],
    ['güne verilen', { tur: 'satis', bag_turu: 'gun' }, 'Tasarruf'],
  ])('%s: başka ne değiştiği yazar', async (_ad, alan, metin) => {
    const w = await tasiAc(islem(alan))
    expect(w.get('[data-test="tasi-aciklama"]').text()).toContain(metin)
  })
})

describe('Taşıma düğmeleri', () => {
  const cikis = { tur: 'satis', aktarim_kodu: 'k', bag_turu: 'aktarim' } as const

  it('yalnız aktarımın çıkış satışı taşınmaz', () => {
    expect(tasinabilir(islem(cikis))).toBe(false)
    expect(tasinabilir(islem({ ...cikis, tur: 'alis' }))).toBe(true)
    expect(tasinabilir(islem({ tur: 'satis' }))).toBe(true)
    expect(tasinabilir(islem({ tur: 'satis', bag_turu: 'harcama' }))).toBe(true)
    expect(tasinabilir(islem({ aktarim_kodu: 'k', bag_turu: 'temettu' }))).toBe(true)
  })

  async function ozet(i: Islem) {
    islemOzeti.mockResolvedValue({
      islem: i,
      karsilastirilir: false,
      guncel_fiyat: null,
      fiyat_zamani: null,
      o_gun: null,
      bugun: null,
      fark: null,
      fark_yuzde: null,
      gerceklesen: null,
    })
    const w = mount(IslemOzetiDialog, { props: { islem: i, visible: true }, global: genel })
    await flushPromises()

    return w
  }

  it('işlem özetinde "Başka hesaba taşı": kapanır ve işlemi yayar; çıkış satışında yok', async () => {
    const i = islem()
    const w = await ozet(i)
    await w.get('[data-test="ozet-tasi"]').trigger('click')
    expect(w.emitted('tasi')).toEqual([[i]])
    expect(w.emitted('update:visible')).toEqual([[false]])

    expect((await ozet(islem(cikis))).find('[data-test="ozet-tasi"]').exists()).toBe(false)
  })

  it('listeden (satır düğmesi ve özet) pencere açılır; taşınınca liste yenilenir', async () => {
    const i = islem()
    const w = mount(IslemListesi, {
      props: { islemler: [i, islem({ ...cikis, id: 41, no: 'İ-41' })] },
      global: genel,
    })
    // Çıkış satışının satırında düğme yok
    expect(w.findAll('[data-test="islem-tasi-dugmesi"]')).toHaveLength(1)
    await w.get('[data-test="islem-tasi-dugmesi"]').trigger('click')
    await flushPromises()
    await sec(w, 'tasi-hedef', 2)
    await w.get('[data-test="islem-tasi"]').trigger('submit')
    await flushPromises()
    expect(islemTasi).toHaveBeenCalledExactlyOnceWith(40, 2, false)
    expect(w.emitted('silindi')).toHaveLength(1)
    expect(w.find('[data-test="islem-tasi"]').exists()).toBe(false)

    w.getComponent(IslemOzetiDialog).vm.$emit('tasi', i)
    await flushPromises()
    expect(w.find('[data-test="islem-tasi"]').exists()).toBe(true)
  })
})

describe('Genel toplam dışı hesabın işlemleri', () => {
  it('işlemdeki "Hariç" işareti geçersizdir: soluk değil, etiketi ve düğmesi yok', () => {
    const w = mount(IslemListesi, {
      props: {
        islemler: [
          islem({ dahil: false, hesap_dahil: false }),
          islem({ id: 41, dahil: false, hesap_dahil: true }),
        ],
      },
      global: genel,
    })
    const [okul, ev] = w.findAll('li')
    expect(okul!.attributes('data-dahil')).toBe('evet')
    expect(okul!.find('[data-test="haric-etiketi"]').exists()).toBe(false)
    expect(okul!.find('[data-test="islem-dahil"]').exists()).toBe(false)
    expect(ev!.attributes('data-dahil')).toBe('hayir')
    expect(ev!.find('[data-test="islem-dahil"]').exists()).toBe(true)
  })
})

describe('Varlığı başka hesaba aktar', () => {
  async function aktarAc(pozisyon: Pozisyon, kaynaklar?: Pozisyon[]) {
    const w = mount(PozisyonAktarDialog, {
      props: { pozisyon, kaynaklar, visible: false },
      global: genel,
    })
    await w.setProps({ visible: true })
    await flushPromises()

    return w
  }

  it('toplanmış satırda kaynak hesap seçilir: miktar o hesaptaki olur, istek ona gider', async () => {
    const w = await aktarAc(poz(null, 30), [poz(1, 10), poz(2, 20)])
    expect(adlar(w, 'aktar-kaynak')).toEqual(['Yatırım · 10 gr', 'Kasa · 20 gr'])
    expect(w.getComponent(InputNumber).props('modelValue')).toBe(10)
    expect(adlar(w, 'aktar-hedef')).toEqual(['Kasa', 'Okul (toplama dahil değil)'])

    await sec(w, 'aktar-hedef', 2)
    await sec(w, 'aktar-kaynak', 2)
    // Hedef artık kaynağın kendisi: boşalır, seçilmeden aktarılamaz
    expect(w.getComponent(InputNumber).props('modelValue')).toBe(20)
    expect(adlar(w, 'aktar-hedef')).toEqual(['Yatırım', 'Okul (toplama dahil değil)'])
    expect(secim(w, 'aktar-hedef').props('modelValue')).toBeNull()
    expect(w.get('[data-test="aktar-kaydet"]').attributes('disabled')).toBeDefined()

    await sec(w, 'aktar-hedef', 1)
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(pozisyonAktar).toHaveBeenCalledExactlyOnceWith(
      2,
      5,
      expect.objectContaining({ hedef_hesap_id: 1, miktar: 20 }),
    )
    expect(w.emitted('aktarildi')).toHaveLength(1)
  })

  it('iki hesapta kaynak değişince kalan tek hedef seçili gelir', async () => {
    hesaplar.mockResolvedValue({ hesaplar: UC_HESAP.slice(0, 2) })
    const w = await aktarAc(poz(null, 30), [poz(1, 10), poz(2, 20)])
    expect(secim(w, 'aktar-hedef').props('modelValue')).toBe(2)
    await sec(w, 'aktar-kaynak', 2)
    expect(secim(w, 'aktar-hedef').props('modelValue')).toBe(1)
  })

  it('hesaba bağlı satırda ve tek hesapta duran varlıkta kaynak sorulmaz', async () => {
    const bagli = await aktarAc(poz(1, 10))
    expect(secim(bagli, 'aktar-kaynak')).toBeUndefined()

    const tek = await aktarAc(poz(null, 20), [poz(2, 20)])
    expect(secim(tek, 'aktar-kaynak')).toBeUndefined()
    await sec(tek, 'aktar-hedef', 1)
    await tek.get('form').trigger('submit')
    await flushPromises()
    expect(pozisyonAktar.mock.calls[0]!.slice(0, 2)).toEqual([2, 5])
  })

  it('bireysel emeklilik bölünmez: miktar / tarih sorulmaz, tamamı gider; hata görünür', async () => {
    const w = await aktarAc(poz(1, 85000, 'bes'))
    expect(w.findComponent(InputNumber).exists()).toBe(false)
    expect(w.findComponent(DatePicker).exists()).toBe(false)
    expect(w.get('[data-test="aktar-bes"]').text()).toContain('bölünmez')

    const mesaj = 'Bireysel emeklilik bölünmez; tamamı aktarılır.'
    pozisyonAktar.mockRejectedValueOnce(red('miktar', mesaj))
    await sec(w, 'aktar-hedef', 2)
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(w.text()).toContain(mesaj)
    expect(w.emitted('aktarildi')).toBeUndefined()

    await w.get('form').trigger('submit')
    await flushPromises()
    expect(pozisyonAktar).toHaveBeenLastCalledWith(
      1,
      5,
      expect.objectContaining({ hedef_hesap_id: 2, miktar: 85000 }),
    )
    expect(w.emitted('aktarildi')).toHaveLength(1)
  })

  it('listede toplanmış satırda "Aktar" yalnız aktarilabilir ise, dahil / hariç düğmesi olmadan', async () => {
    const toplam = poz(null, 30)
    const satirlar = [toplam]
    const kapali = mount(PozisyonListesi, {
      props: { pozisyonlar: satirlar, degistirilebilir: true },
      global: genel,
    })
    expect(kapali.find('[data-test="aktar-dugmesi"]').exists()).toBe(false)

    const acik = mount(PozisyonListesi, {
      props: { pozisyonlar: satirlar, aktarilabilir: true },
      global: genel,
    })
    expect(acik.find('[data-test="satir-eylemleri"]').exists()).toBe(true)
    expect(acik.find('[data-test="dahil-dugmesi"]').exists()).toBe(false)
    await acik.get('[data-test="aktar-dugmesi"]').trigger('click')
    expect(acik.emitted('aktar')).toEqual([[toplam]])
  })
})

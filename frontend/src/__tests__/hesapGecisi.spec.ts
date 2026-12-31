import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import PrimeVue from 'primevue/config'
import ConfirmationService from 'primevue/confirmationservice'
import ToastService from 'primevue/toastservice'
import { createPinia, setActivePinia } from 'pinia'
import type { HesapOzeti } from '@/api/finans'
import HesapSeridi from '@/components/hesap/HesapSeridi.vue'
import { sayfaAnahtari } from '@/composables/useSayfaYonu'

function hesap(id: number, ad: string): HesapOzeti {
  return {
    id,
    ad,
    tur: 'araci_kurum',
    renk: null,
    sira: id,
    not: null,
    varlik_sayisi: 0,
    deger: 1000 * id,
    maliyet: 0,
    kz: 0,
    kz_yuzde: null,
    gunluk_degisim: 0,
    gunluk_yuzde: null,
    gerceklesen_kz: 0,
    fiyatsiz: 0,
    maliyeti_eksik: false,
  }
}
const HESAPLAR = [hesap(1, 'Yatırım hesabım'), hesap(2, 'Eşimin hesabı')]

const api = vi.hoisted(() => ({
  hesap: vi.fn<(id: number) => Promise<unknown>>(),
  performans: vi.fn<() => Promise<unknown>>(),
  ozet: vi.fn<() => Promise<unknown>>(),
  temettuPlanlari: vi.fn<() => Promise<unknown>>(),
  hesaplar: vi.fn<() => Promise<unknown>>(),
}))
vi.mock('@/api/finans', async (asil) => {
  const m = await asil<typeof import('@/api/finans')>()
  return { ...m, finansApi: { ...m.finansApi, ...api } }
})

describe('Hesaplar arası geçiş (yönlü kayma)', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    api.hesap.mockImplementation(async (id: number) => ({
      hesap: HESAPLAR.find((h) => h.id === id),
      pozisyonlar: [],
      dagilim: [],
      islemler: [],
    }))
    api.performans.mockResolvedValue([])
    api.ozet.mockResolvedValue({ toplam: { deger: 3000 } })
    api.temettuPlanlari.mockResolvedValue({ bekleyenler: [], yatanlar: [] })
    api.hesaplar.mockResolvedValue({ hesaplar: HESAPLAR })
  })

  it('sayfa yeniden kurulmaz; yeni hesap gelince içerik kaydırılan yönden girer, şerit yerinde kalır', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/hesaplar', name: 'hesaplar', component: { template: '<div />' } },
        { path: '/hesaplar/:id', name: 'hesap', component: { template: '<div />' } },
      ],
    })
    const { default: HesapDetayView } = await import('@/views/HesapDetayView.vue')
    const w = mount(HesapDetayView, {
      props: { id: 1 },
      global: {
        plugins: [PrimeVue, ConfirmationService, ToastService, router],
        stubs: {
          HesapPerformansi: true,
          HesapDagilimi: true,
          PerformansGrafigi: true,
          IslemFormu: true,
          HesapFormu: true,
          TopluEkleDialog: true,
          PozisyonAktarDialog: true,
        },
      },
    })
    await flushPromises()
    const kap = () => w.get('[data-test="hesap-gecis"]')
    expect(kap().classes()).not.toContain('hesap-gecis-ileri')
    const serit = w.get('[data-test="hesap-seridi"]').element

    window.history.replaceState({ sayfaYonu: 1 }, '')
    await w.setProps({ id: 2 })
    expect(kap().attributes('aria-busy')).toBe('true')
    await flushPromises()
    expect(api.hesap).toHaveBeenLastCalledWith(2)
    expect(kap().classes()).toContain('hesap-gecis-ileri')
    expect(kap().attributes('aria-busy')).toBeUndefined()
    expect(w.get('h1').text()).toBe('Eşimin hesabı')
    // Şerit aynı öğe (yeniden kurulmadı), seçili çip değişti
    expect(w.get('[data-test="hesap-seridi"]').element).toBe(serit)
    expect(
      w.findAll('[data-test="hesap-seridi-cipi"]').map((c) => c.attributes('aria-current')),
    ).toEqual([undefined, 'page'])

    window.history.replaceState({ sayfaYonu: -1 }, '')
    await w.setProps({ id: 1 })
    await flushPromises()
    expect(kap().classes()).toContain('hesap-gecis-geri')
    expect(w.get('h1').text()).toBe('Yatırım hesabım')
    w.unmount()
  })

  it('Özet sekmesinin en altında hesabın en son 15 işlemi; "Tümü" Hareketler sekmesini açar', async () => {
    const islemler = Array.from({ length: 17 }, (_, n) => ({
      id: n + 1,
      no: `İ-${n + 1}`,
      dahil: true,
      islem_zamani: null,
      hesap_id: 1,
      varlik_id: 1,
      tur: 'alis',
      miktar: 1,
      birim_fiyat: 10,
      komisyon: 0,
      tutar: 10,
      // Son iki kayıt aynı gün: sonra girilen önce
      tarih: `2026-11-${String(Math.min(n + 1, 16)).padStart(2, '0')}`,
      not: null,
    }))
    api.hesap.mockResolvedValue({ hesap: HESAPLAR[0], pozisyonlar: [], dagilim: [], islemler })
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/hesaplar/:id', name: 'hesap', component: { template: '<div />' } }],
    })
    await router.push('/hesaplar/1')
    const { default: HesapDetayView } = await import('@/views/HesapDetayView.vue')
    const w = mount(HesapDetayView, {
      props: { id: 1 },
      global: {
        plugins: [PrimeVue, ConfirmationService, ToastService, router],
        stubs: { IslemFormu: true, HesapFormu: true, TopluEkleDialog: true },
      },
    })
    await flushPromises()
    const son = w.get('[data-test="hesap-son-islemler"]')
    const numaralar = son.findAll('[data-test="islem-no"]').map((x) => x.text())
    expect(numaralar).toHaveLength(15)
    expect(numaralar.slice(0, 3)).toEqual(['İ-17', 'İ-16', 'İ-15'])
    expect(son.get('[data-test="son-islemler-tumu"]').text()).toContain('17')
    await son.get('[data-test="son-islemler-tumu"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.query.sekme).toBe('hareketler')
    expect(w.find('[data-test="hesap-son-islemler"]').exists()).toBe(false)
    w.unmount()
  })

  it('RouterView anahtarı: kendi geçişini yapan sayfada rota adı, diğerlerinde yol', () => {
    expect(
      sayfaAnahtari({ path: '/hesaplar/1', name: 'hesap', meta: { kayitGecisi: true } }, 0),
    ).toBe('hesap:0')
    expect(
      sayfaAnahtari({ path: '/hesaplar/2', name: 'hesap', meta: { kayitGecisi: true } }, 0),
    ).toBe('hesap:0')
    expect(sayfaAnahtari({ path: '/aile/kartlar/3', name: 'aile-kart', meta: {} }, 2)).toBe(
      '/aile/kartlar/3:2',
    )
  })

  it('şerit: seçili hesap değişince yeni çip ortaya kayar', async () => {
    const kaydir = vi.fn<(o?: ScrollIntoViewOptions | boolean) => void>()
    Element.prototype.scrollIntoView = kaydir
    const w = mount(HesapSeridi, { props: { hesaplar: HESAPLAR, seciliId: 1 } })
    await flushPromises()
    kaydir.mockClear()
    await w.setProps({ seciliId: 2 })
    await flushPromises()
    expect(kaydir).toHaveBeenCalledWith(expect.objectContaining({ inline: 'center' }))
  })
})

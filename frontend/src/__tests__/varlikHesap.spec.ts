import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import PrimeVue from 'primevue/config'
import ConfirmationService from 'primevue/confirmationservice'
import ToastService from 'primevue/toastservice'
import { createMemoryHistory, createRouter } from 'vue-router'
import type { Islem, Pozisyon, Varlik } from '@/api/finans'
import IslemListesi from '@/components/IslemListesi.vue'
import PozisyonListesi from '@/components/PozisyonListesi.vue'
import { varlikYolu } from '@/utils/varlikGorunumu'
import VarlikDetayView from '@/views/VarlikDetayView.vue'

const gram = { id: 5, tur: 'altin', kod: 'GRAM', ad: 'Gram altın', birim: 'gr' } as Varlik
const poz = (hesapId: number | null, ad: string, miktar: number) =>
  ({
    hesap_id: hesapId,
    hesap_ad: ad,
    varlik: gram,
    miktar,
    maliyeti_bilinmeyen_miktar: 0,
    ortalama_maliyet: 2000,
    fiyat_tl: 3000,
    deger: miktar * 3000,
    kz: null,
    kz_yuzde: null,
    dahil: true,
  }) as unknown as Pozisyon
const islem = (id: number, hesapId: number, ad: string) =>
  ({
    id,
    no: `İ-${id}`,
    hesap_id: hesapId,
    hesap_ad: ad,
    varlik_id: 5,
    tarih: '2026-12-01',
  }) as Islem

const varlik = vi.fn<() => Promise<unknown>>()
vi.mock('@/api/finans', async (asil) => ({
  ...(await asil<typeof import('@/api/finans')>()),
  finansApi: {
    varlik: () => varlik(),
    islemler: async () => [islem(1, 1, 'Ev'), islem(2, 2, 'Okul'), islem(3, 1, 'Ev')],
  },
}))

async function ac(adres: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/varliklar/:id', name: 'varlik', component: VarlikDetayView }],
  })
  await router.push(adres)
  const w = mount(VarlikDetayView, {
    props: { id: 5 },
    global: {
      plugins: [router, PrimeVue, ToastService, ConfirmationService],
      stubs: {
        FiyatGrafigi: true,
        IslemListesi: true,
        IslemFormu: true,
        PozisyonAktarDialog: true,
        UygulamaPenceresi: true,
      },
    },
  })
  await flushPromises()
  const idler = () => (w.getComponent(IslemListesi).props('islemler') as Islem[]).map((i) => i.id)

  return { w, router, idler }
}

beforeEach(() => {
  setActivePinia(createPinia())
  varlik.mockReset().mockResolvedValue({
    varlik: { ...gram, para_birimi: 'TRY', fiyat: null, izleniyor: false },
    toplam: poz(null, '', 12),
    pozisyonlar: [poz(1, 'Ev', 12), poz(2, 'Okul', 3)],
  })
})

describe('Varlık sayfası: hesaptan gelince yalnız o hesap', () => {
  it('hesaba bağlı satırın adresi hesabı taşır, toplanmış satırınki taşımaz', () => {
    expect(varlikYolu(poz(2, 'Okul', 3)).query).toEqual({ hesap: '2' })
    expect(varlikYolu(poz(null, '', 3)).query).toEqual({})
  })

  it('miktar ve işlemler o hesabın; çip kaldırılınca bütün hesaplar', async () => {
    const { w, router, idler } = await ac('/varliklar/5?hesap=2')
    expect(idler()).toEqual([2])
    expect(w.text()).toContain('3 gr')
    expect(w.text()).not.toContain('12 gr')
    expect(w.findComponent(PozisyonListesi).exists()).toBe(false)

    expect(w.get('[data-test="varlik-hesap-cipi"]').text()).toBe('Okul')
    await w.get('[data-test="varlik-hesap-cipi"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.query.hesap).toBeUndefined()
    expect(idler()).toEqual([1, 2, 3])
    expect(w.text()).toContain('12 gr')
    expect(w.getComponent(PozisyonListesi).props('pozisyonlar')).toHaveLength(2)
  })

  it('hesapta kalmamışsa söyler; yalnız toplam dışı hesapta olan varlık "yok" denmez', async () => {
    const { w } = await ac('/varliklar/5?hesap=9')
    expect(w.get('[data-test="varlik-yok"]').text()).toBe('Bu hesapta bu varlıktan kalmamış.')

    varlik.mockResolvedValue({
      varlik: { ...gram, para_birimi: 'TRY', fiyat: null, izleniyor: false },
      toplam: null,
      pozisyonlar: [poz(2, 'Okul', 3)],
    })
    const tek = await ac('/varliklar/5')
    expect(tek.w.find('[data-test="varlik-yok"]').exists()).toBe(false)
    expect(tek.w.text()).toContain('Hesap: Okul')
  })
})

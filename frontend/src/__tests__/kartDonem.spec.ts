import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import PrimeVue from 'primevue/config'
import ConfirmationService from 'primevue/confirmationservice'
import ToastService from 'primevue/toastservice'
import { reactive } from 'vue'
import type { AylikOzet, Ekstre } from '@/api/aile'

// Yönlendirici: sekme ?sekme= ile; testte sade nesne
const rota = reactive({ query: {} as Record<string, unknown> })
vi.mock('vue-router', async (asil) => ({
  ...(await asil<typeof import('vue-router')>()),
  useRoute: () => rota,
  useRouter: () => ({
    replace: (r: { query: Record<string, unknown> }) => {
      rota.query = r.query
      return Promise.resolve()
    },
  }),
}))

function ozetVerisi() {
  return {
    gider: {
      taksitler: [
        {
          islem_id: 1,
          aciklama: 'TV',
          kart_id: 1,
          taksit_no: 2,
          taksit_sayisi: 6,
          aya_dusen: 1000,
          toplam_borc: 6000,
          toplam_tahmini: false,
        },
      ],
      sonraki_taksit_aylari: [
        {
          donem: '2026-12',
          etiket: 'Aralık 2026',
          toplam: 1000,
          kartlar: [{ kart_id: 1, ad: 'Bonus', tutar: 1000 }],
        },
        {
          donem: '2027-01',
          etiket: 'Ocak 2027',
          toplam: 600,
          kartlar: [{ kart_id: 1, ad: 'Bonus', tutar: 600 }],
        },
      ],
      sonraki_taksitler: [
        { kart_id: 1, ad: 'Bonus', toplam: 1600, tahmini: false, kalem_sayisi: 1, kalemler: [] },
      ],
    },
  } as unknown as AylikOzet
}

function ekstre(id: number, donem: string, borc: number, ek: Partial<Ekstre> = {}): Ekstre {
  return {
    id,
    kart_id: 1,
    durum: 'onaylandi',
    donem,
    donem_etiketi: donem,
    kesim_tarihi: `${donem}-10`,
    son_odeme_tarihi: null,
    donem_borcu: borc,
    odendi: true,
    ...ek,
  } as unknown as Ekstre
}

const liste = vi.fn<() => Promise<Ekstre[]>>()
const sil = vi.fn<(id: number) => Promise<unknown>>()
// Onay penceresi: testte doğrudan kabul edilir
vi.mock('primevue/useconfirm', () => ({
  useConfirm: () => ({ require: (o: { accept: () => void }) => o.accept() }),
}))
vi.mock('@/api/aile', async (asil) => ({
  ...(await asil<typeof import('@/api/aile')>()),
  aileApi: {
    ekstreler: () => liste(),
    ekstreSil: (id: number) => sil(id),
    hane: () => Promise.resolve({ hane: { id: 1, ad: 'Aile' }, uyeler: [], ben_uye_id: 1 }),
    bankalar: () => Promise.resolve([{ id: 1, ad: 'Garanti' }]),
    kartlar: () =>
      Promise.resolve([
        { id: 1, banka_id: 1, sahip_uye_id: 1, ad: 'Bonus', renk: null, aktif: true },
        { id: 2, banka_id: 1, sahip_uye_id: 1, ad: 'Maximum', renk: null, aktif: true },
      ]),
    kategoriler: () => Promise.resolve([]),
    faturaTurleri: () => Promise.resolve([]),
    saglayicilar: () => Promise.resolve([]),
    gelirTurleri: () => Promise.resolve([]),
    kaynaklar: () => Promise.resolve([]),
    giderKaynaklari: () => Promise.resolve([]),
    grafikler: () => new Promise(() => {}),
    ozet: () => Promise.resolve(ozetVerisi()),
  },
}))

describe('Kartlar: ekstre dönemi seçici', () => {
  beforeEach(() => {
    liste.mockReset()
    vi.stubGlobal('matchMedia', () => ({
      matches: false,
      addEventListener: () => {},
      removeEventListener: () => {},
    }))
    vi.stubGlobal(
      'IntersectionObserver',
      class {
        observe(): void {}
        disconnect(): void {}
      },
    )
    vi.stubGlobal(
      'ResizeObserver',
      class {
        observe(): void {}
        disconnect(): void {}
        unobserve(): void {}
      },
    )
  })

  async function kur() {
    const { default: KartlarView } = await import('@/views/aile/KartlarView.vue')
    setActivePinia(createPinia())
    const w = mount(KartlarView, {
      global: {
        plugins: [PrimeVue, ConfirmationService, ToastService],
        stubs: {
          RouterLink: { template: '<a><slot /></a>' },
          KartFormu: true,
          EkstreYukleDialog: true,
          ElleEkstreDialog: true,
          KartGrafigi: true,
        },
      },
    })
    await flushPromises()

    return w
  }

  it('varsayılan en yeni dönem; geri gidince o dönemin borçları; ileri en yeni dönemde kapalı', async () => {
    liste.mockResolvedValue([
      ekstre(1, '2026-10', 3000),
      ekstre(2, '2026-11', 4500),
      ekstre(3, '2026-12', 999, { durum: 'taslak' }),
      ekstre(4, '2026-11', 800, { kart_id: 2 }),
    ])
    const w = await kur()
    const secici = w.get('[data-test="kart-donem-secici"]')
    expect(secici.get('[data-test="ay-secici"]').text()).toBe('Kasım 2026')
    const kartMetni = () =>
      w.findAll('[data-test="kart-satiri"]').map((e) => e.text().replace(/\s+/g, ' '))
    // Çubuklar borca göre büyükten küçüğe; koyu özette dönem borcu ve önceki aya göre değişim
    expect(kartMetni()[0]).toContain('Bonus')
    expect(kartMetni()[0]).toContain('4.500')
    expect(kartMetni()[0]).toContain('%85')
    expect(kartMetni()[1]).toContain('800')
    expect(w.get('[data-test="donem-borcu"]').text()).toBe('₺5.300')
    expect(w.get('[data-test="donem-degisimi"]').text()).toContain('Ekim ayına göre')
    expect(w.get('[data-test="donem-degisimi"]').text()).toContain('+%76,7')
    // Bu ay taksit (özetten) ve çubuğun taralı taksit kısmı
    expect(w.get('[data-test="bu-ay-taksit"]').text()).toBe('₺1.000')
    expect(w.get('[data-test="kalan-taksit"]').text()).toBe('₺1.600')
    expect(w.findAll('[data-test="taksit-payi"]')).toHaveLength(1)
    expect(secici.get('button[aria-label="Sonraki ay"]').attributes('disabled')).toBeDefined()
    expect(w.find('[data-test="kart-donem-en-yeni"]').exists()).toBe(false)
    // Geri: Ekim 2026 — Bonus'un Ekim ekstresi, Maximum'un o dönem ekstresi yok
    await secici.get('button[aria-label="Önceki ay"]').trigger('click')
    expect(secici.get('[data-test="ay-secici"]').text()).toBe('Ekim 2026')
    expect(kartMetni()[0]).toContain('3.000')
    expect(w.find('[data-test="donem-degisimi"]').exists()).toBe(false)
    expect(kartMetni()[1]).toContain('Bu dönem ekstre yok')
    // En yeni'ye dön
    await w.get('[data-test="kart-donem-en-yeni"]').trigger('click')
    expect(secici.get('[data-test="ay-secici"]').text()).toBe('Kasım 2026')
    w.unmount()
  })

  it('sekmeler: Taksit yükü önümüzdeki aylar ve kalan; Yıl grafiği', async () => {
    rota.query = {}
    liste.mockResolvedValue([ekstre(2, '2026-11', 4500)])
    const w = await kur()
    expect(w.get('[data-test="kart-sekme-kartlar"]').attributes('aria-pressed')).toBe('true')
    await w.get('[data-test="kart-sekme-taksit"]').trigger('click')
    await flushPromises()
    expect(rota.query.sekme).toBe('taksit')
    expect(w.find('[data-test="kart-yuk-cubuklari"]').exists()).toBe(false)
    expect(w.findAll('[data-test="taksit-sutunu"]')).toHaveLength(2)
    expect(w.get('[data-test="kalan-taksitler"]').text()).toContain('1.600')
    await w.get('[data-test="kart-sekme-yil"]').trigger('click')
    await flushPromises()
    expect(w.findComponent({ name: 'KartGrafigi' }).exists()).toBe(true)
    rota.query = {}
    w.unmount()
  })

  it('onaylı ekstre yoksa seçici görünmez', async () => {
    liste.mockResolvedValue([ekstre(3, '2026-12', 999, { durum: 'taslak' })])
    const w = await kur()
    expect(w.find('[data-test="kart-donem-secici"]').exists()).toBe(false)
    expect(w.findAll('[data-test="kart-satiri"]')[0]!.text()).toContain('Bu dönem ekstre yok')
    w.unmount()
  })

  it('incelemeyi bekleyen ekstre çöp kutusuyla silinir', async () => {
    sil.mockReset().mockResolvedValue({})
    liste.mockResolvedValue([
      ekstre(1, '2026-10', 3000),
      ekstre(3, '2026-12', 999, { durum: 'taslak' }),
    ])
    const w = await kur()
    const dugmeler = w.findAll('[data-test="ekstre-sil"]')
    expect(dugmeler).toHaveLength(1)
    await dugmeler[0]!.trigger('click')
    await flushPromises()
    expect(sil).toHaveBeenCalledWith(3)
    expect(w.find('[data-test="ekstre-sil"]').exists()).toBe(false)
    w.unmount()
  })
})

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createPinia, setActivePinia } from 'pinia'
import PrimeVue from 'primevue/config'
import AnaDuzen from '@/layouts/AnaDuzen.vue'
// Rota meta alanlarının tipi (declare module) router dosyasındadır
import type {} from '@/router'

vi.mock('/favicon.svg', () => ({ default: '/favicon.svg' }))
vi.mock('@/api/finans', () => ({ finansApi: { surum: () => Promise.resolve(null) } }))

const bos = { template: '<div />' }
const ADLAR = {
  aile: 'butce',
  'aile-gelir-gider': 'butce',
  'aile-kartlar': 'butce',
  'aile-taksitler': 'butce',
  'aile-faturalar': 'butce',
  'aile-borclar': 'butce',
  'aile-tasarruf': 'butce',
  'aile-islemler': 'butce',
  'aile-rapor': 'butce',
  'aile-defter': 'butce',
  'aile-silinenler': 'butce',
  'aile-ayarlar': 'butce',
  ozet: 'portfoy',
  hesaplar: 'portfoy',
  hesap: 'portfoy',
  islemler: 'portfoy',
  temettu: 'portfoy',
  izleme: 'izleme',
  profil: 'profil',
} as const

async function kur(ad: keyof typeof ADLAR) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: Object.entries(ADLAR).map(([name, bolum]) => ({
      path: `/${name}`,
      name,
      component: bos,
      meta: { bolum },
    })),
  })
  await router.push({ name: ad })
  const w = mount(AnaDuzen, {
    global: {
      plugins: [PrimeVue, router],
      stubs: {
        HizliIslemler: true,
        SayfaBasinaDon: true,
        GeriAlBildirimi: true,
        KisiResmi: true,
        UygulamaPenceresi: {
          props: ['visible'],
          template: '<div v-if="visible"><slot /></div>',
        },
      },
    },
  })
  await flushPromises()

  return { w, router }
}

describe('Alt çubuk ve menü takvimi', () => {
  beforeEach(() => setActivePinia(createPinia()))

  it.each([
    ['aile', 'Bütçe'],
    ['ozet', 'Portföy'],
    ['izleme', 'Portföy'],
    ['hesaplar', 'Hesaplar'],
    ['hesap', 'Hesaplar'],
  ] as const)('%s sayfasında yalnız "%s" seçilidir', async (ad, sekme) => {
    const { w } = await kur(ad)
    const secili = w.get('[data-test="alt-menu"]').findAll('[aria-current="page"]')
    expect(secili.map((e) => e.text())).toEqual([sekme])
    w.unmount()
  })

  it('takvimde güne dokununca menü kapanır ve o ayın özeti açılır', async () => {
    const { w, router } = await kur('ozet')
    await w.get('[data-test="alt-menu-ac"]').trigger('click')
    const takvim = w.get('[data-test="menu-takvim"]')
    await takvim.get('[aria-label="Önceki ay"]').trigger('click')
    await takvim.findAll('.finans-takvim-gunu:not(.finans-takvim-baska-ay)')[0]!.trigger('click')
    await flushPromises()

    const simdi = new Date()
    const onceki = new Date(simdi.getFullYear(), simdi.getMonth() - 1, 1)
    expect(router.currentRoute.value.name).toBe('aile')
    expect(router.currentRoute.value.query.ay).toBe(
      `${onceki.getFullYear()}-${String(onceki.getMonth() + 1).padStart(2, '0')}`,
    )
    expect(w.find('[data-test="menu-takvim"]').exists()).toBe(false)
    w.unmount()
  })
})

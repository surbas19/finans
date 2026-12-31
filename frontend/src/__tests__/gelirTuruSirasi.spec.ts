import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import PrimeVue from 'primevue/config'
import ToastService from 'primevue/toastservice'

const gelirTuruSirala = vi.fn<(ids: number[]) => Promise<unknown>>()
const gelirTuruEkle = vi.fn<(ad: string) => Promise<unknown>>()
const gelirTuruSil = vi.fn<(id: number) => Promise<unknown>>()
vi.mock('@/api/aile', async (asil) => ({
  ...(await asil<typeof import('@/api/aile')>()),
  aileApi: {
    gelirTuruSirala: (ids: number[]) => gelirTuruSirala(ids),
    gelirTuruEkle: (ad: string) => gelirTuruEkle(ad),
    gelirTuruSil: (id: number) => gelirTuruSil(id),
  },
}))

async function kur() {
  // Bileşen ve store, sahte API kurulduktan sonra yüklenir (gelirTurleri.spec.ts'teki gibi)
  const { default: GelirTurleri } = await import('@/components/aile/GelirTurleri.vue')
  const { useAileStore } = await import('@/stores/aile')
  setActivePinia(createPinia())
  const aile = useAileStore()
  aile.gelirTurleri = [
    { id: 1, ad: 'Maaş', sira: 1 },
    { id: 2, ad: 'Kira', sira: 2 },
    { id: 3, ad: 'Ek ders', sira: 3 },
  ]
  const yukle = vi.fn<(zorla?: boolean) => Promise<void>>().mockResolvedValue()
  aile.yukle = yukle
  const sayfa = mount(GelirTurleri, {
    global: { plugins: [PrimeVue, ToastService] },
    attachTo: document.body,
  })
  const adlar = () => sayfa.findAll('[data-test="gelir-turu"] span').map((s) => s.text())
  const magaza = () => aile.gelirTurleri.map((t) => t.id)

  return { sayfa, yukle, adlar, magaza }
}
const dugme = (w: VueWrapper, test: string, yer: number) => w.findAll(`[data-test="${test}"]`)[yer]!

beforeEach(() => {
  gelirTuruSirala.mockReset().mockResolvedValue({})
  gelirTuruEkle.mockReset()
  gelirTuruSil.mockReset().mockResolvedValue({})
})

describe('Gelir türlerinin sırası', () => {
  it('ok düğmesiyle taşınır; sıra kaydedilir ve gelir formlarında da geçerli olur', async () => {
    const { sayfa, adlar, magaza } = await kur()
    expect(adlar()).toEqual(['Maaş', 'Kira', 'Ek ders'])
    // Uçlarda düğme kapalı
    expect(dugme(sayfa, 'gelir-turu-yukari', 0).attributes('disabled')).toBeDefined()
    expect(dugme(sayfa, 'gelir-turu-asagi', 2).attributes('disabled')).toBeDefined()

    await dugme(sayfa, 'gelir-turu-yukari', 2).trigger('click')
    await flushPromises()
    expect(gelirTuruSirala.mock.calls).toEqual([[[1, 3, 2]]])
    expect(adlar()).toEqual(['Maaş', 'Ek ders', 'Kira'])
    expect(magaza()).toEqual([1, 3, 2])

    await dugme(sayfa, 'gelir-turu-asagi', 0).trigger('click')
    await flushPromises()
    expect(gelirTuruSirala).toHaveBeenLastCalledWith([3, 1, 2])
    expect(adlar()).toEqual(['Ek ders', 'Maaş', 'Kira'])
    sayfa.unmount()
  })

  it('tutamakta klavyenin ok tuşlarıyla taşınır; listenin sonunda bir şey olmaz', async () => {
    const { sayfa, magaza } = await kur()
    await dugme(sayfa, 'gelir-turu-tutamak', 2).trigger('keydown', { key: 'ArrowUp' })
    await flushPromises()
    expect(magaza()).toEqual([1, 3, 2])
    // Odak taşınan satırın tutamağında kalır: art arda basılabilir
    expect(document.activeElement?.getAttribute('aria-label')).toContain('Ek ders')

    await dugme(sayfa, 'gelir-turu-tutamak', 0).trigger('keydown', { key: 'ArrowUp' })
    await dugme(sayfa, 'gelir-turu-tutamak', 2).trigger('keydown', { key: 'ArrowDown' })
    await flushPromises()
    expect(gelirTuruSirala).toHaveBeenCalledTimes(1)
    sayfa.unmount()
  })

  it('art arda taşımalar sırayla gider: önceki bitmeden sonraki gönderilmez', async () => {
    let bitir: (v: unknown) => void = () => {}
    gelirTuruSirala.mockImplementationOnce(() => new Promise((r) => (bitir = r)))
    const { sayfa, adlar } = await kur()
    await dugme(sayfa, 'gelir-turu-yukari', 2).trigger('click')
    await dugme(sayfa, 'gelir-turu-yukari', 1).trigger('click')
    await flushPromises()
    expect(adlar()).toEqual(['Ek ders', 'Maaş', 'Kira'])
    expect(gelirTuruSirala.mock.calls).toEqual([[[1, 3, 2]]])

    bitir({})
    await flushPromises()
    expect(gelirTuruSirala.mock.calls).toEqual([[[1, 3, 2]], [[3, 1, 2]]])
    sayfa.unmount()
  })

  it('kaydedilemezse sunucudaki sıra yeniden yüklenir', async () => {
    gelirTuruSirala.mockRejectedValue(new Error('ağ'))
    const { sayfa, yukle } = await kur()
    await dugme(sayfa, 'gelir-turu-yukari', 1).trigger('click')
    await flushPromises()
    expect(yukle).toHaveBeenCalledExactlyOnceWith(true)
    sayfa.unmount()
  })
})

describe('Gelir türü ekle / sil', () => {
  it('eklenen tür sona gelir, silinen listeden çıkar', async () => {
    gelirTuruEkle.mockResolvedValue({ id: 9, ad: 'Burs', sira: 4 })
    const { sayfa, adlar, magaza } = await kur()
    await sayfa.get('input[aria-label="Yeni gelir türü"]').setValue('  Burs ')
    await sayfa.get('form').trigger('submit')
    await flushPromises()
    expect(gelirTuruEkle).toHaveBeenCalledWith('Burs')
    expect(adlar()).toEqual(['Maaş', 'Kira', 'Ek ders', 'Burs'])

    await sayfa.get('button[aria-label="Kira türünü sil"]').trigger('click')
    await flushPromises()
    expect(gelirTuruSil).toHaveBeenCalledWith(2)
    expect(adlar()).toEqual(['Maaş', 'Ek ders', 'Burs'])
    expect(magaza()).toEqual([1, 3, 9])
    sayfa.unmount()
  })

  it('kullanılan tür silinemezse listede kalır', async () => {
    gelirTuruSil.mockRejectedValue(new Error('Bu tür kullanılıyor.'))
    const { sayfa, adlar } = await kur()
    await sayfa.get('button[aria-label="Maaş türünü sil"]').trigger('click')
    await flushPromises()
    expect(adlar()).toEqual(['Maaş', 'Kira', 'Ek ders'])
    sayfa.unmount()
  })
})

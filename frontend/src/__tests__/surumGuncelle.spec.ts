import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import SurumKarti from '@/components/SurumKarti.vue'
import { bekleyenSurum, istemciSurumu, surumuDenetle } from '@/utils/surumDenetimi'

const surum = vi.hoisted(() => vi.fn<() => Promise<string | null>>())
vi.mock('@/api/finans', () => ({ finansApi: { surum } }))

describe('Uygulamayı güncelle', () => {
  const asilKonum = window.location
  const reload = vi.fn<() => void>()

  beforeEach(() => {
    bekleyenSurum.value = null
    reload.mockReset()
    Object.defineProperty(window, 'location', {
      value: { ...asilKonum, reload },
      configurable: true,
    })
  })
  afterEach(() => {
    Object.defineProperty(window, 'location', { value: asilKonum, configurable: true })
  })

  it('sunucuda başka sürüm varsa bekleyen sürüm olur, aynıysa olmaz', async () => {
    surum.mockResolvedValueOnce(istemciSurumu())
    await surumuDenetle()
    expect(bekleyenSurum.value).toBeNull()

    surum.mockResolvedValueOnce('yeni0001')
    await surumuDenetle()
    expect(bekleyenSurum.value).toBe(istemciSurumu() ? 'yeni0001' : null)
  })

  it('Profil kartı sürümü, yeni sürüm rozetini ve simge yönergesini gösterir; Güncelle yeniden yükler', async () => {
    surum.mockResolvedValue('yeni0002')
    const w = mount(SurumKarti, { global: { plugins: [PrimeVue] } })
    await flushPromises()

    expect(w.find('[data-test="istemci-surumu"]').text()).toBe(istemciSurumu() || 'geliştirme')
    expect(w.find('[data-test="yeni-surum"]').exists()).toBe(Boolean(istemciSurumu()))
    expect(w.find('[data-test="simge-yonergesi"]').text()).toContain('Ana ekrana ekle')

    await w.find('[data-test="surum-guncelle"]').trigger('click')
    await flushPromises()
    expect(reload).toHaveBeenCalledTimes(1)
  })
})

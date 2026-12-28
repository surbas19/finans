import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import ToastService from 'primevue/toastservice'
import RaporView from '@/views/aile/RaporView.vue'
import { aileApi, type RaporOzeti } from '@/api/aile'
import { buAy } from '@/utils/donem'
import { dosyaKaydet } from '@/utils/dosyaKaydet'

const ozet = (ek: Partial<RaporOzeti> = {}): RaporOzeti => ({
  donem: 'Kasım 2026',
  dosya: 'finans-raporu-2026-11',
  bas: '2026-11',
  bit: '2026-11',
  kayit: 32,
  gelir: 75200,
  gider: 37638.52,
  tasarruf: 0,
  bolumler: [
    { id: 'gelirler', baslik: 'Gelirler', aciklama: null, kayit: 2, toplam: 75200 },
    { id: 'portfoy', baslik: 'Portföy işlemleri', aciklama: 'Not', kayit: 30, toplam: null },
  ],
  ...ek,
})

async function kur() {
  const w = mount(RaporView, {
    global: { plugins: [PrimeVue, ToastService], stubs: { AySecici: true } },
  })
  await flushPromises()

  return w
}

/** Tarayıcıyı iPhone gibi tanıt; `paylas` paylaş penceresinin sonucu */
function iphone(paylas: () => Promise<void>) {
  vi.spyOn(navigator, 'userAgent', 'get').mockReturnValue(
    'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0)',
  )
  const share = vi.fn<() => Promise<void>>(paylas)
  Object.assign(navigator, { share, canShare: () => true })

  return share
}

let baglantilar: { ad: string; adres: string }[] = []
beforeEach(() => {
  baglantilar = []
  URL.createObjectURL = vi.fn<() => string>(() => 'blob:rapor')
  URL.revokeObjectURL = vi.fn<() => void>()
  vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (
    this: HTMLAnchorElement,
  ) {
    baglantilar.push({ ad: this.download, adres: this.href })
  })
})
afterEach(() => {
  vi.restoreAllMocks()
  Reflect.deleteProperty(navigator, 'share')
  Reflect.deleteProperty(navigator, 'canShare')
})

describe('Raporlar sayfası', () => {
  it('bu ayla başlar; yıl ve tümü seçilince aralık değişir', async () => {
    const istek = vi.spyOn(aileApi, 'rapor').mockResolvedValue(ozet())
    const w = await kur()
    expect(istek).toHaveBeenLastCalledWith(buAy(), buAy())
    expect(w.get('[data-test="rapor-ozeti"]').text()).toContain('32 kayıt')
    expect(w.get('[data-test="rapor-ozeti"]').text()).toContain('₺37.638,5')
    const bolumler = w.get('[data-test="rapor-bolumler"]').findAll('li')
    expect(bolumler[0]!.text()).toContain('2 kayıt')
    expect(bolumler[0]!.text()).toContain('₺75.200')
    expect(bolumler[1]!.text()).toContain('30 kayıt · Not')
    expect(bolumler[1]!.text()).not.toContain('₺')

    const yil = new Date().getFullYear()
    await w.get('[data-test="rapor-tur-yil"]').trigger('click')
    expect(istek).toHaveBeenLastCalledWith(`${yil}-01`, `${yil}-12`)
    await w.get('[aria-label="Önceki yıl"]').trigger('click')
    expect(istek).toHaveBeenLastCalledWith(`${yil - 1}-01`, `${yil - 1}-12`)
    await w.get('[data-test="rapor-tur-tumu"]').trigger('click')
    expect(istek).toHaveBeenLastCalledWith()
    w.unmount()
  })

  it('geç gelen eski dönem yenisini ezmez', async () => {
    let eski: (v: RaporOzeti) => void = () => {}
    vi.spyOn(aileApi, 'rapor')
      .mockReturnValueOnce(new Promise((c) => (eski = c)))
      .mockResolvedValue(ozet({ donem: 'Bütün kayıtlar' }))
    const w = await kur()
    await w.get('[data-test="rapor-tur-tumu"]').trigger('click')
    await flushPromises()
    eski(ozet())
    await flushPromises()
    expect(w.get('[data-test="rapor-ozeti"] h2').text()).toBe('Bütün kayıtlar')
    w.unmount()
  })

  it('PDF ve MD seçili dönemle istenir, dosya adıyla indirilir', async () => {
    vi.spyOn(aileApi, 'rapor').mockResolvedValue(ozet())
    const dosya = vi.spyOn(aileApi, 'raporDosyasi').mockResolvedValue(new Blob(['x']))
    const w = await kur()
    await w.get('[data-test="rapor-pdf"]').trigger('click')
    await flushPromises()
    expect(dosya).toHaveBeenLastCalledWith('pdf', buAy(), buAy())
    await w.get('[data-test="rapor-md"]').trigger('click')
    await flushPromises()
    expect(dosya).toHaveBeenLastCalledWith('md', buAy(), buAy())
    expect(baglantilar.map((b) => b.ad)).toEqual([
      'finans-raporu-2026-11.pdf',
      'finans-raporu-2026-11.md',
    ])
    w.unmount()
  })

  it('kayıt yoksa indirme düğmesi yoktur; yüklenemezse yeniden denenir', async () => {
    const istek = vi.spyOn(aileApi, 'rapor').mockResolvedValue(ozet({ kayit: 0, bolumler: [] }))
    const w = await kur()
    expect(w.text()).toContain('Bu dönemde kayıt yok')
    expect(w.find('[data-test="rapor-pdf"]').exists()).toBe(false)

    istek.mockRejectedValueOnce(new Error('ağ'))
    await w.get('[data-test="rapor-tur-tumu"]').trigger('click')
    await flushPromises()
    await w.get('[data-test="rapor-yukleme-hatasi"] button').trigger('click')
    await flushPromises()
    expect(w.find('[data-test="rapor-yukleme-hatasi"]').exists()).toBe(false)
    w.unmount()
  })

  it("iPhone'da dokunuş süresi dolduysa hazır dosya ikinci dokunuşla kaydedilir", async () => {
    vi.spyOn(aileApi, 'rapor').mockResolvedValue(ozet())
    const dosya = vi.spyOn(aileApi, 'raporDosyasi').mockResolvedValue(new Blob(['x']))
    const share = iphone(() => Promise.resolve())
    share.mockRejectedValueOnce(new DOMException('', 'NotAllowedError'))
    const w = await kur()
    await w.get('[data-test="rapor-pdf"]').trigger('click')
    await flushPromises()
    const bekleyen = w.get('[data-test="rapor-bekleyen"]')
    expect(bekleyen.text()).toContain('finans-raporu-2026-11.pdf')
    await bekleyen.get('button').trigger('click')
    await flushPromises()
    expect(share).toHaveBeenCalledTimes(2)
    expect(dosya).toHaveBeenCalledTimes(1)
    expect(w.find('[data-test="rapor-bekleyen"]').exists()).toBe(false)
    expect(baglantilar).toEqual([])
    w.unmount()
  })
})

describe('dosyaKaydet', () => {
  const dosya = new File(['x'], 'rapor.pdf', { type: 'application/pdf' })

  it("iPhone'da paylaş penceresi açar; vazgeçilince indirme denenmez", async () => {
    const share = iphone(() => Promise.reject(new DOMException('', 'AbortError')))
    await expect(dosyaKaydet(dosya)).resolves.toBe('vazgecildi')
    expect(share).toHaveBeenCalledWith({ files: [dosya] })
    expect(baglantilar).toEqual([])
  })

  it('paylaşılamayan durumda ve öbür cihazlarda indirir', async () => {
    iphone(() => Promise.reject(new DOMException('', 'DataError')))
    await expect(dosyaKaydet(dosya)).resolves.toBe('kaydedildi')
    vi.spyOn(navigator, 'userAgent', 'get').mockReturnValue('Mozilla/5.0 (Windows NT 10.0)')
    await expect(dosyaKaydet(dosya)).resolves.toBe('kaydedildi')
    expect(baglantilar).toEqual([
      { ad: 'rapor.pdf', adres: 'blob:rapor' },
      { ad: 'rapor.pdf', adres: 'blob:rapor' },
    ])
  })
})

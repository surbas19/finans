import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import ConfirmationService from 'primevue/confirmationservice'
import ToastService from 'primevue/toastservice'
import type { Islem, IslemOzetiYaniti, Varlik } from '@/api/finans'
import IslemOzetiDialog from '@/components/IslemOzetiDialog.vue'

const islemOzeti = vi.fn<(id: number) => Promise<IslemOzetiYaniti>>()
vi.mock('@/api/finans', async (asil) => ({
  ...(await asil<typeof import('@/api/finans')>()),
  finansApi: { islemOzeti: (id: number) => islemOzeti(id) },
}))

const stubs = { UygulamaPenceresi: { template: '<div><slot name="header" /><slot /></div>' } }
const plugins = [PrimeVue, ToastService, ConfirmationService]

const ASELS: Varlik = {
  id: 3,
  tur: 'hisse',
  kod: 'ASELS',
  ad: 'Aselsan',
  birim: 'lot',
  para_birimi: 'TRY',
  kaynak: 'elle',
  gecikmeli: false,
  fiyat: null,
}

const islem = (alan: Partial<Islem> = {}): Islem => ({
  id: 40,
  no: 'İ-40',
  dahil: true,
  islem_zamani: '2026-12-01T09:30:00+03:00',
  hesap_id: 1,
  varlik_id: 3,
  tur: 'alis',
  miktar: 100,
  birim_fiyat: 120,
  komisyon: 0,
  tutar: 12000,
  tarih: '2026-12-01',
  not: null,
  varlik: ASELS,
  hesap_ad: 'Eşimin hesabı',
  ...alan,
})

const yanit = (i: Islem, alan: Partial<IslemOzetiYaniti> = {}): IslemOzetiYaniti => ({
  islem: i,
  karsilastirilir: true,
  guncel_fiyat: 131.5,
  fiyat_zamani: null,
  o_gun: 12000,
  bugun: 13150,
  fark: 1150,
  fark_yuzde: 9.58,
  gerceklesen: null,
  ...alan,
})

async function kur(i: Islem, y: IslemOzetiYaniti) {
  islemOzeti.mockResolvedValue(y)
  const w = mount(IslemOzetiDialog, {
    props: { islem: i, visible: true },
    global: { plugins, stubs },
  })
  await flushPromises()

  return w
}

beforeEach(() => islemOzeti.mockReset())

describe('İşlem özeti (o gün → bugün)', () => {
  it('alışta maliyet ve bugünkü değer yan yana; kâr yeşil; not ve Düzenle', async () => {
    const i = islem({ not: 'Uzun vade' })
    const w = await kur(i, yanit(i))
    expect(islemOzeti).toHaveBeenCalledWith(40)
    expect(w.get('[data-test="ozet-o-gun"]').text()).toContain('₺12.000')
    expect(w.get('[data-test="ozet-o-gun"]').text()).toContain('O gün (alış)')
    expect(w.get('[data-test="ozet-miktar"]').text()).toBe('100 lot')
    expect(w.get('[data-test="ozet-birim"]').text()).toBe('₺120,00')
    expect(w.get('[data-test="deger-yolu"]').attributes('data-yon')).toBe('1')
    expect(w.get('[data-test="ozet-bugun"]').text()).toContain('₺13.150')
    const fark = w.get('[data-test="ozet-fark"]')
    expect(fark.attributes('data-ton')).toBe('iyi')
    expect(fark.classes()).toContain('text-emerald-700')
    expect(fark.text()).toContain('Bugünkü fiyatla kâr')
    expect(fark.text()).toContain('+₺1.150')
    expect(fark.text()).toContain('+%9,6')
    expect(w.get('[data-test="ozet-not"]').text()).toContain('Uzun vade')
    expect(w.text()).toContain('İ-40')
    expect(w.text()).toContain('Eşimin hesabı')

    await w.get('[data-test="ozet-duzenle"]').trigger('click')
    expect(w.emitted('duzenle')?.[0]).toEqual([i])
    expect(w.emitted('update:visible')?.[0]).toEqual([false])
  })

  it('alışta zarar kırmızı; not yoksa "Not eklenmemiş"', async () => {
    const i = islem()
    const w = await kur(i, yanit(i, { bugun: 11000, fark: -1000, fark_yuzde: -8.33 }))
    const fark = w.get('[data-test="ozet-fark"]')
    expect(fark.attributes('data-ton')).toBe('kotu')
    expect(fark.classes()).toContain('text-red-700')
    expect(fark.text()).toContain('Bugünkü fiyatla zarar')
    expect(fark.text()).toContain('-₺1.000')
    expect(w.get('[data-test="ozet-not"]').text()).toContain('Not eklenmemiş')
  })

  it('satışta sonra yükselen fiyat kırmızı "satmasaydınız"; gerçekleşen kâr ayrı', async () => {
    const i = islem({ tur: 'satis', komisyon: 6 })
    const w = await kur(
      i,
      yanit(i, {
        o_gun: 11994,
        fark: 1156,
        fark_yuzde: 9.64,
        gerceklesen: { tutar: 2394, yuzde: 24.94, ortalama_maliyet: 96, eksik: false },
      }),
    )
    expect(w.get('[data-test="ozet-o-gun"]').text()).toContain('O gün (satış)')
    expect(w.get('[data-test="ozet-bugun"]').text()).toContain('Bugün olsaydı')
    const fark = w.get('[data-test="ozet-fark"]')
    expect(fark.attributes('data-ton')).toBe('kotu')
    expect(fark.text()).toContain('satmasaydınız')
    // Satışta işaret satışın etkisidir: sonra yükseldiyse eksi
    expect(fark.text()).toContain('-₺1.156')
    expect(fark.text()).toContain('-%9,6')
    const g = w.get('[data-test="ozet-gerceklesen"]')
    expect(g.text()).toContain('Gerçekleşen kâr')
    expect(g.text()).toContain('+₺2.394')
    expect(g.text()).toContain('+%24,9')
    expect(g.text()).toContain('ort. maliyet ₺96,00')
  })

  it('satıştan sonra düşen fiyat yeşil, artı "avantajlı"', async () => {
    const i = islem({ tur: 'satis' })
    const w = await kur(i, yanit(i, { bugun: 10000, fark: -2000, fark_yuzde: -16.67 }))
    const fark = w.get('[data-test="ozet-fark"]')
    expect(fark.attributes('data-ton')).toBe('iyi')
    expect(fark.text()).toContain('avantajlı')
    expect(fark.text()).toContain('+₺2.000')
  })

  it('fiyatı bilinmeyende fark yok; aktarım kaydında Düzenle yerine Sil', async () => {
    const i = islem({ birim_fiyat: null, aktarim_kodu: 'abc', bag_turu: 'aktarim' })
    const w = await kur(i, yanit(i, { o_gun: null, fark: null, fark_yuzde: null }))
    const fark = w.get('[data-test="ozet-fark"]')
    expect(fark.attributes('data-ton')).toBe('notr')
    expect(fark.text()).toContain('Alış fiyatı bilinmiyor')
    expect(w.find('[data-test="deger-yolu"]').exists()).toBe(false)
    expect(w.find('[data-test="ozet-duzenle"]').exists()).toBe(false)
    expect(w.find('[data-test="ozet-sil"]').exists()).toBe(true)
  })

  it('temettüde fark yok; lot sayısı, lot başına, brüt, stopaj, net ve not', async () => {
    const i = islem({
      tur: 'temettu',
      tutar: 450,
      stopaj: 50,
      brut: 500,
      lot: 200,
      hisse_basi: 2.5,
      not: 'Mayıs ödemesi',
    })
    const w = await kur(
      i,
      yanit(i, { karsilastirilir: false, o_gun: null, bugun: null, fark: null }),
    )
    expect(w.find('[data-test="ozet-fark"]').exists()).toBe(false)
    const satirlar = w.findAll('[data-test="ozet-temettu"] dt').map((d) => d.text())
    const degerler = w.findAll('[data-test="ozet-temettu"] dd').map((d) => d.text())
    expect(satirlar).toEqual([
      'Lot sayısı',
      'Lot başına temettü (brüt)',
      'Brüt',
      'Stopaj',
      'Yatan (net)',
    ])
    expect(degerler).toEqual(['200', '₺2,50', '₺500', '−₺50', '₺450'])
    expect(w.get('[data-test="ozet-not"]').text()).toContain('Mayıs ödemesi')
  })
})

describe('İşlem özeti: dahil anahtarı ve kapanış', () => {
  it('anahtar listedeki kayda göre; basınca pencere açık kalır, özet yeniden istenmez', async () => {
    const i = islem()
    const w = await kur(i, yanit(i))
    const a = w.get('[data-test="ozet-dahil"]')
    expect(a.attributes('aria-checked')).toBe('true')
    await a.trigger('click')
    expect(w.emitted('dahil')?.[0]).toEqual([i])
    expect(w.emitted('update:visible')).toBeUndefined()
    await w.setProps({ islem: { ...i, dahil: false } })
    await flushPromises()
    expect(w.get('[data-test="ozet-dahil"]').attributes('aria-checked')).toBe('false')
    expect(islemOzeti).toHaveBeenCalledTimes(1)
    // Hesabı toplam dışındaysa anahtar yok
    await w.setProps({ islem: { ...i, hesap_dahil: false } })
    expect(w.find('[data-test="ozet-dahil"]').exists()).toBe(false)
  })

  it('satırın logosundan açılır, kapanırken oraya küçülür; logo yoksa olağan hareket', async () => {
    const i = islem()
    islemOzeti.mockResolvedValue(yanit(i))
    // Gerçek pencere açılırken `show` yayar; açılış ölçüsü o anda alınır
    const acilan = {
      ...stubs.UygulamaPenceresi,
      emits: ['show'],
      mounted(this: { $emit: (olay: string) => void }) {
        this.$emit('show')
      },
    }
    const kaynak = document.createElement('span')
    document.body.append(kaynak)
    kaynak.getBoundingClientRect = () => new DOMRect(20, 100, 40, 40)
    for (const [hedef, beklenen, dy] of [
      [kaynak, 'logo', '120px'],
      [null, undefined, ''],
    ] as const) {
      const w = mount(IslemOzetiDialog, {
        props: { islem: i, visible: true, kaynak: hedef },
        attachTo: document.body,
        global: { plugins, stubs: { UygulamaPenceresi: acilan } },
      })
      await flushPromises()
      const p = document.querySelector<HTMLElement>('.islem-penceresi')!
      expect(p.dataset.giris).toBe(beklenen)
      expect(p.style.getPropertyValue('--cikis-dy')).toBe(dy)
      expect(p.style.animation).toBe('')
      await w.setProps({ visible: false })
      expect(p.dataset.hedef).toBe(beklenen)
      expect(p.style.getPropertyValue('--cikis-dy')).toBe(dy)
      w.unmount()
    }
    kaynak.remove()
  })
})

import { afterEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import ConfirmationService from 'primevue/confirmationservice'
import ToastService from 'primevue/toastservice'
import { finansApi, type Islem, type Varlik } from '@/api/finans'
import IslemListesi from '@/components/IslemListesi.vue'
import IslemOzetiDialog from '@/components/IslemOzetiDialog.vue'
import { birimAdi, kisaTarih, lotla } from '@/utils/bicim'

const HISSE: Varlik = {
  id: 2,
  tur: 'hisse',
  kod: 'ASELS',
  ad: 'Aselsan',
  birim: 'pay',
  para_birimi: 'TRY',
  kaynak: 'elle',
  gecikmeli: false,
  fiyat: null,
}
function islem(ek: Partial<Islem> = {}): Islem {
  return {
    id: 7,
    no: 'İ-7',
    dahil: true,
    islem_zamani: null,
    hesap_id: 1,
    varlik_id: 2,
    tur: 'alis',
    miktar: 120,
    birim_fiyat: 214.3,
    komisyon: 51.4,
    tutar: 25716,
    tarih: '2026-10-05',
    not: 'Temettü öncesi',
    varlik: HISSE,
    ...ek,
  }
}
const kur = (i: Islem, aranabilir = false) =>
  mount(IslemListesi, {
    props: { islemler: [i], aranabilir },
    global: {
      plugins: [PrimeVue, ConfirmationService, ToastService],
      stubs: { IslemOzetiDialog: true, IslemTasiDialog: true },
    },
  })
const denklem = (i: Islem) => kur(i).get('[data-test="islem-denklemi"]').text().replace(/\s+/g, ' ')

describe('Denklem satırı', () => {
  afterEach(() => vi.restoreAllMocks())

  it('adet mavi, birim fiyat mor; "pay" yerine "lot"; tutar sağda', () => {
    const w = kur(islem())
    expect(denklem(islem())).toMatch(/^120 lot ?× ?₺214,30$/)
    expect(w.get('.text-sky-700').text()).toContain('120')
    expect(w.get('.text-violet-700').text()).toBe('₺214,30')
    expect(w.get('[data-test="islem-tutari"]').text()).toBe('₺25.716')
    expect(w.text()).not.toMatch(/\bpay\b/)
  })

  it('temettüde lot × lot başına − stopaj; lot bilinmiyorsa çarpım yok', () => {
    const t = { tur: 'temettu', tutar: 2548.8, brut: 2832, stopaj: 283.2 } as const
    expect(denklem(islem({ ...t, lot: 300, hisse_basi: 9.44 }))).toMatch(
      /^300 lot ?× ?₺9,44 ?− stopaj ₺283,2$/,
    )
    expect(denklem(islem({ ...t, lot: null }))).toBe('brüt ₺2.832 − stopaj ₺283,2')
  })

  it('bedelsizde oran ve tutar yok; fiyatı bilinmeyen kayıt sıfır yazılmaz', () => {
    const b = kur(islem({ tur: 'bedelsiz', oran_yuzde: 50, tutar: null }))
    expect(b.get('[data-test="islem-denklemi"]').text()).toContain('+%50')
    expect(b.find('[data-test="islem-tutari"]').exists()).toBe(false)
    const m = islem({ tur: 'mevcut', birim_fiyat: null, tutar: null })
    expect(denklem(m)).toContain('fiyat bilinmiyor')
    expect(kur(m).get('[data-test="islem-tutari"]').text()).toBe('—')
  })

  it('not yalnız aramada satırda görünür', async () => {
    const w = kur(islem(), true)
    expect(w.find('[data-test="islem-notu"]').exists()).toBe(false)
    await w.get('input').setValue('öncesi')
    expect(w.get('[data-test="islem-notu"]').text()).toBe('Temettü öncesi')
  })

  it('özetten gelen dahil / hariç isteği sunucuya gider, liste yenilenir', async () => {
    const uc = vi.spyOn(finansApi, 'islemDahil').mockResolvedValue({ message: 'Tamam' } as never)
    const w = kur(islem())
    w.getComponent(IslemOzetiDialog).vm.$emit('dahil', islem())
    await flushPromises()
    expect(uc).toHaveBeenCalledWith(7, false)
    expect(w.emitted('silindi')).toHaveLength(1)
  })

  it('kısa tarih: başka yılda yıl yazılır; birim adı', () => {
    const simdi = new Date('2026-12-31T12:00:00')
    expect(kisaTarih('2026-12-30', simdi)).toBe('30 Ara')
    expect(kisaTarih('2025-12-30', simdi)).toBe('30 Ara 2025')
    expect([birimAdi('pay'), birimAdi('gr'), birimAdi(null)]).toEqual(['lot', 'gr', ''])
    expect(lotla('THYAO alım 100 pay')).toBe('THYAO alım 100 lot')
    expect(lotla('GRAM alım 2 gram')).toBe('GRAM alım 2 gram')
  })
})

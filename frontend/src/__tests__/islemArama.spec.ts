import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import ConfirmationService from 'primevue/confirmationservice'
import ToastService from 'primevue/toastservice'
import type { Islem, Varlik } from '@/api/finans'
import IslemListesi from '@/components/IslemListesi.vue'
import { islemAra } from '@/utils/arama'

const islem = (id: number, kod: string, ad: string, alan: Partial<Islem> = {}): Islem => ({
  id,
  no: `İ-${id}`,
  dahil: true,
  islem_zamani: null,
  hesap_id: 1,
  varlik_id: id,
  tur: 'alis',
  miktar: 10,
  birim_fiyat: 300,
  komisyon: 0,
  tutar: 3000,
  tarih: '2026-12-01',
  not: null,
  varlik: { id, tur: 'altin', kod, ad, birim: 'gr' } as Varlik,
  hesap_ad: 'Ev',
  ...alan,
})
const liste = [
  islem(1, 'GRAM', 'Gram altın'),
  islem(2, 'GRAM', 'Gram altın', { not: 'OKUL için alındı', tur: 'satis' }),
  islem(3, 'CEYREK', 'Çeyrek altın', { hesap_ad: 'Okul hesabı', tutar: 12500 }),
  islem(4, 'XYZ', 'Şişe fonu', { tarih: '2026-08-15', bag_turu: 'gun', tur: 'satis' }),
]
const bul = (aranan: string) => islemAra(liste, aranan).map((i) => i.id)

describe('Portföy işlemlerinde arama', () => {
  it('varlık adı, not, hesap, tür, numara, tarih ve tutarda arar; Türkçe harf duyarsız', () => {
    expect(bul('gram')).toEqual([1, 2])
    expect(bul('okul')).toEqual([2, 3])
    expect(bul('ceyrek')).toEqual([3])
    expect(bul('SİSE')).toEqual([4])
    expect(bul('güne verildi')).toEqual([4])
    expect(bul('12.500')).toEqual([3])
    expect(bul('İ-3')).toEqual([3])
    expect(bul('  ')).toEqual([1, 2, 3, 4])
  })

  it('birden çok kelimenin hepsi geçmeli', () => {
    expect(bul('okul gram')).toEqual([2])
    expect(bul('okul dolar')).toEqual([])
  })

  it('kutuya yazınca liste süzülür, sayısı yazar; kutu yalnız istenen listede', async () => {
    const kur = (aranabilir: boolean) =>
      mount(IslemListesi, {
        props: { islemler: liste, aranabilir },
        global: { plugins: [PrimeVue, ToastService, ConfirmationService] },
      })
    expect(kur(false).find('[data-test="portfoy-islem-ara"]').exists()).toBe(false)

    const w = kur(true)
    const kutu = w.get('[data-test="portfoy-islem-ara"]')
    await kutu.setValue('okul')
    expect(w.findAll('li')).toHaveLength(2)
    expect(w.get('[data-test="arama-sonucu"]').text()).toBe('2 işlem bulundu')
    await kutu.setValue('yok böyle')
    expect(w.findAll('li')).toHaveLength(0)
    expect(w.get('[data-test="arama-sonucu"]').text()).toBe('Aramaya uyan işlem yok.')
    await kutu.setValue('')
    expect(w.findAll('li')).toHaveLength(4)
  })
})

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import ConfirmationService from 'primevue/confirmationservice'
import Dialog from 'primevue/dialog'
import ToastService from 'primevue/toastservice'
import type { Islem } from '@/api/finans'

/** Sahte matchMedia: `dar` başlangıç değeri; `degistir` ile ekran döndürme taklidi */
function matchMediaKur(dar: boolean) {
  const dinleyiciler: ((o: { matches: boolean }) => void)[] = []
  const eslesme = {
    matches: dar,
    addEventListener: (_: string, f: (o: { matches: boolean }) => void) => dinleyiciler.push(f),
  }
  vi.stubGlobal('matchMedia', () => eslesme)
  return {
    degistir(yeni: boolean) {
      eslesme.matches = yeni
      dinleyiciler.forEach((f) => f({ matches: yeni }))
    },
  }
}

beforeEach(() => {
  // useDarEkran modül düzeyinde tek dinleyici tutar; her test temiz modülle başlar
  vi.resetModules()
})
afterEach(() => {
  vi.unstubAllGlobals()
})

describe('useDarEkran', () => {
  it('telefon genişliğini okur ve döndürünce güncellenir', async () => {
    const ekran = matchMediaKur(true)
    const { useDarEkran } = await import('@/composables/useDarEkran')
    const dar = useDarEkran()
    expect(dar.value).toBe(true)
    ekran.degistir(false)
    expect(dar.value).toBe(false)
    // Aynı değer paylaşılır
    expect(useDarEkran().value).toBe(false)
  })
})

describe('UygulamaPenceresi', () => {
  async function penceresiniKur(dar: boolean, ust = false) {
    matchMediaKur(dar)
    const { default: UygulamaPenceresi } = await import('@/components/UygulamaPenceresi.vue')
    return mount(UygulamaPenceresi, {
      props: { visible: false, baslik: 'Deneme', genislik: 30, ust },
      global: { plugins: [PrimeVue] },
    }).findComponent(Dialog)
  }

  it('telefonda alttan açılır, boşluğa dokununca kapanır, tam genişlik', async () => {
    const dialog = await penceresiniKur(true)
    expect(dialog.props('position')).toBe('bottom')
    expect(dialog.props('dismissableMask')).toBe(true)
    expect(dialog.vm.$attrs.style).toEqual({ width: '100%' })
  })

  it('`ust`: telefonda ekranın üstüne hizalı', async () => {
    expect((await penceresiniKur(true, true)).props('position')).toBe('top')
  })

  it('`ust`: masaüstünde yine ortada', async () => {
    expect((await penceresiniKur(false, true)).props('position')).toBe('center')
  })

  it('masaüstünde ortada, verilen genişlikte', async () => {
    const dialog = await penceresiniKur(false)
    expect(dialog.props('position')).toBe('center')
    expect(dialog.props('dismissableMask')).toBe(false)
    expect(dialog.vm.$attrs.style).toEqual({ width: 'min(30rem, calc(100vw - 2rem))' })
  })
})

describe('IslemListesi', () => {
  it('telefon kartına dokununca işlem özeti açılır; düzenleme özetten', async () => {
    matchMediaKur(true)
    const { default: IslemListesi } = await import('@/components/IslemListesi.vue')
    const islem: Islem = {
      id: 7,
      no: 'İ-7',
      dahil: true,
      islem_zamani: '2026-11-02T09:30:00+03:00',
      hesap_id: 1,
      varlik_id: 2,
      tur: 'alis',
      miktar: 10,
      birim_fiyat: 100,
      komisyon: 0,
      tutar: 1000,
      tarih: '2026-11-01',
      not: null,
      varlik: {
        id: 2,
        tur: 'altin',
        kod: 'GRAM',
        ad: 'Gram altın',
        birim: 'gram',
        para_birimi: 'TRY',
        kaynak: 'elle',
        gecikmeli: false,
        fiyat: null,
      },
      hesap_ad: 'Kasa',
    }
    const w = mount(IslemListesi, {
      props: { islemler: [islem], hesapGoster: true },
      global: {
        plugins: [PrimeVue, ConfirmationService, ToastService],
        stubs: { IslemOzetiDialog: true },
      },
    })
    const kart = w.get('[data-test="islem-karti"]')
    expect(kart.text()).toContain('Gram altın')
    expect(kart.text()).toContain('Kasa')
    // Dokununca düzenleme değil işlem özeti açılır (düzenleme özetteki ✎ ile)
    await kart.trigger('click')
    expect(w.emitted('duzenle')).toBeUndefined()
    const ozet = w.findComponent({ name: 'IslemOzetiDialog' })
    expect(ozet.props('islem')).toEqual(islem)
    expect(ozet.props('visible')).toBe(true)
    ozet.vm.$emit('duzenle', islem)
    expect(w.emitted('duzenle')?.[0]).toEqual([islem])
  })
})

import { describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import PrimeVue from 'primevue/config'
import type { HesapOzeti, PerformansNoktasi, Pozisyon, Varlik, VarlikTuru } from '@/api/finans'
import EnDegerliVarliklar from '@/components/hesap/EnDegerliVarliklar.vue'
import HesapDegerKarti from '@/components/hesap/HesapDegerKarti.vue'
import HesapDagilimi from '@/components/hesap/HesapDagilimi.vue'
import HesapIstatistikleri from '@/components/hesap/HesapIstatistikleri.vue'
import VarlikLogosu from '@/components/hesap/VarlikLogosu.vue'
import DegisimHapi from '@/components/hesap/DegisimHapi.vue'
import HesapListesi from '@/components/hesap/HesapListesi.vue'
import HesapSeridi from '@/components/hesap/HesapSeridi.vue'
import BolumBasligi from '@/components/BolumBasligi.vue'
import { createPinia, setActivePinia } from 'pinia'
import { useYanaKaydirma } from '@/composables/useYanaKaydirma'
import {
  altYazi,
  baslik,
  donemGetirisi,
  enDegerliler,
  grupDagilimi,
  miktarMetni,
  sonGunler,
} from '@/utils/varlikGorunumu'

let sira = 0
function poz(
  tur: VarlikTuru,
  kod: string,
  deger: number | null,
  ek: Partial<Pozisyon> = {},
): Pozisyon {
  const birim: Record<VarlikTuru, string> = {
    altin: kod === 'CEYREK' ? 'adet' : 'gram',
    hisse: 'pay',
    doviz: 'adet',
    nakit: 'TL',
    fon: 'pay',
    kripto: 'adet',
    bes: 'TL',
  }
  const varlik: Varlik = {
    id: ++sira,
    tur,
    kod,
    ad: `${kod} adı`,
    birim: birim[tur],
    para_birimi: 'TRY',
    kaynak: 'x',
    gecikmeli: false,
    fiyat: null,
  }

  return {
    hesap_id: 1,
    varlik,
    miktar: 10,
    maliyeti_bilinmeyen_miktar: 0,
    ortalama_maliyet: null,
    maliyet: null,
    fiyat_tl: null,
    deger,
    kz: null,
    kz_yuzde: null,
    gunluk_degisim: null,
    gerceklesen_kz: null,
    gerceklesen_kz_eksik: false,
    dahil: true,
    ...ek,
  }
}

function hesap(ek: Partial<HesapOzeti> = {}): HesapOzeti {
  return {
    id: 1,
    ad: 'Yatırım',
    tur: 'araci_kurum',
    renk: null,
    sira: 1,
    not: null,
    varlik_sayisi: 3,
    deger: 1000,
    maliyet: 900,
    kz: 100,
    kz_yuzde: 11.1,
    gunluk_degisim: -12.5,
    gunluk_yuzde: -1.23,
    gerceklesen_kz: 21.59,
    fiyatsiz: 0,
    maliyeti_eksik: false,
    ...ek,
  }
}

function nokta(tarih: string, deger: number, kz: number): PerformansNoktasi {
  return { tarih, deger, maliyet: deger - kz, kz, gerceklesen: 0, eksik: false }
}

const router = createRouter({
  history: createMemoryHistory(),
  routes: [
    { path: '/varliklar/:id', name: 'varlik', component: { template: '<div />' } },
    { path: '/hesaplar/:id', name: 'hesap', component: { template: '<div />' } },
  ],
})

describe('Hesap detayı görünüm yardımcıları', () => {
  it('en değerli 6: tür ayırmadan değere göre, değersizler yok', () => {
    const liste = [
      poz('hisse', 'THYAO', 100),
      poz('altin', 'GRAM', 500),
      poz('altin', 'CEYREK', 300),
      poz('doviz', 'USD', 50),
      poz('nakit', 'TRY', 20),
      poz('hisse', 'ASELS', 10),
      poz('hisse', 'SISE', 5),
      poz('hisse', 'FIYATSIZ', null),
    ]
    expect(enDegerliler(liste).map((p) => p.varlik.kod)).toEqual([
      'GRAM',
      'CEYREK',
      'THYAO',
      'USD',
      'TRY',
      'ASELS',
    ])
  })

  it('dağılım grupları: fon / kripto / BES Diğer; hariç satır sayılmaz', () => {
    const g = grupDagilimi([
      poz('hisse', 'A', 100),
      poz('fon', 'F', 30),
      poz('kripto', 'BTC', 20),
      poz('altin', 'GRAM', 60),
      poz('hisse', 'H', 1000, { dahil: false }),
    ])
    expect(g.map((x) => [x.grup, x.deger])).toEqual([
      ['hisse', 100],
      ['altin', 60],
      ['diger', 50],
    ])
  })

  it('altın türleri ayrı başlık ve ayarla; hissede adet, gramda gr', () => {
    expect(baslik(poz('altin', 'GRAM', 1))).toBe('Altın (Gr)')
    expect(altYazi(poz('altin', 'GRAM', 1))).toBe('24 Ayar')
    expect(baslik(poz('altin', 'AYAR22', 1))).toBe('Altın Bilezik')
    expect(altYazi(poz('altin', 'AYAR22', 1))).toBe('22 Ayar')
    expect(altYazi(poz('altin', 'CEYREK', 1))).toBe('22 Ayar')
    expect(baslik(poz('hisse', 'THYAO', 1))).toBe('THYAO')
    expect(miktarMetni(poz('hisse', 'THYAO', 1, { miktar: 1250 }))).toBe('1.250 adet')
    expect(miktarMetni(poz('altin', 'GRAM', 1, { miktar: 18.5 }))).toBe('18,5 gr')
    expect(miktarMetni(poz('doviz', 'USD', 1, { miktar: 1000 }))).toBe('1.000,00')
    expect(miktarMetni(poz('nakit', 'TRY', 1))).toBe('')
  })

  it('dönem getirisi K/Z değişimi / dönem başı değer; son 7 gün kesiti', () => {
    const seri = [
      nokta('2026-12-01', 1000, 0),
      nokta('2026-12-10', 1100, 50),
      nokta('2026-12-19', 1200, 80),
    ]
    expect(sonGunler(seri, 7).map((n) => n.tarih)).toEqual(['2026-12-10', '2026-12-19'])
    expect(sonGunler(seri, 10)).toHaveLength(3)
    expect(sonGunler(seri, 9).map((n) => n.tarih)).toEqual(['2026-12-10', '2026-12-19'])
    expect(donemGetirisi(seri)).toBeCloseTo(8)
    expect(donemGetirisi(sonGunler(seri, 7))).toBeCloseTo((30 / 1100) * 100)
    expect(donemGetirisi([seri[0]!])).toBeNull()
  })
})

describe('Hesap detayı bileşenleri', () => {
  it('en değerli satırları: sıra, başlık, pay; hepsi varlık detayına bağlı', async () => {
    await router.push('/varliklar/1')
    const w = mount(EnDegerliVarliklar, {
      props: {
        pozisyonlar: [poz('hisse', 'THYAO', 250), poz('altin', 'GRAM', 750)],
        hesapDegeri: 1000,
      },
      global: { plugins: [router] },
    })
    const satirlar = w.findAll('[data-test="en-degerli-satir"]')
    expect(satirlar).toHaveLength(2)
    expect(w.findAll('[data-test="en-degerli-baslik"]').map((s) => s.text())).toEqual([
      'Altın (Gr)',
      'THYAO',
    ])
    expect(w.findAll('[data-test="en-degerli-pay"]').map((s) => s.text())).toEqual(['%75', '%25'])
    expect(w.text()).toContain('En Değerli 2 Varlık')
    await w.get('[data-test="en-degerli-tumu"]').trigger('click')
    expect(w.emitted('tumu')).toHaveLength(1)
  })

  it('değer kartı: göz düğmesi tutarı gizler; düşüşte kırmızı hap', async () => {
    localStorage.removeItem('finans-hesap-gizli')
    const w = mount(HesapDegerKarti, {
      props: {
        hesap: hesap(),
        seri: [nokta('2026-12-10', 1000, 0), nokta('2026-12-19', 1010, 10)],
      },
    })
    expect(w.get('[data-test="hesap-degeri"]').text()).toContain('1.000')
    expect(w.get('[data-test="gunluk-hap"]').classes()).toContain('text-red-600')
    expect(w.get('[data-test="yedi-gun"]').text()).toContain('%')
    await w.get('[data-test="deger-gizle"]').trigger('click')
    expect(w.get('[data-test="hesap-degeri"]').text()).not.toContain('1.000')
    expect(localStorage.getItem('finans-hesap-gizli')).toBe('1')
    localStorage.removeItem('finans-hesap-gizli')
  })

  it('dağılım ve istatistikler: grup yüzdesi, hesap payı', () => {
    const d = mount(HesapDagilimi, {
      props: {
        pozisyonlar: [poz('hisse', 'A', 600), poz('altin', 'GRAM', 400)],
        hesapDegeri: 1000,
      },
    })
    const satirlar = d.findAll('[data-test="dagilim-satiri"]').map((s) => s.text())
    expect(satirlar[0]).toContain('Hisse')
    expect(satirlar[0]).toContain('%60')
    expect(satirlar[1]).toContain('Altın')

    const i = mount(HesapIstatistikleri, {
      props: { hesap: hesap(), genelToplam: 4000 },
      global: { plugins: [PrimeVue] },
    })
    expect(i.get('[data-test="ist-pay"]').text()).toBe('%25')
    expect(i.get('[data-test="ist-gerceklesen"]').text()).toContain('21,6')
  })

  it('logo: logosu olan hissede resim, olmayanda baş harf; altın türlerinde simge', () => {
    const logo = (tur: VarlikTuru, kod: string) =>
      mount(VarlikLogosu, { props: { varlik: { tur, kod } } })
        .get('[data-test="varlik-logosu"]')
        .attributes('data-cesit')
    expect(logo('hisse', 'THYAO')).toBe('logo')
    expect(logo('hisse', 'YOKBOYLE')).toBe('harf')
    expect(logo('altin', 'GRAM')).toBe('kulce')
    expect(logo('altin', 'CEYREK')).toBe('sikke')
    expect(logo('altin', 'AYAR22')).toBe('bilezik')
    expect(logo('doviz', 'USD')).toBe('doviz')
  })
})

vi.stubGlobal('matchMedia', () => ({
  matches: false,
  addEventListener: () => {},
  removeEventListener: () => {},
}))

describe('Tasarım bütünlüğü: hesaplar arası gezinme ve ortak parçalar', () => {
  it('hesap şeridi: seçili hesap işaretli; dokununca hesap ve yön (sağdaki +1, soldaki −1)', async () => {
    const hesaplar = [
      hesap({ id: 1, ad: 'A' }),
      hesap({ id: 2, ad: 'B' }),
      hesap({ id: 3, ad: 'C' }),
    ]
    const w = mount(HesapSeridi, { props: { hesaplar, seciliId: 2 } })
    const cipler = w.findAll('[data-test="hesap-seridi-cipi"]')
    expect(cipler.map((c) => c.attributes('aria-current'))).toEqual([undefined, 'page', undefined])
    await cipler[2]!.trigger('click')
    await cipler[0]!.trigger('click')
    await cipler[1]!.trigger('click')
    expect(w.emitted('sec')).toEqual([
      [3, 1],
      [1, -1],
    ])
  })

  it('yana kaydırma: parmakla sola sonraki, sağa önceki; fare ve kısa / dikey hareket sayılmaz', () => {
    const sola = vi.fn<() => void>()
    const saga = vi.fn<() => void>()
    const k = useYanaKaydirma({ sola, saga })
    const olay = (pointerType: string, clientX: number, clientY = 100) =>
      ({ pointerType, clientX, clientY, pointerId: 1 }) as PointerEvent
    k.onPointerdown(olay('touch', 300))
    k.onPointerup(olay('touch', 100))
    k.onPointerdown(olay('touch', 100))
    k.onPointerup(olay('touch', 300))
    k.onPointerdown(olay('mouse', 300))
    k.onPointerup(olay('mouse', 100))
    k.onPointerdown(olay('touch', 300))
    k.onPointerup(olay('touch', 270))
    k.onPointerdown(olay('touch', 300, 100))
    k.onPointerup(olay('touch', 220, 400))
    expect(sola).toHaveBeenCalledTimes(1)
    expect(saga).toHaveBeenCalledTimes(1)
  })

  it('hesap listesi: her satır hesap detayına gider, genel toplamdaki payı yazar', async () => {
    setActivePinia(createPinia())
    await router.push('/varliklar/1')
    const w = mount(HesapListesi, {
      props: {
        hesaplar: [hesap({ id: 4, deger: 750 }), hesap({ id: 5, ad: 'Kasa', deger: 250 })],
        genelToplam: 1000,
      },
      global: { plugins: [router] },
    })
    const satirlar = w.findAll('[data-test="hesap-satiri"]')
    expect(satirlar.map((s) => s.attributes('href'))).toEqual(['/hesaplar/4', '/hesaplar/5'])
    expect(w.findAll('[data-test="hesap-payi"]').map((s) => s.text())).toEqual(['%75', '%25'])
  })

  it('istatistikler toplam kipinde hesap payı yerine toplam K/Z gösterir', () => {
    const i = mount(HesapIstatistikleri, {
      props: { hesap: hesap({ kz: 150, kz_yuzde: 12.5 }) },
      global: { plugins: [PrimeVue] },
    })
    expect(i.find('[data-test="ist-pay"]').exists()).toBe(false)
    expect(i.get('[data-test="ist-kz"]').text()).toContain('150')
    expect(i.get('[data-test="ist-kz"]').text()).toContain('12,5')
  })

  it('değişim hapı: artış yeşil, düşüş kırmızı, bilinmeyen tire', () => {
    const hap = (yuzde: number | null) => mount(DegisimHapi, { props: { yuzde } })
    expect(hap(1.5).classes()).toContain('text-emerald-700')
    expect(hap(-0.4).classes()).toContain('text-red-600')
    expect(hap(-0.4).text()).toContain('-%0,4')
    expect(hap(null).text()).toBe('—')
  })

  it('bölüm başlığı: ikon kutusu rengi, başlık ve sağ yuva', () => {
    const w = mount(BolumBasligi, {
      props: { ikon: 'pi pi-key', baslik: 'Kurtarma kodları', renk: 'var(--p-amber-500)' },
      slots: { default: '<a>Tümü</a>' },
    })
    expect(w.get('h2').text()).toBe('Kurtarma kodları')
    expect(w.get('.ikon-kutusu').attributes('style')).toContain('--ikon-renk: var(--p-amber-500)')
    expect(w.get('.ikon-kutusu i').classes()).toContain('pi-key')
    expect(w.text()).toContain('Tümü')
  })
})

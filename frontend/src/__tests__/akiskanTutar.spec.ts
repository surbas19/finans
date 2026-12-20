import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import AkiskanTutar from '@/components/AkiskanTutar.vue'

describe('Akışkan tutar (özet kartları, seçenek A)', () => {
  it('kök kapsayıcı; yazı tam, öznitelikler içte; --n metnin uzunluğundan', () => {
    const w = mount(AkiskanTutar, {
      props: { metin: '₺123.456.789,5' },
      attrs: { class: 'font-extrabold', 'data-test': 'deger' },
    })
    expect(w.classes()).toContain('tutar-alani')
    const p = w.get('[data-test="deger"]')
    expect(p.text()).toBe('₺123.456.789,5')
    expect(p.classes()).toEqual(expect.arrayContaining(['tutar-buyuk', 'font-extrabold']))
    expect((p.element as HTMLElement).style.getPropertyValue('--n')).toBe('14')
  })

  it('kısa tutarda en az 6 sayılır; kutu boyutu; ek uzunluk eklenir', () => {
    const kisa = mount(AkiskanTutar, { props: { metin: '₺5' } })
    expect((kisa.get('p').element as HTMLElement).style.getPropertyValue('--n')).toBe('6')
    const kutu = mount(AkiskanTutar, {
      props: { metin: '₺1.234.567', boyut: 'kutu', ekUzunluk: 2 },
    })
    expect(kutu.get('p').classes()).toContain('tutar-kutu')
    expect((kutu.get('p').element as HTMLElement).style.getPropertyValue('--n')).toBe('12')
  })
})

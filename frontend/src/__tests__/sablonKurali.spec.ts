import { describe, expect, it } from 'vitest'

/**
 * Vue 3, yönergesiz (v-if / v-else / v-for / v-slot / #yuva olmayan) iç `<template>` etiketini tarayıcının görünmeyen
 * `<template>` öğesi olarak basar: içindeki her şey ekrandan kaybolur. Bütün bileşenlerde böyle bir etiket olmamalı.
 * Akordiyon kuralı (kullanıcı kararı 2026-12-20): bir akordiyonda aynı anda yalnız bir panel açık; `multiple` yok.
 */
const DOSYALAR = import.meta.glob<string>('../**/*.vue', {
  eager: true,
  query: '?raw',
  import: 'default',
})

describe('Şablon kuralı', () => {
  it('hiçbir bileşende yönergesiz iç <template> yok', () => {
    const hatalar: string[] = []
    for (const [yol, icerik] of Object.entries(DOSYALAR)) {
      icerik.split(/\r?\n/).forEach((satir, i) => {
        if (/^\s+<template>\s*$/.test(satir)) hatalar.push(`${yol}:${i + 1}`)
      })
    }
    expect(hatalar).toEqual([])
    expect(Object.keys(DOSYALAR).length).toBeGreaterThan(50)
  })

  it('akordiyonlarda aynı anda yalnız bir panel açık: hiçbir <Accordion> multiple değil', () => {
    const hatalar = Object.entries(DOSYALAR)
      .filter(([, icerik]) => /<Accordion\b(?:=>|[^>])*\smultiple\b/.test(icerik))
      .map(([yol]) => yol)
    expect(hatalar).toEqual([])
  })
})

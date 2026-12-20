import { describe, expect, it } from 'vitest'

/**
 * Vue 3, yönergesiz (v-if / v-else / v-for / v-slot / #yuva olmayan) iç `<template>` etiketini tarayıcının görünmeyen
 * `<template>` öğesi olarak basar: içindeki her şey ekrandan kaybolur. Bütün bileşenlerde böyle bir etiket olmamalı.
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
})

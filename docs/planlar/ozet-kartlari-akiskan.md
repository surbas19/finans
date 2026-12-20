# Özet kartları: akışkan yazı (seçenek A)

Kullanıcı seçimi 2026-12-20: tasarım panosu https://claude.ai/artifact/D7csHtGgoZ7xMVsk8KRyVu, **A · Akışkan yazı**. Amaç: 9 haneli portföyde (₺123.456.789,5) üst özet kartlarında üst üste binme / taşma olmasın.

## Ne
- Düzen bugünküyle aynı kalır. Her tutarın kutusu bir kapsayıcıdır (`container-type: inline-size`); yazı boyu = kutu genişliği ÷ (karakter sayısı × 0,6), alt / üst sınırla (büyük: 1,25–2 rem; kutu: 0,8125–1 rem).
- Tam tutar her zaman görünür (kısaltma yok), `white-space: nowrap`.
- Sabit sütunlu ızgaralar "sığdığı kadar sütun" (`auto-fit minmax`) olur; yan kutu (Son 7 Gün) sığmazsa alta kayar (`flex-wrap`).

## Uygulama
- `main.css`: `tutar-alani` (kapsayıcı), `tutar-buyuk`, `tutar-kutu` utility'leri.
- `components/AkiskanTutar.vue` (props `metin`, `boyut`): `--n` metnin uzunluğundan; biçim yine `utils/bicim.ts`.
- Kullanılan yerler: `HesapDegerKarti`, `HesapIstatistikleri`, `HesaplarView`, `TemettuView`, `VarlikDetayView`, `AileOzetView`, `GelirlerView`, `GiderlerView`, `TaksitlerView`, `FaturalarView`, `TasarrufView`, `BorclarView`, `AileIslemlerView` üst kartları.

## Adımlar
- [x] 1. Utility + `AkiskanTutar` + birim testi
- [x] 2. Portföy kartları (HesapDegerKarti, HesapIstatistikleri, Hesaplar, Temettü, Varlık detayı)
- [x] 3. Bütçe kartları (Özet, Gelir, Gider, Taksitler, Faturalar, Tasarruf, Borç / Alacak, İşlemler)
- [ ] 4. 9 haneli tutarla 360 / 412 px ekran görüntüsü denetimi (taşma 0), tüm testler, CLAUDE.md, ILERLEME, yayın

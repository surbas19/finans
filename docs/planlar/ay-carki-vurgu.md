# Ay çarkı: vurgu kapsülü

## Onaylanan iş

Ay çarkında şeridin opak arka planını kaldır. Önceki ve sonraki aylar şeffaf zeminde kalsın; yalnızca odaktaki ay, tema renklerine uyumlu hafif bir vurgu kapsülüyle gösterilsin. Görünüm tüm ay çarkı kullanılan Bütçe sayfalarında aynı olmalı.

## Adımlar

1. `ay-carki-yapiskan` opak zeminini kaldır ve `AySecici`'ye seçili ay kapsülünü ekle.
2. Diff'i ve üretim derlemesini doğrula.
3. Değişikliği commit + push et, resmi yayın betiğiyle canlıya çıkar.
4. `ILERLEME.md`'ye tek satır ekle, DEVAM kaydını kaldır.

## Durum

Tamamlandı ve `2006f38` sürümüyle 2026-12-04'te canlıya yayımlandı. `npm run type-check` ve `npm run build-only` başarılı.

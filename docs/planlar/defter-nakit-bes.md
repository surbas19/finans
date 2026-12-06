# Defter'de Nakit ve BES

## Onaylanan iş

Defter → Kalemler bölümünde Nakit ve BES'i de ay başı / ay sonu değerleriyle göster. İkisi de sabit 1 TL birim fiyatla hesaplanır. Nakit alım/satım hareketleri giriş/çıkış, BES `deger` kayıtları değer güncellemesi olarak anlatılır; bunlar piyasa fiyat hareketi gibi raporlanmaz. Mühürlenmiş eski defter kayıtları değişmez.

## Adımlar

1. `DefterHazirla`'da sabit fiyatlı varlıkları 1 TL ile değerle ve Nakit/BES hareket etkilerini ayır.
2. API tipinde ve Defter kalem görünümünde hareket türlerini belirt.
3. Diff ve üretim derlemesini doğrula.
4. Commit + push + yayın; `ILERLEME.md`'ye kaydet ve DEVAM kaydını kapat.

## Durum

Kod `4683010` ile `origin/main`'e gönderildi ve `eb310a3` yayınıyla canlıya ulaştı (2026-12-06). PHP lint, TypeScript ve üretim derlemesi başarılı; kapalı ay mühürleri korundu.

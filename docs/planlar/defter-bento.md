# Defter görünümünü Bento düzenine alma

## İstek

Seçilen Bento tasarımını Defter'e uygulamak; aylık gelir, gider, tasarruf ve kalan tutarları ayrı göstermek; ardından canlıya yayınlamak.

## Plan

1. Var olan `DefterView.vue` verisini ve davranışını koruyarak Bento yerleşimini uygula.
2. Ön yüz tip denetimi ve lint'i çalıştır; değişikliği commit + push et.
3. `backend/deploy/yayinla.sh` ile paketi yükle, sunucu kurulum günlüğünden başarıyı doğrula ve kayıtları tamamla.

## Kabul

- Gelir, gider, tasarruf ve kalan ayrı aylık özet kutularında görünür.
- Portföy değer değişimi, kalemler ve kayıtlar Bento görünümünde kalır.
- Ay seçimi, filtreler, temettü / borç / sonradan alt sayfaları ve salt okunur davranış korunur.
- Canlı `SURUM` yeni commit'i gösterir ve kurulum tamamlanır.

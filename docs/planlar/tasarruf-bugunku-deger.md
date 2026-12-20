# Tasarruf: ayların bugünkü değeri (seçenek C)

Kullanıcı seçimi 2026-12-20: tasarım panosu https://claude.ai/artifact/2TEuxTQGLTv8fqioDrQqq7, **C · Durum dairesi + bugünkü değer**.

## Ne
Bütçe → Tasarruf'ta kapalı ay başlığında o ayın tasarrufunun bugünkü değeri:
- solda durum dairesi (kâr: yeşil ▲, zarar: kırmızı ▼, fark yok / bilinmiyor: gri),
- sağda büyük sayı = bugünkü değer, altında fark ve yüzde (+₺840 %4,7),
- ay adının altında "ayrılan ₺18.000", ay adının yanında tasarruf oranı.
Koyu kartta iki kutu: "Ayrılan (bilinen)" ve "Bugünkü değeri" (+ fark), fiyatı bilinmeyen kalem varsa not.
Açık ayda kalemler de bugünkü değer, ayrılan ve farkla; ay toplamı satırı aynı biçimde.

## Kurallar
- Kalem değeri `TasarrufOzeti` / `IslemOzeti::karsilastir` ile (kaleme dokununca açılan özetle aynı hesap): hesaba eklenen alımda bağlı alıştan (o gün = miktar × birim + komisyon), verilen alımda tasarrufun tutarı ve miktarından; bugün = miktar × güncel TL fiyatı.
- Sabit fiyatlı (nakit, BES) kalem: bugün = tutar, fark yok (nötr).
- Fiyatı / birim fiyatı bilinmeyen kalem sıfır sayılmaz: toplamlara girmez, `eksik` sayılır; ay "kısmi" ve gri.
- Ay / yıl: ayrılan (bilinen) = Σ bilinen kalemlerin o gün tutarı + sabitlerin tutarı; bugün = Σ bugün; fark = bugün − ayrılan; yüzde = fark / ayrılan.
- Para kuruşla toplanır. Yalnız gösterim; Bütçe toplamları değişmez.

## Adımlar
- [x] 1. Arka uç: `TasarrufDegeri` servisi, `ButceRaporu::tasarrufDonemleri` ay / yıl / kalem `deger` alanı (tek sorgu + eager load, USD kuru bir kez), testler (kâr, zarar, nakit, fiyatsız, verilen, hane izolasyonu)
- [x] 2. Ön yüz: tipler, `TasarrufView` C düzeni, kalem bugünkü değer bloğu, testler
- [x] 3. Tüm testler, CLAUDE.md, ILERLEME, yayın

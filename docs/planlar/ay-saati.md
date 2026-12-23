# Ana sayfa: "Ay saati" (para takvimi + yaşayan halka)

Kullanıcı seçimi 2026-12-23: 5 tasarımdan **1 · Ay saati** (pano https://claude.ai/artifact/JiRqhR8puyajfdMGn3AfEP). İnceleme: [arayuz-inceleme.md](arayuz-inceleme.md).

## Ne değişir
Ana sayfa (`/aile`, "Bu ayın özeti") 12 karttan kısa bir sayfaya iner:

1. Ay çarkı (aynı kalır).
2. **Ay saati:** dış çember ayın günleri (geçen günler yeşil, bugün büyük nokta + ibre), günlerin üstünde ödeme / gelir işaretleri (yuvarlak = çıkacak, köşeli = girecek, ✓ = tamam, kırmızı = gecikti); içte bütçe halkası (gider / tasarruf / kalan), ortada seçili dilim ve gelirdeki payı.
3. Gelir satırı ve üç düğme: Gider, Tasarruf, Kalan.
4. Seçili olayın kartı: ne zaman, ad, tutar, tek dokunuşla iş (Ödedim, Alındı, Yattı, Alımı yap, Tahsil et), kart borcu ve faturada "Geri al".
5. Bu ayda "Önümüzdeki 10 gün" (geciken önce; çıkacak / girecek toplamı), başka ayda "Ayın günleri".
6. İki kutu: Birikimim (portföy toplamı), En çok harcama.
7. "Ayrıntılar" akordiyonu (tek panel açık, hepsi kapalı başlar; içi boş olan görünmez): Giderler, Gelirler, Tasarruf (+ altın / döviz günleri), Ev nakdi, Taksitler, Sonraki taksitler, Faturalar.

## Veri
- `GET aile/para-takvimi?ay=` (`App\Services\Aile\ParaTakvimi`, yalnız okuma): `olaylar` (o ay), `gecikenler`, `yaklasan` (bugün + 10 gün, çıkacak / girecek).
- Kaynaklar: onaylı ekstre (son ödeme), fatura (son ödeme), beklenen + alınan gelir, beklenen + ödenen düzenli gider, altın / döviz günü (güncel fiyattan yaklaşık), borç / alacak vadesi (kalan), temettü planı.
- Durum: `bekliyor`, `gecikti`, `tamam`, `gecti` (ödendi denmemiş ama kartın daha yeni ekstresi gelmiş: borç ona devretti, gecikmiş sayılmaz).
- Hiçbir toplama girmez; Bütçe toplamları `ButceRaporu`'nda aynı kalır. Kuruşla toplanır. Hane izolasyonu testli.

## Adımlar
- [ ] 1. `ParaTakvimi` + uç + test
- [ ] 2. `AySaati.vue`, `OlayKarti`, `YaklasanListesi`, ana sayfa sadeleşmesi + testler
- [ ] 3. Telefonda açık / koyu görüntü denetimi (geçici veritabanıyla)
- [ ] 4. Bütün testler, CLAUDE.md, ILERLEME, DEVAM kaydı silinir, yayın

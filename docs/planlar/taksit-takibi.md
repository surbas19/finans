# Taksit takibi (Bütçe → Taksitler)

İstek (2026-12-19): taksit takibi bölümü; geçen aydan kalan taksitler, bu ayki taksitler, gelecek ay ödenecek taksitler.

Kullanıcı seçimi: **Devreden / yeni / gelecek** + **yeni Bütçe sekmesi** (Kartlar'ın yanında "Taksitler").

## Kurallar
- Ay = ekstrenin ayı (son ödeme ayı; `Ekstre::ay()`), ay çarkıyla seçilir (`AySecici`, ileri sınır yok).
- Bir ayın taksitleri (kart başına):
  - Kartın o ay onaylı ekstresi varsa: o ekstrenin onaylı taksitli harcama satırları (`taksit_sayisi > 1`) + ekstreye
    girmemiş elle taksit satırları (rapor ayı o ay; `ButceRaporu` ile aynı 35 gün kuralı).
  - Yoksa **tahmini**: kartın o aydan önceki en son onaylı ekstresinin taksit satırları (ve ondan sonraki elle
    taksit satırları) aradaki ay kadar ilerletilir (n + k ≤ N olanlar), "tahmini" işaretlenir.
- Bu ay → **Geçen aydan kalan** (taksit no ≥ 2 ya da bilinmiyor) ve **Bu ay yeni başlayan** (1/N).
- **Gelecek ay ödenecek** = aynı kuralla ay + 1 (ekstre yüklendiyse gerçek, yoksa tahmini).
- Kalem: açıklama, kart, n/N, aya düşen, bu aydan sonra kalan adet ve tutar (ekstre "kalan" yazdıysa o, yoksa
  aya düşen × kalan adet, yaklaşık), son taksit işareti.
- Toplamlara / Bütçe'ye etkisi yok (yalnız gösterim). Para kuruşla.

## Adımlar
1. `App\Services\Aile\TaksitTakibi` + `GET aile/taksitler?ay=` + `TaksitTakibiTest` (gerçek / tahmini, devreden /
   yeni, gelecek ay, biten taksit, elle satır, hane izolasyonu).
2. Ön yüz: `aileApi.taksitler`, `TaksitlerView` (ay çarkı, üst özet kartı, üç bölüm, tahmini rozeti), rota
   `aile-taksitler`, sekme, sayfa sırası; Özet taksit akordiyonundan bağlantı; birim testi.
3. Tüm testler, CLAUDE.md, ILERLEME, DEVAM kaydını sil, commit + push.

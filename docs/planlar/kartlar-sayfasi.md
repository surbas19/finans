# Kartlar sayfası: Borç ve taksit yükü (seçenek 5)

Kullanıcı seçimi 2026-12-20: tasarım panosu https://claude.ai/artifact/BPrJedCWgzLN9xgZ3iScYp, **5 · Borç ve taksit yükü** ("önce resim: hangi kart ne kadar yük taşıyor, taksitler önümüzdeki aylarda nasıl eriyor, yıl boyunca dönem borcu nasıl gitti").

## Düzen (yukarıdan aşağı)
1. Ay çarkı (ekstre dönemi; varsayılan en yeni onaylı ekstre dönemi, ondan ileri yok) — mevcut.
2. Koyu özet kartı: "{Ay} dönem borcu" (o dönemin onaylı ekstrelerinin dönem borcu toplamı), önceki döneme göre % hapı (önceki dönemde ekstre varsa), iki kutu: **Bu ay taksit** (+ borcun %'si) ve **Kalan taksit borcu** (kalem sayısı, bittiği ay).
3. Hap sekmeler (`?sekme=`): **Kartlar** / **Taksit yükü** / **Yıl**.
   - Kartlar: kart başına yatay çubuk (kart renginde; taksit kısmı taralı), borç + pay %, altında taksit ve son ödeme durumu (N gün kaldı / geçti / ödendi); dokununca kart sayfası. O dönem ekstresi olmayan kart altta: "Bu dönem ekstre yok" + Ekstre ekle / Elle gir.
   - Taksit yükü: önümüzdeki 6 ay yığılmış sütun (kart renginde), altında kart başına kalan taksit; "Taksit takibi ›".
   - Yıl: dönem sonu ödemeler grafiği (`KartGrafigi`, mevcut).
4. İncelemeyi bekleyen ekstreler (mevcut liste, çöp kutusu).
5. Son ödeme hatırlatıcıları akordiyonu (mevcut).
6. Ekstre ekle · Kart ekle · Ekstreler.

## Veri (yeni uç yok)
- Dönem borcu / önceki dönem / kart çubukları: `GET aile/ekstreler` (sayfada zaten yüklü).
- Taksit: `GET aile/ozet?ay=` → `gider.taksitler` (bu ay, kart başına), `gider.sonraki_taksit_aylari` (sütunlar), `gider.sonraki_taksitler` (kalan).
- Yıl: `GET aile/grafikler?yil=`.

## Adımlar
- [ ] 1. `KartYukCubuklari`, `TaksitYukGrafigi` bileşenleri + `KartlarView` yeni düzen
- [ ] 2. Testler (kartDonem, kartSonOdeme güncelle; yeni sekme / çubuk / taksit testleri)
- [ ] 3. 360 / 412 px açık / koyu ekran denetimi, tüm testler, CLAUDE.md, ILERLEME, yayın
